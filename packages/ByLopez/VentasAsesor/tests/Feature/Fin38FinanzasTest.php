<?php

use ByLopez\CorteConfeccion\Comprobantes\BorradorOperacion;
use ByLopez\CorteConfeccion\Comprobantes\ComprobanteLector;
use ByLopez\VentasAsesor\Enums\CanalVenta;
use ByLopez\VentasAsesor\Enums\EstadoAtribucion;
use ByLopez\VentasAsesor\Enums\MecanismoCreacion;
use ByLopez\VentasAsesor\Enums\OrigenPropiedadComercial;
use ByLopez\VentasAsesor\Enums\TipoPropiedadComercial;
use ByLopez\VentasAsesor\Exceptions\FinanzasInvalidaException;
use ByLopez\VentasAsesor\Models\Asesor;
use ByLopez\VentasAsesor\Models\AsesorAbono;
use ByLopez\VentasAsesor\Models\AsesorEsquemaPago;
use ByLopez\VentasAsesor\Models\FinGasto;
use ByLopez\VentasAsesor\Services\Comisiones\AcuerdosComisionService;
use ByLopez\VentasAsesor\Services\Comprobantes\ComprobanteFinancieroService;
use ByLopez\VentasAsesor\Services\Finanzas\AbonosAsesorService;
use ByLopez\VentasAsesor\Services\Finanzas\CuentaAsesorService;
use ByLopez\VentasAsesor\Services\Finanzas\EsquemaPagoService;
use ByLopez\VentasAsesor\Services\Finanzas\FinanzasMesService;
use ByLopez\VentasAsesor\Services\Finanzas\GastosService;
use ByLopez\VentasAsesor\Services\Finanzas\SoporteFinanzasService;
use ByLopez\VentasAsesor\Services\Tableros\TableroGerencialService;
use ByLopez\VentasAsesor\Support\Finanzas\MesFinanzas;
use ByLopez\VentasAsesor\Support\Tableros\PeriodoTablero;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;
use Webkul\Sales\Models\Order;
use Webkul\User\Models\Admin;
use Webkul\User\Models\Role;

require_once __DIR__.'/../helpersFase03b.php';
require_once __DIR__.'/../helpersPagB.php';

uses(TestCase::class);

/*
 * Doc. 38 — Finanzas del negocio: esquema de pago de cada asesora (versiones, prorrateo y comision en su acuerdo), pagos a la
 * asesora, gastos fijos y gastos del mes, las cuatro preguntas (entra, sale, sobra, pierdo) y permisos. Todo ocurre en 2031
 * (ningun otro dato de la base cae ahi) con la hora congelada, dentro de la transaccion de cada prueba.
 */

beforeEach(function () {
    config()->set('ventasasesor.credito.rol_administrador_id', 1);
    config()->set('ventasasesor.finanzas.inicio', '2027-01');
    pagb_corte(null);
});

afterEach(function () {
    Carbon::setTestNow();
    CarbonImmutable::setTestNow();
});

function fin38_ahora(string $fecha): void
{
    $momento = CarbonImmutable::parse($fecha, MesFinanzas::ZONA);
    Carbon::setTestNow($momento);
    CarbonImmutable::setTestNow($momento);
}

function fin38_admin(): Admin
{
    return Admin::factory()->create(['role_id' => 1]);
}

function fin38_asesora(string $nombre): Asesor
{
    $rol = Role::factory()->create(['permission_type' => 'custom', 'permissions' => ['ventas_asesor', 'ventas_asesor.operar_como_asesor']]);
    $usuario = Admin::factory()->create(['role_id' => $rol->id, 'name' => $nombre]);

    return Asesor::query()->create(['admin_id' => $usuario->id, 'nombre' => $nombre, 'activo' => true]);
}

function fin38_categoria(string $codigo): int
{
    return (int) DB::table('bylopez_va_fin_categorias')->where('codigo', $codigo)->value('id');
}

/** Linea configurable (padre + variante) con costo congelado, como las que deja una venta real. */
function fin38_linea(Order $pedido, string $sku, int $cantidad, float $precio, float $costo): void
{
    $base = ['order_id' => $pedido->id, 'qty_ordered' => $cantidad, 'qty_canceled' => 0, 'qty_refunded' => 0, 'base_discount_amount' => 0,
        'created_at' => $pedido->created_at, 'updated_at' => $pedido->created_at];
    $padre = (int) DB::table('order_items')->insertGetId($base + [
        'sku' => $sku, 'name' => 'Camiseta Piel Durazno Azul Hombre', 'type' => 'configurable', 'product_id' => 910000 + crc32($sku) % 9000,
        'price' => $precio, 'base_price' => $precio, 'total' => $precio * $cantidad, 'base_total' => $precio * $cantidad,
    ]);
    DB::table('order_items')->insert($base + ['parent_id' => $padre, 'sku' => $sku.'-M', 'name' => 'Camiseta M', 'type' => 'simple', 'price' => 0, 'base_price' => 0]);
    DB::table('bylopez_va_costos_venta')->insert([
        'order_id' => $pedido->id, 'order_item_id' => $padre, 'costo_unitario' => $costo, 'fuente' => 'prueba', 'autoridad_comision' => 1,
        'created_at' => now(), 'updated_at' => now(),
    ]);
}

/** Lector de comprobantes falso: devuelve el borrador dado (o nada) sin OCR. */
function fin38_lector(?BorradorOperacion $borrador, bool $disponible = true): void
{
    app()->bind(ComprobanteLector::class, fn () => new class($borrador, $disponible) implements ComprobanteLector
    {
        public function __construct(private ?BorradorOperacion $b, private bool $ok) {}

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
            return $this->b ? [$this->b] : [];
        }
    });
}

