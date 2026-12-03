<?php

use ByLopez\CorteConfeccion\Comprobantes\ComprobantesService;
use ByLopez\CorteConfeccion\Services\CarteraFuenteOperaciones;
use ByLopez\Logistica\Services\Despachos\DespachoService;
use ByLopez\VentasAsesor\Exceptions\ComprobanteFinancieroException;
use ByLopez\VentasAsesor\Exceptions\OperacionComisionInvalidaException;
use ByLopez\VentasAsesor\Exceptions\RegistroPagoInvalidoException as Rechazo;
use ByLopez\VentasAsesor\Models\Pago;
use ByLopez\VentasAsesor\Services\Cartera\RegistrarAbonoClienteService;
use ByLopez\VentasAsesor\Services\Cartera\RegistrarPagoService;
use ByLopez\VentasAsesor\Services\Comisiones\LiquidacionesComisionService;
use ByLopez\VentasAsesor\Services\Comprobantes\ComprobanteFinancieroService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

require_once __DIR__.'/../helpersPagB.php';
require_once __DIR__.'/../helpersD10.php';
require_once __DIR__.'/../helpersCom6.php';
require_once __DIR__.'/../../../Logistica/tests/helpersDespacho.php';
require_once __DIR__.'/../../../CorteConfeccion/tests/Support/QaCartera.php';

uses(TestCase::class);

/*
| Registro GLOBAL de comprobantes financieros (ComprobanteFinancieroService): un mismo archivo no respalda dos movimientos de
| dinero independientes, en NINGUN par de modulos (Cartera de clientes, C6, reembolso D10, abonos a asesoras, cartera de
| cortadores/talleres). Archivos operativos (guias) no pasan por aqui. Pedidos y prestadores de fabrica, dentro de la
| transaccion de la prueba. La carrera real entre modulos (procesos separados) esta fuera de Pest: ver el informe.
*/

const GLB_PERMISOS = ['ventas_asesor', 'ventas_asesor.cartera', 'ventas_asesor.cartera.registrar', 'ventas_asesor.cartera.abono_general', 'ventas_asesor.cartera.view_all'];

beforeEach(function () {
    pag_linea_base();
    pagb_corte('2000-01-01');
    Storage::fake('private');
    Storage::fake('local');

    $this->cliente = pagb_cliente();
    $this->actor = pagb_asesor(GLB_PERMISOS);
    // PNG real; la misma semilla = el mismo contenido (misma huella) aunque cambie el nombre.
    $this->imagen = function (int $semilla, string $nombre = 'comprobante.png'): UploadedFile {
        $img = imagecreatetruecolor(30, 30);
        imagefill($img, 0, 0, imagecolorallocate($img, $semilla % 255, ($semilla * 7) % 255, ($semilla * 11) % 255));
        ob_start();
        imagepng($img);

        return UploadedFile::fake()->createWithContent($nombre, (string) ob_get_clean());
    };
    $this->pagar = fn (UploadedFile $archivo, ?object $actor = null, ?object $pedido = null, array $extra = []) => app(RegistrarPagoService::class)->registrar(
        $actor ?? $this->actor, (int) ($pedido ?? pagb_pedido($this->cliente, 300000))->id,
        $extra + ['monto' => '100000', 'medio_cobro' => 'transferencia', 'plataforma' => 'nequi', 'fecha_pago' => now()->toDateString(), 'hora_pago' => '00:01', 'comprobante' => $archivo],
        'glb-'.Str::uuid(),
    );
    $this->liquidacion = function () {
        $e = com4_escenario();
        com4_vender($e, 998);
        com6_habilitar($e, 5);

        return com6_liquidar($e);
    };
    $this->abonarAsesora = fn ($liq, UploadedFile $archivo, array $datos = []) => app(LiquidacionesComisionService::class)->registrarAbono(
        f03b_admin('all'), (int) $liq->id, $datos + ['monto' => '100', 'fecha_pago' => now()->toDateString(), 'medio' => 'Nequi', 'referencia' => 'ASE-'.Str::random(6)], $archivo, 'glb-com-'.Str::uuid(),
    );
    $this->codigo = function (callable $f): ?string {
        try {
            $f();
        } catch (Rechazo|OperacionComisionInvalidaException|ComprobanteFinancieroException $e) {
            return $e->codigo;
        } catch (ValidationException $e) {
            return 'validacion:'.implode(',', array_keys($e->errors()));
        }

        return null;
    };
});

