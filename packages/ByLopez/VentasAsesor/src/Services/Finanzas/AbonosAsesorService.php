<?php

namespace ByLopez\VentasAsesor\Services\Finanzas;

use ByLopez\VentasAsesor\Exceptions\FinanzasInvalidaException as Invalida;
use ByLopez\VentasAsesor\Models\Asesor;
use ByLopez\VentasAsesor\Models\AsesorAbono;
use ByLopez\VentasAsesor\Services\Comprobantes\ComprobanteFinancieroService;
use ByLopez\VentasAsesor\Support\AutorizacionVentasAsesor;
use ByLopez\VentasAsesor\Support\Finanzas\CatalogoFinanzas;
use ByLopez\VentasAsesor\Support\Finanzas\EntradaFinanzas;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Throwable;
use Webkul\User\Contracts\Admin;

/**
 * Doc. 38 — pagos (abonos) a una asesora: lo que se le paga por dia, quincena o mes, con su concepto y el mes al que
 * corresponde. Solo el administrador autorizado. Doble clic seguro (clave unica por formulario). Se anulan con motivo.
 *
 * Las comisiones que se pagan por «Comisiones › Liquidaciones» NO se registran aqui: ya estan en su libro y la cuenta del mes
 * las suma sola. El concepto «Comisión» de aqui es para comisiones pagadas por fuera de las liquidaciones.
 */
class AbonosAsesorService
{
    public function __construct(
        protected AutorizacionVentasAsesor $autorizacion,
        protected SoporteFinanzasService $soportes,
    ) {}

    /** @param  array<string, mixed>  $datos  clave, fecha_pago, periodo, concepto, valor, medio, referencia, nota */
    public function registrar(?Admin $actor, int $asesorAdminId, array $datos, ?UploadedFile $soporte = null): AsesorAbono
    {
        $this->exigirAdministrador($actor);

        if (! Asesor::query()->where('admin_id', $asesorAdminId)->exists()) {
            throw new Invalida(Invalida::NO_ENCONTRADO, 'La asesora no existe.');
        }

        $clave = EntradaFinanzas::clave($datos['clave'] ?? '');

        if ($previo = AsesorAbono::query()->where('idempotency_key', $clave)->first()) {
            if ((int) $previo->asesor_admin_id !== $asesorAdminId) {
                throw new Invalida(Invalida::DATOS_INVALIDOS, 'El formulario venció: recarga la página e inténtalo de nuevo.');
            }

            return $previo;
        }

        $valores = [
            'asesor_admin_id' => $asesorAdminId,
            'fecha_pago' => EntradaFinanzas::fecha($datos['fecha_pago'] ?? '', 'La fecha del pago')->toDateString(),
            'periodo' => EntradaFinanzas::periodoControlado($datos['periodo'] ?? '', 'El mes al que corresponde'),
            'concepto' => EntradaFinanzas::opcion($datos['concepto'] ?? '', CatalogoFinanzas::CONCEPTOS_ABONO, 'el concepto del pago'),
            'valor' => EntradaFinanzas::monto($datos['valor'] ?? '', 'el valor pagado'),
            'medio' => EntradaFinanzas::opcion($datos['medio'] ?? '', CatalogoFinanzas::MEDIOS, 'cómo se pagó'),
            'referencia' => EntradaFinanzas::texto($datos['referencia'] ?? '', 'la referencia', 120),
            'nota' => EntradaFinanzas::texto($datos['nota'] ?? '', 'la nota', 500),
            'estado' => AsesorAbono::VIGENTE,
            'idempotency_key' => $clave,
            'registrado_por_admin_id' => $actor?->id,
            'registrado_por_name_snapshot' => $actor ? mb_substr((string) $actor->name, 0, 191) : null,
        ];

        $sha = $this->soportes->huella($soporte);
        $archivo = $this->soportes->guardar($soporte, 'pagos-asesoras');

        try {
            // Registro global: el comprobante no puede respaldar otro movimiento (p. ej. el mismo pago ya registrado en Comisiones).
            return $this->soportes->conComprobante($sha, fn () => DB::transaction(function () use ($actor, $asesorAdminId, $valores, $archivo, $sha) {
                $this->soportes->exigirLibre($sha, ComprobanteFinancieroService::FIN_PAGO_ASESORA, $actor, ['asesor_admin_id' => $asesorAdminId]);
                $abono = AsesorAbono::query()->create($valores + ($archivo ?? []));
                $this->soportes->registrarHuella($sha, ComprobanteFinancieroService::FIN_PAGO_ASESORA, (int) $abono->id, $actor);

                return $abono;
            }));
        } catch (Throwable $e) {
            $this->soportes->descartar($archivo);

            // Doble envio simultaneo con la misma clave (tambien el que espero el cerrojo del mismo archivo): devuelve el que gano.
            if ($previo = AsesorAbono::query()->where('idempotency_key', $clave)->first()) {
                return $previo;
            }

            throw $e;
        }
    }

    public function anular(?Admin $actor, int $asesorAdminId, int $abonoId, mixed $motivo): AsesorAbono
    {
        $this->exigirAdministrador($actor);
        $texto = EntradaFinanzas::texto($motivo, 'el motivo de la anulación', 500, obligatorio: true, minimo: 5);

        $abono = DB::transaction(function () use ($actor, $asesorAdminId, $abonoId, $texto) {
            $abono = AsesorAbono::query()->whereKey($abonoId)->where('asesor_admin_id', $asesorAdminId)->lockForUpdate()->first();

            if ($abono === null) {
                throw new Invalida(Invalida::NO_ENCONTRADO, 'El pago no existe.');
            }

            if (! $abono->vigente()) {
                return $abono;
            }

            $abono->update([
                'estado' => AsesorAbono::ANULADO,
                'anulado_en' => now(),
                'anulado_por_admin_id' => $actor?->id,
                'anulado_por_name_snapshot' => $actor ? mb_substr((string) $actor->name, 0, 191) : null,
                'motivo_anulacion' => $texto,
            ]);

            return $abono;
        });

        // Ya anulado (fuera de la transaccion): su comprobante queda libre para registrarlo de nuevo con los datos correctos.
        $this->soportes->liberarAlAnular($actor, ComprobanteFinancieroService::FIN_PAGO_ASESORA, (int) $abono->id, $texto);

        return $abono;
    }

    private function exigirAdministrador(?Admin $actor): void
    {
        if (! $this->autorizacion->esAdministradorAutorizado($actor)) {
            throw new Invalida(Invalida::SIN_PERMISO, 'Solo el administrador registra pagos a las asesoras.');
        }
    }
}