/** Foto de comprobante cuyo contenido (y por tanto su huella) es el texto dado. */
function fin38_archivo(string $contenido, string $nombre = 'comprobante.png'): UploadedFile
{
    return UploadedFile::fake()->createWithContent($nombre, $contenido);
}

function fin38_atribuir(Order $pedido, Asesor $asesora): void
{
    DB::table('bylopez_va_order_attributions')->insert([
        'order_id' => $pedido->id, 'advisor_id' => $asesora->admin_id, 'advisor_name_snapshot' => $asesora->nombre,
        'commercial_owner_type' => TipoPropiedadComercial::ASESOR->value, 'commercial_owner_source' => OrigenPropiedadComercial::AUTO_ASESOR->value,
        'sales_channel' => CanalVenta::WHATSAPP->value, 'creation_source' => MecanismoCreacion::VENTAS_ASESOR->value,
        'attribution_status' => EstadoAtribucion::COMPLETA->value, 'created_at' => now(), 'updated_at' => now(),
    ]);
}

test('F38 esquema de pago: versiones, prorrateo por dias, correccion que reemplaza y comision en su acuerdo', function () {
    fin38_ahora('2031-03-10 10:00:00');
    $admin = fin38_admin();
    $id = (int) fin38_asesora('Asesora Fin Uno')->admin_id;
    $esquemas = app(EsquemaPagoService::class);
    $cuentas = app(CuentaAsesorService::class);
    $acuerdos = app(AcuerdosComisionService::class);

    // v1: solo comision 8 % desde el 1 de marzo (mes en curso). La comision rige desde ahora (nunca hacia atras).
    $r1 = $esquemas->programar($admin, $id, ['tipo' => 'solo_comision', 'comision_porcentaje' => '8', 'comision_umbral' => '0', 'vigente_desde' => '2031-03-01', 'motivo' => 'Ingresa como comisionista']);
    expect($r1['esquema']->version)->toBe(1)->and($r1['comision'])->toContain('8 %')
        ->and((float) $acuerdos->vigenteEn($id, now())->porcentaje)->toBe(8.0)
        ->and($cuentas->fijoDelMes($id, MesFinanzas::de('2031-03')))->toMatchArray(['configurado' => true, 'fijo' => 0.0, 'tipo' => 'solo_comision']);

    // v2: basico + comision desde el 16 de abril (mes de 30 dias): abril causa la mitad del basico y del auxilio; la carga va sobre el basico.
    $esquemas->programar($admin, $id, ['tipo' => 'basico_comision', 'basico_mensual' => '1300000', 'auxilio_transporte' => '200000', 'carga_prestacional_pct' => '50',
        'comision_porcentaje' => '10', 'comision_umbral' => '20', 'vigente_desde' => '2031-04-16', 'motivo' => 'Pasa a basico']);
    $abril = $cuentas->fijoDelMes($id, MesFinanzas::de('2031-04'));
    expect($abril)->toMatchArray(['basico' => 650000.0, 'auxilio' => 100000.0, 'carga' => 325000.0, 'fijo' => 750000.0, 'tipo' => 'basico_comision'])
        ->and($abril['tramos'])->toHaveCount(2)
        ->and(AsesorEsquemaPago::query()->where('asesor_admin_id', $id)->where('version', 1)->first()->vigente_hasta->toDateString())->toBe('2031-04-16');

    // v3: correccion desde la MISMA fecha (solo basico): reemplaza la v2 (queda en el historial) y la comision programada pasa a 0 %.
    $r3 = $esquemas->programar($admin, $id, ['tipo' => 'solo_basico', 'basico_mensual' => '1500000', 'vigente_desde' => '2031-04-16', 'motivo' => 'Correccion del contrato']);
    expect($r3['comision'])->toContain('Sin comisión')
        ->and(AsesorEsquemaPago::query()->where('asesor_admin_id', $id)->where('version', 2)->first()->activo)->toBeFalse()
        ->and($cuentas->fijoDelMes($id, MesFinanzas::de('2031-04'))['basico'])->toBe(750000.0)
        ->and($esquemas->historial($id))->toHaveCount(3)
        ->and((float) $acuerdos->vigenteEn($id, CarbonImmutable::parse('2031-04-20 12:00', MesFinanzas::ZONA))->porcentaje)->toBe(0.0)
        ->and((float) $acuerdos->vigenteEn($id, now())->porcentaje)->toBe(8.0);

    // Errores claros: hacia atras del mes en curso, basico vacio y un cambio de comision ya programado despues de la fecha.
    expect(fn () => $esquemas->programar($admin, $id, ['tipo' => 'solo_basico', 'basico_mensual' => '1000000', 'vigente_desde' => '2031-02-15', 'motivo' => 'Retroactivo']))
        ->toThrow(FinanzasInvalidaException::class, 'mes en curso');
    expect(fn () => $esquemas->programar($admin, $id, ['tipo' => 'basico_comision', 'basico_mensual' => '', 'comision_porcentaje' => '5', 'vigente_desde' => '2031-05-01', 'motivo' => 'Sin basico']))
        ->toThrow(FinanzasInvalidaException::class, 'básico');
    expect(fn () => $esquemas->programar($admin, $id, ['tipo' => 'solo_comision', 'comision_porcentaje' => '9', 'vigente_desde' => '2031-04-01', 'motivo' => 'Antes del cambio']))
        ->toThrow(FinanzasInvalidaException::class, '16/04/2031');
    expect($esquemas->historial($id))->toHaveCount(3);

    // Solo el administrador autorizado.
    $otroAll = Admin::factory()->create(['role_id' => Role::factory()->create(['permission_type' => 'all', 'permissions' => null])->id]);
    expect(fn () => $esquemas->programar($otroAll, $id, ['tipo' => 'sin_pago', 'vigente_desde' => '2031-05-01', 'motivo' => 'Sin permiso']))
        ->toThrow(FinanzasInvalidaException::class);
});

