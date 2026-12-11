<?php

namespace ByLopez\Logistica\Services\Posventa;

use ByLopez\Logistica\Contracts\PosventaFinanciera;
use ByLopez\Logistica\Enums\EstadoPosventa;
use ByLopez\Logistica\Exceptions\OperacionLogisticaInvalidaException as Invalida;
use ByLopez\Logistica\Models\Posventa;
use ByLopez\Logistica\Models\PosventaEvento;
use ByLopez\Logistica\Models\PosventaLinea;
use ByLopez\Logistica\Support\AutorizacionLogistica;
use Illuminate\Support\Facades\DB;
use Webkul\User\Contracts\Admin;

/**
 * POSVENTA · DECISIONES ADMINISTRATIVAS: aprobar o rechazar una excepcion, anular con motivo y regularizar lo fiscal.
 *
 * Bodega registra; solo `logistica.posventa.aprobar` decide una excepcion (fuera de plazo, garantia, retracto, error de despacho): ni
 * siquiera quien la registro puede aprobarse a si mismo sin ese permiso. Anular es una accion administrativa con motivo y solo mientras
 * nada haya consumido su efecto: una posventa con mercancia ya reingresada al stock vendible, con credito aplicado o reembolsado, o con
 * un pedido de cambio que ya salio, NO se anula (se corrige con otra operacion), igual que una recepcion C5.
 */
class DecidirPosventaService
{
    public function __construct(
        protected AutorizacionLogistica $autorizacion,
        protected PosventaFinanciera $financiera,
    ) {}

    public function aprobar(?Admin $actor, int $posventaId, ?string $motivo = null): Posventa
    {
        return $this->decidir($actor, $posventaId, EstadoPosventa::PENDIENTE_RECEPCION, $motivo, false);
    }

    public function rechazar(?Admin $actor, int $posventaId, ?string $motivo): Posventa
    {
        return $this->decidir($actor, $posventaId, EstadoPosventa::RECHAZADA, $motivo, true);
    }

    public function anular(?Admin $actor, int $posventaId, ?string $motivo): Posventa
    {
        if (! $this->autorizacion->tienePermiso($actor, AutorizacionLogistica::PERMISO_POSVENTA_ANULAR)) {
            throw new Invalida(Invalida::SIN_PERMISO);
        }

        $motivo = $this->texto($motivo) ?? throw new Invalida(Invalida::MOTIVO_REQUERIDO);

        return DB::transaction(function () use ($actor, $posventaId, $motivo) {
            $p = Posventa::query()->lockForUpdate()->find($posventaId) ?? throw new Invalida(Invalida::POSVENTA_INEXISTENTE);

            if (! in_array($p->estado->value, [...EstadoPosventa::vivos()], true)) {
                throw new Invalida(Invalida::POSVENTA_ESTADO_INVALIDO, ['estado' => $p->estado->value]);
            }

            $lineas = PosventaLinea::query()->where('posventa_id', $p->id)->lockForUpdate()->get();
            $orderIds = $lineas->pluck('order_id')->unique()->values()->all();

            if (in_array($p->estado->value, EstadoPosventa::conEfecto(), true)) {
                if ($lineas->contains(fn ($l) => $l->reingreso_estado === PosventaLinea::REINGRESADO)) {
                    throw new Invalida(Invalida::POSVENTA_NO_ANULABLE, ['motivo' => 'mercancia_reingresada']);
                }

                // Credito ya aplicado o reembolsado en alguno de los pedidos de origen: anular dejaria ese consumo sin respaldo.
                foreach ($this->financiera->situaciones($orderIds, true) as $s) {
                    if ($s['credito']['usado'] > 0) {
                        throw new Invalida(Invalida::POSVENTA_NO_ANULABLE, ['motivo' => 'credito_consumido', 'pedido' => $s['increment_id']]);
                    }
                }
            }

            if ($p->order_cambio_id !== null) {
                throw new Invalida(Invalida::POSVENTA_NO_ANULABLE, ['motivo' => 'pedido_de_cambio_creado', 'pedido' => (int) $p->order_cambio_id]);
            }

            $p->forceFill([
                'estado' => EstadoPosventa::ANULADA, 'motivo_anulacion' => $motivo, 'anulada_en' => now(),
                'anulada_por_admin_id' => (int) $actor->id, 'anulada_por_name_snapshot' => mb_substr((string) $actor->name, 0, 191),
            ])->save();

            $this->evento($p, 'anulada', ['motivo' => $motivo], $actor);
            // El estado `anulada` saca la posventa del «devuelto» de Cartera y de las unidades netas de comisiones.
            $this->financiera->reevaluarComisiones($orderIds, 'posventa');

            return $p->refresh();
        });
    }

