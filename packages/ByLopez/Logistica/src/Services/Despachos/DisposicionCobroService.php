<?php

namespace ByLopez\Logistica\Services\Despachos;

use ByLopez\Logistica\Contracts\FotoFinancieraPedido;
use ByLopez\Logistica\DataObjects\ConfirmacionPagoEnValidacion;
use ByLopez\Logistica\Enums\TipoDisposicionCobro as Tipo;
use ByLopez\Logistica\Exceptions\OperacionLogisticaInvalidaException as Invalida;
use ByLopez\Logistica\Models\DisposicionCobro;
use ByLopez\Logistica\Support\AutorizacionLogistica;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Webkul\User\Contracts\Admin;

/**
 * F6 (regla aprobada 2026-10-26): un pedido que NO es contra entrega y aun tiene dinero sin confirmar no sale en silencio con
 * «no cobrar nada». Mientras no haya una decision vigente el despacho queda bloqueado (A: esperar el pago confirmado); se puede
 * resolver con B (`cobrar_al_entregar`: la guia lleva el saldo como recaudo, regla C1) o C (`credito_autorizado`: sale sin
 * recaudo, solo con `logistica.despachos.autorizar_credito` y motivo).
 *
 *  - «Por confirmar» = saldo segun Cartera + lo reportado sin revisar: un pago reportado NO es dinero verificado.
 *  - La decision es del PEDIDO (historial, solo inserciones): la vigente es la ultima y vale mientras el pago siga como estaba
 *    al decidir. Un pago nuevo, un rechazo o una devolucion recibida cambian el saldo y obligan a decidir otra vez; si no
 *    cambio nada, no se vuelve a pedir (sirve para todas las guias del pedido).
 *  - Contra entrega no necesita decision: el metodo del pedido ya la tomo (cobra quien entrega).
 *  - La regla vive aqui y la aplica el servidor al despachar (DespachoService la revalida bajo el bloqueo del pedido); la
 *    interfaz solo la refleja. El metodo de pago del pedido no se cambia.
 */
class DisposicionCobroService
{
    private const MOTIVO_MINIMO = 5;

    public function __construct(
        protected CondicionDespacho $condicion,
        protected AutorizacionLogistica $autorizacion,
        protected FotoFinancieraPedido $foto,
    ) {}

    /** Escenarios (E1) que ve la interfaz; el servidor los vuelve a calcular bajo el bloqueo del pedido. */
    public const ESCENARIO_PAGADO = 'pagado';

    public const ESCENARIO_PAGO_EN_VALIDACION = 'pago_en_validacion';

    public const ESCENARIO_FALTA_DINERO = 'falta_dinero';

    public const ESCENARIO_CONTRA_ENTREGA = 'contra_entrega';

    public const ESCENARIO_FUERA_CARTERA = 'fuera_cartera';

    /**
     * @return array{requiere: bool, resuelta: bool, por_confirmar: float, vigente: ?array<string, mixed>, anterior: ?array<string, mixed>,
     *               escenario: string, pago: array{verificado: ?float, sin_revisar: float, saldo: ?float},
     *               permisos: array{cobrar_al_entregar: bool, credito: bool, pago_en_validacion: bool}}
     */
    public function situacion(int $orderId, ?Admin $actor = null): array
    {
        $pago = $this->condicion->pagoPendiente($orderId, false);
        $porConfirmar = $pago['saldo'] === null ? 0.0 : round((float) $pago['saldo'] + (float) $pago['sin_revisar'], 2);
        $contraEntrega = $this->condicion->cobraAlEntregar($orderId);
        $requiere = self::activa() && $pago['saldo'] !== null && $porConfirmar > 0.001 && ! $contraEntrega;

        // E1: una decision `pago_en_validacion` es de UNA salida (su foto y su Shipment): nunca es la vigente de la siguiente.
        $ultima = DisposicionCobro::query()->where('order_id', $orderId)->where('tipo', '<>', Tipo::PAGO_EN_VALIDACION->value)->orderByDesc('id')->first();
        $vigente = $requiere && $ultima !== null && $this->sigueVigente($ultima, $pago) ? $ultima : null;
        $puedeDespachar = $this->autorizacion->tienePermiso($actor, AutorizacionLogistica::PERMISO_DESPACHAR);

        return [
            'requiere' => $requiere,
            'resuelta' => ! $requiere || $vigente !== null,
            'por_confirmar' => $porConfirmar,
            'vigente' => $vigente ? $this->fila($vigente) : null,
            // La ultima decision ya no vale (el pago cambio): se muestra para que se vea por que hay que decidir de nuevo.
            'anterior' => $requiere && $ultima !== null && $vigente === null ? $this->fila($ultima) : null,
            'escenario' => $this->escenario($pago, $contraEntrega),
            'pago' => ['verificado' => $pago['verificado'], 'sin_revisar' => (float) $pago['sin_revisar'], 'saldo' => $pago['saldo']],
            'permisos' => [
                'cobrar_al_entregar' => $puedeDespachar,
                'credito' => $this->autorizacion->tienePermiso($actor, AutorizacionLogistica::PERMISO_AUTORIZAR_CREDITO),
                // E1: los mismos permisos de la salida (despachar; en la recogida tambien registrar entregas, que exige el servicio).
                'pago_en_validacion' => $puedeDespachar && self::pagoEnValidacionDisponible(),
            ],
        ];
    }

