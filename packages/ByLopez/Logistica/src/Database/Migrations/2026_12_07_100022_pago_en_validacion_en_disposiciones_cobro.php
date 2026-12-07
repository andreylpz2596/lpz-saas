<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * E1 (2026-12-07): «Entregar con pago en validacion». Aditiva sobre la tabla de decisiones F6:
 *  - El CHECK de `tipo` admite `pago_en_validacion` (los dos valores anteriores siguen igual; ninguna fila cambia).
 *  - Foto financiera y responsable de ESA salida (todas nullable: las decisiones anteriores quedan como estaban):
 *    total, verificado (ya existian saldo y sin revisar), pagos involucrados (JSON), rol del actor, aceptacion expresa de la
 *    responsabilidad y el resultado (Shipment y, en la recogida, la entrega). Se escriben en la MISMA transaccion del despacho.
 *  - Coherencia: una decision `pago_en_validacion` siempre trae la aceptacion, los pagos y el Shipment.
 *
 * Reversion (down): solo si no hay decisiones `pago_en_validacion` (si las hay, se detiene sin tocar nada: borrar esas filas
 * borraria la trazabilidad de entregas reales). Quita las columnas y deja el CHECK original.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('bylopez_lg_disposiciones_cobro', function (Blueprint $table) {
            $table->decimal('total_referencia', 12, 4)->nullable()->after('sin_revisar_referencia');
            $table->decimal('verificado_referencia', 12, 4)->nullable()->after('total_referencia');
            $table->json('pagos_referencia')->nullable()->after('verificado_referencia');
            $table->unsignedInteger('rol_id')->nullable()->after('actor_name_snapshot');
            $table->string('rol_snapshot', 120)->nullable()->after('rol_id');
            $table->boolean('responsabilidad_aceptada')->nullable()->after('rol_snapshot');
            $table->unsignedInteger('shipment_id')->nullable()->after('responsabilidad_aceptada');
            $table->unsignedBigInteger('entrega_id')->nullable()->after('shipment_id');

            $table->index(['tipo', 'created_at'], 'bylgdc_tipo_fecha_idx');
            $table->foreign('shipment_id', 'bylgdc_shipment_fk')->references('id')->on('shipments')->restrictOnDelete();
            $table->foreign('entrega_id', 'bylgdc_entrega_fk')->references('id')->on('bylopez_lg_entregas')->restrictOnDelete();
        });

        DB::statement('ALTER TABLE bylopez_lg_disposiciones_cobro DROP CONSTRAINT bylgdc_tipo_chk');
        DB::statement("ALTER TABLE bylopez_lg_disposiciones_cobro ADD CONSTRAINT bylgdc_tipo_chk CHECK (tipo IN ('cobrar_al_entregar', 'credito_autorizado', 'pago_en_validacion'))");
        DB::statement("ALTER TABLE bylopez_lg_disposiciones_cobro ADD CONSTRAINT bylgdc_pev_chk CHECK (tipo <> 'pago_en_validacion' OR (responsabilidad_aceptada = 1 AND shipment_id IS NOT NULL AND pagos_referencia IS NOT NULL AND total_referencia IS NOT NULL AND verificado_referencia IS NOT NULL))");
    }

    public function down(): void
    {
        if (DB::table('bylopez_lg_disposiciones_cobro')->where('tipo', 'pago_en_validacion')->exists()) {
            throw new RuntimeException('Hay decisiones «pago_en_validacion» registradas: la reversion se detiene para no perder la trazabilidad de esas entregas.');
        }

        DB::statement('ALTER TABLE bylopez_lg_disposiciones_cobro DROP CONSTRAINT bylgdc_pev_chk');
        DB::statement('ALTER TABLE bylopez_lg_disposiciones_cobro DROP CONSTRAINT bylgdc_tipo_chk');
        DB::statement("ALTER TABLE bylopez_lg_disposiciones_cobro ADD CONSTRAINT bylgdc_tipo_chk CHECK (tipo IN ('cobrar_al_entregar', 'credito_autorizado'))");

        Schema::table('bylopez_lg_disposiciones_cobro', function (Blueprint $table) {
            $table->dropForeign('bylgdc_shipment_fk');
            $table->dropForeign('bylgdc_entrega_fk');
            $table->dropIndex('bylgdc_tipo_fecha_idx');
            $table->dropColumn(['total_referencia', 'verificado_referencia', 'pagos_referencia', 'rol_id', 'rol_snapshot', 'responsabilidad_aceptada', 'shipment_id', 'entrega_id']);
        });
    }
};
