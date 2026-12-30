<?php

namespace ByLopez\VentasAsesor\Services\Finanzas;

use ByLopez\Logistica\Models\UnidadDefectuosa;
use ByLopez\VentasAsesor\Models\Asesor;
use ByLopez\VentasAsesor\Models\AsesorAbono;
use ByLopez\VentasAsesor\Models\AsesorEsquemaPago;
use ByLopez\VentasAsesor\Services\Tableros\TableroGerencialService;
use ByLopez\VentasAsesor\Support\Finanzas\CatalogoFinanzas;
use ByLopez\VentasAsesor\Support\Finanzas\MesFinanzas;
use ByLopez\VentasAsesor\Support\Tableros\PeriodoTablero;
use Illuminate\Support\Facades\DB;

/**
 * Doc. 38 — FINANZAS DEL MES: las cuatro preguntas del dueño, respondidas con datos del sistema y sin mezclar dos miradas:
 *
 *  RESULTADO (¿gané o perdí?), por el mes al que corresponde cada peso:
 *    Entra  = facturación de camisetas + envíos cobrados (pedidos válidos creados en el mes: mismas reglas del Tablero gerencial).
 *    Sale   = costo de las camisetas + comisiones + pago fijo y carga de asesoras + transporte asumido + gastos de resultado.
 *    Pierdo = devoluciones asumidas + prendas defectuosas dadas por perdidas (al costo) + pérdidas registradas.
 *    Sobra  = Entra − Sale − Pierdo = UTILIDAD del mes («real» solo cuando no falta nada por registrar; si no, «estimada»).
 *
 *  CAJA (¿cuánta plata entró y salió?), por el día en que se movió la plata:
 *    entra = pagos de clientes confirmados (misma regla del Tablero gerencial);
 *    sale  = pagos a asesoras + comisiones pagadas por liquidación + gastos pagados (incluidos los de «solo caja»).
 *
 * Nunca se inventa una cifra: lo que no esta registrado se avisa. Solo lectura.
 */
class FinanzasMesService
{
    private const SIN_ASESORA = 0;

    public function __construct(
        protected TableroGerencialService $tableros,
        protected GastosService $gastos,
        protected CuentaAsesorService $cuentas,
    ) {}

