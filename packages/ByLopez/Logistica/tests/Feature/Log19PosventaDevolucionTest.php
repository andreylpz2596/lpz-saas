<?php

use ByLopez\Logistica\DataObjects\SolicitudEventoEnvio;
use ByLopez\Logistica\DataObjects\SolicitudPosventa;
use ByLopez\Logistica\DataObjects\SolicitudRecepcionPosventa;
use ByLopez\Logistica\Enums\EstadoPosventa;
use ByLopez\Logistica\Enums\FuenteEventoLogistico as Fuente;
use ByLopez\Logistica\Exceptions\OperacionLogisticaInvalidaException as Invalida;
use ByLopez\Logistica\Models\Posventa;
use ByLopez\Logistica\Models\PosventaLinea;
use ByLopez\Logistica\Services\Entregas\RegistrarEntregaService;
use ByLopez\Logistica\Services\Posventa\DecidirPosventaService;
use ByLopez\Logistica\Services\Posventa\RecibirPosventaService;
use ByLopez\Logistica\Services\Posventa\RegistrarPosventaService;
use ByLopez\VentasAsesor\Services\Cartera\CarteraConsultaService;
use ByLopez\VentasAsesor\Services\Cartera\ConfirmarPagoService;
use ByLopez\VentasAsesor\Services\Cartera\RegistrarPagoService;
use ByLopez\VentasAsesor\Services\Credito\CreditoClienteService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Tests\TestCase;
use Webkul\Sales\Repositories\ShipmentRepository;

require_once __DIR__.'/../helpersPosventa.php';

uses(TestCase::class);

/*
| POSVENTA PV-1 (2026-12-08): devoluciones DESPUES de la entrega. Solo base exclusiva (lpz_cf_*) o lpz_saas_testing.
|
| Pedido de prueba = el del caso real: 44 u. a 10.000 = 440.000. El cliente devuelve 6 u. (60.000). La REGLA FINANCIERA obligatoria:
| valor devuelto ≠ credito disponible. El credito solo existe por lo que el cliente pago DE MAS sobre el nuevo valor neto:
|   sin pago → 0 · pagado 440.000 → 60.000 · pagado 400.000 → 20.000.
*/


test('PV-01 CASO A · devolucion SIN pago: el saldo baja a 380.000 y NO nace credito (valor devuelto ≠ credito)', function () {
    $e = pv_entregado();
    $stock = pv_stock($e);

    expect(pv_cartera($e)->saldo)->toBe(440000.0);

    $p = pv_registrar($e);

    expect($p->estado)->toBe(EstadoPosventa::COMPLETADA)
        ->and(pv_stock($e))->toBe($stock + 6);

    $c = pv_cartera($e);
    $cr = pv_credito($e);

    expect($c->devuelto)->toBe(60000.0)
        ->and($c->totalOperativo)->toBe(380000.0)
        ->and($c->saldo)->toBe(380000.0)
        ->and($c->saldoAFavor)->toBe(0.0)
        ->and($cr['economico'])->toBe(0.0)
        ->and($cr['generado'])->toBe(0.0)
        ->and($cr['disponible'])->toBe(0.0);
});

test('PV-02 CASO B · pedido PAGADO por completo (440.000): saldo 0 y credito real de 60.000', function () {
    $e = pv_entregado();
    pv_pagar($e, '440000');
    expect(pv_cartera($e)->saldo)->toBe(0.0);

    pv_registrar($e);

    $c = pv_cartera($e);
    $cr = pv_credito($e);

    expect($c->totalOperativo)->toBe(380000.0)
        ->and($c->saldo)->toBe(0.0)
        ->and($c->saldoAFavor)->toBe(60000.0)
        ->and($cr['economico'])->toBe(60000.0)
        ->and($cr['generado'])->toBe(60000.0)
        ->and($cr['disponible'])->toBe(60000.0);
});

