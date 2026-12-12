<?php

namespace ByLopez\Logistica\Services\Posventa;

use ByLopez\Logistica\Contracts\GestionaCobroPedido;
use ByLopez\Logistica\Contracts\PedidoDeCambio;
use ByLopez\Logistica\Contracts\PosventaFinanciera;
use ByLopez\Logistica\DataObjects\ResultadoPosventa;
use ByLopez\Logistica\DataObjects\SolicitudRecogida;
use ByLopez\Logistica\Enums\EstadoPosventa;
use ByLopez\Logistica\Exceptions\OperacionLogisticaInvalidaException as Invalida;
use ByLopez\Logistica\Models\Posventa;
use ByLopez\Logistica\Models\PosventaEvento;
use ByLopez\Logistica\Models\PosventaSalida;
use ByLopez\Logistica\Services\Despachos\DespachoService;
use ByLopez\Logistica\Support\AutorizacionLogistica;
use Illuminate\Support\Facades\DB;
use Webkul\User\Contracts\Admin;

/**
 * POSVENTA · COMPLETAR UN CAMBIO: lo que sale de bodega y su dinero, DESPUES de recibir lo devuelto.
 *
 *   recibida ──▶ [A] pedido de cambio ──▶ [B] credito real aplicado ──▶ [C] cobro del saldo (opcional) ──▶ [D] entrega ──▶ completada
 *
 * NO es atomico y no se afirma que lo sea: la creacion del pedido de Bagisto hace su propio commit (no se puede envolver en la
 * transaccion de la posventa). Por eso cada paso es IDEMPOTENTE y el estado `recibida` es el punto de recuperacion: si algo falla a la
 * mitad, la posventa sigue `recibida` con su historial, y volver a completarla reanuda sin duplicar el pedido, el credito ni el cobro
 * (claves deterministas por posventa). Nunca se «adivina»: lo ya hecho se reconoce por su clave.
 *
 * CREDITO (D-PV-12): solo el credito REAL que genero ESTA posventa en SUS pedidos de origen, hacia su propio pedido de cambio y hasta
 * el total de ese pedido. Se calcula con el total del pedido de cambio (fijo una vez creado) y el tope guardado al recibir, no con el
 * saldo del momento: asi una reintentada aplica exactamente lo mismo. Un credito aplicado NO es dinero nuevo ni ingreso adicional.
 *
 * El pedido de cambio es tipo `cambio`: no comisiona. La comision de la venta original ya se ajusto al recibir (unidades netas).
 */
class CompletarCambioPosventaService
{
    public function __construct(
        protected AutorizacionLogistica $autorizacion,
        protected PedidoDeCambio $pedidos,
        protected PosventaFinanciera $financiera,
        protected GestionaCobroPedido $cobros,
        protected DespachoService $despachos,
    ) {}

