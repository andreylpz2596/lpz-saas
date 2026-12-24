<?php

namespace ByLopez\Logistica\Services\Cuentas;

use ByLopez\Logistica\Contracts\GestionaCobroPedido;
use ByLopez\Logistica\Enums\ConceptoMovimientoCuenta as Concepto;
use ByLopez\Logistica\Exceptions\OperacionLogisticaInvalidaException as Invalida;
use ByLopez\Logistica\Models\Guia;
use ByLopez\Logistica\Models\MovimientoCuenta;
use ByLopez\Logistica\Models\Transportadora;
use ByLopez\Logistica\Services\Entregas\CobrarEntregaService;
use ByLopez\Logistica\Support\AutorizacionLogistica;
use Illuminate\Support\Facades\DB;
use Webkul\User\Contracts\Admin;

/**
 * COBRO REPORTADO (C6): una transportadora externa (99envios, nacional contra entrega) que cobra al cliente SIN que nadie lo registre
 * al entregar. El cobro nace cuando el Administrador registra lo que la transportadora REPORTA haber cobrado de UNA guia: importe real,
 * fecha y referencia o evidencia. Es el mismo hecho que un cobro en la entrega (pago confirmado con guia_id → recaudo en custodia):
 * este servicio solo valida la guia y delega en CobrarEntregaService, que delega en Cartera. No asume entregado = cobrado, no liquida
 * (la liquidacion es otro hecho, otro flujo) y no escribe pagos ni movimientos por su cuenta. Inicialmente manual; mas adelante podra
 * alimentarse por importacion o API sin cambiar nada de esto.
 */
class CobroReportadoService
{
    public const MEDIO = 'contraentrega_recaudo';

    public function __construct(
        protected AutorizacionLogistica $autorizacion,
        protected CobrarEntregaService $cobrar,
        protected ModoRecaudo $modo,
        protected GestionaCobroPedido $cartera,
    ) {}

    /**
     * @param  array{guia_id?: mixed, valor?: mixed, fecha?: mixed, referencia?: mixed, idempotency_key?: mixed}  $datos
     * @return array{pago_id: int, confirmado: bool, duplicado: bool, aviso: ?string}
     */
    public function registrar(?Admin $actor, int $transportadoraId, array $datos): array
    {
        if (! $this->autorizacion->tienePermiso($actor, AutorizacionLogistica::PERMISO_CUENTAS_LIQUIDAR)) {
            throw new Invalida(Invalida::SIN_PERMISO);
        }

        $transportadora = Transportadora::query()->find($transportadoraId) ?? throw new Invalida(Invalida::CUENTA_INEXISTENTE);
        $guia = Guia::query()->find((int) ($datos['guia_id'] ?? 0));

        if ($guia === null || $guia->transportadora_codigo !== $transportadora->codigo || $guia->liquida_cuenta_corriente !== true) {
            throw new Invalida(Invalida::DATOS_INVALIDOS, ['motivo' => 'guia_no_es_de_la_cuenta']);
        }

        $valor = trim((string) ($datos['valor'] ?? ''));

        if (! preg_match('/^\d{1,10}(\.\d{1,2})?$/', $valor) || (float) $valor <= 0) {
            throw new Invalida(Invalida::VALOR_INVALIDO);
        }

        $referencia = trim((string) ($datos['referencia'] ?? ''));

        return $this->cobrar->cobrar(
            $actor, (int) $guia->shipment_id, $valor, self::MEDIO, $referencia === '' ? null : mb_substr($referencia, 0, 100),
            ($datos['fecha'] ?? null) === null ? null : (string) $datos['fecha'], (string) ($datos['idempotency_key'] ?? ''),
        );
    }

    /**
     * Guias de la cuenta a las que se puede reportar un cobro: entregadas (al menos una unidad) y con recaudo esperado; con lo ya cobrado.
     *
     * @return list<array<string, mixed>>
     */
    public function guiasParaCobro(Transportadora $transportadora): array
    {
        $guias = DB::table('bylopez_lg_guias as g')->join('orders as o', 'o.id', '=', 'g.order_id')
            ->where('g.transportadora_codigo', $transportadora->codigo)->where('g.liquida_cuenta_corriente', true)->where('g.recaudo_esperado', '>', 0)
            ->whereExists(fn ($q) => $q->from('bylopez_lg_entregas as e')->whereColumn('e.shipment_id', 'g.shipment_id')->where('e.estado', 'confirmado'))
            ->orderByDesc('g.id')->limit(80)->get(['g.id', 'g.order_id', 'g.numero_guia', 'g.recaudo_esperado', 'o.increment_id']);

        $cobrado = DB::table('bylopez_va_pagos')->whereIn('guia_id', $guias->pluck('id')->all() ?: [0])->where('estado', '!=', 'rechazado')
            ->groupBy('guia_id')->selectRaw('guia_id, SUM(monto) AS total')->pluck('total', 'guia_id');

        return $guias->map(fn ($g) => [
            'id' => (int) $g->id,
            'order_id' => (int) $g->order_id,
            'pedido' => $g->increment_id,
            'guia' => $g->numero_guia ?? (string) trans('logistica::app.guias.pendiente.badge'),
            'esperado' => round((float) $g->recaudo_esperado, 2),
            'cobrado' => round((float) ($cobrado[$g->id] ?? 0), 2),
        ])->all();
    }