    /**
     * E1: comprueba, DENTRO de la transaccion del despacho y con el pedido ya bloqueado, que «Entregar con pago en validacion» aplica
     * y que lo que vio quien entrega sigue siendo cierto. Devuelve la foto que se guardara con la decision.
     *
     * @return array{pago: array{verificado: float, sin_revisar: float, saldo: float}, total: float, pagos: list<array<string, mixed>>}
     *
     * @throws Invalida
     */
    public function validarPagoEnValidacion(int $orderId, ConfirmacionPagoEnValidacion $c): array
    {
        if (! self::pagoEnValidacionDisponible()) {
            throw new Invalida(Invalida::PAGO_EN_VALIDACION_NO_APLICA);
        }

        $pago = $this->condicion->pagoPendiente($orderId, false);

        if ($pago['saldo'] === null) {
            throw new Invalida(Invalida::PAGO_EN_VALIDACION_NO_APLICA);
        }

        $actual = ['verificado' => $pago['verificado'], 'sin_revisar' => (float) $pago['sin_revisar'], 'saldo' => $pago['saldo']];

        // Foto vieja: cualquier diferencia (pago confirmado, rechazado o nuevo) obliga a ver la situacion actual y decidir otra vez.
        $igual = fn (?float $visto, ?float $hoy) => $visto !== null && $hoy !== null && abs($visto - $hoy) < 0.01;

        if (! $igual($c->vistoVerificado, $actual['verificado']) || ! $igual($c->vistoSinRevisar, $actual['sin_revisar']) || ! $igual($c->vistoSaldo, $actual['saldo'])) {
            throw new Invalida(Invalida::SITUACION_PAGO_CAMBIO, ['actual' => $actual]);
        }

        if ($this->escenario($pago, $this->condicion->cobraAlEntregar($orderId)) !== self::ESCENARIO_PAGO_EN_VALIDACION) {
            throw new Invalida(Invalida::PAGO_EN_VALIDACION_NO_APLICA, ['actual' => $actual]);
        }

        if (! $c->aceptaResponsabilidad) {
            throw new Invalida(Invalida::RESPONSABILIDAD_REQUERIDA);
        }

        $foto = $this->foto->dePedido($orderId);

        return ['pago' => $actual, 'total' => (float) ($foto['total'] ?? 0), 'pagos' => $foto['pagos']];
    }

    /**
     * E1: escribe la decision `pago_en_validacion` de UNA salida, en la misma transaccion que ya creo su Shipment (y su entrega en
     * la recogida). La foto viene de validarPagoEnValidacion() (misma transaccion, pedido bloqueado).
     */
    public function registrarPagoEnValidacion(Admin $actor, int $orderId, array $foto, int $shipmentId, ?int $entregaId): DisposicionCobro
    {
        $rol = DB::table('roles')->where('id', (int) $actor->role_id)->value('name');

        return DisposicionCobro::query()->create([
            'order_id' => $orderId,
            'tipo' => Tipo::PAGO_EN_VALIDACION->value,
            'motivo' => null,
            'saldo_referencia' => (float) $foto['pago']['saldo'],
            'sin_revisar_referencia' => (float) $foto['pago']['sin_revisar'],
            'total_referencia' => (float) $foto['total'],
            'verificado_referencia' => (float) $foto['pago']['verificado'],
            'pagos_referencia' => $foto['pagos'],
            'actor_admin_id' => (int) $actor->id,
            'actor_name_snapshot' => mb_substr((string) $actor->name, 0, 191),
            'rol_id' => $actor->role_id === null ? null : (int) $actor->role_id,
            'rol_snapshot' => $rol === null ? null : mb_substr((string) $rol, 0, 120),
            'responsabilidad_aceptada' => true,
            'shipment_id' => $shipmentId,
            'entrega_id' => $entregaId,
        ]);
    }

    /** E1: la columna de la foto existe donde se aplico la migracion 2026_12_07_100022 (en cache por proceso). */
    public static function pagoEnValidacionDisponible(): bool
    {
        static $disponible = null;

        return $disponible ??= self::activa() && Schema::hasColumn('bylopez_lg_disposiciones_cobro', 'pagos_referencia');
    }

    /** @param  array{sin_revisar: float, verificado: ?float, saldo: ?float}  $pago */
    private function escenario(array $pago, bool $contraEntrega): string
    {
        return match (true) {
            $pago['saldo'] === null => self::ESCENARIO_FUERA_CARTERA,
            $contraEntrega => self::ESCENARIO_CONTRA_ENTREGA,
            $pago['saldo'] > 0.001 => self::ESCENARIO_FALTA_DINERO,
            $pago['sin_revisar'] > 0.001 => self::ESCENARIO_PAGO_EN_VALIDACION,
            default => self::ESCENARIO_PAGADO,
        };
    }