    /** @return array<string, mixed> */
    public function mes(MesFinanzas $mes): array
    {
        [$desde, $hasta] = $mes->limitesApp();
        $ventas = ['unidades' => 0, 'venta' => 0.0, 'costo' => 0.0, 'comision' => 0.0, 'sin_costo' => 0, 'pedidos' => []];
        $porAsesora = [];

        $this->tableros->recorrer($desde, $hasta, function (array $l) use (&$ventas, &$porAsesora) {
            foreach (['unidades', 'venta', 'costo', 'comision', 'sin_costo'] as $k) {
                $ventas[$k] += $l[$k];
            }

            $ventas['pedidos'][$l['order_id']] = true;
            $a = &$porAsesora[$l['asesora_id']];
            $a ??= ['nombre' => $l['asesora'], 'unidades' => 0, 'venta' => 0.0, 'costo' => 0.0, 'comision' => 0.0];
            $a['unidades'] += $l['unidades'];
            $a['venta'] += $l['venta'];
            $a['costo'] += $l['costo'];
            $a['comision'] += $l['comision'];
        });

        $pedidos = count($ventas['pedidos']);
        $envios = (float) DB::table('orders')->where('created_at', '>=', $desde)->where('created_at', '<', $hasta)
            ->whereNotIn('status', ['canceled', 'closed', 'fraud'])->sum('base_shipping_amount');
        $asumidos = $this->asumidos($desde, $hasta);
        $gastos = $this->gastos->resumenMes($mes);
        $asesoras = $this->asesoras($mes, $porAsesora);
        $defectuosas = $this->defectuosas($desde, $hasta);
        $dinero = $this->tableros->dinero(PeriodoTablero::desde('rango', $mes->inicio->toDateString(), $mes->fin->subDay()->toDateString()));

        $tipo = fn (string $t) => $gastos['por_tipo'][$t]['registrado'] + $gastos['por_tipo'][$t]['estimado'];
        $estimadoTipo = fn (string $t) => $gastos['por_tipo'][$t]['estimado'] > 0;

        $ingresos = round($ventas['venta'] + $envios, 2);
        $fijoAsesoras = round(array_sum(array_column($asesoras['filas'], 'fijo')), 2);
        $cargaAsesoras = round(array_sum(array_column($asesoras['filas'], 'carga')), 2);
        $bonosAsesoras = round(array_sum(array_column($asesoras['filas'], 'bonos')), 2);

        $sale = [
            $this->linea('costo', 'Costo de las camisetas vendidas', $ventas['costo'], $ventas['sin_costo'] > 0 ? 'parcial' : 'registrado',
                $ventas['sin_costo'] > 0 ? $ventas['sin_costo'].' camisetas sin costo registrado' : 'Costo de cada camiseta congelado al vender'),
            $this->linea('comision', 'Comisiones de asesoras', $ventas['comision'], 'estimado', 'Con el acuerdo de comisión de cada asesora'),
            $this->linea('asesoras_fijo', 'Básico y pagos fijos de asesoras', $fijoAsesoras, $asesoras['sin_configurar'] > 0 ? 'parcial' : 'registrado',
                $asesoras['sin_configurar'] > 0 ? $asesoras['sin_configurar'].' asesora(s) sin pago configurado' : 'Según el esquema de pago de cada asesora'),
            $this->linea('asesoras_carga', 'Carga prestacional de asesoras', $cargaAsesoras, 'registrado', 'Seguridad social y prestaciones (% configurado)'),
        ];

        if ($bonosAsesoras != 0.0) {
            $sale[] = $this->linea('asesoras_bonos', 'Bonos de asesoras', $bonosAsesoras, 'registrado', 'Pagos extra registrados en la ficha de cada asesora');
        }

        $sale[] = $this->linea('transporte', 'Transporte asumido por ByLopez', $asumidos['servicio'], 'registrado', 'Fletes que pagó la empresa');

        foreach ([CatalogoFinanzas::FIJO => 'Gastos fijos (arriendo, servicios…)', CatalogoFinanzas::PERSONAL => 'Personal (no asesoras)',
            CatalogoFinanzas::VARIABLE => 'Gastos variables (publicidad, empaques…)', CatalogoFinanzas::FINANCIERO => 'Gastos financieros',
            CatalogoFinanzas::IMPUESTOS => 'Impuestos'] as $t => $etiqueta) {
            $sale[] = $this->linea('gasto_'.$t, $etiqueta, $tipo($t), $estimadoTipo($t) ? 'estimado' : 'registrado',
                $estimadoTipo($t) ? 'Incluye gastos fijos sin registrar con su valor estimado' : 'Registrado en Gastos del mes');
        }

        $perdidasRegistradas = $tipo(CatalogoFinanzas::PERDIDA);
        $pierdo = [
            $this->linea('devoluciones', 'Devoluciones asumidas', $asumidos['costo_devolucion'], 'registrado', 'Costo de devoluciones que pagó la empresa'),
            $this->linea('defectuosas', 'Prendas defectuosas dadas por perdidas', $defectuosas['perdidas']['valor'], 'registrado',
                $defectuosas['perdidas']['unidades'].' prendas al costo'),
            $this->linea('perdidas', 'Pérdidas registradas (robos, daños, dinero no recuperado…)', $perdidasRegistradas, 'registrado', 'Registradas en Gastos del mes'),
        ];

        $totalSale = round(array_sum(array_column($sale, 'valor')), 2);
        $totalPierdo = round(array_sum(array_column($pierdo, 'valor')), 2);
        $utilidad = round($ingresos - $totalSale - $totalPierdo, 2);

        // Caja: por la fecha en que se movio la plata.
        $pagadoCaja = $this->gastos->pagadoEnCaja($mes);
        $abonosCaja = (float) AsesorAbono::query()->where('estado', AsesorAbono::VIGENTE)
            ->where('fecha_pago', '>=', $mes->inicio->toDateString())->where('fecha_pago', '<', $mes->fin->toDateString())->sum('valor');
        $liquidacionesCaja = $this->cuentas->comisionesPagadasPorLiquidacion(null, $mes->inicio->toDateString(), $mes->fin->toDateString());
        $salidasCaja = [['etiqueta' => 'Pagos a asesoras', 'valor' => round($abonosCaja, 2)]];

        if ($liquidacionesCaja != 0.0) {
            $salidasCaja[] = ['etiqueta' => 'Comisiones pagadas por liquidación', 'valor' => $liquidacionesCaja];
        }

        foreach (CatalogoFinanzas::TIPOS as $t => $etiqueta) {
            if (($pagadoCaja[$t] ?? 0) > 0) {
                $salidasCaja[] = ['etiqueta' => $etiqueta, 'valor' => $pagadoCaja[$t]];
            }
        }

        $entraCaja = (float) $dinero['recaudado'];
        $saleCaja = round(array_sum(array_column($salidasCaja, 'valor')), 2);

        $avisos = $this->avisos($mes, $gastos, $asesoras, $ventas['sin_costo']);
        $estimada = collect($avisos)->contains(fn ($a) => $a['vuelve_estimada']) || $mes->esActual();

        return [
            'mes' => $mes,
            'control' => ! $mes->antesDelControl(),
            'ventas' => [
                'unidades' => $ventas['unidades'], 'pedidos' => $pedidos, 'venta' => round($ventas['venta'], 2), 'envios' => round($envios, 2),
                'costo' => round($ventas['costo'], 2), 'comision' => round($ventas['comision'], 2), 'sin_costo' => $ventas['sin_costo'],
            ],
            'entra' => ['resultado' => $ingresos, 'caja' => round($entraCaja, 2), 'caja_por_medio' => $dinero['recaudado_por_medio']],
            'sale' => ['resultado' => $totalSale, 'caja' => $saleCaja, 'lineas' => $sale],
            'pierdo' => [
                'total' => $totalPierdo,
                'lineas' => $pierdo,
                'registradas' => $gastos['perdidas_registradas'],
                'riesgo' => [
                    ['etiqueta' => 'Prendas defectuosas por revisar (al costo)', 'valor' => $defectuosas['por_revisar']['valor'], 'detalle' => $defectuosas['por_revisar']['unidades'].' prendas'],
                    ['etiqueta' => 'Cartera con más de 60 días (hoy)', 'valor' => round((float) ($dinero['tramos']['60+'] ?? 0), 2), 'detalle' => 'Puede volverse dinero no recuperado'],
                ],
            ],
            'sobra' => [
                'utilidad' => $utilidad,
                'margen' => $ingresos > 0 ? round($utilidad / $ingresos * 100, 1) : null,
                'estimada' => $estimada,
                'caja' => round($entraCaja - $saleCaja, 2),
            ],
            'destino' => $this->destino($ingresos, array_merge($sale, $pierdo), $utilidad),
            // Los bonos no crecen con cada venta: cuentan como fijos del mes, junto al basico y la carga de las asesoras.
            'equilibrio' => $this->equilibrio($ingresos, $ventas['unidades'], $gastos, $ventas['costo'] + $ventas['comision'] + $asumidos['servicio'], $fijoAsesoras + $cargaAsesoras + $bonosAsesoras),
            'asesoras' => $asesoras,
            'caja' => ['entradas' => $dinero['recaudado_por_medio'], 'entra' => round($entraCaja, 2), 'salidas' => $salidasCaja, 'sale' => $saleCaja],
            'gastos' => $gastos,
            'avisos' => $avisos,
        ];
    }