    /**
     * @param  array{medio: string, monto?: string|float, referencia?: ?string, fecha?: ?string}|null  $cobro  cobro del saldo en el acto (Cartera)
     */
    public function completar(?Admin $actor, int $posventaId, ?array $cobro = null, bool $entregarAhora = false): ResultadoPosventa
    {
        if (! $this->autorizacion->tienePermiso($actor, AutorizacionLogistica::PERMISO_POSVENTA_REGISTRAR)) {
            throw new Invalida(Invalida::SIN_PERMISO);
        }

        $p = Posventa::query()->find($posventaId) ?? throw new Invalida(Invalida::POSVENTA_INEXISTENTE);

        if (! $p->esCambio()) {
            throw new Invalida(Invalida::POSVENTA_TIPO_INVALIDO, ['tipo' => $p->tipo]);
        }

        if (! in_array($p->estado, [EstadoPosventa::RECIBIDA, EstadoPosventa::COMPLETADA], true)) {
            throw new Invalida(Invalida::POSVENTA_ESTADO_INVALIDO, ['estado' => $p->estado->value]);
        }

        $salidas = PosventaSalida::query()->where('posventa_id', $p->id)->orderBy('product_id')->get()->pluck('cantidad', 'product_id')->map(fn ($c) => (int) $c)->all();

        // [A] Pedido de cambio: fuera de cualquier transaccion (Bagisto hace su commit). Idempotente por la clave de la posventa.
        if ($p->order_cambio_id === null) {
            $r = $this->pedidos->crear($actor, (int) $p->customer_id, $salidas, (string) $p->id);

            DB::transaction(function () use ($p, $r, $actor) {
                $fresca = Posventa::query()->lockForUpdate()->findOrFail($p->id);

                if ($fresca->order_cambio_id === null) {
                    $fresca->forceFill(['order_cambio_id' => $r['order_id']])->save();
                    $this->evento($fresca, 'pedido_cambio_creado', ['order_id' => $r['order_id'], 'pedido' => $r['increment_id'], 'total' => $r['total']], $actor);
                }
            });

            $p->refresh();
        }

        $destino = (int) $p->order_cambio_id;
        $totalCambio = round((float) DB::table('orders')->where('id', $destino)->value('base_grand_total'), 2);

        // [B] Credito real de ESTA posventa, pedido de origen por pedido de origen (id ascendente), sin pasar del total del cambio.
        $aplicado = $this->aplicarCredito($actor, $p, $destino, $totalCambio);

        // [C] Cobro del saldo en el acto, si se pidio (por Cartera: registrar + confirmar). Idempotente por posventa.
        $saldo = $this->financiera->situaciones([$destino])[$destino]['saldo'] ?? $totalCambio;
        $cobrado = 0.0;

        if ($cobro !== null && $saldo > 0) {
            $monto = min((float) ($cobro['monto'] ?? $saldo), $saldo);
            $this->cobros->cobrar($actor, $destino, number_format($monto, 2, '.', ''), (string) $cobro['medio'], $cobro['referencia'] ?? null, (string) ($cobro['fecha'] ?? now()->toDateString()), self::clave('cobro', $p->id, $destino), null, 'Cobro del cambio de posventa #'.$p->id);
            $cobrado = $monto;
            $saldo = $this->financiera->situaciones([$destino])[$destino]['saldo'] ?? 0.0;
        }

        // [D] Entrega en mostrador de la prenda nueva: solo con el saldo en 0 (las reglas de cobro al entregar siguen siendo las de Despachos).
        $entregado = false;

        if ($entregarAhora && $p->canal === Posventa::CANAL_MOSTRADOR && $saldo <= 0) {
            $this->despachos->entregarEnBodega($actor, new SolicitudRecogida($destino, self::clave('entrega', $p->id, $destino)));
            $entregado = true;
        }

        DB::transaction(function () use ($p, $actor, $destino, $totalCambio, $aplicado, $cobrado, $saldo, $entregado) {
            $fresca = Posventa::query()->lockForUpdate()->findOrFail($p->id);
            $financiero = (array) $fresca->financiero;
            $devuelto = (float) ($financiero['valor_devuelto'] ?? 0);
            $financiero['cambio'] = [
                'pedido_cambio_id' => $destino, 'total_cambio' => $totalCambio, 'credito_aplicado' => $aplicado, 'cobrado_en_el_acto' => $cobrado,
                'saldo_pendiente' => round($saldo, 2), 'diferencia_comercial' => round($totalCambio - $devuelto, 2), 'entregado' => $entregado,
            ];

            $fresca->forceFill(['estado' => EstadoPosventa::COMPLETADA, 'financiero' => $financiero])->save();
            $this->evento($fresca, 'cambio_completado', $financiero['cambio'], $actor);
        });

        return new ResultadoPosventa($p->refresh(), false);
    }

    /** @return float credito aplicado por esta posventa al pedido de cambio (total, ya incluyendo lo aplicado antes en una reintentada) */
    private function aplicarCredito(Admin $actor, Posventa $p, int $destino, float $totalCambio): float
    {
        $pedidos = (array) (($p->financiero ?? [])['pedidos'] ?? []);
        ksort($pedidos);
        $restante = $totalCambio;
        $aplicado = 0.0;

        foreach ($pedidos as $origenId => $c) {
            $tope = round(max(0.0, (float) ($c['credito_disponible'] ?? 0) - (float) ($c['credito_antes'] ?? 0)), 2);
            $monto = round(min($tope, $restante), 2);

            if ($monto <= 0) {
                continue;
            }

            $this->financiera->aplicarCreditoDePosventa(
                $actor, (int) $origenId, $destino, $monto, self::clave('credito', $p->id, (int) $origenId, $destino), $tope,
                'Cambio de posventa #'.$p->id,
            );

            $restante = round($restante - $monto, 2);
            $aplicado = round($aplicado + $monto, 2);
        }

        return $aplicado;
    }

    /**
     * Clave de idempotencia DETERMINISTA por posventa y paso (Cartera y D10 exigen 16–100 caracteres seguros). La misma posventa y el
     * mismo paso siempre producen la misma clave: asi una reintentada reconoce lo ya hecho y no lo repite.
     */
    private static function clave(string $paso, int ...$partes): string
    {
        return 'pv-'.$paso.'-'.substr(hash('sha256', $paso.':'.implode(':', $partes)), 0, 40);
    }

    private function evento(Posventa $p, string $tipo, array $detalle, Admin $actor): void
    {
        PosventaEvento::query()->create([
            'posventa_id' => $p->id, 'tipo' => $tipo, 'detalle' => $detalle,
            'actor_admin_id' => (int) $actor->id, 'actor_name_snapshot' => mb_substr((string) $actor->name, 0, 191),
        ]);
    }
}
