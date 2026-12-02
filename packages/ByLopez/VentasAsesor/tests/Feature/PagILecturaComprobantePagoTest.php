<?php

use ByLopez\CorteConfeccion\Comprobantes\BorradorOperacion;
use ByLopez\CorteConfeccion\Comprobantes\ComprobanteLector;
use ByLopez\CorteConfeccion\Comprobantes\LectorTesseract;
use ByLopez\CorteConfeccion\Comprobantes\LecturaComprobanteException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

require_once __DIR__.'/../helpersPagB.php';

uses(TestCase::class);

/*
| PAG-I · lectura asistida del comprobante al registrar un pago. Solo PROPONE datos (autocompletar): no guarda el archivo, no
| registra ni confirma nada. Con un lector falso (determinista) se prueba el contrato; una prueba usa el OCR real (se omite si el
| equipo no tiene Tesseract). Imagenes sinteticas, nunca comprobantes reales.
*/

const PAGI_PERMISOS = ['ventas_asesor', 'ventas_asesor.cartera', 'ventas_asesor.cartera.registrar', 'ventas_asesor.cartera.view_all'];

beforeEach(function () {
    pag_linea_base();
    pagb_corte('2000-01-01');
    Storage::fake('private');
});

function pagi_lector(bool $disponible = true, ?BorradorOperacion $borrador = null, bool $falla = false): void
{
    app()->bind(ComprobanteLector::class, fn () => new class($disponible, $borrador, $falla) implements ComprobanteLector
    {
        public function __construct(private bool $ok, private ?BorradorOperacion $b, private bool $falla) {}

        public function nombre(): string
        {
            return 'falso';
        }

        public function disponible(): bool
        {
            return $this->ok;
        }

        public function leer(string $contenido, string $mime, string $nombre): array
        {
            if ($this->falla) {
                throw new LecturaComprobanteException('boom');
            }

            return $this->b ? [$this->b] : [];
        }
    });
}

function pagi_url(int $pedidoId): string
{
    return route('admin.ventas_asesor.pedidos.pagos.leer', ['pedido' => $pedidoId]);
}

function pagi_png(): UploadedFile
{
    return UploadedFile::fake()->image('comprobante-20261129-100000.png', 30, 30);
}

function pagi_enviar($prueba, object $admin, int $pedidoId, ?UploadedFile $archivo)
{
    return $prueba->actingAs($admin, 'admin')->post(pagi_url($pedidoId), $archivo ? ['comprobante' => $archivo] : [], ['Accept' => 'application/json']);
}

test('devuelve un borrador con monto, fecha, plataforma y referencia, y NO guarda archivo ni crea pago ni evidencia', function () {
    $admin = pagb_asesor(PAGI_PERMISOS);
    $pedido = pagb_pedido(pagb_cliente(), 500000);
    pagi_lector(true, new BorradorOperacion(valor: '88500.00', fecha: '2026-10-12', hora: '09:41', medio: 'Nequi', bancoDestino: 'Bancolombia', referencia: 'M07721456', advertencias: ['verifica la referencia']));

    $r = pagi_enviar($this, $admin, $pedido->id, pagi_png())->assertOk()->assertJsonPath('estado', 'leida');

    expect($r->json('lectura'))->toMatchArray([
        'monto' => '88500', 'fecha' => '2026-10-12', 'hora' => '09:41', 'plataforma' => 'bancolombia', 'referencia' => 'M07721456',
    ])->and($r->json('lectura.advertencias'))->toBe(['verifica la referencia']);

    expect(pag_nuevos('bylopez_va_pagos'))->toBe(0)
        ->and(DB::table('bylopez_va_pagos_eventos')->count())->toBe($GLOBALS['pag_linea_base']['bylopez_va_pagos_eventos'] ?? DB::table('bylopez_va_pagos_eventos')->count())
        ->and(Storage::disk('private')->allFiles())->toBe([]);
});

test('sin destino identificable usa el medio; el codigo de aprobacion sirve de referencia si no hay ID', function () {
    $admin = pagb_asesor(PAGI_PERMISOS);
    $pedido = pagb_pedido(pagb_cliente(), 500000);
    pagi_lector(true, new BorradorOperacion(valor: '120000.00', fecha: '2026-11-02', medio: 'Nequi', autorizacion: 'APR-99887'));

    $r = pagi_enviar($this, $admin, $pedido->id, pagi_png())->assertOk();

    expect($r->json('lectura.plataforma'))->toBe('nequi')->and($r->json('lectura.referencia'))->toBe('APR-99887');
});

test('si el lector no esta disponible, falla o no encuentra datos lo dice y el pago sigue siendo manual', function () {
    $admin = pagb_asesor(PAGI_PERMISOS);
    $pedido = pagb_pedido(pagb_cliente(), 500000);

    pagi_lector(false);
    pagi_enviar($this, $admin, $pedido->id, pagi_png())->assertOk()->assertJsonPath('estado', 'no_disponible')->assertJsonPath('lectura', null);

    pagi_lector(true, null, true);
    pagi_enviar($this, $admin, $pedido->id, pagi_png())->assertOk()->assertJsonPath('estado', 'error');

    pagi_lector(true, null);
    pagi_enviar($this, $admin, $pedido->id, pagi_png())->assertOk()->assertJsonPath('estado', 'sin_datos');
});

