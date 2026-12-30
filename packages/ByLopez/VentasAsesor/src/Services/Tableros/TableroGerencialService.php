<?php

namespace ByLopez\VentasAsesor\Services\Tableros;

use ByLopez\VentasAsesor\DataObjects\SaldoPedido;
use ByLopez\VentasAsesor\Models\ComisionLinea;
use ByLopez\VentasAsesor\Services\Cartera\CarteraConsultaService;
use ByLopez\VentasAsesor\Services\Comisiones\UmbralMensualService;
use ByLopez\VentasAsesor\Services\Credito\CreditoClienteService;
use ByLopez\VentasAsesor\Support\Cartera\FechaCorteCartera;
use ByLopez\VentasAsesor\Support\Tableros\PeriodoTablero;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Doc. 37 — Tableros gerenciales (solo lectura). Mismas reglas que el panel mensual de Rentabilidad (Doc. 23 R4):
 *
 *  - Pedidos validos: todos menos cancelado, cerrado (reembolso completo) y fraude; fecha = creacion del pedido (hora Bogota).
 *  - Unidades netas por linea raiz = pedidas − canceladas − reembolsadas. Venta = precio × unidades − descuento proporcional.
 *  - Costo = costo ESTANDAR congelado al confirmar (bylopez_va_costos_venta, autoridad_comision = 1). Sin costo = fuera del costo
 *    y de la ganancia (cifra «parcial»), nunca 0.
 *  - Ganancia neta de ventas = venta − costo − comision (una vez por linea: habilitada = monto congelado; resto = estimada con el
 *    umbral de su periodo) − transporte y devoluciones asumidos (cuentas de transportadora), repartidos entre las lineas del pedido
 *    por su venta. No hay gastos fijos en el sistema: no es la utilidad de la empresa y la pantalla lo dice.
 *
 * Una sola pasada por lotes que ACUMULA (no guarda las lineas): la memoria no crece con el numero de ventas.
 */
class TableroGerencialService
{
    public const ESTADOS_EXCLUIDOS = ['canceled', 'closed', 'fraud'];

    public const CATEGORIAS = ['H' => 'Hombre', 'D' => 'Mujer', 'N' => 'Niño', 'TP' => 'Crop top'];

    private const TALLAS = ['2' => '2-4', '6' => '6-8', '10' => '10-12', '14' => '14-16', 'U' => 'Única'];

    private const ORDEN_TALLAS = ['S', 'M', 'L', 'XL', 'XXL', '2-4', '6-8', '10-12', '14-16', 'Única'];

    private const SUMAS = ['unidades', 'venta', 'venta_con_costo', 'costo', 'comision', 'asumido', 'neta', 'sin_costo'];

    public const DIAS_SIN_COMPRAR = 30;

    public const DIAS_AGOTARSE = 15;

    /** @var array{pedidos: list<array<string, mixed>>, clientes: array<int, float>}|null */
    private ?array $porCobrarMemo = null;

    /** @var array<int, list<int>>|null */
    private ?array $hijos = null;

    /** @var array<string, array{nombre: string, categoria: string, color: string}> */
    private array $productos = [];

    /** @var array<string, array<int, float>> monto estimado por linea de comision, por asesora|mes (una vez por peticion) */
    private array $distribuciones = [];

    public function __construct(
        protected UmbralMensualService $umbral,
        protected CarteraConsultaService $cartera,
        protected FechaCorteCartera $fechaCorte,
    ) {}

    public function primerPedido(): ?CarbonImmutable
    {
        $f = DB::table('orders')->whereNotIn('status', self::ESTADOS_EXCLUIDOS)->min('created_at');

        return $f ? CarbonImmutable::parse((string) $f, (string) config('app.timezone')) : null;
    }

