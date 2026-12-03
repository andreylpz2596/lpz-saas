<?php

use ByLopez\VentasAsesor\Enums\TipoEventoPago;
use ByLopez\VentasAsesor\Models\PagoEvento;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

require_once __DIR__.'/../helpersPagB.php';

uses(TestCase::class);

/*
| PAG-H · pegado directo del comprobante (Ctrl/Cmd+V). El pegado es solo interfaz: lo que llega al servidor es el MISMO
| campo `comprobante` de siempre, asi que estas pruebas fijan que el backend no cambio: valida contenido y tamano,
| guarda en el disco privado, vincula la evidencia a su pago y no confirma dinero. Solo imagenes sinteticas.
*/

const PAGH_PERMISOS = ['ventas_asesor', 'ventas_asesor.cartera', 'ventas_asesor.cartera.registrar', 'ventas_asesor.cartera.view_all'];

beforeEach(function () {
    pag_linea_base();
    pagb_corte('2000-01-01');
    Storage::fake('private');
});

function pagh_cuerpo(array $extra = []): array
{
    return array_merge([
        'monto' => '100000', 'medio_cobro' => 'transferencia', 'hora_pago' => '00:01', 'plataforma' => 'nequi',
        'fecha_pago' => now()->toDateString(), 'idempotency_key' => 'clave-pegado-0001-'.uniqid(),
    ], $extra);
}

function pagh_enviar($prueba, object $admin, int $pedidoId, array $cuerpo)
{
    return $prueba->actingAs($admin, 'admin')->post(
        route('admin.ventas_asesor.pedidos.pagos.store', ['pedido' => $pedidoId]),
        $cuerpo,
        ['Accept' => 'application/json'],
    );
}

function pagh_pdf(string $nombre = 'soporte.pdf'): UploadedFile
{
    return UploadedFile::fake()->createWithContent($nombre, "%PDF-1.4\n1 0 obj<</Type/Catalog>>endobj\ntrailer<</Root 1 0 R>>\n%%EOF\n");
}

test('un PNG y un JPEG pegados (nombre comprobante-AAAAMMDD-HHMMSS) se registran, se guardan en el disco privado y quedan ligados a su pago sin confirmar', function () {
    $admin = pagb_asesor(PAGH_PERMISOS);

    foreach ([['comprobante-20261129-143200.png', 'png'], ['comprobante-20261129-143305.jpg', 'jpg']] as [$nombre, $ext]) {
        $pedido = pagb_pedido(pagb_cliente(), 500000);
        $archivo = UploadedFile::fake()->image($nombre, 40, 40);

        $r = pagh_enviar($this, $admin, $pedido->id, pagh_cuerpo(['comprobante' => $archivo]))->assertCreated()->assertJsonPath('estado', 'sin_revisar');
        $pagoId = $r->json('pago_id');

        $evento = PagoEvento::query()->where('pago_id', $pagoId)->where('tipo', TipoEventoPago::EVIDENCIA_AGREGADA->value)->sole();
        expect($evento->datos['nombre'])->toBe($nombre)
            ->and(str_starts_with($evento->datos['ruta'], 'ventas-asesor/pagos/'))->toBeTrue()
            ->and(str_ends_with($evento->datos['ruta'], '.'.$ext))->toBeTrue();
        Storage::disk('private')->assertExists($evento->datos['ruta']);
    }
});

test('el mismo envio repetido (reintento tras corte de red) no duplica pago ni evidencia', function () {
    $admin = pagb_asesor(PAGH_PERMISOS);
    $pedido = pagb_pedido(pagb_cliente(), 500000);
    $cuerpo = pagh_cuerpo(['comprobante' => UploadedFile::fake()->image('comprobante-20261129-150000.png', 30, 30)]);

    pagh_enviar($this, $admin, $pedido->id, $cuerpo)->assertCreated();
    $antes = count(Storage::disk('private')->allFiles());

    pagh_enviar($this, $admin, $pedido->id, $cuerpo)->assertOk()->assertJsonPath('duplicado', true);

    expect(PagoEvento::query()->where('tipo', TipoEventoPago::EVIDENCIA_AGREGADA->value)->count())->toBe(1)
        ->and(count(Storage::disk('private')->allFiles()))->toBe($antes)
        ->and(pag_nuevos('bylopez_va_pagos'))->toBe(1);
});