test('un archivo que no es imagen ni PDF no se lee y uno inexistente se rechaza', function () {
    $admin = pagb_asesor(PAGI_PERMISOS);
    $pedido = pagb_pedido(pagb_cliente(), 500000);
    pagi_lector(true, new BorradorOperacion(valor: '1000'));

    $ruta = tempnam(sys_get_temp_dir(), 'pgi');
    file_put_contents($ruta, '<html><script>alert(1)</script></html>');
    $falso = new UploadedFile($ruta, 'comprobante.png', 'image/png', null, true);
    pagi_enviar($this, $admin, $pedido->id, $falso)->assertOk()->assertJsonPath('estado', 'no_leible');

    pagi_enviar($this, $admin, $pedido->id, null)->assertStatus(422);
});

test('exige cartera.registrar y alcance sobre el pedido, igual que registrar', function () {
    $pedido = pagb_pedido(pagb_cliente(), 500000);
    pagi_lector(true, new BorradorOperacion(valor: '1000'));

    // Sin la clave `registrar`: el Bouncer corta en la ruta.
    pagi_enviar($this, pagb_asesor(['ventas_asesor', 'ventas_asesor.cartera', 'ventas_asesor.cartera.view_all']), $pedido->id, pagi_png())->assertUnauthorized();

    // Con `registrar` pero sin alcance de lectura: no se revela el pedido.
    pagi_enviar($this, pagb_asesor(['ventas_asesor', 'ventas_asesor.cartera', 'ventas_asesor.cartera.registrar']), $pedido->id, pagi_png())
        ->assertNotFound()->assertJsonPath('codigo', 'pedido_inexistente');

    // Pedido inexistente.
    pagi_enviar($this, pagb_asesor(PAGI_PERMISOS), 99999999, pagi_png())->assertNotFound();
});

test('avisa de un posible duplicado cuando la referencia ya esta en un pago visible, sin bloquear', function () {
    $admin = pagb_asesor(PAGI_PERMISOS);
    $pedido = pagb_pedido(pagb_cliente(), 500000);

    $this->actingAs($admin, 'admin')->post(route('admin.ventas_asesor.pedidos.pagos.store', ['pedido' => $pedido->id]), [
        'monto' => '100000', 'medio_cobro' => 'transferencia', 'plataforma' => 'nequi', 'fecha_pago' => now()->toDateString(),
        'referencia' => 'M-07721456', 'idempotency_key' => 'clave-pagi-dup-0000000001',
    ], ['Accept' => 'application/json'])->assertCreated();

    pagi_lector(true, new BorradorOperacion(valor: '100000.00', fecha: '2026-11-29', medio: 'Nequi', referencia: 'm07721456'));
    $r = pagi_enviar($this, $admin, $pedido->id, pagi_png())->assertOk();

    expect($r->json('posibles_duplicados'))->toHaveCount(1)
        ->and($r->json('posibles_duplicados.0.monto'))->toBe('100000')
        ->and($r->json('lectura.referencia'))->toBe('m07721456');
});

test('lectura REAL con OCR local: un comprobante dibujado se autocompleta (se omite sin Tesseract)', function () {
    $fuente = 'C:\\Windows\\Fonts\\arial.ttf';
    $lector = new LectorTesseract((array) config('corteconfeccion.comprobantes'));

    if (! function_exists('imagettftext') || ! is_file($fuente) || ! $lector->disponible()) {
        $this->markTestSkipped('Tesseract o la fuente de pruebas no estan disponibles en este equipo.');
    }

    $lineas = ['Para', 'Maria Gomez', 'Cuanto?', '$ 88.500,00', 'Fecha', '12 de octubre de 2026 a las 09:41 a. m.', 'Referencia', 'M07721456', 'Nequi'];
    $img = imagecreatetruecolor(720, 80 + count($lineas) * 70);
    imagefill($img, 0, 0, imagecolorallocate($img, 255, 255, 255));

    foreach ($lineas as $i => $l) {
        imagettftext($img, 30, 0, 40, 80 + $i * 70, imagecolorallocate($img, 20, 10, 40), $fuente, $l);
    }

    $ruta = tempnam(sys_get_temp_dir(), 'pgi').'.png';
    imagepng($img, $ruta);

    app()->bind(ComprobanteLector::class, fn () => $lector);
    $admin = pagb_asesor(PAGI_PERMISOS);
    $pedido = pagb_pedido(pagb_cliente(), 500000);

    $r = pagi_enviar($this, $admin, $pedido->id, new UploadedFile($ruta, 'comprobante.png', 'image/png', null, true))->assertOk()->assertJsonPath('estado', 'leida');

    expect($r->json('lectura'))->toMatchArray(['monto' => '88500', 'fecha' => '2026-10-12', 'plataforma' => 'nequi', 'referencia' => 'M07721456']);
    @unlink($ruta);
});

test('DaviPlata es su propia plataforma: un «Pasaste Plata a otro DaviPlata» la propone y no se confunde con Davivienda', function () {
    $admin = pagb_asesor(PAGI_PERMISOS);
    $pedido = pagb_pedido(pagb_cliente(), 500000);
    pagi_lector(true, new BorradorOperacion(valor: '343100.00', fecha: '2026-11-28', medio: 'DaviPlata', bancoOrigen: 'DaviPlata', autorizacion: '800002'));

    $r = pagi_enviar($this, $admin, $pedido->id, pagi_png())->assertOk();

    expect($r->json('lectura.plataforma'))->toBe('daviplata')->and($r->json('lectura.referencia'))->toBe('800002');

    pagi_lector(true, new BorradorOperacion(valor: '45000.00', fecha: '2026-09-16', medio: 'Davivienda', referencia: 'D-1'));
    expect(pagi_enviar($this, $admin, $pedido->id, pagi_png())->assertOk()->json('lectura.plataforma'))->toBe('davivienda');
});