test('F38 pagos a la asesora: idempotentes, se anulan con motivo y el saldo del mes', function () {
    fin38_ahora('2031-03-10 10:00:00');
    $admin = fin38_admin();
    $id = (int) fin38_asesora('Asesora Fin Dos')->admin_id;
    app(EsquemaPagoService::class)->programar($admin, $id, ['tipo' => 'solo_basico', 'basico_mensual' => '1000000', 'vigente_desde' => '2031-03-01', 'motivo' => 'Sueldo fijo']);
    $abonos = app(AbonosAsesorService::class);
    $base = ['fecha_pago' => '2031-03-05', 'periodo' => '2031-03', 'concepto' => 'anticipo', 'medio' => 'efectivo'];

    $p1 = $abonos->registrar($admin, $id, $base + ['clave' => 'fin38-abono-1', 'valor' => '300000']);
    $doble = $abonos->registrar($admin, $id, $base + ['clave' => 'fin38-abono-1', 'valor' => '300000']);
    $abonos->registrar($admin, $id, ['clave' => 'fin38-abono-2', 'valor' => '200000', 'concepto' => 'basico'] + $base);

    $cuenta = app(CuentaAsesorService::class)->cuenta($id, MesFinanzas::de('2031-03'));
    expect($doble->id)->toBe($p1->id)
        ->and(AsesorAbono::query()->where('asesor_admin_id', $id)->count())->toBe(2)
        ->and($cuenta['devengado'])->toBe(1000000.0)
        ->and($cuenta['pagado']['total'])->toBe(500000.0)
        ->and($cuenta['pagado']['por_concepto']['anticipo'])->toBe(300000.0)
        ->and($cuenta['pagado']['por_concepto']['basico'])->toBe(200000.0)
        ->and($cuenta['saldo'])->toBe(500000.0);

    // El bono es plata EXTRA: suma a lo que se le debe y a lo que cuesta, pero no reduce el saldo.
    $abonos->registrar($admin, $id, ['clave' => 'fin38-abono-bono', 'valor' => '50000', 'concepto' => 'bono'] + $base);
    $cuenta = app(CuentaAsesorService::class)->cuenta($id, MesFinanzas::de('2031-03'));
    expect($cuenta['bonos'])->toBe(50000.0)
        ->and($cuenta['devengado'])->toBe(1050000.0)
        ->and($cuenta['pagado']['total'])->toBe(550000.0)
        ->and($cuenta['saldo'])->toBe(500000.0)
        ->and($cuenta['costo_empresa'])->toBe(1050000.0);

    // Anular no borra: queda en el historial y deja de restar del saldo. Repetir la anulacion no cambia nada.
    $abonos->anular($admin, $id, $p1->id, 'Se registró dos veces');
    $abonos->anular($admin, $id, $p1->id, 'Otra vez el mismo');
    $p1->refresh();
    expect($p1->estado)->toBe(AsesorAbono::ANULADO)->and($p1->motivo_anulacion)->toBe('Se registró dos veces')
        ->and(app(CuentaAsesorService::class)->cuenta($id, MesFinanzas::de('2031-03'))['saldo'])->toBe(800000.0);

    expect(fn () => $abonos->registrar($admin, $id, ['clave' => 'fin38-abono-3', 'valor' => '1000', 'fecha_pago' => '2031-03-11'] + $base))
        ->toThrow(FinanzasInvalidaException::class, 'futura');
    expect(fn () => $abonos->registrar($admin, $id, ['clave' => 'fin38-abono-4', 'valor' => '1000', 'periodo' => '2026-12'] + $base))
        ->toThrow(FinanzasInvalidaException::class, 'empieza');
    expect(fn () => $abonos->anular($admin, $id, $p1->id, 'no'))->toThrow(FinanzasInvalidaException::class);

    // La misma clave para otra asesora no reutiliza el pago de la primera.
    $otra = (int) fin38_asesora('Asesora Fin Tres')->admin_id;
    expect(fn () => $abonos->registrar($admin, $otra, ['clave' => 'fin38-abono-2', 'valor' => '200000'] + $base))
        ->toThrow(FinanzasInvalidaException::class, 'venció');
});