test('GLOBAL-01 mismo archivo: pago de pedido → luego abono a asesora → bloqueado', function () {
    ($this->pagar)(($this->imagen)(1));
    $liq = ($this->liquidacion)();

    expect(($this->codigo)(fn () => ($this->abonarAsesora)($liq, ($this->imagen)(1, 'otro-nombre.png'))))->toBe(OperacionComisionInvalidaException::OPERACION_DUPLICADA)
        ->and(DB::table('bylopez_va_comision_abonos')->where('liquidacion_id', $liq->id)->count())->toBe(0);
});

test('GLOBAL-02 mismo archivo: pago de pedido → luego reembolso de credito (D10) → bloqueado', function () {
    ($this->pagar)(($this->imagen)(2));
    $e = d10_escenario();

    $this->actingAs(d10_admin(), 'admin')->post(route('admin.ventas_asesor.cartera.credito.reembolsar'), [
        'origen' => $e['a']->id, 'monto' => '1000', 'medio' => 'transferencia', 'referencia' => 'R-1', 'motivo' => 'Devolucion al cliente',
        'idempotency_key' => 'glb-ree-'.Str::uuid(), 'comprobante' => ($this->imagen)(2, 'reembolso.png'),
    ], ['Accept' => 'application/json'])->assertStatus(422)->assertJson(['codigo' => 'comprobante_duplicado']);

    expect(DB::table('bylopez_va_creditos_cliente_movimientos')->where('tipo', 'reembolso')->count())->toBe(0);
});

test('GLOBAL-03 mismo archivo: abono a asesora → luego pago de cliente (Cartera) → bloqueado', function () {
    ($this->abonarAsesora)(($this->liquidacion)(), ($this->imagen)(3));

    expect(($this->codigo)(fn () => ($this->pagar)(($this->imagen)(3))))->toBe(Rechazo::PAGO_DUPLICADO)
        ->and(Pago::query()->where('customer_id', $this->cliente->id)->count())->toBe(0);
});

test('GLOBAL-04 / GLOBAL-10 C6: el cobro de un pedido despachado (con guia) bloquea el mismo comprobante en otro pago; el PDF de la GUIA (archivo operativo) no pasa por el registro', function () {
    $e = log2_pedido(5);
    $pdf = "%PDF-1.4\n1 0 obj<</Type/Catalog>>endobj\nmismo-contenido\ntrailer<</Root 1 0 R>>\n%%EOF\n";

    // GLOBAL-10: un archivo financiero ya registrado con ese MISMO contenido no impide adjuntar la guia (no es dinero).
    ($this->pagar)(UploadedFile::fake()->createWithContent('pago.pdf', $pdf));
    $r = app(DespachoService::class)->despachar(log2_bodega(), log2_s($e, ['recaudoEsperado' => '100000', 'archivo' => UploadedFile::fake()->createWithContent('guia.pdf', $pdf)]));
    expect($r->guia->archivoVigente)->not->toBeNull()
        ->and(DB::table('bylopez_va_comprobantes_huellas')->where('ambito', 'like', '%guia%')->count())->toBe(0);

    // GLOBAL-04: cobro C6 (pago con guia) con comprobante → queda como recaudo de transportadora y bloquea ese archivo en otro pago.
    DB::table('orders')->where('id', $e['pedido']->id)->update(['customer_id' => $this->cliente->id]);
    $c6 = ($this->pagar)(($this->imagen)(4), null, $e['pedido']->fresh(), ['guia_id' => $r->guia->id, 'monto' => '50000']);

    expect(DB::table('bylopez_va_comprobantes_huellas')->where('registro_id', $c6->pagoId)->value('ambito'))->toBe(ComprobanteFinancieroService::RECAUDO_TRANSPORTADORA)
        ->and(($this->codigo)(fn () => ($this->pagar)(($this->imagen)(4))))->toBe(Rechazo::PAGO_DUPLICADO);
});