test('PV-03 CASO C · pago PARCIAL de 400.000: el credito es SOLO el exceso real (20.000), nunca los 60.000 devueltos', function () {
    $e = pv_entregado();
    pv_pagar($e, '400000');
    expect(pv_cartera($e)->saldo)->toBe(40000.0);

    pv_registrar($e);

    $c = pv_cartera($e);
    $cr = pv_credito($e);

    expect($c->totalOperativo)->toBe(380000.0)
        ->and($c->saldo)->toBe(0.0)
        ->and($cr['economico'])->toBe(20000.0)
        ->and($cr['disponible'])->toBe(20000.0)
        ->and($cr['disponible'])->not->toBe(60000.0);
});

test('PV-04 la vista previa (misma formula, sin escribir) coincide exactamente con el resultado real y no cambia nada', function () {
    $e = pv_entregado();
    pv_pagar($e, '400000');
    $stock = pv_stock($e);
    $financiera = app(ByLopez\Logistica\Contracts\PosventaFinanciera::class);
    $id = (int) $e['pedido']->id;

    $simulada = $financiera->situaciones([$id], false, [$id => ['valor' => 60000.0, 'unidades' => 6]])[$id];

    // Nada se escribio.
    expect(pv_stock($e))->toBe($stock)
        ->and(DB::table('bylopez_lg_posventas')->where('customer_id', $e['cliente']->id)->count())->toBe(0)
        ->and(pv_cartera($e)->devuelto)->toBe(0.0);

    pv_registrar($e);
    $real = $financiera->situaciones([$id])[$id];

    expect($simulada['saldo'])->toBe($real['saldo'])
        ->and($simulada['total_operativo'])->toBe($real['total_operativo'])
        ->and($simulada['credito']['disponible'])->toBe($real['credito']['disponible'])
        ->and($simulada['credito']['disponible'])->toBe(20000.0);
});

test('PV-05 solo se devuelve lo REALMENTE entregado: pedir mas de lo entregado, o lo que otra posventa ya comprometio, se rechaza', function () {
    $e = pv_entregado(qty: 44, entregar: 10);   // se despacharon 44 pero solo 10 estan entregadas

    expect(pv_error(fn () => pv_registrar($e, 11)))->toBe(Invalida::POSVENTA_CANTIDAD_EXCEDE_DEVOLVIBLE);

    pv_registrar($e, 4);

    // Quedan 6 devolvibles: 7 falla, 6 pasa, y luego ya no queda nada.
    expect(pv_error(fn () => pv_registrar($e, 7)))->toBe(Invalida::POSVENTA_CANTIDAD_EXCEDE_DEVOLVIBLE);

    pv_registrar($e, 6);

    expect(pv_error(fn () => pv_registrar($e, 1)))->toBe(Invalida::POSVENTA_CANTIDAD_EXCEDE_DEVOLVIBLE)
        ->and(pv_cartera($e)->devuelto)->toBe(100000.0);
});

test('PV-06 una linea de OTRO cliente no se puede devolver', function () {
    $e = pv_entregado();
    $otro = pv_entregado();

    expect(pv_error(fn () => app(RegistrarPosventaService::class)->registrar(f03b_admin('custom', PV_BODEGA), new SolicitudPosventa(
        customerId: (int) $otro['cliente']->id, tipo: Posventa::TIPO_DEVOLUCION, categoria: 'devolucion_comercial', canal: Posventa::CANAL_MOSTRADOR,
        lineas: [(int) $e['item']->id => 1], motivo: 'x de prueba', idempotencyKey: 'pv-'.Str::uuid(),
    ))))->toBe(Invalida::POSVENTA_LINEA_AJENA);
});