test('rechaza un archivo que no es imagen aunque se llame .png, y uno de mas de 10 MB; no queda pago ni archivo', function () {
    $admin = pagb_asesor(PAGH_PERMISOS);
    $pedido = pagb_pedido(pagb_cliente(), 500000);

    // Archivos REALES (UploadedFile::fake() deduce el tipo del nombre): el servidor mira el contenido, no la extension.
    $ruta = tempnam(sys_get_temp_dir(), 'pgh');
    file_put_contents($ruta, '<html><script>alert(1)</script></html>');
    $falso = new UploadedFile($ruta, 'comprobante-20261129-150100.png', 'image/png', null, true);
    pagh_enviar($this, $admin, $pedido->id, pagh_cuerpo(['comprobante' => $falso]))->assertStatus(422);

    $rutaGrande = tempnam(sys_get_temp_dir(), 'pgh');
    file_put_contents($rutaGrande, base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==').str_repeat('0', 10 * 1024 * 1024 + 10));
    $grande = new UploadedFile($rutaGrande, 'comprobante-20261129-150200.png', 'image/png', null, true);
    pagh_enviar($this, $admin, $pedido->id, pagh_cuerpo(['comprobante' => $grande]))->assertStatus(422);

    expect(pag_nuevos('bylopez_va_pagos'))->toBe(0)
        ->and(Storage::disk('private')->allFiles())->toBe([]);
});

test('adjuntar un PDF por el metodo tradicional sigue funcionando y sin soporte se registra con referencia', function () {
    $admin = pagb_asesor(PAGH_PERMISOS);
    $pedido = pagb_pedido(pagb_cliente(), 500000);

    $r = pagh_enviar($this, $admin, $pedido->id, pagh_cuerpo(['monto' => '200000', 'comprobante' => pagh_pdf()]))->assertCreated();
    expect(PagoEvento::query()->where('pago_id', $r->json('pago_id'))->where('tipo', TipoEventoPago::EVIDENCIA_AGREGADA->value)->count())->toBe(1);

    $r2 = pagh_enviar($this, $admin, $pedido->id, pagh_cuerpo(['monto' => '100000', 'referencia' => 'TRX-77']))->assertCreated();
    expect(PagoEvento::query()->where('pago_id', $r2->json('pago_id'))->where('tipo', TipoEventoPago::EVIDENCIA_AGREGADA->value)->count())->toBe(0);
});

test('pago combinado: cada parte lleva su propio soporte y la evidencia se liga solo a su pago', function () {
    $admin = pagb_asesor(PAGH_PERMISOS);
    $pedido = pagb_pedido(pagb_cliente(), 500000);

    $r = pagh_enviar($this, $admin, $pedido->id, [
        'partes' => [
            ['monto' => '100000', 'hora_pago' => '00:01', 'plataforma' => 'nequi', 'comprobante' => UploadedFile::fake()->image('comprobante-20261129-151000.png', 30, 30)],
            ['monto' => '150000', 'hora_pago' => '00:01', 'plataforma' => 'nequi', 'comprobante' => UploadedFile::fake()->image('comprobante-20261129-151001.jpg', 30, 30)],
        ],
        'fecha_pago' => now()->toDateString(), 'idempotency_key' => 'clave-combinado-pegado-01',
    ])->assertCreated();

    $pagos = collect($r->json('pagos'))->pluck('pago_id');
    expect($pagos)->toHaveCount(2);

    $nombres = $pagos->map(fn ($id) => PagoEvento::query()->where('pago_id', $id)->where('tipo', TipoEventoPago::EVIDENCIA_AGREGADA->value)->sole()->datos['nombre']);
    expect($nombres->all())->toBe(['comprobante-20261129-151000.png', 'comprobante-20261129-151001.jpg']);
});

test('el detalle del pedido trae el pegado: escuchador acotado a la modal, boton, vista previa y seleccion explicita de la parte', function () {
    $pedido = pagb_pedido(pagb_cliente(), 500000);
    $lector = pagb_asesor(['ventas_asesor', 'ventas_asesor.pedidos', 'ventas_asesor.pedidos.view_all', ...PAGH_PERMISOS]);

    $this->actingAs($lector, 'admin')->get(route('admin.ventas_asesor.pedidos.index', ['pedido' => $pedido->id]))
        ->assertOk()
        ->assertSee("document.addEventListener('paste', this.alPegar)", false)
        ->assertSee("document.removeEventListener('paste', this.alPegar)", false)
        ->assertSee('pegarDesdeBoton', false)
        ->assertSee('URL.revokeObjectURL', false)
        ->assertSee('pegar-elegir-parte', false)
        ->assertSee('Adjuntar imagen o PDF', false);
});