test('F38 gastos fijos: sin registrar se estima; registrar, no duplicar, anular y registrar de nuevo; no aplica; cada dos meses', function () {
    fin38_ahora('2031-03-10 10:00:00');
    $admin = fin38_admin();
    $gastos = app(GastosService::class);
    $arriendo = $gastos->guardarGastoFijo($admin, ['categoria_id' => fin38_categoria('arriendo'), 'nombre' => 'Arriendo local', 'valor_estimado' => '2000000', 'dia_pago' => 5, 'cada_meses' => 1, 'desde' => '2031-03']);
    $agua = $gastos->guardarGastoFijo($admin, ['categoria_id' => fin38_categoria('servicios_publicos'), 'nombre' => 'Agua', 'valor_estimado' => '120000', 'dia_pago' => 20, 'cada_meses' => 2, 'desde' => '2031-03']);
    $marzo = MesFinanzas::de('2031-03');

    $m = $gastos->mes($marzo);
    expect(collect($m['fijos'])->pluck('estado', 'plantilla.nombre')->all())->toBe(['Arriendo local' => 'sin_registrar', 'Agua' => 'sin_registrar'])
        ->and($m['resumen']['sin_registrar'])->toBe(['cantidad' => 2, 'valor' => 2120000.0])
        ->and($m['resumen']['por_tipo']['fijo']['estimado'])->toBe(2120000.0)
        ->and(collect($gastos->mes(MesFinanzas::de('2031-04'))['fijos'])->pluck('plantilla.nombre')->all())->toBe(['Arriendo local']);

    $pagado = ['pagado' => '1', 'fecha_pago' => '2031-03-05', 'medio' => 'transferencia'];
    $r1 = $gastos->registrar($admin, ['clave' => 'fin38-gasto-1', 'gasto_fijo_id' => $arriendo->id, 'periodo' => '2031-03', 'valor' => '2100000'] + $pagado);
    expect($r1->estado)->toBe('pagado')->and($r1->descripcion)->toBe('Arriendo local')->and($r1->categoria_id)->toBe($arriendo->categoria_id);
    expect(fn () => $gastos->registrar($admin, ['clave' => 'fin38-gasto-2', 'gasto_fijo_id' => $arriendo->id, 'periodo' => '2031-03', 'valor' => '2100000']))
        ->toThrow(FinanzasInvalidaException::class, 'ya está registrado');

    // Anular libera el mes: vuelve a «sin registrar» y se registra con el valor correcto (pendiente y luego pagado).
    $gastos->anular($admin, $r1->id, 'Valor equivocado en la factura');
    $m = $gastos->mes($marzo);
    expect($m['fijos'][0]['estado'])->toBe('sin_registrar')->and($m['fijos'][0]['anulados'])->toHaveCount(1);
    $r2 = $gastos->registrar($admin, ['clave' => 'fin38-gasto-3', 'gasto_fijo_id' => $arriendo->id, 'periodo' => '2031-03', 'valor' => '2050000']);
    expect($r2->estado)->toBe('pendiente');
    $gastos->pagar($admin, $r2->id, ['fecha_pago' => '2031-03-06', 'medio' => 'nequi']);
    $gastos->noAplica($admin, $agua->id, '2031-03', 'La factura llegó con el mes anterior', 'fin38-noaplica-1');

    $r = $gastos->mes($marzo)['resumen'];
    expect($r['sin_registrar']['cantidad'])->toBe(0)
        ->and($r['por_tipo']['fijo'])->toBe(['registrado' => 2050000.0, 'estimado' => 0.0, 'pagado' => 2050000.0, 'pendiente' => 0.0])
        ->and($gastos->pagadoEnCaja($marzo))->toBe(['fijo' => 2050000.0]);

    expect(fn () => $gastos->registrar($admin, ['clave' => 'fin38-gasto-4', 'categoria_id' => fin38_categoria('publicidad'), 'periodo' => '2026-12', 'descripcion' => 'Pauta', 'valor' => '1000']))
        ->toThrow(FinanzasInvalidaException::class, 'empieza');
    expect(fn () => $gastos->registrar($admin, ['clave' => 'fin38-gasto-5', 'categoria_id' => fin38_categoria('publicidad'), 'periodo' => '2031-06', 'descripcion' => 'Pauta', 'valor' => '1000']))
        ->toThrow(FinanzasInvalidaException::class, 'dos meses');
});