    /** Tablero gerencial (CEO). @return array<string, mixed> */
    public function gerencial(PeriodoTablero $periodo): array
    {
        $total = $grupos = $asesoras = $canales = $categorias = [];
        $cubos = array_fill_keys($periodo->cubos(), ['venta' => 0.0, 'neta' => 0.0, 'unidades' => 0]);

        [$desde, $hasta] = $periodo->limites();
        $this->recorrer($desde, $hasta, function (array $l) use (&$total, &$grupos, &$asesoras, &$canales, &$categorias, &$cubos, $periodo) {
            $this->acumular($total, 'total', $l);
            $this->acumular($grupos, $l['grupo'], $l);
            $this->acumular($asesoras, 'a'.$l['asesora_id'], $l, ['nombre' => $l['asesora']]);
            $this->acumular($canales, $l['canal'], $l);
            $this->acumular($categorias, $l['categoria'], $l);

            $k = $periodo->cuboDeMarca($l['ts']);
            if (isset($cubos[$k])) {
                $cubos[$k]['venta'] += $l['venta'];
                $cubos[$k]['neta'] += $l['neta'];
                $cubos[$k]['unidades'] += $l['unidades'];
            }
        });

        $anterior = [];
        [$desdeAnt, $hastaAnt] = $periodo->limites(true);
        $this->recorrer($desdeAnt, $hastaAnt, function (array $l) use (&$anterior) {
            $this->acumular($anterior, 'total', $l);
        });

        $base = $this->cerrar($total)['total'] ?? null;
        // Solo se compara si el periodo anterior cae entero dentro de los datos: si el sistema empezo a vender a mitad de ese
        // periodo, la variacion saldria inflada (p. ej. diciembre contra apenas 9 dias de noviembre).
        $primero = $this->primerPedido()?->setTimezone(PeriodoTablero::ZONA)->startOfDay();

        return [
            'comparable' => $primero !== null && $primero->lessThanOrEqualTo($periodo->inicioAnterior),
            'primer_pedido' => $primero,
            'actual' => $this->indicadores($total, ...$periodo->limites()),
            'anterior' => $this->indicadores($anterior, ...$periodo->limites(true)),
            'tendencia' => array_map(fn ($k, $c) => ['cubo' => $k, 'venta' => round($c['venta'], 2), 'neta' => round($c['neta'], 2), 'unidades' => $c['unidades']], array_keys($cubos), $cubos),
            'grupos' => $this->ordenar($this->cerrar($grupos, $base), 'venta'),
            'asesoras' => $this->ordenar($this->cerrar($asesoras, $base), 'venta'),
            'canales' => $this->ordenar($this->cerrar($canales, $base), 'venta'),
            'categorias' => $this->ordenar($this->cerrar($categorias, $base), 'unidades'),
            'dinero' => $this->dinero($periodo),
        ];
    }

    /** Tablero de productos y clientes. @return array<string, mixed> */
    public function productosClientes(PeriodoTablero $periodo): array
    {
        $total = $categorias = $colores = $tallas = $productos = $clientes = [];

        [$desde, $hasta] = $periodo->limites();
        $this->recorrer($desde, $hasta, function (array $l) use (&$total, &$categorias, &$colores, &$tallas, &$productos, &$clientes) {
            $this->acumular($total, 'total', $l);
            $this->acumular($categorias, $l['categoria'], $l);
            $this->acumular($colores, $l['color'], $l);
            $this->acumular($tallas, $l['talla'], $l);
            $this->acumular($productos, 'p'.$l['producto_id'], $l, ['producto_id' => $l['producto_id'], 'nombre' => $l['producto'], 'categoria' => $l['categoria'], 'color' => $l['color']]);
            if ($l['customer_id'] !== null) {
                $this->acumular($clientes, 'c'.$l['customer_id'], $l, ['customer_id' => $l['customer_id'], 'nombre' => $l['cliente'], 'grupo' => $l['grupo']]);
            }
        });

        $base = $this->cerrar($total)['total'] ?? null;
        $stock = $this->stock();
        $productos = $this->cerrar($productos, $base);
        foreach ($productos as &$p) {
            $p['stock'] = array_sum(array_map(fn ($v) => $stock[$v] ?? 0, $this->variantesDe((int) $p['producto_id'])));
        }
        unset($p);

        $tallas = $this->cerrar($tallas, $base);
        $orden = fn ($t) => ($i = array_search($t, self::ORDEN_TALLAS, true)) === false ? 99 : $i;
        uksort($tallas, fn ($a, $b) => $orden($a) <=> $orden($b));

        return [
            'resumen' => $this->indicadores($total, ...$periodo->limites()),
            'categorias' => $this->ordenar($this->cerrar($categorias, $base), 'unidades'),
            'colores' => array_slice($this->ordenar($this->cerrar($colores, $base), 'unidades'), 0, 12, true),
            'tallas' => $tallas,
            'productos' => array_values(array_slice($this->ordenar($productos, 'unidades'), 0, 15)),
            'mas_ganancia' => array_values(array_slice($this->ordenar($productos, 'neta'), 0, 5)),
            'agotandose' => $this->agotandose($stock),
            ...$this->clientes($this->cerrar($clientes, $base), $periodo),
        ];
    }

