<?php

use ByLopez\VentasAsesor\Exceptions\OperacionComisionInvalidaException;
use ByLopez\VentasAsesor\Exceptions\RegistroPagoInvalidoException as Rechazo;
use ByLopez\VentasAsesor\Models\Pago;
use ByLopez\VentasAsesor\Services\Cartera\DetectorPagoDuplicadoService;
use ByLopez\VentasAsesor\Services\Cartera\RegistrarAbonoClienteService;
use ByLopez\VentasAsesor\Services\Cartera\RegistrarPagoService;
use ByLopez\VentasAsesor\Services\Comisiones\LiquidacionesComisionService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

require_once __DIR__.'/../helpersPagB.php';
require_once __DIR__.'/../helpersD10.php';
require_once __DIR__.'/../helpersCom6.php';

uses(TestCase::class);

/*
| Bloqueo de pagos duplicados en TODO lugar donde entra dinero con comprobante: pago de pedido, pago combinado, abono a
| varios pedidos, abono combinado (DetectorPagoDuplicadoService + cerrojo + indice unico de huellas), reembolso de credito y
| abono a asesora (huella del archivo). Pedidos de fabrica dentro de la transaccion de la prueba.
| La prueba de concurrencia con dos procesos reales vive fuera de Pest (necesita datos confirmados): ver el informe.
*/

const DUP_PERMISOS = ['ventas_asesor', 'ventas_asesor.cartera', 'ventas_asesor.cartera.registrar', 'ventas_asesor.cartera.abono_general', 'ventas_asesor.cartera.view_all'];

beforeEach(function () {
    pag_linea_base();
    pagb_corte('2000-01-01');
    Storage::fake('private');

    $this->cliente = pagb_cliente();
    $this->actor = pagb_asesor(DUP_PERMISOS);
    $this->pedido = fn (float $total = 300000, ?object $cliente = null) => pagb_pedido($cliente ?? $this->cliente, $total);
    // Imagen PNG real con contenido controlado: la misma semilla = el mismo contenido (misma huella), sin importar el nombre.
    $this->imagen = function (int $semilla, string $nombre = 'comprobante.png'): UploadedFile {
        $img = imagecreatetruecolor(40, 40);
        imagefill($img, 0, 0, imagecolorallocate($img, $semilla % 255, ($semilla * 7) % 255, ($semilla * 13) % 255));
        ob_start();
        imagepng($img);

        return UploadedFile::fake()->createWithContent($nombre, (string) ob_get_clean());
    };
    $this->pagar = fn (object $pedido, array $extra = [], ?string $clave = null) => app(RegistrarPagoService::class)->registrar($this->actor, (int) $pedido->id, $extra + [
        'monto' => '100000', 'medio_cobro' => 'transferencia', 'plataforma' => 'nequi', 'fecha_pago' => now()->toDateString(), 'hora_pago' => '00:01', 'referencia' => null,
    ], $clave ?? 'dup-'.Str::uuid());
    $this->rechazo = function (callable $accion): ?Rechazo {
        try {
            $accion();
        } catch (Rechazo $e) {
            return $e;
        }

        return null;
    };
    $this->detectar = fn (array $s) => app(DetectorPagoDuplicadoService::class)->detectar($s + ['medio' => 'transferencia', 'plataforma' => 'nequi', 'fecha' => now()->toDateString()]);
});

test('DUP-01 / DUP-08 mismo archivo exacto dos veces: el segundo se bloquea (el primero sigue sin revisar) y dice cual pago es', function () {
    $pedido = ($this->pedido)();
    $primero = ($this->pagar)($pedido, ['comprobante' => ($this->imagen)(1)]);

    $e = ($this->rechazo)(fn () => ($this->pagar)($pedido, ['comprobante' => ($this->imagen)(1), 'monto' => '50000']));

    expect(Pago::query()->findOrFail($primero->pagoId)->estado->value)->toBe('sin_revisar')
        ->and($e?->codigo)->toBe(Rechazo::PAGO_DUPLICADO)
        ->and($e->estadoHttp())->toBe(409)
        ->and($e->detalles['nivel'])->toBe('exacto')
        ->and($e->detalles['coincidencias'][0]['pago_id'])->toBe($primero->pagoId)
        ->and($e->getMessage())->toContain('Pago #'.$primero->pagoId)
        ->and(Pago::query()->where('customer_id', $this->cliente->id)->count())->toBe(1)
        ->and(Storage::disk('private')->allFiles())->toHaveCount(1);
});

