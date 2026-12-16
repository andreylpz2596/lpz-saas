<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/*
| Reverso de una distribución 99 (Cargues doc 21 §10): la fila de reverso repite (liquidacion_id, movimiento_id) de la fila que
| anula, y el único C6 `bylcn_liq_mov_unique` lo impedía. Se reemplaza por uno que incluye `es_reverso` (columna generada): sigue
| habiendo a lo sumo UNA fila normal (propuesta o manual) por par —la regla C6 de siempre— y a lo sumo UNA de reverso.
*/
return new class extends Migration
{
    public function up(): void
    {
        DB::statement("ALTER TABLE bylopez_lg_conciliaciones_movimiento ADD COLUMN es_reverso TINYINT(1) AS (IF(origen = 'reverso', 1, 0)) PERSISTENT AFTER origen");
        // Primero el nuevo (cubre la FK de liquidacion_id), después se retira el anterior.
        DB::statement('ALTER TABLE bylopez_lg_conciliaciones_movimiento ADD UNIQUE KEY bylcn_liq_mov_rev_unique (liquidacion_id, movimiento_id, es_reverso)');
        DB::statement('ALTER TABLE bylopez_lg_conciliaciones_movimiento DROP INDEX bylcn_liq_mov_unique');
    }

    public function down(): void
    {
        if (DB::table('bylopez_lg_conciliaciones_movimiento')->where('origen', 'reverso')->exists()) {
            throw new RuntimeException('Hay reversos de distribuciones 99: no se restablece el único C6 para no destruir evidencia (doc 21 §11).');
        }

        DB::statement('ALTER TABLE bylopez_lg_conciliaciones_movimiento ADD UNIQUE KEY bylcn_liq_mov_unique (liquidacion_id, movimiento_id)');
        DB::statement('ALTER TABLE bylopez_lg_conciliaciones_movimiento DROP INDEX bylcn_liq_mov_rev_unique');
        DB::statement('ALTER TABLE bylopez_lg_conciliaciones_movimiento DROP COLUMN es_reverso');
    }
};