    /** @throws Invalida */
    public function registrar(?Admin $actor, int $orderId, string $tipo, ?string $motivo): DisposicionCobro
    {
        $elegido = Tipo::tryFrom(trim($tipo)) ?? throw new Invalida(Invalida::DISPOSICION_COBRO_INVALIDA);

        // E1: «pago en validacion» no se decide suelto: nace con la salida misma (DespachoService), con su foto y su Shipment.
        if ($elegido === Tipo::PAGO_EN_VALIDACION) {
            throw new Invalida(Invalida::DISPOSICION_COBRO_INVALIDA);
        }
        $motivo = trim((string) $motivo);
        $motivo = $motivo === '' ? null : mb_substr($motivo, 0, 500);

        $permiso = $elegido === Tipo::CREDITO_AUTORIZADO ? AutorizacionLogistica::PERMISO_AUTORIZAR_CREDITO : AutorizacionLogistica::PERMISO_DESPACHAR;

        if (! $this->autorizacion->tienePermiso($actor, $permiso)) {
            throw new Invalida(Invalida::SIN_PERMISO);
        }

        if ($elegido === Tipo::CREDITO_AUTORIZADO && mb_strlen((string) $motivo) < self::MOTIVO_MINIMO) {
            throw new Invalida(Invalida::MOTIVO_CREDITO_REQUERIDO);
        }

        return DB::transaction(function () use ($actor, $orderId, $elegido, $motivo) {
            if (! DB::table('orders')->where('id', $orderId)->lockForUpdate()->exists()) {
                throw new Invalida(Invalida::PEDIDO_INEXISTENTE);
            }

            $s = $this->situacion($orderId, $actor);

            if (! $s['requiere']) {
                throw new Invalida(Invalida::DISPOSICION_NO_APLICA);
            }

            $pago = $this->condicion->pagoPendiente($orderId, true);

            // Cobrar al entregar con un pago reportado sin confirmar: el valor a cobrar es incierto (mismo criterio del despacho).
            if ($elegido === Tipo::COBRAR_AL_ENTREGAR && $pago['bloquea']) {
                throw new Invalida(Invalida::PAGO_PENDIENTE_CONFIRMAR, ['monto' => $pago['sin_revisar']]);
            }

            // Doble clic: la misma decision vigente no se repite.
            $vigente = $s['vigente'];

            if ($vigente !== null && $vigente['tipo'] === $elegido->value && $vigente['motivo'] === $motivo) {
                return DisposicionCobro::query()->findOrFail($vigente['id']);
            }

            return DisposicionCobro::query()->create([
                'order_id' => $orderId,
                'tipo' => $elegido->value,
                'motivo' => $motivo,
                'saldo_referencia' => (float) $pago['saldo'],
                'sin_revisar_referencia' => (float) $pago['sin_revisar'],
                'actor_admin_id' => (int) $actor->id,
                'actor_name_snapshot' => mb_substr((string) $actor->name, 0, 191),
            ]);
        });
    }

    /**
     * Para el despacho, DENTRO de su transaccion y con el pedido ya bloqueado: devuelve la decision vigente (o null si el pedido no
     * la necesita) y rechaza si falta o quedo vieja.
     *
     * @throws Invalida
     */
    public function exigirResuelta(int $orderId): ?DisposicionCobro
    {
        $s = $this->situacion($orderId);

        if (! $s['requiere']) {
            return null;
        }

        if ($s['vigente'] === null) {
            throw new Invalida(Invalida::DISPOSICION_COBRO_REQUERIDA, [
                'por_confirmar' => $s['por_confirmar'],
                'anterior' => $s['anterior']['tipo'] ?? null,
            ]);
        }

        return DisposicionCobro::query()->findOrFail($s['vigente']['id']);
    }

    /**
     * Entorno sin la migracion de F6 (2026_10_27_100019): la regla no se aplica y el despacho se comporta como antes. Asi el mismo
     * codigo no rompe una base que aun no la tiene; en produccion se despliega junto con la migracion. En cache por proceso.
     */
    public static function activa(): bool
    {
        static $activa = null;

        return $activa ??= Schema::hasTable('bylopez_lg_disposiciones_cobro');
    }

    /** @param  array{sin_revisar: float, saldo: ?float}  $pago */
    private function sigueVigente(DisposicionCobro $d, array $pago): bool
    {
        return abs((float) $d->saldo_referencia - (float) $pago['saldo']) < 0.01
            && abs((float) $d->sin_revisar_referencia - (float) $pago['sin_revisar']) < 0.01;
    }

    /** @return array<string, mixed> */
    private function fila(DisposicionCobro $d): array
    {
        return [
            'id' => (int) $d->id,
            'tipo' => $d->tipo->value,
            'motivo' => $d->motivo,
            'saldo_referencia' => round((float) $d->saldo_referencia, 2),
            'actor' => $d->actor_name_snapshot,
            'fecha' => $d->created_at?->toDateTimeString(),
        ];
    }
}
