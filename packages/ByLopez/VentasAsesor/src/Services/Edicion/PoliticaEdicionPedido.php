<?php

namespace ByLopez\VentasAsesor\Services\Edicion;

use ByLopez\VentasAsesor\Enums\EstadoPago;
use ByLopez\VentasAsesor\Exceptions\AutoservicioInvalidoException;
use ByLopez\VentasAsesor\Exceptions\EdicionPedidoInvalidaException as Invalida;
use ByLopez\VentasAsesor\Models\PedidoEdicion;
use ByLopez\VentasAsesor\Services\Autoservicio\ClienteActualService;
use ByLopez\VentasAsesor\Services\Venta\BorradorVentaService;
use ByLopez\VentasAsesor\Support\AutorizacionVentasAsesor;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Webkul\User\Contracts\Admin;

/**
 * Quien puede editar un pedido y cuando (doc 36 §3). UNICA fuente de la regla: la usan el boton (para mostrarse o no), el
 * servidor al empezar, al guardar y al cancelar. Ocultar el boton no autoriza nada.
 *
 *  - Administrador autorizado: cualquier pedido editable.
 *  - Asesor (permiso de crear ventas): los pedidos que PUEDE VER (propios, o todos si tiene `view_all`) — es la decision D-EP-3: puede
 *    editar el de otro asesor, y entonces el motivo es obligatorio.
 *  - Cliente frecuente (autoservicio): solo SUS pedidos y sin pagos verificados (D-EP-2; con pago verificado debe escribirnos).
 *
 * Condiciones del pedido (Fase 1): sin despacho, sin unidades canceladas/devueltas, no cancelado/cerrado/completado/fraude,
 * no reemplazado antes y sin otra edicion activa de otra persona.
 */
class PoliticaEdicionPedido
{
    public const TIPO_ASESOR = 'asesor';

    public const TIPO_ADMINISTRADOR = 'administrador';

    public const TIPO_CLIENTE = 'cliente';

    public const MOTIVO_MINIMO = 5;

    /** Estados del pedido en los que ya no tiene sentido editar. */
    private const ESTADOS_CERRADOS = ['canceled', 'closed', 'completed', 'fraud'];

    public function __construct(
        protected AutorizacionVentasAsesor $autorizacion,
        protected ClienteActualService $clientes,
    ) {}

    /** Las tablas de la edicion existen (migracion aplicada). En cache por proceso. */
    public static function disponible(): bool
    {
        static $ok = null;

        return $ok ??= Schema::hasTable('bylopez_va_pedido_ediciones') && Schema::hasTable('bylopez_va_pedido_edicion_lineas');
    }

    /**
     * Con quien esta enlazado el pedido por una edicion TERMINADA: el pedido que este reemplazo (`reemplaza`) y el que lo reemplazo
     * a el (`reemplazado_por`), con numero e id. Solo lectura, para mostrar el enlace en listas y detalle.
     *
     * @return array{reemplaza: ?array{id: int, numero: string}, reemplazado_por: ?array{id: int, numero: string}}
     */
    public function vinculos(int $orderId): array
    {
        $vacio = ['reemplaza' => null, 'reemplazado_por' => null];

        if (! self::disponible()) {
            return $vacio;
        }

        $comoNuevo = DB::table('bylopez_va_pedido_ediciones as e')->join('orders as o', 'o.id', '=', 'e.original_order_id')
            ->where('e.nuevo_order_id', $orderId)->where('e.estado', PedidoEdicion::COMPLETADA)->orderByDesc('e.id')->first(['o.id', 'o.increment_id']);
        $comoOriginal = DB::table('bylopez_va_pedido_ediciones as e')->join('orders as o', 'o.id', '=', 'e.nuevo_order_id')
            ->where('e.original_order_id', $orderId)->where('e.estado', PedidoEdicion::COMPLETADA)->orderByDesc('e.id')->first(['o.id', 'o.increment_id']);

        return [
            'reemplaza' => $comoNuevo === null ? null : ['id' => (int) $comoNuevo->id, 'numero' => (string) $comoNuevo->increment_id],
            'reemplazado_por' => $comoOriginal === null ? null : ['id' => (int) $comoOriginal->id, 'numero' => (string) $comoOriginal->increment_id],
        ];
    }
    /** Tipo de actor o null si no puede editar nada. El cliente se detecta por su vinculo; el administrador por identidad. */
    public function tipoDeActor(?Admin $actor): ?string
    {
        if ($actor?->id === null) {
            return null;
        }

        if ($this->autorizacion->esAdministradorAutorizado($actor)) {
            return self::TIPO_ADMINISTRADOR;
        }

        if ($this->autorizacion->tienePermiso($actor, BorradorVentaService::PERMISO)) {
            return self::TIPO_ASESOR;
        }

        try {
            $this->clientes->de($actor, AutorizacionVentasAsesor::PERMISO_AUTOSERVICIO_PEDIDOS);

            return self::TIPO_CLIENTE;
        } catch (AutoservicioInvalidoException) {
            return null;
        }
    }

    /**
     * Lo que la pantalla necesita: si puede, por que no, que tipo de actor es y si el motivo es obligatorio. No lanza.
     *
     * @return array{puede: bool, razon: ?string, mensaje: ?string, tipo: ?string, motivo_obligatorio: bool, edicion_activa: ?int, edicion_propia: bool}
     */
    public function evaluar(?Admin $actor, int $orderId): array
    {
        try {
            $r = $this->exigir($actor, $orderId);

            return [
                'puede' => true, 'razon' => null, 'mensaje' => null, 'tipo' => $r['tipo'], 'motivo_obligatorio' => $r['tipo'] !== self::TIPO_CLIENTE,
                'edicion_activa' => $r['edicion']?->id, 'edicion_propia' => $r['edicion'] !== null,
            ];
        } catch (Invalida $e) {
            $tipo = $this->tipoDeActor($actor);

            return [
                'puede' => false, 'razon' => $e->codigo, 'mensaje' => $e->getMessage(), 'tipo' => $tipo, 'motivo_obligatorio' => $tipo !== null && $tipo !== self::TIPO_CLIENTE,
                'edicion_activa' => $e->detalles['edicion_id'] ?? null, 'edicion_propia' => false,
            ];
        }
    }