test('DUP-02 / DUP-03 misma referencia normalizada (espacios, guiones, mayusculas), mismo monto y fecha: bloqueado', function () {
    $pedido = ($this->pedido)();
    ($this->pagar)($pedido, ['referencia' => '903680']);

    foreach (['903680', '903 680', '903-680'] as $i => $ref) {
        $e = ($this->rechazo)(fn () => ($this->pagar)($pedido, ['referencia' => $ref]));
        expect($e?->codigo)->toBe(Rechazo::PAGO_DUPLICADO)->and($e->detalles['nivel'])->toBe('muy_probable');
    }

    // Fecha cercana (2 dias antes) con la misma referencia y monto: misma operacion → bloqueado. A 5 dias ya no es «muy probable»:
    // se registra (y el formulario lo muestra como posible duplicado).
    expect(($this->rechazo)(fn () => ($this->pagar)($pedido, ['referencia' => '903680', 'fecha_pago' => now()->subDays(2)->toDateString()]))?->codigo)->toBe(Rechazo::PAGO_DUPLICADO)
        ->and(($this->rechazo)(fn () => ($this->pagar)($pedido, ['referencia' => '903680', 'fecha_pago' => now()->subDays(5)->toDateString()]))?->codigo)->toBeNull()
        // Otra referencia que solo se parece (lleva una letra mas) no es la misma.
        ->and(($this->rechazo)(fn () => ($this->pagar)($pedido, ['referencia' => 'M903680']))?->codigo)->toBeNull()
        ->and(Pago::query()->where('customer_id', $this->cliente->id)->count())->toBe(3);
});

test('DUP-04 / DUP-13 / DUP-14 sin bloqueo automatico: mismo monto y fecha con otra referencia (avisa), misma referencia con otro monto (avisa), otro cliente sin evidencia (nada)', function () {
    $pedido = ($this->pedido)();
    $p1 = ($this->pagar)($pedido, ['referencia' => 'AAA111']);

    // DUP-04: mismo cliente, monto, fecha y plataforma; referencia distinta → se registra, el detector avisa.
    $p2 = ($this->pagar)($pedido, ['referencia' => 'BBB222']);
    $aviso = ($this->detectar)(['referencia' => 'CCC333', 'monto' => '100000', 'cliente_id' => $this->cliente->id]);

    expect($p2->pagoId)->toBeGreaterThan($p1->pagoId)
        ->and($aviso['nivel'])->toBe('posible')->and($aviso['bloquea'])->toBeFalse()->and($aviso['regla'])->toBe('mismo_monto_fecha');

    // DUP-13: misma referencia con otro monto → se registra, el detector avisa (referencia repetida).
    ($this->pagar)($pedido, ['referencia' => 'AAA111', 'monto' => '30000']);
    $ref = ($this->detectar)(['referencia' => 'AAA111', 'monto' => '45000']);

    expect($ref['nivel'])->toBe('posible')->and($ref['regla'])->toBe('referencia_repetida')->and($ref['bloquea'])->toBeFalse();

    // DUP-14: otro cliente, mismo monto y fecha, sin referencia ni archivo comun → ninguna coincidencia.
    $otro = pagb_cliente();
    $nada = ($this->detectar)(['referencia' => 'ZZZ999', 'monto' => '100000', 'cliente_id' => $otro->id]);

    expect($nada['duplicado'])->toBeFalse()->and($nada['coincidencias'])->toBe([]);
});

test('DUP-05 / DUP-15 sin referencia, mismo contenido con OTRO nombre de archivo: bloqueado por huella (no depende del OCR ni de lo escrito)', function () {
    $pedido = ($this->pedido)();
    ($this->pagar)($pedido, ['comprobante' => ($this->imagen)(5, 'nequi-captura.png')]);

    $e = ($this->rechazo)(fn () => ($this->pagar)($pedido, ['comprobante' => ($this->imagen)(5, 'otro-nombre-descargado.png'), 'referencia' => 'CAMBIADA-A-MANO']));

    expect($e?->codigo)->toBe(Rechazo::PAGO_DUPLICADO)->and($e->detalles['regla'])->toBe('mismo_comprobante');
});

test('DUP-06 mismo comprobante en un pedido de OTRO cliente: bloqueado (busqueda global, no solo el pedido actual)', function () {
    ($this->pagar)(($this->pedido)(), ['comprobante' => ($this->imagen)(6)]);
    $ajeno = ($this->pedido)(200000, pagb_cliente());

    expect(($this->rechazo)(fn () => ($this->pagar)($ajeno, ['comprobante' => ($this->imagen)(6)]))?->codigo)->toBe(Rechazo::PAGO_DUPLICADO);
});