    /** Marca como regularizado lo fiscal (la nota credito o el ajuste se gestionaron FUERA del aplicativo). Nunca se hace sola. */
    public function regularizarFiscal(?Admin $actor, int $posventaId, ?string $nota): Posventa
    {
        if (! $this->autorizacion->tienePermiso($actor, AutorizacionLogistica::PERMISO_POSVENTA_APROBAR)) {
            throw new Invalida(Invalida::SIN_PERMISO);
        }

        $nota = $this->texto($nota) ?? throw new Invalida(Invalida::MOTIVO_REQUERIDO);

        return DB::transaction(function () use ($actor, $posventaId, $nota) {
            $p = Posventa::query()->lockForUpdate()->find($posventaId) ?? throw new Invalida(Invalida::POSVENTA_INEXISTENTE);

            if ($p->revision_fiscal !== 'pendiente_revision') {
                throw new Invalida(Invalida::POSVENTA_ESTADO_INVALIDO, ['revision_fiscal' => $p->revision_fiscal]);
            }

            $p->forceFill(['revision_fiscal' => 'regularizada', 'nota_fiscal' => $nota])->save();
            $this->evento($p, 'fiscal_regularizada', ['nota' => $nota], $actor);

            return $p->refresh();
        });
    }

    private function decidir(?Admin $actor, int $posventaId, EstadoPosventa $destino, ?string $motivo, bool $motivoObligatorio): Posventa
    {
        if (! $this->autorizacion->tienePermiso($actor, AutorizacionLogistica::PERMISO_POSVENTA_APROBAR)) {
            throw new Invalida(Invalida::SIN_PERMISO);
        }

        $motivo = $this->texto($motivo);

        if ($motivoObligatorio && $motivo === null) {
            throw new Invalida(Invalida::MOTIVO_REQUERIDO);
        }

        return DB::transaction(function () use ($actor, $posventaId, $destino, $motivo) {
            $p = Posventa::query()->lockForUpdate()->find($posventaId) ?? throw new Invalida(Invalida::POSVENTA_INEXISTENTE);

            if ($p->estado !== EstadoPosventa::PENDIENTE_APROBACION) {
                throw new Invalida(Invalida::POSVENTA_ESTADO_INVALIDO, ['estado' => $p->estado->value]);
            }

            $p->forceFill([
                'estado' => $destino, 'decidida_por_admin_id' => (int) $actor->id,
                'decidida_por_name_snapshot' => mb_substr((string) $actor->name, 0, 191), 'decidida_en' => now(), 'motivo_decision' => $motivo,
            ])->save();

            $this->evento($p, $destino === EstadoPosventa::RECHAZADA ? 'rechazada' : 'aprobada', ['motivo' => $motivo], $actor);

            return $p->refresh();
        });
    }

    private function evento(Posventa $p, string $tipo, array $detalle, Admin $actor): void
    {
        PosventaEvento::query()->create([
            'posventa_id' => $p->id, 'tipo' => $tipo, 'detalle' => $detalle,
            'actor_admin_id' => (int) $actor->id, 'actor_name_snapshot' => mb_substr((string) $actor->name, 0, 191),
        ]);
    }

    private function texto(?string $valor): ?string
    {
        $valor = trim((string) $valor);

        return $valor === '' ? null : mb_substr($valor, 0, 500);
    }
}
