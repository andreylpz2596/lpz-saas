<?php

namespace ByLopez\Logistica\Services\Conciliacion99;

use ByLopez\Logistica\Contracts\PagosPendientesDeConfirmar;
use ByLopez\Logistica\Exceptions\OperacionLogisticaInvalidaException;
use ByLopez\Logistica\Services\Cuentas\CobroReportadoService;
use ByLopez\Logistica\Services\Cuentas\CuentaResponsableGuia;
use ByLopez\Logistica\Services\Entregas\CobrarEntregaService;
use Illuminate\Support\Facades\DB;
use Webkul\User\Contracts\Admin;

/**
 * Revisión ADMINISTRATIVA de las propuestas de recaudo de 99 Envíos (doc 21, D1/D3). Aprobar = registrar el COBRO al cliente por el flujo
 * existente (CobrarEntregaService → Cartera, medio `contraentrega_recaudo`, vinculado a la guía). Con la cuenta del intermediario en cuenta
 * corriente, al confirmarse el pago nace el recaudo C6 en la cuenta de 99 (custodia): «Recaudado por 99 Envíos · pendiente de recepción».
 * No se registra dinero en el banco: eso solo ocurre al distribuir un retiro recibido (liquidación con efectivo).
 *
 * Concurrencia: la fila de la propuesta se bloquea (FOR UPDATE) y se reevalúa dentro de la transacción; dos administradores que aprueban
 * la misma propuesta producen UN solo cobro (el segundo ve «ya aprobada»). La clave de idempotencia del pago es la de la propuesta.
 */
class Propuestas99Service
{
    public function __construct(
        protected Acceso99 $acceso,
        protected Clasificador99 $clasificador,
        protected CobrarEntregaService $cobrar,
        protected CuentaResponsableGuia $responsable,
        protected PagosPendientesDeConfirmar $pagos,
    ) {}

    /**
     * Consecuencias económicas ANTES de confirmar (no escribe).
     *
     * @param  list<int>  $ids
     * @return array{filas: list<array<string,mixed>>, total: string, aprobables: int, excluidas: int}
     */
    public function vistaPrevia(array $ids, bool $lote): array
    {
        $filas = [];
        $total = 0;
        $aprobables = 0;

        foreach (DB::table('bylopez_lg_99_cartera')->whereIn('id', $ids ?: [0])->orderBy('id')->get() as $c) {
            $r = $this->clasificador->evaluar($c);
            $motivoExclusion = $this->motivoExclusion($c, $r, $lote);
            $saldo = $r['order_id'] ? $this->pagos->estado((int) $r['order_id'])['saldo'] : null;
            $importe = (int) Formato99::centavos($r['propuesta_importe']);

            if ($motivoExclusion === null) {
                $aprobables++;
                $total += $importe;
            }

            $filas[] = ['id' => (int) $c->id, 'numero_guia' => $c->numero_guia, 'order_id' => $r['order_id'], 'clasificacion' => $r['clasificacion'],
                'importe' => $r['propuesta_importe'], 'acreditado' => $r['acreditado'], 'diferencia' => $r['diferencia'],
                'saldo_antes' => $saldo === null ? null : Formato99::decimal((int) Formato99::centavos($saldo)),
                'saldo_despues' => $saldo === null || $motivoExclusion !== null ? null : Formato99::decimal(max(0, (int) Formato99::centavos($saldo) - $importe)),
                'excluida' => $motivoExclusion];
        }

        return ['filas' => $filas, 'total' => Formato99::decimal($total), 'aprobables' => $aprobables, 'excluidas' => count($filas) - $aprobables];
    }