test('PV-07 registrar una solicitud (envio/transito) NO mueve inventario, Cartera ni credito; el efecto nace al RECIBIR', function () {
    $e = pv_entregado();
    pv_pagar($e, '440000');
    $stock = pv_stock($e);

    $p = pv_registrar($e, 6, ['canal' => Posventa::CANAL_ENVIO, 'recibirAhora' => false]);

    expect($p->estado)->toBe(EstadoPosventa::PENDIENTE_RECEPCION)
        ->and(pv_stock($e))->toBe($stock)
        ->and(pv_cartera($e)->devuelto)->toBe(0.0)
        ->and(pv_credito($e)['disponible'])->toBe(0.0);

    // Las unidades YA quedan comprometidas: no se pueden pedir otra vez mientras esta posventa siga viva.
    expect(pv_error(fn () => pv_registrar($e, 39)))->toBe(Invalida::POSVENTA_CANTIDAD_EXCEDE_DEVOLVIBLE);

    $linea = PosventaLinea::query()->where('posventa_id', $p->id)->sole();
    $bodega = f03b_admin('custom', PV_BODEGA);
    $r = app(RecibirPosventaService::class)->recibir($bodega, new SolicitudRecepcionPosventa(
        posventaId: (int) $p->id, fecha: now()->toDateString(), idempotencyKey: 'pv-rec-'.Str::uuid(),
        lineas: [(int) $linea->id => ['recibidas' => 6, 'aptas' => 6, 'novedad' => 0]],
    ));

    expect($r->posventa->estado)->toBe(EstadoPosventa::COMPLETADA)
        ->and(pv_stock($e))->toBe($stock + 6)
        ->and(pv_cartera($e)->devuelto)->toBe(60000.0)
        ->and(pv_credito($e)['disponible'])->toBe(60000.0);
});

test('PV-08 prendas DEFECTUOSAS: reducen lo exigible pero NO suben el stock vendible', function () {
    $e = pv_entregado();
    $stock = pv_stock($e);

    $p = pv_registrar($e, 6, ['recepcion' => [(int) $e['item']->id => ['aptas' => 4, 'novedad' => 2, 'motivo_codigo' => 'mancha']]]);
    $linea = PosventaLinea::query()->where('posventa_id', $p->id)->sole();

    expect(pv_stock($e))->toBe($stock + 4)
        ->and((int) $linea->aptas)->toBe(4)->and((int) $linea->novedad)->toBe(2)
        ->and($linea->motivo_codigo)->toBe('mancha')
        ->and(pv_cartera($e)->devuelto)->toBe(60000.0);

    // Bodega de defectuosas: las 2 danadas quedan registradas (no vendibles), con motivo, bodega, posventa y quien recibio.
    $u = \ByLopez\Logistica\Models\UnidadDefectuosa::query()->where('posventa_id', $p->id)->sole();
    expect((int) $u->cantidad)->toBe(2)->and($u->motivo_codigo)->toBe('mancha')->and($u->estado)->toBe('pendiente_revision')
        ->and((int) $u->posventa_linea_id)->toBe((int) $linea->id)->and($u->recepcion_id)->toBeNull()
        ->and(app(\ByLopez\Logistica\Services\Stock\ConsultaDefectuosasService::class)->resumen()['pendientes'])->toBe(2);
});

test('PV-09 una prenda defectuosa exige motivo del catalogo y los faltantes exigen explicacion', function () {
    $e = pv_entregado();

    expect(pv_error(fn () => pv_registrar($e, 6, ['recepcion' => [(int) $e['item']->id => ['aptas' => 4, 'novedad' => 2]]])))->toBe(Invalida::DEFECTO_MOTIVO_INVALIDO)
        ->and(pv_error(fn () => pv_registrar($e, 6, ['recepcion' => [(int) $e['item']->id => ['aptas' => 3, 'novedad' => 0]]])))->toBe(Invalida::RECEPCION_MOTIVO_REQUERIDO)
        ->and(DB::table('bylopez_lg_posventas')->where('customer_id', $e['cliente']->id)->count())->toBe(0);   // todo o nada: ni la solicitud queda a medias
});

