<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
| Conciliación 99 Envíos — segunda migración (Cargues doc 21 §10). ADITIVA:
|  - `bylopez_lg_99_diferencias`: diferencia JUSTIFICADA de una guía aprobada (acreditado − aplicado), con categoría, motivo, evidencia,
|    actor y fecha. Su efecto contable es UN movimiento `ajuste` de la cuenta del intermediario ligado a la guía; el reverso es otro
|    movimiento (nunca se borra ni se edita el primero).
|  - `bylopez_lg_99_vinculos`: historial de vínculos MANUALES guía 99 ↔ guía ByLopez (evidencia + motivo); nunca automáticos.
|  - Reverso de una distribución confirmada: columnas en `bylopez_lg_99_retiro_liquidaciones` y filas NEGATIVAS de conciliación C6 con
|    origen `reverso` (el CHECK de C6 se amplía SOLO para ese origen; las filas propuesta/manual siguen exigiendo importes ≥ 0).
|  - Comisión del retiro como crédito trazable: `bylopez_lg_99_retiros.comision_movimiento_id`.
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('bylopez_lg_99_diferencias', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('cartera_id');
            $t->unsignedBigInteger('guia_id');
            $t->unsignedInteger('order_id')->nullable();
            $t->decimal('importe', 14, 2);
            $t->string('categoria', 40);
            $t->string('motivo', 500);
            $t->string('evidencia', 255)->nullable();
            $t->unsignedBigInteger('movimiento_id')->nullable();
            $t->string('estado', 20)->default('activa');
            $t->unsignedInteger('actor_admin_id');
            $t->unsignedBigInteger('reverso_movimiento_id')->nullable();
            $t->string('motivo_reverso', 500)->nullable();
            $t->unsignedInteger('reversada_por_admin_id')->nullable();
            $t->dateTime('reversada_en')->nullable();
            $t->timestamps();
            $t->index(['cartera_id', 'estado']);
            $t->index(['order_id']);
        });
        DB::statement("ALTER TABLE bylopez_lg_99_diferencias ADD CONSTRAINT lg99dif_estado_chk CHECK (estado IN ('activa', 'reversada'))");
        DB::statement('ALTER TABLE bylopez_lg_99_diferencias ADD CONSTRAINT lg99dif_importe_chk CHECK (importe <> 0)');

        Schema::create('bylopez_lg_99_vinculos', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('cartera_id');
            $t->string('accion', 20);
            $t->unsignedBigInteger('guia_id')->nullable();
            $t->string('motivo', 500);
            $t->string('evidencia', 255);
            $t->unsignedInteger('actor_admin_id');
            $t->dateTime('created_at');
            $t->index(['cartera_id']);
        });
        DB::statement("ALTER TABLE bylopez_lg_99_vinculos ADD CONSTRAINT lg99vin_accion_chk CHECK (accion IN ('vincular', 'desvincular'))");

        Schema::table('bylopez_lg_99_cartera', function (Blueprint $t) {
            $t->unsignedBigInteger('vinculo_manual_guia_id')->nullable()->after('guia_id');
        });

        Schema::table('bylopez_lg_99_retiro_liquidaciones', function (Blueprint $t) {
            $t->dateTime('reversada_en')->nullable();
            $t->unsignedInteger('reversada_por_admin_id')->nullable();
            $t->string('motivo_reverso', 500)->nullable();
            $t->unsignedBigInteger('reverso_movimiento_id')->nullable();
        });

        Schema::table('bylopez_lg_99_retiros', function (Blueprint $t) {
            $t->unsignedBigInteger('comision_movimiento_id')->nullable();
        });

        // C6: filas de conciliación negativas SOLO con origen `reverso` (deshacen exactamente una conciliación anterior; los lectores
        // suman efectivo + compensado y quedan netos sin cambios de código).
        DB::statement('ALTER TABLE bylopez_lg_conciliaciones_movimiento DROP CONSTRAINT bylcn_montos_chk');
        DB::statement('ALTER TABLE bylopez_lg_conciliaciones_movimiento DROP CONSTRAINT bylcn_origen_chk');
        DB::statement("ALTER TABLE bylopez_lg_conciliaciones_movimiento ADD CONSTRAINT bylcn_origen_chk CHECK (origen IN ('propuesta', 'manual', 'reverso'))");
        DB::statement("ALTER TABLE bylopez_lg_conciliaciones_movimiento ADD CONSTRAINT bylcn_montos_chk CHECK (
            (origen <> 'reverso' AND efectivo >= 0 AND compensado >= 0 AND efectivo + compensado > 0)
            OR (origen = 'reverso' AND efectivo <= 0 AND compensado <= 0 AND efectivo + compensado < 0))");
    }

    /**
     * Solo revierte si NO hay evidencia financiera de esta fase (justificaciones, vínculos manuales, reversos). Con evidencia, falla:
     * la reversa segura está documentada en doc 21 §11 (desactivar, no borrar).
     */
    public function down(): void
    {
        $evidencia = DB::table('bylopez_lg_99_diferencias')->count() + DB::table('bylopez_lg_99_vinculos')->count()
            + DB::table('bylopez_lg_conciliaciones_movimiento')->where('origen', 'reverso')->count()
            + DB::table('bylopez_lg_99_retiros')->whereNotNull('comision_movimiento_id')->count();

        if ($evidencia > 0) {
            throw new RuntimeException('Hay '.$evidencia.' registros financieros de la conciliación 99 (justificaciones, vínculos, reversos o comisiones de retiro). No se revierte para no destruir evidencia: ver doc 21 §11.');
        }

        DB::statement('ALTER TABLE bylopez_lg_conciliaciones_movimiento DROP CONSTRAINT bylcn_montos_chk');
        DB::statement('ALTER TABLE bylopez_lg_conciliaciones_movimiento DROP CONSTRAINT bylcn_origen_chk');
        DB::statement("ALTER TABLE bylopez_lg_conciliaciones_movimiento ADD CONSTRAINT bylcn_origen_chk CHECK (origen IN ('propuesta', 'manual'))");
        DB::statement('ALTER TABLE bylopez_lg_conciliaciones_movimiento ADD CONSTRAINT bylcn_montos_chk CHECK (efectivo >= 0 AND compensado >= 0 AND efectivo + compensado > 0)');

        Schema::table('bylopez_lg_99_retiros', fn (Blueprint $t) => $t->dropColumn('comision_movimiento_id'));
        Schema::table('bylopez_lg_99_retiro_liquidaciones', fn (Blueprint $t) => $t->dropColumn(['reversada_en', 'reversada_por_admin_id', 'motivo_reverso', 'reverso_movimiento_id']));
        Schema::table('bylopez_lg_99_cartera', fn (Blueprint $t) => $t->dropColumn('vinculo_manual_guia_id'));
        Schema::dropIfExists('bylopez_lg_99_vinculos');
        Schema::dropIfExists('bylopez_lg_99_diferencias');
    }
};