test('F38 finanzas del mes: entra, sale, pierdo, sobra, caja, solo caja, utilidad estimada o real y punto de equilibrio', function () {
    fin38_ahora('2031-03-02 10:00:00');
    $admin = fin38_admin();
    DB::table('bylopez_va_asesores')->update(['activo' => false]); // solo cuenta la asesora de la prueba (se revierte con la transaccion)
    $asesora = fin38_asesora('Asesora Fin Cuatro');
    $id = (int) $asesora->admin_id;
    app(EsquemaPagoService::class)->programar($admin, $id, ['tipo' => 'basico_comision', 'basico_mensual' => '1000000', 'carga_prestacional_pct' => '40',
        'comision_porcentaje' => '10', 'comision_umbral' => '0', 'vigente_desde' => '2031-03-01', 'motivo' => 'Contrato de marzo']);

    $gastos = app(GastosService::class);
    $pagado = ['pagado' => '1', 'fecha_pago' => '2031-03-02', 'medio' => 'efectivo'];
    $arriendo = $gastos->guardarGastoFijo($admin, ['categoria_id' => fin38_categoria('arriendo'), 'nombre' => 'Arriendo', 'valor_estimado' => '50000', 'dia_pago' => 2, 'cada_meses' => 1, 'desde' => '2031-03']);
    $internet = $gastos->guardarGastoFijo($admin, ['categoria_id' => fin38_categoria('internet_telefonia'), 'nombre' => 'Internet', 'valor_estimado' => '20000', 'dia_pago' => 15, 'cada_meses' => 1, 'desde' => '2031-03']);
    $gastos->registrar($admin, ['clave' => 'fin38-mes-1', 'gasto_fijo_id' => $arriendo->id, 'periodo' => '2031-03', 'valor' => '50000'] + $pagado);
    $gastos->registrar($admin, ['clave' => 'fin38-mes-2', 'categoria_id' => fin38_categoria('publicidad'), 'periodo' => '2031-03', 'descripcion' => 'Pauta Instagram', 'valor' => '10000'] + $pagado);
    $gastos->registrar($admin, ['clave' => 'fin38-mes-3', 'categoria_id' => fin38_categoria('perdida_robo'), 'periodo' => '2031-03', 'descripcion' => 'Faltante en conteo', 'valor' => '5000']);
    $gastos->registrar($admin, ['clave' => 'fin38-mes-4', 'categoria_id' => fin38_categoria('compra_tela'), 'periodo' => '2031-03', 'descripcion' => 'Rollo de tela', 'valor' => '40000'] + $pagado);
    app(AbonosAsesorService::class)->registrar($admin, $id, ['clave' => 'fin38-mes-5', 'fecha_pago' => '2031-03-02', 'periodo' => '2031-03', 'concepto' => 'basico', 'valor' => '300000', 'medio' => 'efectivo']);
    app(AbonosAsesorService::class)->registrar($admin, $id, ['clave' => 'fin38-mes-7', 'fecha_pago' => '2031-03-02', 'periodo' => '2031-03', 'concepto' => 'bono', 'valor' => '20000', 'medio' => 'efectivo']);

    // Ventas del 10 de marzo: 10 camisetas de la asesora (+ $ 10.000 de envio) y 5 sin asesora, a $ 10.000 con costo de $ 6.000.
    $cliente = f03b_cliente(f03b_grupo('F38'));
    $fecha = CarbonImmutable::parse('2031-03-10 15:00:00', config('app.timezone'));
    $p1 = pagb_pedido($cliente, 110000, ['created_at' => $fecha, 'status' => 'completed', 'base_shipping_amount' => 10000]);
    fin38_linea($p1, 'F38A', 10, 10000, 6000);
    fin38_atribuir($p1, $asesora);
    $p2 = pagb_pedido($cliente, 50000, ['created_at' => $fecha, 'status' => 'completed']);
    fin38_linea($p2, 'F38B', 5, 10000, 6000);

    fin38_ahora('2031-04-10 10:00:00'); // marzo ya cerro
    $comision = (float) app(TableroGerencialService::class)->gerencial(PeriodoTablero::desde('rango', '2031-03-01', '2031-03-31'))['actual']['comision'];
    $d = app(FinanzasMesService::class)->mes(MesFinanzas::de('2031-03'));
    $sale = collect($d['sale']['lineas'])->pluck('valor', 'clave');

    expect($d['entra']['resultado'])->toBe(160000.0)
        ->and($d['ventas'])->toMatchArray(['unidades' => 15, 'pedidos' => 2, 'envios' => 10000.0, 'costo' => 90000.0])
        ->and($sale['costo'])->toBe(90000.0)
        ->and($sale['comision'])->toBe($comision)
        ->and($sale['asesoras_fijo'])->toBe(1000000.0)
        ->and($sale['asesoras_carga'])->toBe(400000.0)
        ->and($sale['asesoras_bonos'])->toBe(20000.0)    // el bono es plata extra: es costo del mes
        ->and($sale['transporte'])->toBe(0.0)
        ->and($sale['gasto_fijo'])->toBe(70000.0)        // 50.000 registrado + 20.000 estimado (internet sin registrar)
        ->and($sale['gasto_variable'])->toBe(10000.0)
        ->and($d['pierdo']['total'])->toBe(5000.0)
        ->and($d['gastos']['por_tipo']['perdida'])->toBe(['registrado' => 5000.0, 'estimado' => 0.0, 'pagado' => 0.0, 'pendiente' => 0.0])
        ->and($d['gastos']['pendiente'])->toBe(0.0)       // la perdida sin pagar resta de la utilidad, pero no es una deuda «por pagar»
        ->and($d['gastos']['pagado'])->toBe(60000.0)      // arriendo + publicidad; la tela pagada es solo caja y va aparte
        ->and($d['gastos']['solo_caja_pendiente'])->toBe(0.0)
        ->and($d['gastos']['solo_caja'])->toBe(40000.0)  // la tela sale de la caja pero no resta de la utilidad
        ->and($d['sobra']['utilidad'])->toBe(round(160000 - (90000 + $comision + 1000000 + 400000 + 20000 + 70000 + 10000) - 5000, 2))
        ->and($d['sobra']['estimada'])->toBeTrue()
        ->and($d['caja']['sale'])->toBe(420000.0)          // 320.000 a la asesora (sueldo + bono) + 50.000 + 10.000 + 40.000 pagados en marzo
        ->and($d['sobra']['caja'])->toBe(round($d['caja']['entra'] - 420000, 2));

    $fila = collect($d['asesoras']['filas'])->firstWhere('ficha_id', $asesora->id);
    expect($fila)->toMatchArray(['unidades' => 10, 'venta' => 100000.0, 'bruta' => 40000.0, 'fijo' => 1000000.0, 'bonos' => 20000.0, 'carga' => 400000.0, 'pagado' => 320000.0])
        ->and($fila['saldo'])->toBe(round(1000000 + $fila['comision'] - 300000, 2))  // el bono se causa y se paga a la vez: no cambia el saldo
        ->and($fila['deja'])->toBe(round(40000 - 1000000 - $fila['comision'] - 20000 - 400000, 2))
        ->and($d['asesoras']['sin_asesora']['unidades'])->toBe(5)
        ->and($d['asesoras']['sin_configurar'])->toBe(0);

    // Punto de equilibrio: fijos (pago fijo, carga y bonos de asesoras + gastos fijos) ÷ % que queda de cada venta.
    $fijos = 1000000 + 400000 + 20000 + 70000;
    $margen = (160000 - (90000 + $comision + 10000)) / 160000;
    expect($d['equilibrio']['estado'])->toBe('ok')
        ->and($d['equilibrio']['fijos'])->toBe((float) $fijos)
        ->and($d['equilibrio']['unidades'])->toBe((int) ceil($fijos / $margen / (160000 / 15)));

    // Con todo registrado (internet no aplica este mes), la utilidad deja de ser estimada.
    $gastos->noAplica($admin, $internet->id, '2031-03', 'Incluido en el arriendo', 'fin38-mes-6');
    $d2 = app(FinanzasMesService::class)->mes(MesFinanzas::de('2031-03'));
    expect($d2['sobra']['estimada'])->toBeFalse()
        ->and(collect($d2['sale']['lineas'])->firstWhere('clave', 'gasto_fijo')['valor'])->toBe(50000.0)
        ->and($d2['sobra']['utilidad'])->toBe(round($d['sobra']['utilidad'] + 20000, 2));
});