test('PV-10 idempotencia: la misma clave devuelve la MISMA posventa y no vuelve a sumar stock ni a devolver valor', function () {
    $e = pv_entregado();
    $stock = pv_stock($e);
    $clave = 'pv-idem-'.Str::uuid();

    $a = pv_registrar($e, 6, ['idempotencyKey' => $clave]);
    $b = app(RegistrarPosventaService::class)->registrar(f03b_admin('custom', PV_BODEGA), new SolicitudPosventa(
        customerId: (int) $e['cliente']->id, tipo: Posventa::TIPO_DEVOLUCION, categoria: 'devolucion_comercial', canal: Posventa::CANAL_MOSTRADOR,
        lineas: [(int) $e['item']->id => 6], motivo: 'El cliente no necesita la prenda', idempotencyKey: $clave, recibirAhora: true,
    ));

    expect($b->yaExistia)->toBeTrue()
        ->and($b->posventa->id)->toBe($a->id)
        ->and(pv_stock($e))->toBe($stock + 6)
        ->and(pv_cartera($e)->devuelto)->toBe(60000.0)
        ->and(Posventa::query()->where('customer_id', $e['cliente']->id)->count())->toBe(1);

    // Misma clave con OTRA solicitud = conflicto.
    expect(pv_error(fn () => pv_registrar($e, 5, ['idempotencyKey' => $clave])))->toBe(Invalida::IDEMPOTENCIA_CONFLICTO);
});

test('PV-11 seguridad: sin el permiso exacto nadie registra, recibe, aprueba ni anula', function () {
    $e = pv_entregado();
    $sinPermiso = f03b_admin('custom', ['logistica', 'logistica.entregas']);
    $soloVer = f03b_admin('custom', ['logistica.posventa.ver']);

    expect(pv_error(fn () => app(RegistrarPosventaService::class)->registrar($sinPermiso, pv_solicitud($e)))) ->toBe(Invalida::SIN_PERMISO)
        ->and(pv_error(fn () => app(RegistrarPosventaService::class)->registrar($soloVer, pv_solicitud($e))))->toBe(Invalida::SIN_PERMISO)
        ->and(pv_error(fn () => app(DecidirPosventaService::class)->aprobar(f03b_admin('custom', PV_BODEGA), 1)))->toBe(Invalida::SIN_PERMISO)
        ->and(pv_error(fn () => app(DecidirPosventaService::class)->anular(f03b_admin('custom', PV_BODEGA), 1, 'x motivo')))->toBe(Invalida::SIN_PERMISO)
        ->and(pv_error(fn () => app(RegistrarPosventaService::class)->registrar(null, pv_solicitud($e))))->toBe(Invalida::SIN_PERMISO)
        ->and(pv_stock($e))->toBe(56);
});

test('PV-12 FUERA DE PLAZO: queda pendiente de aprobacion (no se rechaza ni se aplica), Bodega no la aprueba y administracion si', function () {
    $e = pv_entregado();
    $stock = pv_stock($e);
    // La entrega ocurrio hace 45 dias (plazo comercial 30).
    DB::table('bylopez_lg_entregas')->where('order_id', $e['pedido']->id)->update(['fecha_entrega' => now()->subDays(45)->toDateString()]);

    $p = pv_registrar($e, 6);

    expect($p->estado)->toBe(EstadoPosventa::PENDIENTE_APROBACION)
        ->and($p->fuera_de_plazo)->toBeTrue()
        ->and(pv_stock($e))->toBe($stock)                      // no se aplico aunque venia con recibirAhora
        ->and(pv_cartera($e)->devuelto)->toBe(0.0)
        ->and(pv_error(fn () => app(DecidirPosventaService::class)->aprobar(f03b_admin('custom', PV_BODEGA), (int) $p->id)))->toBe(Invalida::SIN_PERMISO);

    $aprobada = app(DecidirPosventaService::class)->aprobar(f03b_admin('custom', PV_ADMIN), (int) $p->id, 'Cliente frecuente');
    expect($aprobada->estado)->toBe(EstadoPosventa::PENDIENTE_RECEPCION);

    $linea = PosventaLinea::query()->where('posventa_id', $p->id)->sole();
    $r = app(RecibirPosventaService::class)->recibir(f03b_admin('custom', PV_BODEGA), new SolicitudRecepcionPosventa(
        posventaId: (int) $p->id, fecha: now()->toDateString(), idempotencyKey: 'pv-rec-'.Str::uuid(),
        lineas: [(int) $linea->id => ['recibidas' => 6, 'aptas' => 6, 'novedad' => 0]],
    ));

    expect($r->posventa->estado)->toBe(EstadoPosventa::COMPLETADA)->and(pv_stock($e))->toBe($stock + 6);
});