    /** @return array{pago_id:int, confirmado:bool, importe:string} */
    public function aprobar(Admin $actor, int $carteraId, ?string $motivo = null, bool $lote = false): array
    {
        $this->acceso->exigirAdministrador($actor);
        $motivo = Formato99::texto($motivo, 500);

        return DB::transaction(function () use ($actor, $carteraId, $motivo, $lote) {
            $c = DB::table('bylopez_lg_99_cartera')->where('id', $carteraId)->lockForUpdate()->first();

            if ($c === null) {
                throw new Conciliacion99Exception('PROPUESTA_INEXISTENTE', 'La propuesta no existe.');
            }

            if ($c->propuesta_estado === 'aprobada') {
                throw new Conciliacion99Exception('PROPUESTA_YA_APROBADA', 'Esta propuesta ya fue aprobada (pago #'.$c->pago_id.'). No se registra otro cobro.');
            }

            if ($c->propuesta_estado === 'descartada') {
                throw new Conciliacion99Exception('PROPUESTA_DESCARTADA', 'La propuesta fue descartada. Reábrala antes de aprobarla.');
            }

            // Se reevalúa con los datos de ESTE momento (otro pago, una devolución o un cambio de tolerancia pudieron cambiarla).
            $r = $this->clasificador->evaluar($c);

            if (($excl = $this->motivoExclusion($c, $r, $lote)) !== null) {
                throw new Conciliacion99Exception('PROPUESTA_NO_APROBABLE', $excl);
            }

            if ($r['requiere_revision_individual'] && $motivo === null) {
                throw new Conciliacion99Exception('MOTIVO_REQUERIDO', 'Esta propuesta tiene diferencia: escriba el motivo de la aprobación.');
            }

            $guia = DB::table('bylopez_lg_guias')->where('id', $r['guia_id'])->first(['id', 'shipment_id', 'transportadora_codigo', 'liquida_cuenta_corriente', 'origen_guia']);

            // D3: sin cuenta corriente del intermediario el cobro no quedaría en custodia (parecería dinero recibido). Falla cerrado.
            if (! $this->responsable->liquida($guia)) {
                throw new Conciliacion99Exception('CUENTA_INTERMEDIARIO_INACTIVA', 'La cuenta de 99 Envíos no liquida por cuenta corriente. Actívela en Logística › Transportadoras antes de aprobar: así el cobro queda en custodia de 99 hasta el retiro.');
            }

            try {
                $res = $this->cobrar->cobrar(
                    $actor, (int) $guia->shipment_id, (string) $r['propuesta_importe'], CobroReportadoService::MEDIO,
                    'Recaudo 99 Envíos · guía '.$c->numero_guia, substr((string) ($c->fecha_consignacion ?? now()), 0, 10),
                    'c99-'.$c->id.'-'.substr((string) $c->huella_fuente, 0, 20),
                );
            } catch (OperacionLogisticaInvalidaException $e) {
                // Carrera real (Log28 C99-K05): otro cobro (manual o de otra fuente) cubrió el pedido entre la revisión y la aprobación.
                // Cartera lo rechaza con su bloqueo; aquí solo se traduce para quien aprueba. No queda nada registrado.
                throw new Conciliacion99Exception('COBRO_RECHAZADO_CARTERA', 'Cartera no aceptó el cobro: '.($e->detalles['causa'] ?? $e->getMessage())
                    .' Puede que otro pago haya cubierto el pedido mientras revisaba. Actualice la pantalla; no se registró nada.');
            }

            $pagoId = (int) $res['pago_id'];

            if ($pagoId <= 0) {
                throw new Conciliacion99Exception('COBRO_NO_REGISTRADO', (string) ($res['aviso'] ?? 'Cartera no registró el cobro.'));
            }

            DB::table('bylopez_lg_99_cartera')->where('id', $c->id)->update([
                'propuesta_estado' => 'aprobada', 'clasificacion' => $r['clasificacion'], 'pago_id' => $pagoId, 'propuesta_importe' => $r['propuesta_importe'],
                'diferencia' => $r['diferencia'], 'revisado_por_admin_id' => (int) $actor->id, 'revisado_en' => now(),
                'motivo_revision' => $motivo ?? ($lote ? 'Aprobación por lote' : 'Aprobación individual'), 'updated_at' => now(),
            ]);

            return ['pago_id' => $pagoId, 'confirmado' => (bool) ($res['confirmado'] ?? false), 'importe' => (string) $r['propuesta_importe']];
        });
    }