test('F38 pantallas: el administrador autorizado ve, registra y configura; otro rol `all` o uno personalizado no', function () {
    fin38_ahora('2031-03-10 10:00:00');
    $admin = fin38_admin();
    $asesora = fin38_asesora('Asesora Fin Cinco');
    $otroAll = Admin::factory()->create(['role_id' => Role::factory()->create(['permission_type' => 'all', 'permissions' => null])->id]);
    $custom = Admin::factory()->create(['role_id' => Role::factory()->create(['permission_type' => 'custom', 'permissions' => [
        'ventas_asesor', 'ventas_asesor.rentabilidad', 'ventas_asesor.rentabilidad.view', 'ventas_asesor.rentabilidad.configurar', 'ventas_asesor.asesores', 'ventas_asesor.asesores.view_all',
    ]])->id]);
    $gastosMarzo = route('admin.ventas_asesor.finanzas.gastos', ['mes' => '2031-03']);

    $this->actingAs($admin, 'admin')->post(route('admin.ventas_asesor.finanzas.gastos.store'), [
        'clave' => 'fin38-http-1', 'categoria_id' => fin38_categoria('publicidad'), 'periodo' => '2031-03', 'descripcion' => 'Pauta Facebook', 'valor' => '25000',
        'pagado' => '1', 'fecha_pago' => '2031-03-09', 'medio' => 'nequi',
    ])->assertRedirect($gastosMarzo)->assertSessionHas('success');

    // Un error vuelve con el mensaje y lo escrito: la ventana se reabre con el error adentro.
    $this->actingAs($admin, 'admin')->from($gastosMarzo)->post(route('admin.ventas_asesor.finanzas.gastos.store'), [
        '_modal' => 'gasto-nuevo', 'clave' => 'fin38-http-2', 'categoria_id' => fin38_categoria('publicidad'), 'periodo' => '2031-03', 'descripcion' => 'Sin valor', 'valor' => 'abc',
    ])->assertRedirect($gastosMarzo)->assertSessionHas('error')->assertSessionHasInput('_modal', 'gasto-nuevo');
    $html = $this->actingAs($admin, 'admin')->get($gastosMarzo)->assertOk()->getContent();
    expect($html)->toContain('Pauta Facebook')->toContain('$ 25.000')->toContain('Gastos fijos de')->toContain('role="alert"')->toContain('value="Sin valor"');

    $html = $this->actingAs($admin, 'admin')->get(route('admin.ventas_asesor.finanzas.index', ['mes' => '2031-03']))->assertOk()->getContent();
    expect($html)->toContain('¿Cuánto entra?')->toContain('¿Cuánto sale?')->toContain('¿Cuánto me sobra?')->toContain('¿Cuánto pierdo?')
        ->toContain('Punto de equilibrio')->toContain('Asesora Fin Cinco');

    $this->actingAs($admin, 'admin')->get(route('admin.ventas_asesor.finanzas.configuracion'))->assertOk()->assertSee('Pago de las asesoras')->assertSee('Asesora Fin Cinco');

    // Configurar el pago y registrar un pago desde la ficha de la asesora.
    $ficha = route('admin.ventas_asesor.asesores.index', ['asesor' => $asesora->id, 'pago_mes' => '2031-03']);
    $this->actingAs($admin, 'admin')->post(route('admin.ventas_asesor.asesores.pago.esquema', ['asesor' => $asesora->id]), [
        'tipo' => 'solo_basico', 'basico_mensual' => '1200000', 'vigente_desde' => '2031-03-01', 'motivo' => 'Contrato de prueba', 'frecuencia_pago' => 'quincenal',
    ])->assertRedirect()->assertSessionHas('success');
    $this->actingAs($admin, 'admin')->post(route('admin.ventas_asesor.asesores.pago.abonos.store', ['asesor' => $asesora->id]), [
        'clave' => 'fin38-http-3', 'fecha_pago' => '2031-03-09', 'periodo' => '2031-03', 'concepto' => 'anticipo', 'valor' => '150000', 'medio' => 'efectivo',
    ])->assertRedirect($ficha.'#pago')->assertSessionHas('success');
    $this->actingAs($admin, 'admin')->get($ficha)->assertOk()
        ->assertSee('Pago a la asesora')->assertSee('Solo básico (sin comisión)')->assertSee('Saldo por pagar')->assertSee('$ 1.050.000');

    // Otro rol `all`: 403 en pantallas y acciones, y su ficha no muestra el pago. Personalizado: el bouncer o el controlador lo frenan.
    foreach (['admin.ventas_asesor.finanzas.index', 'admin.ventas_asesor.finanzas.gastos', 'admin.ventas_asesor.finanzas.configuracion'] as $ruta) {
        $this->actingAs($otroAll, 'admin')->get(route($ruta))->assertForbidden();
        expect($this->actingAs($custom, 'admin')->get(route($ruta))->getStatusCode())->toBeIn([401, 403]);
    }

    $this->actingAs($otroAll, 'admin')->post(route('admin.ventas_asesor.finanzas.gastos.store'), ['clave' => 'fin38-http-4'])->assertForbidden();
    $this->actingAs($otroAll, 'admin')->post(route('admin.ventas_asesor.asesores.pago.esquema', ['asesor' => $asesora->id]), ['tipo' => 'sin_pago'])->assertForbidden();
    $this->actingAs($otroAll, 'admin')->get($ficha)->assertOk()->assertDontSee('Pago a la asesora');
    expect(AsesorAbono::query()->where('asesor_admin_id', $asesora->admin_id)->count())->toBe(1);
});

