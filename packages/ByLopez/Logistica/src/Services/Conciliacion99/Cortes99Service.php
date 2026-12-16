<?php

namespace ByLopez\Logistica\Services\Conciliacion99;

use Illuminate\Support\Facades\DB;
use Webkul\User\Contracts\Admin;

/**
 * Cortes de conciliación de la cuenta de 99 Envíos (doc 21 §5), independientes de la fecha de los pedidos: suman los movimientos del
 * EXTRACTO entre dos instantes. Distinguen (D4): saldo reconstruido del extracto (inicial + entradas − salidas), disponible INFORMADO por
 * 99 y su diferencia. No se asume saldo inicial cero ni que un retiro deja la cuenta en cero: sin saldo inicial con soporte, el saldo
 * final queda sin calcular. Nunca se cuadra con ajustes.
 *
 * Estados: borrador → en_conciliacion → con_diferencias | conciliado → cerrado. Un corte cerrado NO se modifica: una corrección es un
 * corte nuevo que lo reemplaza (`reemplaza_a_id`) y todo cambio queda en `bylopez_lg_99_corte_eventos`. El saldo final de un corte cerrado
 * es el saldo inicial del siguiente (`saldo_inicial_fuente = corte_anterior`).
 */
class Cortes99Service
{
    public const ESTADOS = ['borrador', 'en_conciliacion', 'con_diferencias', 'conciliado', 'cerrado'];

    public function __construct(protected Acceso99 $acceso) {}

    /** @param  array{sucursal: mixed, desde: mixed, hasta: mixed, saldo_inicial?: mixed, saldo_inicial_fuente?: mixed, disponible_reportado?: mixed, retiro_id?: mixed, notas?: mixed, reemplaza_a_id?: mixed}  $datos */
    public function crear(Admin $actor, array $datos): object
    {
        $this->acceso->exigirAdministrador($actor);
        $sucursal = Formato99::texto($datos['sucursal'] ?? null, 40);
        $desde = Formato99::fecha($datos['desde'] ?? null);
        $hasta = Formato99::fecha($datos['hasta'] ?? null);

        if ($sucursal === null || $desde === null || $hasta === null || $hasta->lt($desde)) {
            throw new Conciliacion99Exception('CORTE_INVALIDO', 'Indique la sucursal y un rango de fechas válido (desde ≤ hasta).');
        }

        // Fechas sin hora: el corte cubre el día completo de «hasta».
        if (strlen(trim((string) $datos['hasta'])) <= 10) {
            $hasta = $hasta->endOfDay();
        }

        return DB::transaction(function () use ($actor, $datos, $sucursal, $desde, $hasta) {
            $reemplaza = null;

            if (! empty($datos['reemplaza_a_id'])) {
                $reemplaza = DB::table('bylopez_lg_99_cortes')->where('id', (int) $datos['reemplaza_a_id'])->lockForUpdate()->first();

                if ($reemplaza === null || $reemplaza->estado !== 'cerrado') {
                    throw new Conciliacion99Exception('REEMPLAZO_INVALIDO', 'Solo se corrige (reemplaza) un corte cerrado.');
                }
            }

            $anterior = DB::table('bylopez_lg_99_cortes')->where('sucursal', $sucursal)->where('estado', 'cerrado')->where('hasta', '<', $desde->format('Y-m-d H:i:s'))
                ->when($reemplaza, fn ($q) => $q->where('id', '<>', $reemplaza->id))
                ->whereNotIn('id', DB::table('bylopez_lg_99_cortes')->whereNotNull('reemplaza_a_id')->pluck('reemplaza_a_id')->all() ?: [0])
                ->orderByDesc('hasta')->first();

            [$saldoInicial, $fuente] = $this->saldoInicial($datos, $anterior);
            $id = DB::table('bylopez_lg_99_cortes')->insertGetId([
                'consecutivo' => $this->consecutivo(), 'proveedor' => Formato99::PROVEEDOR, 'sucursal' => $sucursal,
                'desde' => $desde->format('Y-m-d H:i:s'), 'hasta' => $hasta->format('Y-m-d H:i:s'),
                'corte_anterior_id' => $fuente === 'corte_anterior' ? $anterior->id : null, 'reemplaza_a_id' => $reemplaza?->id,
                'retiro_id' => empty($datos['retiro_id']) ? null : (int) $datos['retiro_id'],
                'saldo_inicial' => Formato99::decimal($saldoInicial), 'saldo_inicial_fuente' => $fuente,
                'disponible_reportado' => Formato99::decimal(Formato99::centavos($datos['disponible_reportado'] ?? null)),
                'notas' => Formato99::texto($datos['notas'] ?? null, 2000), 'estado' => 'borrador', 'creado_por_admin_id' => (int) $actor->id,
                'created_at' => now(), 'updated_at' => now(),
            ]);

            $this->evento($id, 'creado', null, ['saldo_inicial_fuente' => $fuente, 'reemplaza_a_id' => $reemplaza?->id], $actor, null);

            return $this->recalcular($actor, $id);
        });
    }

