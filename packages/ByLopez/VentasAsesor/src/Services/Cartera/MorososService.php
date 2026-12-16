<?php

namespace ByLopez\VentasAsesor\Services\Cartera;

use ByLopez\Logistica\Services\Conciliacion99\Conciliacion99Exception;
use ByLopez\Logistica\Services\Conciliacion99\Panel99Service;
use ByLopez\VentasAsesor\DataObjects\SaldoPedido;
use ByLopez\VentasAsesor\Enums\AlcanceVisibilidad;
use ByLopez\VentasAsesor\Support\AutorizacionVentasAsesor;
use ByLopez\VentasAsesor\Support\Cartera\FechaCorteCartera;
use Carbon\CarbonImmutable;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Webkul\Sales\Models\Order;
use Webkul\User\Contracts\Admin as AdminContract;

/**
 * Pantalla de control de clientes con saldo pendiente («morosos»). SOLO LECTURA y derivada: ninguna cifra se guarda; el saldo de cada
 * pedido sale de CarteraConsultaService::saldosDePedidos (la misma fuente que Cartera del cliente y el cupo), agrupado por cliente.
 *
 * Que es «moroso» aqui: hoy NO existe plazo de pago ni fecha de vencimiento en los pedidos, asi que no se inventa un vencimiento. Moroso =
 * cliente con saldo por cobrar en Cartera; la gravedad es la ANTIGUEDAD de su deuda (dias desde el pedido mas antiguo con saldo) y el
 * filtro «antiguedad minima» deja ver solo los que llevan mas de N dias. Cuando exista un plazo, solo cambia el calculo de `dias`.
 *
 * Alcance (mismo que Cartera): `view_all` ve todos los clientes; `view_own` solo los pedidos atribuidos al actor (la deuda mostrada es
 * la de SUS pedidos, no la total del cliente). Cartera inactiva: no hay lista (falla cerrado).
 */
class MorososService
{
    public const POR_PAGINA = 25;

    /** Pedidos que no generan saldo: los mismos que Cartera excluye. */
    private const ESTADOS_SIN_SALDO = [Order::STATUS_CANCELED, Order::STATUS_CLOSED, Order::STATUS_FRAUD];

    public function __construct(
        protected AutorizacionVentasAsesor $autorizacion,
        protected CarteraConsultaService $cartera,
        protected FechaCorteCartera $fechaCorte,
    ) {}

    public function puedeVer(?AdminContract $actor): bool
    {
        return $actor !== null
            && $this->autorizacion->tienePermiso($actor, AutorizacionVentasAsesor::PERMISO_CARTERA_MOROSOS)
            && $this->autorizacion->alcanceDeCartera($actor) !== AlcanceVisibilidad::NINGUNO;
    }

    /**
     * @param  array{q?: ?string, dias?: ?int, orden?: ?string}  $filtros
     * @return ?array{
     *     filas: LengthAwarePaginator, clientes: int, saldo_total: float, saldo_mas_30: float, clientes_mas_30: int,
     *     alcance: string
     * } null = Cartera inactiva (sin lista)
     */
    public function listar(AdminContract $actor, array $filtros, int $pagina = 1): ?array
    {
        $alcance = $this->autorizacion->alcanceDeCartera($actor);

        abort_unless($this->puedeVer($actor), 403);

        if (! $this->fechaCorte->activa()) {
            return null;
        }

        $hoy = CarbonImmutable::now(config('app.timezone'))->startOfDay();
        $clientes = [];

        // Candidatos: pedidos de cliente dentro de Cartera (desde el corte) y no cancelados/cerrados/fraude; acotados al actor.
        $consulta = DB::table('orders as o')
            ->whereNotNull('o.customer_id')
            ->whereNotIn('o.status', self::ESTADOS_SIN_SALDO)
            ->where('o.created_at', '>=', $this->fechaCorte->valor()?->toDateTimeString());

        if ($alcance === AlcanceVisibilidad::PROPIOS) {
            $consulta->join('bylopez_va_order_attributions as atr', 'atr.order_id', '=', 'o.id')->where('atr.advisor_id', (int) $actor->id);
        }

        $consulta->select('o.id')->chunkById(500, function ($lote) use (&$clientes) {
            $ids = $lote->pluck('id')->map(fn ($id) => (int) $id)->all();
            $fechas = DB::table('orders')->whereIn('id', $ids)->pluck('created_at', 'id');

            foreach ($this->cartera->saldosDePedidos($ids) as $saldo) {
                // Un reembolso se muestra aparte en Cartera (por revisar): no entra en la deuda ordinaria.
                if (! $saldo->enCartera || $saldo->customerId === null || $saldo->saldo <= 0 || $saldo->tieneMotivo(SaldoPedido::REVISAR_REEMBOLSO)) {
                    continue;
                }

                $creado = CarbonImmutable::parse((string) $fechas->get($saldo->orderId), config('app.timezone'))->startOfDay();
                $c = &$clientes[$saldo->customerId];
                $c ??= ['customer_id' => $saldo->customerId, 'saldo' => 0.0, 'pedidos' => 0, 'mas_antiguo' => $creado, 'order_ids' => []];
                $c['saldo'] = round($c['saldo'] + $saldo->saldo, 2);
                $c['pedidos']++;
                $c['order_ids'][] = $saldo->orderId;
                $c['mas_antiguo'] = $creado->lt($c['mas_antiguo']) ? $creado : $c['mas_antiguo'];
                unset($c);
            }
        }, 'o.id', 'id');

        $clientes = $this->enriquecer($clientes, $hoy);

        $total30 = array_filter($clientes, fn (array $c) => $c['dias'] > 30);
        $resumen = [
            'clientes' => count($clientes),
            'saldo_total' => round(array_sum(array_column($clientes, 'saldo')), 2),
            'saldo_mas_30' => round(array_sum(array_column($total30, 'saldo')), 2),
            'clientes_mas_30' => count($total30),
        ];

        $clientes = $this->filtrar($clientes, $filtros);

        return $resumen + [
            'filas' => new LengthAwarePaginator(array_slice($clientes, ($pagina - 1) * self::POR_PAGINA, self::POR_PAGINA), count($clientes), self::POR_PAGINA, $pagina, ['path' => request()->url(), 'query' => request()->query()]),
            'alcance' => $alcance->value,
        ];
    }