test('PV-13 garantia o error de despacho NO se bloquean por plazo: van a revision, no a rechazo', function () {
    $e = pv_entregado();
    DB::table('bylopez_lg_entregas')->where('order_id', $e['pedido']->id)->update(['fecha_entrega' => now()->subDays(200)->toDateString()]);

    $p = pv_registrar($e, 2, ['categoria' => 'garantia', 'recibirAhora' => false]);

    expect($p->estado)->toBe(EstadoPosventa::PENDIENTE_APROBACION)
        ->and($p->fuera_de_plazo)->toBeFalse()               // el plazo comercial no aplica a la garantia
        ->and($p->requiere_aprobacion)->toBeTrue();

    $rechazada = app(DecidirPosventaService::class)->rechazar(f03b_admin('custom', PV_ADMIN), (int) $p->id, 'No es defecto de fabrica');
    expect($rechazada->estado)->toBe(EstadoPosventa::RECHAZADA)
        // una rechazada libera las unidades y no deja efecto alguno
        ->and(pv_cartera($e)->devuelto)->toBe(0.0);

    pv_registrar($e, 44, ['categoria' => 'error_despacho', 'recibirAhora' => false]);   // vuelven a estar disponibles las 44
});

test('PV-14 una prenda ya reintegrada A MANO (conteo/ajuste posterior a la entrega) exige confirmacion explicita', function () {
    $e = pv_entregado();
    $stock = pv_stock($e);

    DB::table('bylopez_cc_inventario_movimientos')->insert([
        'product_id' => $e['producto'], 'inventory_source_id' => 1, 'tipo_movimiento' => 'ajuste_manual', 'cantidad_anterior' => $stock, 'cantidad_movimiento' => 6,
        'cantidad_nueva' => $stock + 6, 'admin_id' => 1, 'nombre_usuario_snapshot' => 'Prueba', 'observacion' => 'Sumado a mano', 'idempotency_key' => 'pv-ajuste-'.Str::uuid(),
        'created_at' => now()->addSecond(), 'updated_at' => now()->addSecond(),
    ]);

    $error = null;

    try {
        pv_registrar($e, 6);
    } catch (Invalida $x) {
        $error = $x;
    }

    expect($error?->codigo)->toBe(Invalida::POSVENTA_CONTEO_POSTERIOR)
        ->and(pv_stock($e))->toBe($stock)
        ->and(DB::table('bylopez_lg_posventas')->where('customer_id', $e['cliente']->id)->count())->toBe(0);

    // Con la confirmacion explicita de Bodega SI se reingresa.
    pv_registrar($e, 6, ['confirmarConteoPosterior' => true]);
    expect(pv_stock($e))->toBe($stock + 6);
});