    /** Recalcula las sumas desde el extracto (solo si el corte no está cerrado). */
    public function recalcular(Admin $actor, int $corteId, array $cambios = []): object
    {
        $this->acceso->exigirAdministrador($actor);

        return DB::transaction(function () use ($actor, $corteId, $cambios) {
            $c = DB::table('bylopez_lg_99_cortes')->where('id', $corteId)->lockForUpdate()->first() ?? throw new Conciliacion99Exception('CORTE_INEXISTENTE', 'El corte no existe.');
            $this->exigirAbierto($c);

            if (array_key_exists('disponible_reportado', $cambios)) {
                $c->disponible_reportado = Formato99::decimal(Formato99::centavos($cambios['disponible_reportado']));
            }

            if (array_key_exists('saldo_inicial', $cambios) && $c->saldo_inicial_fuente !== 'corte_anterior') {
                $v = Formato99::centavos($cambios['saldo_inicial']);
                $c->saldo_inicial = Formato99::decimal($v);
                $c->saldo_inicial_fuente = $v === null ? 'desconocido' : 'manual_con_soporte';
            }

            $s = $this->sumas($c->sucursal, (string) $c->desde, (string) $c->hasta);
            $inicial = Formato99::centavos($c->saldo_inicial);
            $final = $inicial === null ? null : $inicial + $s['entradas'] - $s['salidas'];
            $reportado = Formato99::centavos($c->disponible_reportado);
            $nuevo = ['acreditaciones' => Formato99::decimal($s['acreditaciones']), 'devoluciones_descuentos' => Formato99::decimal($s['devoluciones_descuentos']),
                'retiros' => Formato99::decimal($s['retiros']), 'reintegros' => Formato99::decimal($s['reintegros']), 'otros' => Formato99::decimal($s['otros']),
                'movimientos' => $s['n'], 'saldo_inicial' => $c->saldo_inicial, 'saldo_inicial_fuente' => $c->saldo_inicial_fuente,
                'saldo_final_calculado' => Formato99::decimal($final), 'disponible_reportado' => $c->disponible_reportado,
                'diferencia' => $final === null || $reportado === null ? null : Formato99::decimal($reportado - $final)];

            DB::table('bylopez_lg_99_cortes')->where('id', $c->id)->update($nuevo + ['updated_at' => now()]);

            if ($cambios !== []) {
                $this->evento((int) $c->id, 'datos', ['saldo_inicial' => $c->saldo_inicial, 'disponible_reportado' => $c->disponible_reportado], $nuevo, $actor, Formato99::texto($cambios['motivo'] ?? null, 500));
            }

            return DB::table('bylopez_lg_99_cortes')->where('id', $c->id)->first();
        });
    }

    /** Avanza el estado: en_conciliacion → con_diferencias | conciliado (según la diferencia) y cierre. */
    public function cambiarEstado(Admin $actor, int $corteId, string $estado, ?string $motivo = null): object
    {
        $this->acceso->exigirAdministrador($actor);

        if (! in_array($estado, ['en_conciliacion', 'conciliado', 'con_diferencias', 'cerrado'], true)) {
            throw new Conciliacion99Exception('ESTADO_INVALIDO', 'Estado de corte no válido.');
        }

        return DB::transaction(function () use ($actor, $corteId, $estado, $motivo) {
            $c = DB::table('bylopez_lg_99_cortes')->where('id', $corteId)->lockForUpdate()->first() ?? throw new Conciliacion99Exception('CORTE_INEXISTENTE', 'El corte no existe.');
            $this->exigirAbierto($c);
            $dif = Formato99::centavos($c->diferencia);

            if ($estado === 'conciliado' && ($dif === null || $dif !== 0)) {
                throw new Conciliacion99Exception('CORTE_CON_DIFERENCIA', $dif === null
                    ? 'Sin saldo inicial con soporte o sin disponible informado no se puede declarar conciliado.'
                    : 'El corte tiene una diferencia de '.Formato99::decimal($dif).': márquelo «con diferencias» (no se ajusta para cuadrar).');
            }

            if ($estado === 'cerrado') {
                if (! in_array($c->estado, ['conciliado', 'con_diferencias'], true)) {
                    throw new Conciliacion99Exception('CIERRE_PREMATURO', 'Solo se cierra un corte conciliado o con diferencias documentadas.');
                }

                if ($c->estado === 'con_diferencias' && Formato99::texto($motivo, 500) === null) {
                    throw new Conciliacion99Exception('MOTIVO_REQUERIDO', 'Para cerrar con diferencias escriba la explicación (queda en el historial).');
                }
            }

            DB::table('bylopez_lg_99_cortes')->where('id', $c->id)->update(['estado' => $estado, 'updated_at' => now()]
                + ($estado === 'cerrado' ? ['cerrado_por_admin_id' => (int) $actor->id, 'cerrado_en' => now()] : []));
            $this->evento((int) $c->id, 'estado', ['estado' => $c->estado], ['estado' => $estado], $actor, $motivo);

            return DB::table('bylopez_lg_99_cortes')->where('id', $c->id)->first();
        });
    }