    /** Nombre, telefono, antiguedad, ultimo pago confirmado y asesor(es) de los pedidos con saldo (solo con alcance «todos»). */
    private function enriquecer(array $clientes, CarbonImmutable $hoy): array
    {
        if ($clientes === []) {
            return [];
        }

        $ids = array_keys($clientes);
        $datos = DB::table('customers')->whereIn('id', $ids)->get(['id', 'first_name', 'last_name', 'phone'])->keyBy('id');
        $ultimoPago = DB::table('bylopez_va_pagos')->whereIn('customer_id', $ids)->where('estado', 'confirmado')
            ->groupBy('customer_id')->selectRaw('customer_id, MAX(fecha_pago) AS fecha')->pluck('fecha', 'customer_id');

        $ordenes = array_merge(...array_column($clientes, 'order_ids'));
        $asesores = [];

        foreach (DB::table('bylopez_va_order_attributions as atr')
            ->join('admins as a', 'a.id', '=', 'atr.advisor_id')
            ->join('orders as o', 'o.id', '=', 'atr.order_id')
            ->whereIn('atr.order_id', $ordenes)
            ->get(['o.customer_id', 'a.name']) as $fila) {
            $asesores[(int) $fila->customer_id][$fila->name] = $fila->name;
        }

        $sit99 = $this->situaciones99($ordenes);

        foreach ($clientes as $id => &$c) {
            $d = $datos->get($id);
            $c['nombre'] = $d ? (trim($d->first_name.' '.$d->last_name) ?: ('#'.$id)) : ('#'.$id);
            $c['telefono'] = $d?->phone;
            $c['dias'] = (int) $c['mas_antiguo']->diffInDays($hoy);
            $c['desde'] = $c['mas_antiguo']->toDateString();
            $c['ultimo_pago'] = $ultimoPago->get($id);
            $c['asesores'] = array_values($asesores[$id] ?? []);
            // Conciliación 99 Envíos (Cargues doc 21 §8): distingue deuda real de dinero cobrado por 99 aún no recibido, sin cambiar el saldo.
            $c['situaciones_99'] = $this->agruparSituaciones(array_intersect_key($sit99, array_flip($c['order_ids'])));
            unset($c['mas_antiguo'], $c['order_ids']);
        }
        unset($c);

        return array_values($clientes);
    }

    /** @param  list<int>  $ordenes  @return array<int, array{codigo:string, etiqueta:string, tono:string}> */
    private function situaciones99(array $ordenes): array
    {
        try {
            return app(Panel99Service::class)->situaciones(array_values(array_unique(array_map('intval', $ordenes))));
        } catch (Conciliacion99Exception) {
            return []; // Sin la cuenta 99ENVIOS no hay conciliación que mostrar.
        }
    }

    /** @return list<array{codigo:string, etiqueta:string, tono:string, n:int}> */
    private function agruparSituaciones(array $porPedido): array
    {
        $out = [];

        foreach ($porPedido as $s) {
            $out[$s['codigo']] ??= $s + ['n' => 0];
            $out[$s['codigo']]['n']++;
        }

        return array_values($out);
    }

    private function filtrar(array $clientes, array $filtros): array
    {
        $q = mb_strtolower(trim((string) ($filtros['q'] ?? '')));
        $dias = (int) ($filtros['dias'] ?? 0);

        $clientes = array_values(array_filter($clientes, function (array $c) use ($q, $dias) {
            if ($dias > 0 && $c['dias'] < $dias) {
                return false;
            }

            return $q === '' || str_contains(mb_strtolower($c['nombre'].' '.($c['telefono'] ?? '').' '.$c['customer_id']), $q);
        }));

        $orden = ($filtros['orden'] ?? 'antiguedad') === 'saldo' ? 'saldo' : 'dias';

        usort($clientes, fn (array $a, array $b) => [$b[$orden], $b['saldo']] <=> [$a[$orden], $a['saldo']]);

        return $clientes;
    }
}