    /**
     * Recorre las lineas raiz de los pedidos validos del rango, por lotes, y entrega cada una ya calculada (unidades netas, venta,
     * costo, comision, transporte asumido y ganancia neta) sin guardarlas.
     *
     * @param  callable(array<string, mixed>): void  $alRecibir
     */
    public function recorrer(string $desde, string $hasta, callable $alRecibir): void
    {
        $tz = (string) config('app.timezone');
        $validos = fn ($q) => $q->where('o.created_at', '>=', $desde)->where('o.created_at', '<', $hasta)->whereNotIn('o.status', self::ESTADOS_EXCLUIDOS);

        // Transporte y devoluciones asumidos por pedido (cuentas de transportadora) y la venta de esos pedidos, para repartirlos por linea.
        $asumidos = $validos(DB::table('bylopez_lg_cuenta_movimientos as m')->join('orders as o', 'o.id', '=', 'm.order_id'))
            ->whereIn('m.concepto', ['servicio', 'costo_devolucion'])->groupBy('m.order_id')->selectRaw('m.order_id, -SUM(m.importe) as total')
            ->pluck('total', 'order_id')->map(fn ($v) => (float) $v)->filter(fn ($v) => $v != 0.0)->all();
        $ventaPedido = $asumidos === [] ? [] : DB::table('order_items')->whereNull('parent_id')->whereIn('order_id', array_keys($asumidos))->groupBy('order_id')
            ->selectRaw('order_id, SUM(base_price * GREATEST(0, qty_ordered - qty_canceled - qty_refunded)
                - CASE WHEN qty_ordered > 0 THEN base_discount_amount * GREATEST(0, qty_ordered - qty_canceled - qty_refunded) / qty_ordered ELSE 0 END) as venta')
            ->pluck('venta', 'order_id')->all();

        $validos(DB::table('order_items as i')
            ->join('orders as o', 'o.id', '=', 'i.order_id')
            ->leftJoin('order_items as v', 'v.parent_id', '=', 'i.id')
            ->leftJoin('bylopez_va_costos_venta as c', fn ($j) => $j->on('c.order_item_id', '=', 'i.id')->where('c.autoridad_comision', 1))
            ->leftJoin('customers as cu', 'cu.id', '=', 'o.customer_id')
            ->leftJoin('customer_groups as g', 'g.id', '=', 'cu.customer_group_id')
            ->leftJoin('bylopez_va_order_attributions as a', 'a.order_id', '=', 'o.id')
            ->whereNull('i.parent_id'))
            ->select([
                'i.id', 'i.order_id', 'i.product_id', 'i.sku', 'i.name', 'i.qty_ordered', 'i.qty_canceled', 'i.qty_refunded', 'i.base_price',
                'i.base_discount_amount', 'v.product_id as variante_id', 'v.sku as variante_sku', 'c.costo_unitario', 'o.created_at',
                'o.customer_id', 'o.customer_first_name', 'o.customer_last_name', 'cu.first_name', 'cu.last_name', 'g.name as grupo',
                'a.advisor_id', 'a.advisor_name_snapshot', 'a.sales_channel',
            ])
            ->chunkById(2000, function ($lote) use ($alRecibir, $tz, $asumidos, $ventaPedido) {
                $comisiones = $this->comisionPorLinea($lote->pluck('order_id')->unique()->values()->all());

                foreach ($lote as $f) {
                    $pedidas = (int) $f->qty_ordered;
                    $q = max(0, $pedidas - (int) $f->qty_canceled - (int) $f->qty_refunded);
                    $descuento = $pedidas > 0 ? (float) $f->base_discount_amount * $q / $pedidas : 0.0;
                    $venta = round((float) $f->base_price * $q - $descuento, 2);
                    $tieneCosto = $f->costo_unitario !== null;
                    $costo = $tieneCosto ? round((float) $f->costo_unitario * $q, 2) : 0.0;
                    $comision = $q > 0 ? (float) ($comisiones[(int) $f->id] ?? 0) : 0.0;
                    $baseAsumido = (float) ($ventaPedido[(int) $f->order_id] ?? 0);
                    $asumido = isset($asumidos[(int) $f->order_id]) && $baseAsumido > 0 ? round($asumidos[(int) $f->order_id] * $venta / $baseAsumido, 2) : 0.0;
                    $sinCosto = ! $tieneCosto && $q > 0;
                    $producto = $this->interpretarProducto((string) $f->name, (string) $f->sku);
                    $nombreCliente = trim(((string) ($f->first_name ?? $f->customer_first_name)).' '.((string) ($f->last_name ?? $f->customer_last_name)));

                    $alRecibir([
                        'order_id' => (int) $f->order_id,
                        'customer_id' => $f->customer_id === null ? null : (int) $f->customer_id,
                        'cliente' => $nombreCliente !== '' ? $nombreCliente : 'Cliente sin nombre',
                        'grupo' => (string) ($f->grupo ?? 'Sin grupo'),
                        'asesora' => $f->advisor_id ? (string) ($f->advisor_name_snapshot ?: 'Asesora #'.$f->advisor_id) : 'Empresa (sin asesora)',
                        'asesora_id' => (int) ($f->advisor_id ?? 0),
                        'canal' => $f->sales_channel === 'ecommerce' ? 'Autoservicio del cliente' : 'Venta con asesora / tienda',
                        'ts' => $this->marca((string) $f->created_at, $tz),
                        'producto_id' => (int) $f->product_id,
                        'variante_id' => (int) ($f->variante_id ?? $f->product_id),
                        'producto' => $producto['nombre'],
                        'categoria' => $producto['categoria'],
                        'color' => $producto['color'],
                        'talla' => $this->talla((string) ($f->variante_sku ?? $f->sku), (string) $f->sku),
                        'unidades' => $q,
                        'venta' => $venta,
                        'venta_con_costo' => $tieneCosto ? $venta : 0.0,
                        'costo' => $costo,
                        'comision' => $comision,
                        'asumido' => $asumido,
                        'neta' => $sinCosto ? 0.0 : round($venta - $costo - $comision - $asumido, 2),
                        'sin_costo' => $sinCosto ? 1 : 0,
                    ]);
                }
            }, 'i.id', 'id');
    }