test('F38 comprobantes: un archivo respalda un solo pago (gastos, pagos a asesoras y otros módulos); anular lo libera', function () {
    fin38_ahora('2031-03-10 10:00:00');
    Storage::fake('private');
    $admin = fin38_admin();
    $asesora = (int) fin38_asesora('Asesora Fin Seis')->admin_id;
    $gastos = app(GastosService::class);
    $abonos = app(AbonosAsesorService::class);
    $soportes = app(SoporteFinanzasService::class);
    $gasto = fn (string $clave, array $extra = []) => $extra + ['clave' => $clave, 'categoria_id' => fin38_categoria('publicidad'), 'periodo' => '2031-03',
        'descripcion' => 'Pauta Instagram', 'valor' => '80000', 'pagado' => '1', 'fecha_pago' => '2031-03-08', 'medio' => 'nequi'];
    $pago = fn (string $clave) => ['clave' => $clave, 'fecha_pago' => '2031-03-08', 'periodo' => '2031-03', 'concepto' => 'anticipo', 'valor' => '80000', 'medio' => 'nequi'];
    $usado = fn (int $gastoId) => function (FinanzasInvalidaException $e) use ($gastoId) {
        expect($e->codigo)->toBe(FinanzasInvalidaException::COMPROBANTE_USADO)
            ->and($e->getMessage())->toContain('ya fue registrado')->toContain('Gasto #'.$gastoId);
    };

    // El gasto guarda el archivo y deja su huella en el registro global. Doble clic (misma clave y archivo): el mismo gasto.
    $g1 = $gastos->registrar($admin, $gasto('fin38-cmp-1'), fin38_archivo('fin38-comprobante-A'));
    expect($soportes->huellaActiva(ComprobanteFinancieroService::FIN_GASTO, $g1->id))->toBe(hash('sha256', 'fin38-comprobante-A'))
        ->and(Storage::disk('private')->exists($g1->soporte_ruta))->toBeTrue()
        ->and($gastos->registrar($admin, $gasto('fin38-cmp-1'), fin38_archivo('fin38-comprobante-A'))->id)->toBe($g1->id)
        ->and(Storage::disk('private')->allFiles())->toHaveCount(1);

    // El mismo archivo no respalda otro gasto ni un pago a una asesora: nada se crea y el archivo no queda en el disco.
    expect(fn () => $gastos->registrar($admin, $gasto('fin38-cmp-2', ['descripcion' => 'Otra pauta']), fin38_archivo('fin38-comprobante-A')))->toThrow($usado($g1->id));
    expect(fn () => $abonos->registrar($admin, $asesora, $pago('fin38-cmp-3'), fin38_archivo('fin38-comprobante-A')))->toThrow($usado($g1->id));
    expect(FinGasto::query()->where('idempotency_key', 'fin38-cmp-2')->exists())->toBeFalse()
        ->and(AsesorAbono::query()->where('asesor_admin_id', $asesora)->exists())->toBeFalse()
        ->and(Storage::disk('private')->allFiles())->toHaveCount(1);

    // Anular el gasto libera su comprobante (liberación administrativa con motivo): ya se registra en el pago correcto.
    $gastos->anular($admin, $g1->id, 'Era el pago de la asesora, no un gasto');
    $liberada = DB::table('bylopez_va_comprobantes_huellas')->where('ambito', ComprobanteFinancieroService::FIN_GASTO)->where('registro_id', $g1->id)->first();
    expect($soportes->huellaActiva(ComprobanteFinancieroService::FIN_GASTO, $g1->id))->toBeNull()
        ->and((int) $liberada->liberada_por_admin_id)->toBe((int) $admin->id)
        ->and($liberada->motivo_liberacion)->toBe('Anulado en Finanzas: Era el pago de la asesora, no un gasto');
    $p1 = $abonos->registrar($admin, $asesora, $pago('fin38-cmp-4'), fin38_archivo('fin38-comprobante-A'));
    expect($soportes->huellaActiva(ComprobanteFinancieroService::FIN_PAGO_ASESORA, $p1->id))->toBe(hash('sha256', 'fin38-comprobante-A'));
    $abonos->anular($admin, $asesora, $p1->id, 'Se registró en la asesora equivocada');
    expect($soportes->huellaActiva(ComprobanteFinancieroService::FIN_PAGO_ASESORA, $p1->id))->toBeNull();

    // Un comprobante que ya respalda un pago de OTRO módulo (aquí, el pago a un taller) tampoco entra en Finanzas.
    app(ComprobanteFinancieroService::class)->registrar(hash('sha256', 'fin38-comprobante-B'), ComprobanteFinancieroService::PAGO_TALLER, 990001, 'cc_mov:990001', $admin->id);
    expect(fn () => $gastos->registrar($admin, $gasto('fin38-cmp-5'), fin38_archivo('fin38-comprobante-B')))
        ->toThrow(fn (FinanzasInvalidaException $e) => expect($e->codigo)->toBe(FinanzasInvalidaException::COMPROBANTE_USADO));

    // Marcar pagado adjunta el comprobante del pago; si ese archivo ya se usó, el gasto sigue pendiente (nada a medias).
    $pendiente = $gastos->registrar($admin, $gasto('fin38-cmp-6', ['pagado' => '0']));
    $marcar = ['fecha_pago' => '2031-03-09', 'medio' => 'nequi'];
    expect(fn () => $gastos->pagar($admin, $pendiente->id, $marcar, fin38_archivo('fin38-comprobante-B')))->toThrow(FinanzasInvalidaException::class);
    expect($pendiente->refresh()->estado)->toBe(FinGasto::PENDIENTE)->and($pendiente->soporte_ruta)->toBeNull();
    $gastos->pagar($admin, $pendiente->id, $marcar, fin38_archivo('fin38-comprobante-C'));
    expect($pendiente->refresh()->estado)->toBe(FinGasto::PAGADO)
        ->and($soportes->huellaActiva(ComprobanteFinancieroService::FIN_GASTO, $pendiente->id))->toBe(hash('sha256', 'fin38-comprobante-C'));

    // Un gasto guarda un solo soporte: si ya tenía la factura, el comprobante del pago no se adjunta ni queda en el disco.
    $conFactura = $gastos->registrar($admin, $gasto('fin38-cmp-7', ['pagado' => '0']), fin38_archivo('fin38-factura-D'));
    $archivos = count(Storage::disk('private')->allFiles());
    $gastos->pagar($admin, $conFactura->id, $marcar, fin38_archivo('fin38-comprobante-E'));
    expect(count(Storage::disk('private')->allFiles()))->toBe($archivos)
        ->and(DB::table('bylopez_va_comprobantes_huellas')->where('sha256', hash('sha256', 'fin38-comprobante-E'))->exists())->toBeFalse()
        ->and($soportes->huellaActiva(ComprobanteFinancieroService::FIN_GASTO, $conFactura->id))->toBe(hash('sha256', 'fin38-factura-D'));
});