test('DUP-07 un comprobante para varios pedidos = UN pago con aplicaciones (abono); volver a usarlo como pago nuevo se bloquea', function () {
    $a = ($this->pedido)(50000);
    $b = ($this->pedido)(70000);

    $abono = app(RegistrarAbonoClienteService::class)->registrarAbono($this->actor, $this->cliente->id, [
        'monto' => '120000', 'medio_cobro' => 'transferencia', 'plataforma' => 'nequi', 'fecha_pago' => now()->toDateString(), 'hora_pago' => '00:01', 'comprobante' => ($this->imagen)(7),
    ], [['pedido_id' => $a->id, 'monto' => '50000'], ['pedido_id' => $b->id, 'monto' => '70000']], 'dup-abono-'.Str::uuid());

    expect(Pago::query()->where('customer_id', $this->cliente->id)->count())->toBe(1)
        ->and(Pago::query()->findOrFail($abono->pagoId)->aplicaciones()->count())->toBe(2);

    $c = ($this->pedido)(90000);

    expect(($this->rechazo)(fn () => ($this->pagar)($c, ['comprobante' => ($this->imagen)(7)]))?->codigo)->toBe(Rechazo::PAGO_DUPLICADO)
        // Y en un abono combinado, la misma imagen en dos transferencias tampoco pasa (todo o nada).
        ->and(($this->rechazo)(fn () => app(RegistrarAbonoClienteService::class)->registrarAbonoCombinado($this->actor, $this->cliente->id, [
            ['monto' => '40000', 'hora_pago' => '00:01', 'plataforma' => 'nequi', 'comprobante' => ($this->imagen)(70)],
            ['monto' => '50000', 'hora_pago' => '00:01', 'plataforma' => 'bancolombia', 'comprobante' => ($this->imagen)(70)],
        ], ['fecha_pago' => now()->toDateString()], [['pedido_id' => $c->id, 'monto' => '90000']], 'dup-comb-'.Str::uuid()))?->codigo)->toBe(Rechazo::PAGO_DUPLICADO)
        ->and(Pago::query()->where('customer_id', $this->cliente->id)->count())->toBe(1);
});

test('DUP-09 / DUP-10 el pago existente confirmado, rechazado o reversado sigue bloqueando su comprobante y su referencia', function () {
    foreach (['confirmado', 'rechazado', 'reversado'] as $i => $estado) {
        $pedido = ($this->pedido)();
        $p = ($this->pagar)($pedido, ['comprobante' => ($this->imagen)(90 + $i), 'referencia' => 'EST'.$i.'XYZ']);
        DB::table('bylopez_va_pagos')->where('id', $p->pagoId)->update(['estado' => $estado]);

        expect(($this->rechazo)(fn () => ($this->pagar)($pedido, ['comprobante' => ($this->imagen)(90 + $i)]))?->detalles['nivel'])->toBe('exacto')
            ->and(($this->rechazo)(fn () => ($this->pagar)($pedido, ['referencia' => 'EST'.$i.'XYZ']))?->detalles['nivel'])->toBe('muy_probable');
    }
});

test('DUP-11 doble clic / reintento con la MISMA clave: un solo pago, la segunda respuesta es el mismo pago (no un bloqueo)', function () {
    $pedido = ($this->pedido)();
    $archivo = ($this->imagen)(11);
    $uno = ($this->pagar)($pedido, ['comprobante' => $archivo], 'dup-doble-clic-0011');
    $dos = ($this->pagar)($pedido, ['comprobante' => $archivo], 'dup-doble-clic-0011');

    expect($dos->duplicado)->toBeTrue()->and($dos->pagoId)->toBe($uno->pagoId)
        ->and(Pago::query()->where('customer_id', $this->cliente->id)->count())->toBe(1);
});

test('DUP-12 (barrera de carrera) el indice unico rechaza la segunda huella igual y se reconoce como duplicado', function () {
    // Registro global: la segunda huella ACTIVA igual (otro pago, otro movimiento) se rechaza como duplicado aunque pase la deteccion.
    $central = app(\ByLopez\VentasAsesor\Services\Comprobantes\ComprobanteFinancieroService::class);
    $sha = str_repeat('ab', 32);
    $central->registrar($sha, 'ingreso_cliente', 1, 'pago:1', null);
    DB::table('bylopez_va_comprobantes_huellas')->where('sha256', $sha)->update(['activa_sha' => $sha]);

    try {
        DB::table('bylopez_va_comprobantes_huellas')->insert(['sha256' => $sha, 'ambito' => 'ingreso_cliente', 'registro_id' => 2, 'movimiento' => 'pago:2', 'activa_sha' => $sha, 'created_at' => now()]);
        $fallo = null;
    } catch (\Illuminate\Database\QueryException $e) {
        $fallo = $e;
    }

    expect($fallo)->not->toBeNull()->and(\ByLopez\VentasAsesor\Services\Comprobantes\ComprobanteFinancieroService::esHuellaActivaRepetida($fallo))->toBeTrue();
});