    /** Suma una linea en el acumulador `$grupos[$clave]` (sumas + pedidos y clientes distintos). */
    private function acumular(array &$grupos, string $clave, array $l, array $extra = []): void
    {
        $g = &$grupos[$clave];
        $g ??= $extra + array_fill_keys(self::SUMAS, 0) + ['pedidos' => [], 'clientes' => []];
        foreach (self::SUMAS as $k) {
            $g[$k] += $l[$k];
        }
        $g['pedidos'][$l['order_id']] = true;
        $l['customer_id'] !== null && $g['clientes'][$l['customer_id']] = true;
    }

    /**
     * Convierte los acumuladores en filas: cuenta pedidos y clientes, redondea y calcula ganancia bruta, margen, precio promedio y
     * participacion sobre `$base` (el total del periodo).
     *
     * @return array<string, array<string, mixed>>
     */
    private function cerrar(array $grupos, ?array $base = null): array
    {
        $salida = [];
        foreach ($grupos as $clave => $g) {
            foreach (['venta', 'venta_con_costo', 'costo', 'comision', 'asumido', 'neta'] as $k) {
                $g[$k] = round((float) $g[$k], 2);
            }
            $g['unidades'] = (int) $g['unidades'];
            $g['lineas_sin_costo'] = (int) $g['sin_costo'];
            $g['pedidos'] = count($g['pedidos']);
            $g['clientes'] = count($g['clientes']);
            $g['etiqueta'] = (string) $clave;
            $g['bruta'] = round($g['venta_con_costo'] - $g['costo'], 2);
            $g['margen'] = $g['venta_con_costo'] > 0 ? round($g['neta'] / $g['venta_con_costo'] * 100, 1) : null;
            $g['precio_promedio'] = $g['unidades'] > 0 ? round($g['venta'] / $g['unidades'], 2) : 0.0;
            $g['part_venta'] = ($base['venta'] ?? 0) > 0 ? round($g['venta'] / $base['venta'] * 100, 1) : 0.0;
            $g['part_unidades'] = ($base['unidades'] ?? 0) > 0 ? round($g['unidades'] / $base['unidades'] * 100, 1) : 0.0;
            unset($g['sin_costo']);
            $salida[$clave] = $g;
        }

        return $salida;
    }