test('F38 leer comprobante: solo el administrador; propone los datos, avisa antes si el archivo ya se usó y si la referencia se repite', function () {
    fin38_ahora('2031-03-10 10:00:00');
    Storage::fake('private');
    $admin = fin38_admin();
    $otroAll = Admin::factory()->create(['role_id' => Role::factory()->create(['permission_type' => 'all', 'permissions' => null])->id]);
    $url = route('admin.ventas_asesor.finanzas.comprobante.leer');
    $leer = fn ($quien, array $datos) => $this->actingAs($quien, 'admin')->post($url, $datos, ['Accept' => 'application/json']);
    fin38_lector(new BorradorOperacion(valor: '150000.00', fecha: '2031-03-09', medio: 'Nequi', referencia: 'M0987654', contraparte: 'Arrendamientos El Sol', advertencias: ['Revisa la fecha']));

    // Otro rol `all` no lee comprobantes de Finanzas; sin archivo o con un ámbito ajeno a Finanzas, error claro.
    $leer($otroAll, ['comprobante' => fin38_archivo('fin38-lectura-1'), 'ambito' => 'fin_gasto'])->assertForbidden();
    $leer($admin, ['comprobante' => fin38_archivo('fin38-lectura-1'), 'ambito' => 'ingreso_cliente'])->assertStatus(422)->assertJsonPath('mensaje', fn ($m) => str_contains($m, 'recarga'));
    $leer($admin, ['ambito' => 'fin_gasto'])->assertStatus(422);

    // Propone valor, fecha, medio de Finanzas, referencia y destinatario. Leer no guarda el archivo ni deja huella.
    $r = $leer($admin, ['comprobante' => fin38_archivo('fin38-lectura-1'), 'ambito' => 'fin_gasto'])->assertOk()->json();
    expect($r['estado'])->toBe('leida')
        ->and($r['lectura'])->toMatchArray(['valor' => '150000', 'fecha' => '2031-03-09', 'medio' => 'nequi', 'referencia' => 'M0987654', 'destinatario' => 'Arrendamientos El Sol', 'advertencias' => ['Revisa la fecha']])
        ->and($r['comprobante_global']['bloquea'])->toBeFalse()
        ->and($r['referencia_repetida'])->toBe([])
        ->and(Storage::disk('private')->allFiles())->toBe([])
        ->and(DB::table('bylopez_va_comprobantes_huellas')->where('sha256', hash('sha256', 'fin38-lectura-1'))->exists())->toBeFalse();

    // Ya usado en un gasto: lo avisa ANTES de guardar, con enlace al gasto. La misma referencia en otro pago: aviso suave.
    $g = app(GastosService::class)->registrar($admin, ['clave' => 'fin38-lec-1', 'categoria_id' => fin38_categoria('publicidad'), 'periodo' => '2031-03',
        'descripcion' => 'Arriendo de marzo', 'valor' => '150000', 'pagado' => '1', 'fecha_pago' => '2031-03-09', 'medio' => 'nequi', 'referencia' => 'M0987654'], fin38_archivo('fin38-lectura-1'));
    $r = $leer($admin, ['comprobante' => fin38_archivo('fin38-lectura-1'), 'ambito' => 'fin_pago_asesora'])->assertOk()->json();
    expect($r['comprobante_global']['bloquea'])->toBeTrue()
        ->and($r['comprobante_global']['mensaje'])->toContain('ya fue registrado')->toContain('Gasto #'.$g->id)
        ->and($r['comprobante_global']['coincidencias'][0]['url'])->toContain('mes=2031-03')
        ->and($r['referencia_repetida'])->toHaveCount(1)
        ->and($r['referencia_repetida'][0]['texto'])->toContain('Arriendo de marzo')->toContain('$ 150.000');

    // Manda la huella que calcula el navegador (de las fotos pesadas se sube una copia liviana): avisa igual.
    $leer($admin, ['comprobante' => fin38_archivo('copia-liviana-de-la-foto'), 'ambito' => 'fin_gasto', 'huella' => hash('sha256', 'fin38-lectura-1')])
        ->assertOk()->assertJsonPath('comprobante_global.bloquea', true);

    // Sin lector en el servidor o sin datos legibles: lo dice y no inventa nada.
    fin38_lector(null, false);
    $leer($admin, ['comprobante' => fin38_archivo('fin38-lectura-2'), 'ambito' => 'fin_gasto'])->assertOk()->assertJsonPath('estado', 'no_disponible')->assertJsonPath('lectura', null);
    fin38_lector(null);
    $leer($admin, ['comprobante' => fin38_archivo('fin38-lectura-2'), 'ambito' => 'fin_gasto'])->assertOk()->assertJsonPath('estado', 'sin_datos');
});