    /**
     * Lote: cada propuesta en su propia transacción. Las que exigen revisión individual o ya no son aprobables se omiten con su motivo.
     *
     * @param  list<int>  $ids
     * @return array{aprobadas: list<array<string,mixed>>, omitidas: list<array{id:int, motivo:string}>}
     */
    public function aprobarLote(Admin $actor, array $ids): array
    {
        $this->acceso->exigirAdministrador($actor);
        $out = ['aprobadas' => [], 'omitidas' => []];

        foreach (array_values(array_unique(array_map('intval', $ids))) as $id) {
            try {
                $out['aprobadas'][] = ['id' => $id] + $this->aprobar($actor, $id, null, true);
            } catch (Conciliacion99Exception $e) {
                $out['omitidas'][] = ['id' => $id, 'motivo' => $e->getMessage()];
            }
        }

        return $out;
    }

    public function descartar(Admin $actor, int $carteraId, ?string $motivo): void
    {
        $this->acceso->exigirAdministrador($actor);
        $motivo = Formato99::texto($motivo, 500) ?? throw new Conciliacion99Exception('MOTIVO_REQUERIDO', 'Escriba por qué se descarta la propuesta.');

        DB::transaction(function () use ($actor, $carteraId, $motivo) {
            $c = DB::table('bylopez_lg_99_cartera')->where('id', $carteraId)->lockForUpdate()->first();

            if ($c === null || $c->propuesta_estado !== 'pendiente') {
                throw new Conciliacion99Exception('PROPUESTA_NO_PENDIENTE', 'Solo se descarta una propuesta pendiente.');
            }

            DB::table('bylopez_lg_99_cartera')->where('id', $c->id)->update(['propuesta_estado' => 'descartada', 'revisado_por_admin_id' => (int) $actor->id,
                'revisado_en' => now(), 'motivo_revision' => $motivo, 'updated_at' => now()]);
        });
    }

    /** Corrección de un descarte (no de una aprobación: un cobro registrado se corrige en Cartera, con su reverso). */
    public function reabrir(Admin $actor, int $carteraId, ?string $motivo): ?string
    {
        $this->acceso->exigirAdministrador($actor);
        $motivo = Formato99::texto($motivo, 500) ?? throw new Conciliacion99Exception('MOTIVO_REQUERIDO', 'Escriba por qué se reabre la propuesta.');

        DB::transaction(function () use ($actor, $carteraId, $motivo) {
            $c = DB::table('bylopez_lg_99_cartera')->where('id', $carteraId)->lockForUpdate()->first();

            if ($c === null || $c->propuesta_estado !== 'descartada') {
                throw new Conciliacion99Exception('PROPUESTA_NO_DESCARTADA', 'Solo se reabre una propuesta descartada.');
            }

            DB::table('bylopez_lg_99_cartera')->where('id', $c->id)->update(['propuesta_estado' => 'sin_propuesta', 'revisado_por_admin_id' => (int) $actor->id,
                'revisado_en' => now(), 'motivo_revision' => 'Reabierta: '.$motivo, 'updated_at' => now()]);
        });

        return $this->clasificador->clasificar($carteraId);
    }

    protected function motivoExclusion(object $c, array $r, bool $lote): ?string
    {
        if ($c->propuesta_estado === 'aprobada') {
            return 'Ya aprobada.';
        }

        if ($c->propuesta_estado === 'descartada') {
            return 'Descartada por un administrador.';
        }

        if (! Clasificador99::aprobable($r)) {
            return (string) $r['motivo'];
        }

        if ($lote && $r['requiere_revision_individual']) {
            return 'Tiene diferencia fuera de la tolerancia (o el lote está deshabilitado): apruébela individualmente con motivo.';
        }

        return null;
    }
}