    /** Indicadores de un periodo a partir de su acumulador total. @return array<string, mixed> */
    private function indicadores(array $total, string $desde, string $hasta): array
    {
        $t = $this->cerrar($total)['total'] ?? $this->cerrar(['total' => array_fill_keys(self::SUMAS, 0) + ['pedidos' => [], 'clientes' => []]])['total'];
        $envios = (float) DB::table('orders')->where('created_at', '>=', $desde)->where('created_at', '<', $hasta)
            ->whereNotIn('status', self::ESTADOS_EXCLUIDOS)->sum('base_shipping_amount');

        return $t + [
            'ticket' => $t['pedidos'] > 0 ? round($t['venta'] / $t['pedidos'], 2) : 0.0,
            'prendas_por_pedido' => $t['pedidos'] > 0 ? round($t['unidades'] / $t['pedidos'], 1) : 0.0,
            'envios' => round($envios, 2),
        ];
    }

    /** @param array<string, array<string, mixed>> $grupos */
    private function ordenar(array $grupos, string $campo): array
    {
        uasort($grupos, fn ($a, $b) => $b[$campo] <=> $a[$campo]);

        return $grupos;
    }

    /**
     * Dinero recibido en el periodo (por fecha del pago) y cartera por cobrar HOY con su antiguedad. Publico: Finanzas del mes
     * (Doc. 38) usa la MISMA regla para «¿cuánto entra a la caja?».
     *
     * @return array<string, mixed>
     */
    public function dinero(PeriodoTablero $periodo): array
    {
        $pagos = DB::table('bylopez_va_pagos')->where('estado', 'confirmado')->where('medio_cobro', '!=', CreditoClienteService::MEDIO)
            ->where('fecha_pago', '>=', $periodo->inicio->toDateString())->where('fecha_pago', '<', $periodo->fin->toDateString())
            ->groupBy('medio_cobro')->selectRaw('medio_cobro, COUNT(*) as n, SUM(monto) as total')->get();

        $porCobrar = $this->porCobrar();
        $tramos = ['0-15' => 0.0, '16-30' => 0.0, '31-60' => 0.0, '60+' => 0.0];
        $hoy = CarbonImmutable::now(PeriodoTablero::ZONA)->startOfDay();
        foreach ($porCobrar['pedidos'] as $p) {
            $d = (int) CarbonImmutable::createFromTimestamp($p['ts'], PeriodoTablero::ZONA)->startOfDay()->diffInDays($hoy);
            $tramos[$d <= 15 ? '0-15' : ($d <= 30 ? '16-30' : ($d <= 60 ? '31-60' : '60+'))] += $p['saldo'];
        }

        return [
            'recaudado' => round((float) $pagos->sum('total'), 2),
            'recaudado_por_medio' => $pagos->mapWithKeys(fn ($p) => [(string) $p->medio_cobro => round((float) $p->total, 2)])->all(),
            'pagos' => (int) $pagos->sum('n'),
            'por_cobrar' => round(array_sum(array_column($porCobrar['pedidos'], 'saldo')), 2),
            'clientes_con_deuda' => count($porCobrar['clientes']),
            'pedidos_con_deuda' => count($porCobrar['pedidos']),
            'tramos' => array_map(fn ($v) => round($v, 2), $tramos),
            'cartera_activa' => $this->fechaCorte->activa(),
        ];
    }