test('PV-40 anular una posventa con prendas defectuosas (sin reingreso) las saca de la bodega de defectuosas', function () {
    $e = pv_entregado();
    $admin = f03b_admin('custom', PV_ADMIN);
    $p = pv_registrar($e, 6, ['recepcion' => [(int) $e['item']->id => ['aptas' => 0, 'novedad' => 6, 'motivo_codigo' => 'costura']]]);
    $servicio = app(\ByLopez\Logistica\Services\Stock\ConsultaDefectuosasService::class);

    expect($servicio->resumen()['pendientes'])->toBe(6);

    app(DecidirPosventaService::class)->anular($admin, (int) $p->id, 'Error de digitacion');

    expect($servicio->resumen()['pendientes'])->toBe(0)
        ->and(\ByLopez\Logistica\Models\UnidadDefectuosa::query()->where('posventa_id', $p->id)->count())->toBe(1);
});

test('PV-15 anular: se permite mientras nada consumio el efecto; con mercancia ya reingresada NO se anula', function () {
    $e = pv_entregado();
    $admin = f03b_admin('custom', PV_ADMIN);

    $pendiente = pv_registrar($e, 6, ['canal' => Posventa::CANAL_ENVIO, 'recibirAhora' => false]);
    $anulada = app(DecidirPosventaService::class)->anular($admin, (int) $pendiente->id, 'El cliente se arrepintio');

    expect($anulada->estado)->toBe(EstadoPosventa::ANULADA)
        ->and(pv_error(fn () => app(DecidirPosventaService::class)->anular($admin, (int) $pendiente->id, 'otra vez')))->toBe(Invalida::POSVENTA_ESTADO_INVALIDO);

    $recibida = pv_registrar($e, 6);

    expect(pv_error(fn () => app(DecidirPosventaService::class)->anular($admin, (int) $recibida->id, 'me equivoque')))->toBe(Invalida::POSVENTA_NO_ANULABLE)
        ->and(pv_cartera($e)->devuelto)->toBe(60000.0);
});

test('PV-16 revision fiscal: una devolucion con dinero sobre un pedido facturado queda PENDIENTE (nunca regularizada sola) hasta que administracion la marca', function () {
    $e = pv_entregado();
    $p = pv_registrar($e, 6);

    expect($p->revision_fiscal)->toBe('pendiente_revision')
        ->and(pv_error(fn () => app(DecidirPosventaService::class)->regularizarFiscal(f03b_admin('custom', PV_BODEGA), (int) $p->id, 'nota')))->toBe(Invalida::SIN_PERMISO);

    $r = app(DecidirPosventaService::class)->regularizarFiscal(f03b_admin('custom', PV_ADMIN), (int) $p->id, 'Nota credito 123 emitida en el sistema contable');
    expect($r->revision_fiscal)->toBe('regularizada');
});

test('PV-17 la posventa se registra con su trazabilidad: valor historico, snapshot financiero y historial', function () {
    $e = pv_entregado();
    pv_pagar($e, '440000');
    $p = pv_registrar($e, 6);
    $linea = PosventaLinea::query()->where('posventa_id', $p->id)->sole();
    $pedido = $p->financiero['pedidos'][(int) $e['pedido']->id];

    expect((float) $linea->valor_unitario)->toBe(10000.0)
        ->and((float) $linea->valor_devuelto)->toBe(60000.0)
        ->and((float) $p->financiero['valor_devuelto'])->toBe(60000.0)
        ->and((float) $p->financiero['credito_generado_por_esta_posventa'])->toBe(60000.0)
        ->and((float) $pedido['saldo_antes'])->toBe(0.0)->and((float) $pedido['saldo_despues'])->toBe(0.0)
        ->and((float) $pedido['total_operativo_antes'])->toBe(440000.0)->and((float) $pedido['total_operativo_despues'])->toBe(380000.0)
        ->and($p->actor_name_snapshot)->not->toBeEmpty()
        ->and($p->recibida_por_name_snapshot)->not->toBeEmpty()
        ->and($p->eventos()->pluck('tipo')->all())->toBe(['registrada', 'recibida']);
});