test('GLOBAL-05 cartera de cortadores/talleres: un soporte usado en un pago de cliente no respalda un abono al taller, y al reves', function () {
    $e = cc_escenario();
    $soportes = app(ComprobantesService::class);

    // Cliente primero → el taller no puede usarlo.
    ($this->pagar)(($this->imagen)(51));
    $adj = $soportes->adjuntar(($this->imagen)(51, 'pago-taller.png'), $e['jairo'], new CarteraFuenteOperaciones);
    expect(($this->codigo)(fn () => cc_mov($e['jairo'], 'abono', 20000, ['modo_detalle' => 'detalle', 'operaciones' => [cc_op('T-51', 20000, ['soporte_id' => $adj['soporte']->id])], 'soportes' => [$adj['soporte']->id]])))
        ->toBe('validacion:soportes');

    // Taller primero → el cliente no puede usarlo.
    $adj2 = $soportes->adjuntar(($this->imagen)(52, 'pago-taller-2.png'), $e['jairo'], new CarteraFuenteOperaciones);
    $mov = cc_mov($e['jairo'], 'abono', 20000, ['modo_detalle' => 'detalle', 'operaciones' => [cc_op('T-52', 20000, ['soporte_id' => $adj2['soporte']->id])], 'soportes' => [$adj2['soporte']->id]]);

    expect(DB::table('bylopez_va_comprobantes_huellas')->where('registro_id', $mov->id)->value('ambito'))->toBe(ComprobanteFinancieroService::PAGO_TALLER)
        ->and(($this->codigo)(fn () => ($this->pagar)(($this->imagen)(52))))->toBe(Rechazo::PAGO_DUPLICADO);
});

test('GLOBAL-06 reuso legitimo: UN pago repartido entre varios pedidos (aplicaciones) = una sola huella; una misma operacion a asesora en dos liquidaciones con confirmacion', function () {
    $a = pagb_pedido($this->cliente, 50000);
    $b = pagb_pedido($this->cliente, 70000);
    $abono = app(RegistrarAbonoClienteService::class)->registrarAbono($this->actor, $this->cliente->id, [
        'monto' => '120000', 'medio_cobro' => 'transferencia', 'plataforma' => 'nequi', 'fecha_pago' => now()->toDateString(), 'hora_pago' => '00:01', 'comprobante' => ($this->imagen)(61),
    ], [['pedido_id' => $a->id, 'monto' => '50000'], ['pedido_id' => $b->id, 'monto' => '70000']], 'glb-abono-'.Str::uuid());

    expect(Pago::query()->findOrFail($abono->pagoId)->aplicaciones()->count())->toBe(2)
        ->and(DB::table('bylopez_va_comprobantes_huellas')->where('sha256', hash('sha256', ($this->imagen)(61)->getContent()))->count())->toBe(1);

    // Una transferencia a la asesora que paga dos liquidaciones: misma operacion (misma huella de operacion) = mismo movimiento.
    $liq1 = ($this->liquidacion)();
    $datos = ['monto' => '100', 'referencia' => 'OP-UNICA-62', 'operacion_valor' => '200'];
    ($this->abonarAsesora)($liq1, ($this->imagen)(62), $datos);
    $segundo = ($this->abonarAsesora)($liq1, ($this->imagen)(62), $datos + ['confirmar_misma_operacion' => 1]);

    expect($segundo->id)->toBeGreaterThan(0)
        ->and(DB::table('bylopez_va_comprobantes_huellas')->where('sha256', hash('sha256', ($this->imagen)(62)->getContent()))->whereNotNull('activa_sha')->count())->toBe(1);
});

test('GLOBAL-07 usuario sin permiso para ver la operacion original: se bloquea igual y no ve cliente, pedido ni monto', function () {
    ($this->pagar)(($this->imagen)(7));   // pago de un asesor con view_all
    $ajeno = pagb_asesor(['ventas_asesor', 'ventas_asesor.cartera', 'ventas_asesor.cartera.registrar', 'ventas_asesor.cartera.view_own']);
    $suyo = pagb_pedido(pagb_cliente(), 200000);
    pagb_atribuir($suyo, $ajeno);

    try {
        ($this->pagar)(($this->imagen)(7, 'mismo.png'), $ajeno, $suyo);
        $e = null;
    } catch (Rechazo $x) {
        $e = $x;
    }

    expect($e?->codigo)->toBe(Rechazo::PAGO_DUPLICADO)
        ->and($e->getMessage())->not->toContain('Pago #')
        ->and($e->detalles['coincidencias'][0]['visible'])->toBeFalse()
        ->and($e->detalles['coincidencias'][0])->not->toHaveKeys(['pago_id', 'monto', 'pedidos']);

    // La vista previa tampoco revela el original.
    $this->actingAs($ajeno, 'admin')->postJson(route('admin.ventas_asesor.cartera.pagos.duplicados'), ['huellas' => [hash('sha256', ($this->imagen)(7)->getContent())]])
        ->assertOk()->assertJson(['bloquea' => true])->assertJsonPath('coincidencias.0.visible', false)->assertJsonMissingPath('coincidencias.0.pago_id');
});