    /**
     * Saldos pendientes HOY con las mismas reglas de «Clientes morosos»: pedidos de cliente desde la fecha de corte, no cancelados,
     * cerrados ni fraude; sin los reembolsos por revisar.
     *
     * @return array{pedidos: list<array{order_id: int, customer_id: int, saldo: float, ts: int}>, clientes: array<int, float>}
     */
    private function porCobrar(): array
    {
        if ($this->porCobrarMemo !== null) {
            return $this->porCobrarMemo;
        }

        $pedidos = [];
        $clientes = [];
        if (! $this->fechaCorte->activa()) {
            return $this->porCobrarMemo = ['pedidos' => [], 'clientes' => []];
        }

        $tz = (string) config('app.timezone');
        DB::table('orders')->whereNotNull('customer_id')->whereNotIn('status', self::ESTADOS_EXCLUIDOS)
            ->where('created_at', '>=', $this->fechaCorte->valor()?->toDateTimeString())
            ->select('id')->chunkById(500, function ($lote) use (&$pedidos, &$clientes, $tz) {
                $fechas = DB::table('orders')->whereIn('id', $lote->pluck('id'))->pluck('created_at', 'id');
                foreach ($this->cartera->saldosDePedidos($lote->pluck('id')->map(fn ($id) => (int) $id)->all()) as $s) {
                    if (! $s->enCartera || $s->customerId === null || (float) $s->saldo <= 0 || $s->tieneMotivo(SaldoPedido::REVISAR_REEMBOLSO)) {
                        continue;
                    }
                    $pedidos[] = ['order_id' => $s->orderId, 'customer_id' => $s->customerId, 'saldo' => (float) $s->saldo, 'ts' => $this->marca((string) $fechas[$s->orderId], $tz)];
                    $clientes[$s->customerId] = round(($clientes[$s->customerId] ?? 0) + (float) $s->saldo, 2);
                }
            });

        return $this->porCobrarMemo = ['pedidos' => $pedidos, 'clientes' => $clientes];
    }

    /** @param array<string, array<string, mixed>> $porCliente acumulado y cerrado por cliente  @return array<string, mixed> */
    private function clientes(array $porCliente, PeriodoTablero $periodo): array
    {
        // Primera y ultima compra de SIEMPRE (pedidos validos) para saber si es nuevo y cuando compro por ultima vez.
        $historia = DB::table('orders')->whereNotNull('customer_id')->whereNotIn('status', self::ESTADOS_EXCLUIDOS)
            ->groupBy('customer_id')->selectRaw('customer_id, MIN(created_at) as primera, MAX(created_at) as ultima, COUNT(*) as pedidos, SUM(base_grand_total) as total')
            ->get()->keyBy('customer_id');
        $deudas = $this->porCobrar()['clientes'];
        $tz = (string) config('app.timezone');
        [$desde, $hasta] = $periodo->limites();

        $tipos = ['nuevos' => ['clientes' => 0, 'venta' => 0.0], 'recurrentes' => ['clientes' => 0, 'venta' => 0.0]];
        foreach ($porCliente as &$c) {
            $h = $historia[$c['customer_id']] ?? null;
            $c['ultima_compra'] = $h ? CarbonImmutable::parse((string) $h->ultima, $tz) : null;
            $c['deuda'] = (float) ($deudas[$c['customer_id']] ?? 0);
            $c['nuevo'] = $h !== null && (string) $h->primera >= $desde && (string) $h->primera < $hasta;
            $destino = $c['nuevo'] ? 'nuevos' : 'recurrentes';
            $tipos[$destino]['clientes']++;
            $tipos[$destino]['venta'] += $c['venta'];
        }
        unset($c);

        // Clientes que compraban (2+ pedidos) y llevan mas de DIAS_SIN_COMPRAR dias sin pedir: los de mayor compra historica primero.
        $limite = CarbonImmutable::now($tz)->subDays(self::DIAS_SIN_COMPRAR)->toDateTimeString();
        $inactivos = $historia->filter(fn ($h) => (int) $h->pedidos >= 2 && (string) $h->ultima < $limite)->sortByDesc(fn ($h) => (float) $h->total)->take(10);
        $nombres = DB::table('customers as c')->leftJoin('customer_groups as g', 'g.id', '=', 'c.customer_group_id')->whereIn('c.id', $inactivos->keys()->all() ?: [0])
            ->get(['c.id', 'c.first_name', 'c.last_name', 'g.name as grupo'])->keyBy('id');

        return [
            'clientes' => array_values(array_slice($this->ordenar($porCliente, 'venta'), 0, 15)),
            'clientes_total' => count($porCliente),
            'nuevos' => ['clientes' => $tipos['nuevos']['clientes'], 'venta' => round($tipos['nuevos']['venta'], 2)],
            'recurrentes' => ['clientes' => $tipos['recurrentes']['clientes'], 'venta' => round($tipos['recurrentes']['venta'], 2)],
            'dejaron_de_comprar' => $inactivos->map(fn ($h, $id) => [
                'customer_id' => (int) $id,
                'nombre' => trim(($nombres[$id]->first_name ?? '').' '.($nombres[$id]->last_name ?? '')) ?: 'Cliente #'.$id,
                'grupo' => (string) ($nombres[$id]->grupo ?? 'Sin grupo'),
                'pedidos' => (int) $h->pedidos,
                'total' => round((float) $h->total, 2),
                'ultima_compra' => CarbonImmutable::parse((string) $h->ultima, $tz),
                'deuda' => (float) ($deudas[(int) $id] ?? 0),
            ])->values()->all(),
        ];
    }

