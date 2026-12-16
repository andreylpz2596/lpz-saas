<?php

namespace ByLopez\Logistica\Services\Conciliacion99;

use Illuminate\Support\Facades\DB;
use Webkul\User\Contracts\Admin;

/**
 * Vínculo MANUAL de una guía de la cartera de 99 con una guía de ByLopez (doc 21 §10, decisión 2026-12-16): solo administrador, con
 * evidencia y motivo obligatorios, con historial (`bylopez_lg_99_vinculos`) y reversible mientras el cobro no esté aprobado. Nunca se
 * propone ni se crea por teléfono, nombre o valor. Tras vincular, la guía se reclasifica con las mismas reglas que una guía exacta.
 */
class Vinculos99Service
{
    public function __construct(protected Acceso99 $acceso, protected Clasificador99 $clasificador) {}

    public function vincular(Admin $actor, int $carteraId, mixed $guiaRef, ?string $motivo, ?string $evidencia): ?string
    {
        $this->acceso->exigirAdministrador($actor);
        [$motivo, $evidencia] = $this->exigir($motivo, $evidencia);

        DB::transaction(function () use ($actor, $carteraId, $guiaRef, $motivo, $evidencia) {
            $c = $this->fila($carteraId);

            if ($c->guia_id !== null && $c->vinculo_manual_guia_id === null && $c->clasificacion !== 'guia_ambigua') {
                throw new Conciliacion99Exception('YA_VINCULADA', 'La guía ya está vinculada por su número exacto.');
            }

            $guia = $this->guia($guiaRef);
            $otra = DB::table('bylopez_lg_99_cartera')->where('id', '<>', $c->id)
                ->where(fn ($q) => $q->where('vinculo_manual_guia_id', $guia->id)->orWhere(fn ($s) => $s->where('guia_id', $guia->id)->where('propuesta_estado', 'aprobada')))->value('numero_guia');

            if ($otra !== null) {
                throw new Conciliacion99Exception('GUIA_YA_USADA', 'Esa guía de ByLopez ya está ligada a la guía de 99 '.$otra.'. Una guía de ByLopez se concilia una sola vez.');
            }

            DB::table('bylopez_lg_99_cartera')->where('id', $c->id)->update(['vinculo_manual_guia_id' => $guia->id, 'updated_at' => now()]);
            DB::table('bylopez_lg_99_vinculos')->insert(['cartera_id' => $c->id, 'accion' => 'vincular', 'guia_id' => $guia->id, 'motivo' => $motivo,
                'evidencia' => $evidencia, 'actor_admin_id' => (int) $actor->id, 'created_at' => now()]);
        });

        return $this->clasificador->clasificar($carteraId);
    }

    public function desvincular(Admin $actor, int $carteraId, ?string $motivo): ?string
    {
        $this->acceso->exigirAdministrador($actor);
        $motivo = Formato99::texto($motivo, 500) ?? throw new Conciliacion99Exception('MOTIVO_REQUERIDO', 'Escriba por qué se quita el vínculo.');

        DB::transaction(function () use ($actor, $carteraId, $motivo) {
            $c = $this->fila($carteraId);

            if ($c->vinculo_manual_guia_id === null) {
                throw new Conciliacion99Exception('SIN_VINCULO_MANUAL', 'La guía no tiene un vínculo manual.');
            }

            DB::table('bylopez_lg_99_cartera')->where('id', $c->id)->update(['vinculo_manual_guia_id' => null, 'updated_at' => now()]);
            DB::table('bylopez_lg_99_vinculos')->insert(['cartera_id' => $c->id, 'accion' => 'desvincular', 'guia_id' => $c->vinculo_manual_guia_id, 'motivo' => $motivo,
                'evidencia' => '—', 'actor_admin_id' => (int) $actor->id, 'created_at' => now()]);
        });

        return $this->clasificador->clasificar($carteraId);
    }

    public function historial(int $carteraId): array
    {
        return DB::table('bylopez_lg_99_vinculos as v')->leftJoin('bylopez_lg_guias as g', 'g.id', '=', 'v.guia_id')->leftJoin('admins as a', 'a.id', '=', 'v.actor_admin_id')
            ->where('v.cartera_id', $carteraId)->orderBy('v.id')->get(['v.*', 'g.numero_guia', 'a.name as admin'])->all();
    }

    private function fila(int $carteraId): object
    {
        $c = DB::table('bylopez_lg_99_cartera')->where('id', $carteraId)->lockForUpdate()->first() ?? throw new Conciliacion99Exception('PROPUESTA_INEXISTENTE', 'La guía no existe en la cartera de 99.');

        if (in_array($c->propuesta_estado, ['aprobada'], true)) {
            throw new Conciliacion99Exception('PROPUESTA_YA_APROBADA', 'El cobro de esta guía ya fue aprobado: el vínculo no se cambia (corrija el cobro en Cartera).');
        }

        return $c;
    }

    private function guia(mixed $ref): object
    {
        $ref = trim((string) $ref);
        $q = DB::table('bylopez_lg_guias');
        $guias = ctype_digit($ref) && strlen($ref) < 9 ? $q->where('id', (int) $ref)->get() : $q->where('numero_guia', Formato99::guia($ref) ?? $ref)->get();

        if ($guias->count() !== 1) {
            throw new Conciliacion99Exception('GUIA_BYLOPEZ_INVALIDA', $guias->isEmpty() ? 'No existe esa guía en ByLopez.' : 'Ese número corresponde a varias guías de ByLopez: use el id de la guía.');
        }

        return $guias[0];
    }

    /** @return array{0:string,1:string} */
    private function exigir(?string $motivo, ?string $evidencia): array
    {
        $motivo = Formato99::texto($motivo, 500) ?? throw new Conciliacion99Exception('MOTIVO_REQUERIDO', 'Escriba el motivo del vínculo.');
        $evidencia = Formato99::texto($evidencia, 255) ?? throw new Conciliacion99Exception('EVIDENCIA_REQUERIDA', 'Indique la evidencia del vínculo (soporte de 99, rótulo, conversación…).');

        return [$motivo, $evidencia];
    }
}