    /** @return array{clave: string, etiqueta: string, valor: float, estado: string, nota: string} */
    private function linea(string $clave, string $etiqueta, float $valor, string $estado, string $nota): array
    {
        return ['clave' => $clave, 'etiqueta' => $etiqueta, 'valor' => round($valor, 2), 'estado' => $estado, 'nota' => $nota];
    }

    /** Transporte (servicio) y devoluciones asumidas de los pedidos del mes, en positivo. @return array{servicio: float, costo_devolucion: float} */
    private function asumidos(string $desde, string $hasta): array
    {
        $filas = DB::table('bylopez_lg_cuenta_movimientos as m')->join('orders as o', 'o.id', '=', 'm.order_id')
            ->where('o.created_at', '>=', $desde)->where('o.created_at', '<', $hasta)->whereNotIn('o.status', ['canceled', 'closed', 'fraud'])
            ->whereIn('m.concepto', ['servicio', 'costo_devolucion'])->groupBy('m.concepto')->selectRaw('m.concepto, -SUM(m.importe) as total')
            ->pluck('total', 'concepto');

        return ['servicio' => round((float) ($filas['servicio'] ?? 0), 2), 'costo_devolucion' => round((float) ($filas['costo_devolucion'] ?? 0), 2)];
    }

    /**
     * Prendas defectuosas valoradas al costo congelado de su venta: las dadas por perdidas en el mes (pierdo) y las que siguen por
     * revisar hoy (riesgo).
     *
     * @return array{perdidas: array{unidades: int, valor: float}, por_revisar: array{unidades: int, valor: float}}
     */
    private function defectuosas(string $desde, string $hasta): array
    {
        $costo = 'COALESCE(
            (SELECT MAX(c1.costo_unitario) FROM bylopez_va_costos_venta c1 WHERE c1.order_item_id = d.order_item_id AND c1.autoridad_comision = 1),
            (SELECT MAX(c2.costo_unitario) FROM bylopez_va_costos_venta c2 JOIN order_items oi ON c2.order_item_id = oi.parent_id
                WHERE oi.id = d.order_item_id AND c2.autoridad_comision = 1), 0)';
        $consulta = fn () => DB::table('bylopez_lg_unidades_defectuosas as d')->selectRaw("COALESCE(SUM(d.cantidad), 0) as unidades, COALESCE(SUM(d.cantidad * {$costo}), 0) as valor");