    /**
     * Variantes que se agotan: ritmo = unidades netas vendidas en los ultimos 30 dias / 30; dias de inventario = disponible / ritmo.
     * Independiente del periodo elegido (es una alerta de HOY).
     *
     * @param  array<int, int>  $stock
     * @return array{filas: list<array<string, mixed>>, agotados: int, por_agotarse: int} las 15 mas urgentes y los conteos TOTALES
     */
    private function agotandose(array $stock): array
    {
        $hoy = CarbonImmutable::now(PeriodoTablero::ZONA)->startOfDay();
        $tz = (string) config('app.timezone');
        $porVariante = [];
        $this->recorrer($hoy->subDays(29)->setTimezone($tz)->toDateTimeString(), $hoy->addDay()->setTimezone($tz)->toDateTimeString(), function (array $l) use (&$porVariante) {
            $v = &$porVariante[$l['variante_id']];
            $v ??= ['variante_id' => $l['variante_id'], 'producto' => $l['producto'], 'talla' => $l['talla'], 'categoria' => $l['categoria'], 'vendidas_30d' => 0];
            $v['vendidas_30d'] += $l['unidades'];
        });

        $salida = [];
        foreach ($porVariante as $id => $v) {
            if ($v['vendidas_30d'] <= 0) {
                continue;
            }
            $disponible = max(0, (int) ($stock[$id] ?? 0));
            $ritmo = $v['vendidas_30d'] / 30;
            $dias = $disponible / $ritmo;
            if ($dias < self::DIAS_AGOTARSE) {
                $salida[] = $v + ['disponible' => $disponible, 'dias' => (int) floor($dias), 'ritmo_semana' => (int) round($ritmo * 7)];
            }
        }

        usort($salida, fn ($a, $b) => [$a['dias'], -$a['vendidas_30d']] <=> [$b['dias'], -$b['vendidas_30d']]);
        $agotados = count(array_filter($salida, fn ($v) => $v['disponible'] <= 0));

        return ['filas' => array_slice($salida, 0, 15), 'agotados' => $agotados, 'por_agotarse' => count($salida) - $agotados];
    }

    /** Disponible por variante = inventario − apartado por pedidos. @return array<int, int> */
    private function stock(): array
    {
        $qty = DB::table('product_inventories')->groupBy('product_id')->selectRaw('product_id, SUM(qty) as q')->pluck('q', 'product_id');
        $apartado = DB::table('product_ordered_inventories')->groupBy('product_id')->selectRaw('product_id, SUM(qty) as q')->pluck('q', 'product_id');
        $salida = [];
        foreach ($qty as $id => $q) {
            $salida[(int) $id] = (int) $q - (int) ($apartado[$id] ?? 0);
        }

        return $salida;
    }

    /** @return list<int> */
    private function variantesDe(int $productoId): array
    {
        $this->hijos ??= DB::table('products')->whereNotNull('parent_id')->get(['id', 'parent_id'])->groupBy('parent_id')->map(fn ($g) => $g->pluck('id')->map(fn ($i) => (int) $i)->all())->all();

        return $this->hijos[$productoId] ?? [$productoId];
    }

