<?php

namespace ByLopez\Logistica\Services\Conciliacion99;

use Illuminate\Support\Facades\DB;
use Webkul\User\Contracts\Admin;

/**
 * Tolerancias de diferencia económica por proveedor (doc 21, D2): en pesos y en porcentaje del importe aplicado. Una diferencia dentro de
 * la tolerancia NO se ajusta ni se clasifica como costo: solo permite aprobar la propuesta por lote. Configuración inicial segura: cero.
 * Cada cambio exige motivo y queda en el historial (antes/después, actor).
 */
class Tolerancias99Service
{
    /** @var array<string, ?object> */
    protected array $cache = [];

    public function actual(string $proveedor): ?object
    {
        return $this->cache[$proveedor] ??= DB::table('bylopez_lg_99_tolerancias')->where('proveedor', $proveedor)->first();
    }

    public function dentro(string $proveedor, int $diferenciaCentavos, int $baseCentavos): bool
    {
        $t = $this->actual($proveedor);

        if ($diferenciaCentavos === 0) {
            return true;
        }

        if ($t === null || ! $t->activo) {
            return false;
        }

        $pesos = (int) Formato99::centavos($t->pesos);
        $porcentaje = (int) floor($baseCentavos * (float) $t->porcentaje / 100);

        return abs($diferenciaCentavos) <= max($pesos, $porcentaje);
    }

    public function lotePermitido(string $proveedor): bool
    {
        return (bool) ($this->actual($proveedor)?->lote_permitido ?? false);
    }

    /** @param  array{pesos: mixed, porcentaje: mixed, lote_permitido?: mixed, activo?: mixed, motivo: mixed}  $datos */
    public function actualizar(Admin $actor, string $proveedor, array $datos): object
    {
        app(Acceso99::class)->exigirAdministrador($actor);
        $motivo = Formato99::texto($datos['motivo'] ?? null, 500);
        $pesos = Formato99::centavos($datos['pesos'] ?? null);
        $porcentaje = is_numeric($datos['porcentaje'] ?? null) ? round((float) $datos['porcentaje'], 3) : null;

        if ($motivo === null || $pesos === null || $pesos < 0 || $porcentaje === null || $porcentaje < 0 || $porcentaje > 100) {
            throw new Conciliacion99Exception('TOLERANCIA_INVALIDA', 'Indique pesos (≥ 0), porcentaje (0–100) y el motivo del cambio.');
        }

        return DB::transaction(function () use ($actor, $proveedor, $datos, $motivo, $pesos, $porcentaje) {
            $t = DB::table('bylopez_lg_99_tolerancias')->where('proveedor', $proveedor)->lockForUpdate()->first();
            $nuevo = ['pesos' => Formato99::decimal($pesos), 'porcentaje' => $porcentaje,
                'lote_permitido' => filter_var($datos['lote_permitido'] ?? true, FILTER_VALIDATE_BOOL), 'activo' => filter_var($datos['activo'] ?? true, FILTER_VALIDATE_BOOL)];

            if ($t === null) {
                $id = DB::table('bylopez_lg_99_tolerancias')->insertGetId(['proveedor' => $proveedor, 'actualizado_por_admin_id' => (int) $actor->id, 'created_at' => now(), 'updated_at' => now()] + $nuevo);
                $antes = null;
            } else {
                $id = (int) $t->id;
                $antes = ['pesos' => $t->pesos, 'porcentaje' => (float) $t->porcentaje, 'lote_permitido' => (bool) $t->lote_permitido, 'activo' => (bool) $t->activo];
                DB::table('bylopez_lg_99_tolerancias')->where('id', $id)->update($nuevo + ['actualizado_por_admin_id' => (int) $actor->id, 'updated_at' => now()]);
            }

            DB::table('bylopez_lg_99_tolerancia_historial')->insert(['tolerancia_id' => $id, 'antes' => $antes === null ? null : json_encode($antes),
                'despues' => json_encode($nuevo), 'motivo' => $motivo, 'actor_admin_id' => (int) $actor->id, 'created_at' => now()]);
            $this->cache = [];

            return DB::table('bylopez_lg_99_tolerancias')->where('id', $id)->first();
        });
    }
}