test('vista previa HTTP: duplicado exacto con enlaces reales al pago y al pedido; posible sin bloquear; sin coincidencias = limpio', function () {
    $pedido = ($this->pedido)();
    $p = ($this->pagar)($pedido, ['comprobante' => ($this->imagen)(21), 'referencia' => 'PRV12345']);
    $url = route('admin.ventas_asesor.cartera.pagos.duplicados');

    $this->actingAs($this->actor, 'admin')->postJson($url, ['huellas' => [hash('sha256', ($this->imagen)(21)->getContent())], 'pedido_id' => $pedido->id])
        ->assertOk()->assertJson(['duplicado' => true, 'nivel' => 'exacto', 'bloquea' => true])
        ->assertJsonPath('coincidencias.0.pago_id', $p->pagoId)
        ->assertJsonPath('coincidencias.0.url_pago', route('admin.ventas_asesor.cartera.index', ['pago' => $p->pagoId]))
        ->assertJsonPath('coincidencias.0.pedidos.0.url', route('admin.ventas_asesor.pedidos.index', ['pedido' => $pedido->id]));

    $this->actingAs($this->actor, 'admin')->postJson($url, ['medio' => 'transferencia', 'plataforma' => 'nequi', 'referencia' => 'PRV12345', 'monto' => '999', 'fecha' => now()->toDateString()])
        ->assertOk()->assertJson(['nivel' => 'posible', 'bloquea' => false]);

    $this->actingAs($this->actor, 'admin')->postJson($url, ['referencia' => 'NUEVA-REF-1'])->assertOk()->assertJson(['duplicado' => false, 'coincidencias' => []]);
});

test('reembolso de credito: el mismo comprobante no respalda dos reembolsos; reintentar el MISMO reembolso sigue siendo idempotente', function () {
    $e = d10_escenario();
    $admin = d10_admin();
    $pdf = fn () => UploadedFile::fake()->createWithContent('reembolso.pdf', "%PDF-1.4\n% comprobante reembolso 1\n");
    $post = fn (string $clave, string $monto = '5000') => $this->actingAs($admin, 'admin')->post(route('admin.ventas_asesor.cartera.credito.reembolsar'), [
        'origen' => $e['a']->id, 'monto' => $monto, 'medio' => 'transferencia', 'referencia' => 'TRF-1', 'motivo' => 'Devolucion', 'idempotency_key' => $clave, 'comprobante' => $pdf(),
    ], ['Accept' => 'application/json']);

    $primero = $post('dup-ree-0001-aaaaaaaa')->assertCreated();
    $post('dup-ree-0001-aaaaaaaa')->assertOk()->assertJson(['duplicado' => true, 'movimiento_id' => $primero->json('movimiento_id')]);
    $post('dup-ree-0002-bbbbbbbb', '1000')->assertStatus(422)->assertJson(['codigo' => 'comprobante_duplicado']);

    expect(DB::table('bylopez_va_creditos_cliente_movimientos')->where('tipo', 'reembolso')->count())->toBe(1);
});

test('abono a asesora: el mismo archivo subido directo no respalda otro pago con otros datos; sin referencia exige confirmar', function () {
    ['liq' => $liq] = (function () {
        $e = com4_escenario();
        com4_vender($e, 998);
        com6_habilitar($e, 5);

        return ['liq' => com6_liquidar($e)];
    })();
    $servicio = app(LiquidacionesComisionService::class);
    $archivo = fn () => ($this->imagen)(31, 'pago-asesora.png');
    $abonar = fn (array $datos, bool $confirmar = false) => $servicio->registrarAbono(f03b_admin('all'), (int) $liq->id, $datos + ['fecha_pago' => now()->toDateString(), 'medio' => 'Nequi']
        + ($confirmar ? ['confirmar_misma_operacion' => 1] : []), $archivo(), 'dup-com-'.Str::uuid());
    $codigo = function (callable $f) {
        try {
            $f();
        } catch (OperacionComisionInvalidaException $e) {
            return $e->codigo;
        }

        return null;
    };

    $abonar(['monto' => '100', 'referencia' => 'M-111']);

    expect($codigo(fn () => $abonar(['monto' => '100', 'referencia' => 'M-222'])))->toBe(OperacionComisionInvalidaException::OPERACION_DUPLICADA)
        ->and($codigo(fn () => $abonar(['monto' => '100'])))->toBe(OperacionComisionInvalidaException::OPERACION_DUPLICADA);
});