    /** @return array{acreditaciones:int, devoluciones_descuentos:int, retiros:int, reintegros:int, otros:int, entradas:int, salidas:int, n:int} */
    public function sumas(string $sucursal, string $desde, string $hasta): array
    {
        $filas = DB::table('bylopez_lg_99_movimientos')->where('sucursal', $sucursal)->whereBetween('fecha', [$desde, $hasta])
            ->groupBy('tipo', 'concepto_norm')->get(['tipo', 'concepto_norm', DB::raw('SUM(importe) AS s'), DB::raw('COUNT(*) AS n')]);
        $s = ['acreditaciones' => 0, 'devoluciones_descuentos' => 0, 'retiros' => 0, 'reintegros' => 0, 'otros' => 0, 'entradas' => 0, 'salidas' => 0, 'n' => 0];

        foreach ($filas as $f) {
            $v = (int) Formato99::centavos($f->s);
            $s['n'] += (int) $f->n;
            $s[$f->tipo === 'entrada' ? 'entradas' : 'salidas'] += $v;

            match (true) {
                $f->tipo === 'entrada' && $f->concepto_norm === 'preenvio_pagado' => $s['acreditaciones'] += $v,
                $f->tipo === 'entrada' && $f->concepto_norm === 'reintegro' => $s['reintegros'] += $v,
                $f->tipo === 'salida' && $f->concepto_norm === 'retiro' => $s['retiros'] += $v,
                $f->tipo === 'salida' && in_array($f->concepto_norm, ['devolucion', 'envio_sin_contrapago', 'ajuste'], true) => $s['devoluciones_descuentos'] += $v,
                default => $s['otros'] += ($f->tipo === 'entrada' ? $v : -$v),
            };
        }

        return $s;
    }

    /** @return array{0: ?int, 1: string} */
    protected function saldoInicial(array $datos, ?object $anterior): array
    {
        if ($anterior !== null && $anterior->saldo_final_calculado !== null && ($datos['saldo_inicial'] ?? null) === null) {
            return [(int) Formato99::centavos($anterior->saldo_final_calculado), 'corte_anterior'];
        }

        $v = Formato99::centavos($datos['saldo_inicial'] ?? null);

        return $v === null ? [null, 'desconocido'] : [$v, 'manual_con_soporte'];
    }

    protected function exigirAbierto(object $c): void
    {
        if ($c->estado === 'cerrado') {
            throw new Conciliacion99Exception('CORTE_CERRADO', 'El corte está cerrado y no se modifica. Para corregirlo cree un corte que lo reemplace.');
        }
    }

    protected function consecutivo(): string
    {
        $ultimo = DB::table('bylopez_lg_99_cortes')->lockForUpdate()->orderByDesc('id')->value('consecutivo');
        $n = $ultimo === null ? 1 : ((int) substr((string) $ultimo, 3)) + 1;

        return '99-'.str_pad((string) $n, 4, '0', STR_PAD_LEFT);
    }

    protected function evento(int $corteId, string $tipo, ?array $antes, ?array $despues, Admin $actor, ?string $motivo): void
    {
        DB::table('bylopez_lg_99_corte_eventos')->insert(['corte_id' => $corteId, 'tipo' => $tipo, 'antes' => $antes === null ? null : json_encode($antes),
            'despues' => $despues === null ? null : json_encode($despues), 'motivo' => Formato99::texto($motivo, 500), 'actor_admin_id' => (int) $actor->id, 'created_at' => now()]);
    }
}
