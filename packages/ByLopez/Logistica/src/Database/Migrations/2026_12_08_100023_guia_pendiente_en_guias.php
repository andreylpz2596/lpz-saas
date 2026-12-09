<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * E3/E4 (2026-12-08): despachar con GUIA PENDIENTE y agregarla despues. Regla de Camilo: cuando la guia la genera la
 * transportadora (no 99 Envios), el paquete sale igual y el numero se agrega cuando la transportadora lo remite.
 *
 *  - `bylopez_lg_guias.numero_guia` admite NULL SOLO mientras la guia esta `pendiente` (CHECK de coherencia). El UNIQUE
 *    (transportadora, numero) sigue igual: varios NULL no chocan y los numeros reales siguen siendo unicos.
 *  - `estado_guia`: `registrada` (todas las existentes; ninguna fila cambia) o `pendiente`. Una pendiente siempre es de
 *    origen `directa_transportadora` (la genera la transportadora; nunca 99 Envios ni guia interna).
 *  - Quien y cuando agrego la guia (`guia_registrada_*`): nullable; las guias anteriores quedan como estaban.
 *  - `bylopez_lg_guia_correcciones`: la incorporacion del numero queda en el MISMO historial (`tipo = incorporacion`, numero
 *    anterior NULL). Si al llegar la guia el flete era otro, el ajuste queda en `flete_anterior`/`flete_nuevo`.
 *
 * Reversion (down): solo si no hay guias pendientes ni incorporaciones (si las hay, se detiene sin tocar nada).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('bylopez_lg_guias', function (Blueprint $table) {
            $table->string('numero_guia', 100)->nullable()->change();
            $table->string('estado_guia', 20)->default('registrada')->after('numero_guia');
            $table->timestamp('guia_registrada_en')->nullable()->after('estado_guia');
            $table->unsignedInteger('guia_registrada_por_admin_id')->nullable()->after('guia_registrada_en');
            $table->string('guia_registrada_por_name_snapshot', 191)->nullable()->after('guia_registrada_por_admin_id');

            $table->index(['estado_guia', 'created_at'], 'bylgg_estado_guia_idx');
        });

        DB::statement("ALTER TABLE bylopez_lg_guias ADD CONSTRAINT bylgg_estado_guia_chk CHECK (estado_guia IN ('registrada', 'pendiente'))");
        DB::statement("ALTER TABLE bylopez_lg_guias ADD CONSTRAINT bylgg_pendiente_chk CHECK ((estado_guia = 'pendiente') = (numero_guia IS NULL) AND (estado_guia = 'registrada' OR origen_guia = 'directa_transportadora'))");

        DB::statement('ALTER TABLE bylopez_lg_guia_correcciones DROP CONSTRAINT bylggc_cambio_chk');

        Schema::table('bylopez_lg_guia_correcciones', function (Blueprint $table) {
            $table->string('numero_anterior', 100)->nullable()->change();
            $table->string('tipo', 20)->default('correccion')->after('shipment_id');
            $table->decimal('flete_anterior', 12, 2)->nullable()->after('transportadora_nueva');
            $table->decimal('flete_nuevo', 12, 2)->nullable()->after('flete_anterior');
        });

        DB::statement("ALTER TABLE bylopez_lg_guia_correcciones ADD CONSTRAINT bylggc_tipo_chk CHECK (tipo IN ('correccion', 'incorporacion'))");
        DB::statement("ALTER TABLE bylopez_lg_guia_correcciones ADD CONSTRAINT bylggc_cambio_chk CHECK ((tipo = 'incorporacion' AND numero_anterior IS NULL) OR (tipo = 'correccion' AND numero_anterior IS NOT NULL AND (numero_anterior <> numero_nuevo OR transportadora_anterior <> transportadora_nueva)))");
    }

    public function down(): void
    {
        if (DB::table('bylopez_lg_guias')->where('estado_guia', 'pendiente')->exists()
            || DB::table('bylopez_lg_guia_correcciones')->where('tipo', 'incorporacion')->exists()) {
            throw new RuntimeException('Hay guias pendientes o guias agregadas despues: la reversion se detiene para no perder esa trazabilidad.');
        }

        DB::statement('ALTER TABLE bylopez_lg_guia_correcciones DROP CONSTRAINT bylggc_cambio_chk');
        DB::statement('ALTER TABLE bylopez_lg_guia_correcciones DROP CONSTRAINT bylggc_tipo_chk');

        Schema::table('bylopez_lg_guia_correcciones', function (Blueprint $table) {
            $table->dropColumn(['tipo', 'flete_anterior', 'flete_nuevo']);
            $table->string('numero_anterior', 100)->nullable(false)->change();
        });

        DB::statement('ALTER TABLE bylopez_lg_guia_correcciones ADD CONSTRAINT bylggc_cambio_chk CHECK (numero_anterior <> numero_nuevo OR transportadora_anterior <> transportadora_nueva)');

        DB::statement('ALTER TABLE bylopez_lg_guias DROP CONSTRAINT bylgg_pendiente_chk');
        DB::statement('ALTER TABLE bylopez_lg_guias DROP CONSTRAINT bylgg_estado_guia_chk');

        Schema::table('bylopez_lg_guias', function (Blueprint $table) {
            $table->dropIndex('bylgg_estado_guia_idx');
            $table->dropColumn(['estado_guia', 'guia_registrada_en', 'guia_registrada_por_admin_id', 'guia_registrada_por_name_snapshot']);
            $table->string('numero_guia', 100)->nullable(false)->change();
        });
    }
};