    /**
     * Valida todo y devuelve el tipo de actor y la edicion activa PROPIA (si ya la empezo: continuar es idempotente).
     * `$bloquear` = leer el pedido con FOR UPDATE (dentro de la transaccion que empieza o guarda).
     *
     * @return array{tipo: string, edicion: ?PedidoEdicion}
     *
     * @throws Invalida
     */
    public function exigir(?Admin $actor, int $orderId, bool $bloquear = false): array
    {
        if (! self::disponible()) {
            throw new Invalida(Invalida::NO_DISPONIBLE);
        }

        $tipo = $this->tipoDeActor($actor);

        if ($tipo === null) {
            throw new Invalida(Invalida::SIN_PERMISO);
        }

        $consulta = DB::table('orders')->where('id', $orderId);
        $pedido = ($bloquear ? $consulta->lockForUpdate() : $consulta)->first(['id', 'status', 'customer_id']);

        // Ajeno e inexistente son indistinguibles para el cliente (no revela pedidos de otros).
        if ($pedido === null) {
            throw new Invalida(Invalida::PEDIDO_INEXISTENTE);
        }

        $this->exigirAlcance($actor, $tipo, $orderId, (int) $pedido->customer_id);

        $reemplazo = PedidoEdicion::query()->where('original_order_id', $orderId)->where('estado', PedidoEdicion::COMPLETADA)->first();

        if ($reemplazo !== null) {
            throw new Invalida(Invalida::YA_REEMPLAZADO, ['nuevo_order_id' => $reemplazo->nuevo_order_id]);
        }

        if (in_array((string) $pedido->status, self::ESTADOS_CERRADOS, true)) {
            throw new Invalida(Invalida::ESTADO_NO_EDITABLE);
        }

        if (DB::table('shipments')->where('order_id', $orderId)->exists()
            || DB::table('order_items')->where('order_id', $orderId)->where('qty_shipped', '>', 0)->exists()) {
            throw new Invalida(Invalida::CON_DESPACHO);
        }

        if (DB::table('order_items')->where('order_id', $orderId)->where(fn ($q) => $q->where('qty_canceled', '>', 0)->orWhere('qty_refunded', '>', 0))->exists()) {
            throw new Invalida(Invalida::CON_DEVOLUCION_O_CANCELACION);
        }

        if ($tipo === self::TIPO_CLIENTE && $this->tienePagoVerificado($orderId)) {
            throw new Invalida(Invalida::PAGO_VERIFICADO_CLIENTE);
        }

        $activa = PedidoEdicion::query()->where('original_order_id', $orderId)->where('estado', PedidoEdicion::EN_EDICION)->first();

        // Otra persona la esta editando: solo el administrador autorizado puede seguir adelante (la toma o la cancela).
        if ($activa !== null && (int) $activa->actor_admin_id !== (int) $actor->id && $tipo !== self::TIPO_ADMINISTRADOR) {
            throw new Invalida(Invalida::EN_EDICION_POR_OTRO, ['edicion_id' => (int) $activa->id, 'editor' => $activa->actor_name_snapshot]);
        }

        return ['tipo' => $tipo, 'edicion' => $activa !== null && (int) $activa->actor_admin_id === (int) $actor->id ? $activa : null];
    }

    /** El motivo es obligatorio para asesor y administrador (D-EP-3/D-EP-4); opcional para el cliente. Devuelve el motivo limpio. */
    public function motivoValido(string $tipo, ?string $motivo): ?string
    {
        $motivo = trim((string) $motivo);

        if ($tipo !== self::TIPO_CLIENTE && mb_strlen($motivo) < self::MOTIVO_MINIMO) {
            throw new Invalida(Invalida::MOTIVO_REQUERIDO);
        }

        return $motivo === '' ? null : mb_substr($motivo, 0, 500);
    }

    private function exigirAlcance(Admin $actor, string $tipo, int $orderId, int $customerId): void
    {
        if ($tipo === self::TIPO_ADMINISTRADOR) {
            return;
        }

        if ($tipo === self::TIPO_CLIENTE) {
            $cliente = $this->clientes->de($actor, AutorizacionVentasAsesor::PERMISO_AUTOSERVICIO_PEDIDOS);

            if ((int) $cliente->id !== $customerId) {
                throw new Invalida(Invalida::PEDIDO_INEXISTENTE);
            }

            return;
        }

        $asesorDelPedido = DB::table('bylopez_va_order_attributions')->where('order_id', $orderId)->value('advisor_id');

        if (! $this->autorizacion->puedeVerRegistroDe($actor, $asesorDelPedido === null ? null : (int) $asesorDelPedido)) {
            throw new Invalida(Invalida::NO_ES_SUYO);
        }
    }

    /** Dinero VERIFICADO (confirmado) aplicado al pedido: el cliente no lo edita (D-EP-2). */
    public function tienePagoVerificado(int $orderId): bool
    {
        return DB::table('bylopez_va_aplicaciones_pago as a')
            ->join('bylopez_va_pagos as p', 'p.id', '=', 'a.pago_id')
            ->where('a.order_id', $orderId)->whereNull('a.anulada_en')
            ->where('p.estado', EstadoPago::CONFIRMADO->value)
            ->exists();
    }
}