    /**
     * Comision por linea de pedido (order_item_id), una sola vez: habilitada = monto congelado; resto = estimada con el umbral del
     * periodo de su asesora (misma regla que PanelMensualService). El reparto de cada asesora|mes se calcula una vez por peticion.
     *
     * @param  list<int>  $orderIds
     * @return array<int, float>
     */
    private function comisionPorLinea(array $orderIds): array
    {
        if ($orderIds === []) {
            return [];
        }

        $lineas = ComisionLinea::query()->whereIn('order_id', $orderIds)->where('estado', '!=', ComisionLinea::ANULADA)
            ->get(['id', 'order_item_id', 'asesor_admin_id', 'mes_comercial', 'estado', 'monto']);
        $salida = [];
        foreach ($lineas->groupBy(fn (ComisionLinea $l) => $l->asesor_admin_id.'|'.$l->mes_comercial) as $clave => $grupo) {
            $estimados = $this->distribuciones[$clave] ??= $this->montosEstimados((int) $grupo->first()->asesor_admin_id, (string) $grupo->first()->mes_comercial);
            foreach ($grupo as $l) {
                $monto = $l->estado === ComisionLinea::HABILITADA ? (float) $l->monto : (float) ($estimados[$l->id] ?? 0);
                $salida[(int) $l->order_item_id] = ($salida[(int) $l->order_item_id] ?? 0) + $monto;
            }
        }

        return $salida;
    }

    /**
     * Monto estimado por linea de comision (id => pesos) del reparto de una asesora en un mes. Sin umbral definido (sin acuerdo) la
     * estimacion es cero: no se calcula el reparto. Solo se guardan los montos, no el detalle.
     *
     * @return array<int, float>
     */
    private function montosEstimados(int $asesorId, string $mes): array
    {
        if ($this->umbral->umbralDelMes($asesorId, $mes)[0] === null) {
            return [];
        }

        return array_map(fn ($d) => (float) ($d['monto_estimado'] ?? 0), $this->umbral->distribucion($asesorId, $mes)['lineas']);
    }

    /** @return array{nombre: string, categoria: string, color: string} */
    private function interpretarProducto(string $nombre, string $sku): array
    {
        return $this->productos[$sku.'|'.$nombre] ??= [
            'nombre' => $this->nombreProducto($nombre),
            'categoria' => $this->categoria($sku, $nombre),
            'color' => $this->color($nombre),
        ];
    }

    /** Marca de tiempo de una fecha de la base (zona de la aplicacion), sin guardar objetos por linea. */
    private function marca(string $fecha, string $tz): int
    {
        $d = \DateTimeImmutable::createFromFormat('Y-m-d H:i:s', substr($fecha, 0, 19), new \DateTimeZone($tz));

        return $d ? $d->getTimestamp() : (int) strtotime($fecha);
    }

    /** Primero el nombre («… Hombre», «Crop Top …»); si no lo dice, la letra del SKU (117H-DZ, 106D-TP). */
    private function categoria(string $sku, string $nombre = ''): string
    {
        $n = mb_strtolower($nombre);
        if (str_contains(strtoupper($sku), '-TP') || str_contains($n, 'crop top')) {
            return self::CATEGORIAS['TP'];
        }
        if (preg_match('/\b(hombre|mujer|dama|niño|nino|niña)\b/u', $n, $m)) {
            return match ($m[1]) {
                'hombre' => self::CATEGORIAS['H'],
                'mujer', 'dama' => self::CATEGORIAS['D'],
                default => self::CATEGORIAS['N'],
            };
        }

        return preg_match('/^\d+([HDN])/i', $sku, $m) ? self::CATEGORIAS[strtoupper($m[1])] : 'Otros';
    }

    /** «Camiseta Piel Durazno Marfil Hombre» → «Marfil Hombre». */
    private function nombreProducto(string $nombre): string
    {
        $n = preg_replace('/^(copia de\s+)?(camiseta piel durazno|camiseta piel|crop top piel durazno|crop top piel|crop top dama|crop top|camiseta)\s+/iu', '', trim($nombre)) ?? $nombre;
        $n = preg_replace('/\s+/u', ' ', $n) ?? $n;

        return mb_convert_case(mb_strtolower(trim($n)), MB_CASE_TITLE, 'UTF-8') ?: $nombre;
    }

    private function color(string $nombre): string
    {
        $n = $this->nombreProducto($nombre);
        $n = preg_replace('/\s+(hombre|mujer|niño|nino|dama)(\s+.*)?$/iu', '', $n) ?? $n;

        return trim($n) !== '' ? trim($n) : 'Sin color';
    }

    private function talla(string $skuVariante, string $skuPadre): string
    {
        if ($skuVariante === $skuPadre || ! str_contains($skuVariante, '-')) {
            return 'Única';
        }
        $t = strtoupper((string) substr($skuVariante, strrpos($skuVariante, '-') + 1));

        return self::TALLAS[$t] ?? $t;
    }
}