        $perdidas = $consulta()->where('d.estado', UnidadDefectuosa::PERDIDA)->where('d.updated_at', '>=', $desde)->where('d.updated_at', '<', $hasta)->first();
        $porRevisar = $consulta()->where('d.estado', UnidadDefectuosa::PENDIENTE_REVISION)->first();

        return [
            'perdidas' => ['unidades' => (int) ($perdidas->unidades ?? 0), 'valor' => round((float) ($perdidas->valor ?? 0), 2)],
            'por_revisar' => ['unidades' => (int) ($porRevisar->unidades ?? 0), 'valor' => round((float) ($porRevisar->valor ?? 0), 2)],
        ];
    }

    /**
     * Lo que deja cada asesora: ganancia bruta que generó − comisión − pago fijo − carga.
     *
     * @param  array<int, array<string, mixed>>  $porAsesora
     * @return array{filas: list<array<string, mixed>>, sin_asesora: ?array<string, mixed>, sin_configurar: int}
     */
    private function asesoras(MesFinanzas $mes, array $porAsesora): array
    {
        $filas = [];
        $sinConfigurar = 0;

        foreach (Asesor::query()->orderBy('nombre')->get() as $a) {
            $v = $porAsesora[(int) $a->admin_id] ?? ['unidades' => 0, 'venta' => 0.0, 'costo' => 0.0, 'comision' => 0.0];
            $fijo = $this->cuentas->fijoDelMes((int) $a->admin_id, $mes);
            $pagado = $this->cuentas->pagadoDelMes((int) $a->admin_id, $mes);

            if (! $a->activo && ! $fijo['configurado'] && $v['unidades'] === 0 && $pagado['total'] == 0.0) {
                continue;
            }

            if ($a->activo && ! $fijo['configurado'] && ! $mes->antesDelControl()) {
                $sinConfigurar++;
            }

            $bruta = round($v['venta'] - $v['costo'], 2);
            $devengado = round($fijo['fijo'] + $v['comision'] + $pagado['extras'], 2); // + bonos: plata extra, misma regla de la ficha

            $filas[] = [
                'ficha_id' => (int) $a->id,
                'nombre' => (string) $a->nombre,
                'activo' => (bool) $a->activo,
                'tipo' => $fijo['tipo'] !== null ? (AsesorEsquemaPago::TIPOS[$fijo['tipo']] ?? $fijo['tipo']) : null,
                'unidades' => (int) $v['unidades'],
                'venta' => round($v['venta'], 2),
                'bruta' => $bruta,
                'comision' => round($v['comision'], 2),
                'fijo' => $fijo['fijo'],
                'bonos' => $pagado['extras'],
                'carga' => $fijo['carga'],
                'deja' => round($bruta - $devengado - $fijo['carga'], 2),
                'pagado' => $pagado['total'],
                'saldo' => round($devengado - $pagado['total'], 2),
            ];
        }

        $sin = $porAsesora[self::SIN_ASESORA] ?? null;

        return [
            'filas' => $filas,
            'sin_asesora' => $sin === null ? null : ['unidades' => (int) $sin['unidades'], 'venta' => round($sin['venta'], 2), 'bruta' => round($sin['venta'] - $sin['costo'], 2)],
            'sin_configurar' => $sinConfigurar,
        ];
    }

    /** ¿A dónde se va cada $ 100 que entran? @return list<array{etiqueta: string, valor: float, pct: ?float, tono: string}> */
    private function destino(float $ingresos, array $lineas, float $utilidad): array
    {
        $salida = [];

        foreach ($lineas as $l) {
            if ($l['valor'] > 0) {
                $salida[] = ['etiqueta' => $l['etiqueta'], 'valor' => $l['valor'], 'pct' => $ingresos > 0 ? round($l['valor'] / $ingresos * 100, 1) : null,
                    'tono' => in_array($l['clave'], ['devoluciones', 'defectuosas', 'perdidas'], true) ? 'perdida' : 'gasto'];
            }
        }

        usort($salida, fn ($a, $b) => $b['valor'] <=> $a['valor']);
        $salida[] = ['etiqueta' => $utilidad >= 0 ? 'Te queda (utilidad)' : 'Falta para cubrir los gastos', 'valor' => $utilidad,
            'pct' => $ingresos > 0 ? round($utilidad / $ingresos * 100, 1) : null, 'tono' => $utilidad >= 0 ? 'utilidad' : 'perdida'];

        return $salida;
    }

    /**
     * Punto de equilibrio: costos fijos ÷ margen de contribución (% de cada venta que queda después de los costos variables).
     *
     * @return array<string, mixed>
     */
    private function equilibrio(float $ingresos, int $unidades, array $gastos, float $variablesVentas, float $fijoAsesoras): array
    {
        $tipo = fn (string $t) => $gastos['por_tipo'][$t]['registrado'] + $gastos['por_tipo'][$t]['estimado'];
        $fijos = round($fijoAsesoras + array_sum(array_map($tipo, CatalogoFinanzas::FIJOS_EQUILIBRIO)), 2);
        $variables = round($variablesVentas + $tipo(CatalogoFinanzas::VARIABLE) + $tipo(CatalogoFinanzas::FINANCIERO) + $tipo(CatalogoFinanzas::IMPUESTOS), 2);
        $base = ['fijos' => $fijos, 'variables' => $variables, 'margen_pct' => null, 'ventas' => null, 'unidades' => null, 'avance_pct' => null];

        if ($fijos <= 0) {
            return $base + ['estado' => 'sin_fijos'];
        }

        if ($ingresos <= 0 || $unidades <= 0) {
            return $base + ['estado' => 'sin_ventas'];
        }

        $margen = ($ingresos - $variables) / $ingresos;

        if ($margen <= 0) {
            return ['margen_pct' => round($margen * 100, 1)] + $base + ['estado' => 'sin_margen'];
        }

        $ventasEquilibrio = $fijos / $margen;
        $unidadesEquilibrio = (int) ceil($ventasEquilibrio / ($ingresos / $unidades));

        return [
            'fijos' => $fijos,
            'variables' => $variables,
            'margen_pct' => round($margen * 100, 1),
            'ventas' => round($ventasEquilibrio, 2),
            'unidades' => $unidadesEquilibrio,
            'avance_pct' => $unidadesEquilibrio > 0 ? round($unidades / $unidadesEquilibrio * 100, 1) : null,
            'estado' => 'ok',
        ];
    }

    /** @return list<array{tono: string, texto: string, enlace: ?string, vuelve_estimada: bool}> */
    private function avisos(MesFinanzas $mes, array $gastos, array $asesoras, int $sinCosto): array
    {
        $avisos = [];
        $aviso = fn (string $tono, string $texto, ?string $enlace, bool $estimada) => ['tono' => $tono, 'texto' => $texto, 'enlace' => $enlace, 'vuelve_estimada' => $estimada];

        if ($mes->antesDelControl()) {
            $avisos[] = $aviso('info', 'El control de gastos y pagos empieza en '.MesFinanzas::de(MesFinanzas::inicioControl())->etiqueta()
                .'. Este mes solo tiene lo que el sistema ya registraba (ventas, costo, comisión y transporte): faltan sueldos y gastos.', null, true);
        } elseif ($mes->esFuturo()) {
            $avisos[] = $aviso('info', 'Mes futuro: solo muestra gastos fijos programados y pagos ya registrados.', null, true);
        } elseif ($mes->esActual()) {
            $avisos[] = $aviso('info', 'Mes en curso: las ventas van hasta hoy y los gastos fijos son del mes completo.', null, false);
        }

        if ($gastos['sin_registrar']['cantidad'] > 0) {
            $avisos[] = $aviso('alerta', 'Faltan '.$gastos['sin_registrar']['cantidad'].' gasto(s) fijo(s) por registrar este mes: se cuentan con su valor estimado.',
                route('admin.ventas_asesor.finanzas.gastos', ['mes' => $mes->clave]), true);
        }

        if ($asesoras['sin_configurar'] > 0) {
            $avisos[] = $aviso('alerta', $asesoras['sin_configurar'].' asesora(s) activa(s) sin pago configurado: su básico no está en las cifras.',
                route('admin.ventas_asesor.asesores.index'), true);
        }

        if ($sinCosto > 0) {
            $avisos[] = $aviso('alerta', $sinCosto.' camiseta(s) vendida(s) sin costo registrado: su costo no está en las cifras.',
                route('admin.ventas_asesor.costos.index'), true);
        }

        foreach ($gastos['por_categoria'] as $c) {
            $presupuesto = (float) ($c['categoria']->presupuesto_mensual ?? 0);

            if ($presupuesto > 0 && $presupuesto < $c['registrado'] + $c['estimado']) {
                $avisos[] = $aviso('alerta', 'Te pasaste del presupuesto de «'.$c['categoria']->nombre.'».',
                    route('admin.ventas_asesor.finanzas.gastos', ['mes' => $mes->clave]), false);
            }
        }

        return $avisos;
    }
}
