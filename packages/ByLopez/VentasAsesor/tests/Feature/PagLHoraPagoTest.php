<?php

use ByLopez\CorteConfeccion\Comprobantes\BorradorOperacion;
use ByLopez\CorteConfeccion\Comprobantes\ComprobanteLector;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

require_once __DIR__.'/../helpersPagB.php';

uses(TestCase::class);

/*
| PAG-L · hora del pago. Una transferencia SIN referencia (p. ej. un pago recibido a una llave Bre-B: el comprobante solo trae valor,
| fecha y hora) se distingue de otra igual unicamente por la hora: se exige, se guarda y sirve para avisar de posibles duplicados.
| Datos ficticios.
*/

const PAGL_PERMISOS = ['ventas_asesor', 'ventas_asesor.pedidos', 'ventas_asesor.pedidos.view_all', 'ventas_asesor.cartera', 'ventas_asesor.cartera.registrar', 'ventas_asesor.cartera.view_all'];

beforeEach(function () {
    pag_linea_base();
    pagb_corte('2000-01-01');
    Storage::fake('private');
});

function pagl_pagar($prueba, object $admin, int $pedidoId, array $datos)
{
    return $prueba->actingAs($admin, 'admin')->post(
        route('admin.ventas_asesor.pedidos.pagos.store', ['pedido' => $pedidoId]),
        $datos + [
            'monto' => '366000', 'medio_cobro' => 'transferencia', 'plataforma' => 'bancolombia',
            'fecha_pago' => '2026-11-28', 'idempotency_key' => 'pagl-'.uniqid('', true),
            'comprobante' => UploadedFile::fake()->image('comprobante.png', 40, 60),
        ],
        ['Accept' => 'application/json'],
    );
}

test('transferencia sin referencia: sin hora se rechaza y no queda nada; con hora se guarda y se muestra', function () {
    $admin = pagb_asesor(PAGL_PERMISOS);
    $pedido = pagb_pedido(pagb_cliente(), 500000);

    pagl_pagar($this, $admin, $pedido->id, [])->assertStatus(422)->assertJsonPath('codigo', 'hora_pago_requerida');
    expect(DB::table('bylopez_va_pagos')->where('registrado_por_admin_id', $admin->id)->count())->toBe(0);

    $id = pagl_pagar($this, $admin, $pedido->id, ['hora_pago' => '08:52'])->assertCreated()->json('pago_id');

    expect(substr((string) DB::table('bylopez_va_pagos')->where('id', $id)->value('hora_pago'), 0, 5))->toBe('08:52');

    $detalle = $this->actingAs($admin, 'admin')->get(route('admin.ventas_asesor.pedidos.index', ['pedido' => $pedido->id]))->assertOk()->getContent();
    expect($detalle)->toMatch('#28/11/2026\s+08:52#');
});

test('con referencia la hora es opcional; efectivo no la pide; una hora mal formada o futura se rechaza', function () {
    $admin = pagb_asesor(PAGL_PERMISOS);
    $pedido = pagb_pedido(pagb_cliente(), 900000);

    pagl_pagar($this, $admin, $pedido->id, ['referencia' => 'M12345678', 'monto' => '100000'])->assertCreated();
    pagl_pagar($this, $admin, $pedido->id, ['medio_cobro' => 'efectivo', 'plataforma' => '', 'monto' => '100000', 'comprobante' => null])->assertCreated();

    pagl_pagar($this, $admin, $pedido->id, ['hora_pago' => '25:10'])->assertStatus(422);
    pagl_pagar($this, $admin, $pedido->id, ['hora_pago' => now()->addHour()->format('H:i'), 'fecha_pago' => now()->toDateString()])
        ->assertStatus(now()->addHour()->isSameDay(now()) ? 422 : 201);
});

test('pago combinado: cada parte sin referencia necesita su hora', function () {
    $admin = pagb_asesor(PAGL_PERMISOS);
    $pedido = pagb_pedido(pagb_cliente(), 500000);
    $parte = fn (array $extra) => $extra + ['monto' => '100000', 'plataforma' => 'nequi', 'comprobante' => UploadedFile::fake()->image('c.png', 40 + random_int(1, 900), 60)]; // imagen distinta por parte (el bloqueo de duplicados rechaza el mismo archivo)
    $enviar = fn (array $partes) => $this->actingAs($admin, 'admin')->post(
        route('admin.ventas_asesor.pedidos.pagos.store', ['pedido' => $pedido->id]),
        ['partes' => $partes, 'fecha_pago' => '2026-11-28', 'idempotency_key' => 'pagl-cmb-'.uniqid('', true)],
        ['Accept' => 'application/json'],
    );

    $enviar([$parte(['hora_pago' => '10:00']), $parte([])])->assertStatus(422)->assertJsonPath('codigo', 'hora_pago_requerida');
    $mios = fn () => DB::table('bylopez_va_pagos')->where('registrado_por_admin_id', $admin->id);
    expect($mios()->count())->toBe(0);

    $enviar([$parte(['hora_pago' => '10:00']), $parte(['referencia' => 'M99887766'])])->assertCreated();
    expect($mios()->count())->toBe(2)->and($mios()->whereNotNull('hora_pago')->count())->toBe(1);
});

test('la lectura avisa de un posible duplicado sin referencia: mismo valor, mismo día y misma hora', function () {
    $admin = pagb_asesor(PAGL_PERMISOS);
    $pedido = pagb_pedido(pagb_cliente(), 900000);
    $id = pagl_pagar($this, $admin, $pedido->id, ['hora_pago' => '08:52'])->assertCreated()->json('pago_id');

    $leer = function (string $hora) use ($admin, $pedido) {
        app()->bind(ComprobanteLector::class, fn () => new class($hora) implements ComprobanteLector
        {
            public function __construct(private string $hora) {}

            public function nombre(): string
            {
                return 'falso';
            }

            public function disponible(): bool
            {
                return true;
            }

            public function leer(string $contenido, string $mime, string $nombre): array
            {
                return [new BorradorOperacion(valor: '366000.00', fecha: '2026-11-28', hora: $this->hora, medio: 'Bancolombia')];
            }
        });

        return $this->actingAs($admin, 'admin')->post(
            route('admin.ventas_asesor.pedidos.pagos.leer', ['pedido' => $pedido->id]),
            ['comprobante' => UploadedFile::fake()->image('c.png', 40, 60)],
            ['Accept' => 'application/json'],
        )->assertOk();
    };

    $r = $leer('08:52');
    expect($r->json('lectura.hora'))->toBe('08:52')
        ->and($r->json('posibles_duplicados.0.pago_id'))->toBe($id)
        ->and($r->json('posibles_duplicados.0.por'))->toBe('hora')
        ->and($r->json('posibles_duplicados.0.hora'))->toBe('08:52');

    expect($leer('08:53')->json('posibles_duplicados'))->toBe([]);
});