test('GLOBAL-08 liberacion administrativa: no con la operacion activa; si tras rechazarla, con motivo; el comprobante sirve UNA vez mas; quien no es administrador no puede', function () {
    $p = ($this->pagar)(($this->imagen)(8));
    $sha = hash('sha256', ($this->imagen)(8)->getContent());
    $central = app(ComprobanteFinancieroService::class);
    $admin = d10_admin();
    $rol = DB::table('roles')->where('id', $admin->role_id)->first();
    if ($rol->permission_type !== 'all') {
        DB::table('roles')->where('id', $admin->role_id)->update(['permissions' => json_encode(array_merge(json_decode($rol->permissions ?: '[]', true), [ComprobanteFinancieroService::PERMISO_LIBERAR]))]);
        $admin->refresh();
    }

    expect(($this->codigo)(fn () => $central->liberar($this->actor, $sha, 'No es administrador designado')))->toBe(ComprobanteFinancieroException::LIBERACION_INVALIDA)
        ->and(($this->codigo)(fn () => $central->liberar($admin, $sha, 'Pago cargado al pedido equivocado')))->toBe(ComprobanteFinancieroException::LIBERACION_INVALIDA)   // sigue activo
        ->and(($this->codigo)(fn () => $central->liberar($admin, $sha, 'corto')))->toBe(ComprobanteFinancieroException::LIBERACION_INVALIDA);

    DB::table('bylopez_va_pagos')->where('id', $p->pagoId)->update(['estado' => 'rechazado']);
    // Rechazado NO libera solo.
    expect(($this->codigo)(fn () => ($this->pagar)(($this->imagen)(8))))->toBe(Rechazo::PAGO_DUPLICADO);

    $r = $central->liberar($admin, $sha, 'Pago cargado al pedido equivocado; se registra de nuevo en el correcto');
    $fila = DB::table('bylopez_va_comprobantes_huellas')->where('sha256', $sha)->first();

    expect($r['liberadas'])->toBe(1)->and($fila->liberada_por_admin_id)->toBe((int) $admin->id)->and($fila->motivo_liberacion)->toContain('pedido equivocado')
        ->and(($this->codigo)(fn () => ($this->pagar)(($this->imagen)(8))))->toBeNull()                 // un uso nuevo
        ->and(($this->codigo)(fn () => ($this->pagar)(($this->imagen)(8))))->toBe(Rechazo::PAGO_DUPLICADO)   // y solo uno
        ->and(DB::table('bylopez_va_comprobantes_huellas')->where('sha256', $sha)->count())->toBe(2);      // historial completo
});

test('GLOBAL-09 (barrera entre modulos) el indice unico de la huella ACTIVA impide una segunda fila activa aunque sea de otro ambito', function () {
    $central = app(ComprobanteFinancieroService::class);
    $sha = str_repeat('cd', 32);
    $central->registrar($sha, ComprobanteFinancieroService::INGRESO_CLIENTE, 1, 'pago:1', null);

    // Simula que otro modulo paso la verificacion al mismo tiempo: su INSERT choca con el indice unico y se rechaza como duplicado.
    try {
        DB::table('bylopez_va_comprobantes_huellas')->insert(['sha256' => $sha, 'ambito' => 'abono_asesora', 'registro_id' => 9, 'movimiento' => 'comision_abono:9', 'activa_sha' => $sha, 'created_at' => now()]);
        $fallo = null;
    } catch (\Illuminate\Database\QueryException $e) {
        $fallo = $e;
    }

    expect($fallo)->not->toBeNull()->and(ComprobanteFinancieroService::esHuellaActivaRepetida($fallo))->toBeTrue();
});