    /**
     * Entregas de la cuenta con recaudo esperado cuyo cobro NO esta ligado a la guia (solo guias C6): el dinero que el transportador
     * pudo recibir pero que la cuenta todavia no ve. Es un AVISO de lectura: no escribe nada ni toca Cartera.
     *
     * Dos grupos, segun lo que se pueda hacer (lo decide Cartera, via `GestionaCobroPedido::saldo`):
     *  - `por_cobrar` (n, valor, guias): el pedido aun tiene saldo en Cartera → se puede registrar el cobro de la guia.
     *  - `sin_ligar`: Cartera ya no deja cobrar ahi (pedido pagado, fuera de Cartera o en revision): el pago, si existe, no esta
     *    ligado a la guia. Solo se informa; se resuelve con un ajuste. Una guia con un ajuste a favor de ByLopez vigente ya esta decidida.
     * `faltante` = esperado − cobrado ligado a la guia. Sin `$actor` (o si no puede ver la Cartera del pedido) se asume por cobrar.
     *
     * @return array{n: int, valor: float, guias: list<array<string, mixed>>, sin_ligar: array{n: int, valor: float, guias: list<array<string, mixed>>}}
     */
    public function guiasSinCobro(Transportadora $transportadora, ?Admin $actor = null): array
    {
        $vacio = ['n' => 0, 'valor' => 0.0, 'guias' => [], 'sin_ligar' => ['n' => 0, 'valor' => 0.0, 'guias' => []]];
        $candidatas = collect($this->guiasParaCobro($transportadora))->filter(fn ($g) => $g['esperado'] - $g['cobrado'] > 0.004);

        if ($candidatas->isEmpty()) {
            return $vacio;
        }

        $c6 = $this->modo->guiasC6(Guia::query()->whereIn('id', $candidatas->pluck('id')->all())->get());
        $guias = $candidatas->filter(fn ($g) => isset($c6[$g['id']]))->map(function ($g) use ($actor) {
            $saldo = $actor === null ? null : $this->cartera->saldo($actor, (int) $g['order_id']);
            $cobrable = $saldo === null || ($saldo['en_cartera'] && ! $saldo['requiere_revision'] && ($saldo['saldo'] === null || $saldo['saldo'] > 0.004));

            return $g + ['faltante' => round($g['esperado'] - $g['cobrado'], 2), 'cobrable' => $cobrable];
        })->values();

        if ($guias->isEmpty()) {
            return $vacio;
        }

        $porCobrar = $guias->where('cobrable', true)->values();
        $decididas = $this->conAjusteAFavor($guias->where('cobrable', false)->pluck('id')->all());
        $sinLigar = $guias->where('cobrable', false)->reject(fn ($g) => isset($decididas[$g['id']]))->values();

        return [
            'n' => $porCobrar->count(), 'valor' => round((float) $porCobrar->sum('faltante'), 2), 'guias' => $porCobrar->all(),
            'sin_ligar' => ['n' => $sinLigar->count(), 'valor' => round((float) $sinLigar->sum('faltante'), 2), 'guias' => $sinLigar->all()],
        ];
    }

    /** Guias con un ajuste a favor de ByLopez vigente (no revertido): la decision de ese dinero ya esta tomada. @return array<int, true> */
    private function conAjusteAFavor(array $guiaIds): array
    {
        if ($guiaIds === []) {
            return [];
        }

        return MovimientoCuenta::query()->whereIn('guia_id', $guiaIds)->where('concepto', Concepto::AJUSTE->value)->where('importe', '>', 0)
            ->whereNotExists(fn ($q) => $q->from('bylopez_lg_cuenta_movimientos as r')->whereColumn('r.revierte_id', 'bylopez_lg_cuenta_movimientos.id'))
            ->pluck('guia_id')->mapWithKeys(fn ($id) => [(int) $id => true])->all();
    }
}
