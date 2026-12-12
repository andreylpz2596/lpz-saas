<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * «Cambiar envío» (2026-12-11): un envío ya despachado cambia de transportadora y de tipo (domicilio local ↔ envío nacional)
 * mientras no tenga entrega, retorno ni liquidación. Queda en el historial de la guía como tipo `cambio_envio`:
 *  - `numero_nuevo` admite NULL: la guía nueva puede quedar PENDIENTE (la remite la transportadora después, E3–E5);
 *  - `detalle` (JSON) guarda el antes y el después completos (tipo de envío, cobro al cliente, flete, recaudo, zona, origen),
 *    porque un cambio de envío toca más que número y transportadora.
 * Aditiva: no cambia filas existentes (correccion / incorporacion siguen con la misma regla).
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE bylopez_lg_guia_correcciones DROP CONSTRAINT bylggc_cambio_chk');
        DB::statement('ALTER TABLE bylopez_lg_guia_correcciones DROP CONSTRAINT bylggc_tipo_chk');

        Schema::table('bylopez_lg_guia_correcciones', function (Blueprint $table) {
            $table->string('numero_nuevo', 100)->nullable()->change();
            $table->json('detalle')->nullable()->after('flete_nuevo');
        });

        DB::statement("ALTER TABLE bylopez_lg_guia_correcciones ADD CONSTRAINT bylggc_tipo_chk CHECK (tipo IN ('correccion', 'incorporacion', 'cambio_envio'))");
        DB::statement("ALTER TABLE bylopez_lg_guia_correcciones ADD CONSTRAINT bylggc_cambio_chk CHECK ((tipo = 'incorporacion' AND numero_anterior IS NULL AND numero_nuevo IS NOT NULL) OR (tipo = 'correccion' AND numero_anterior IS NOT NULL AND numero_nuevo IS NOT NULL AND (numero_anterior <> numero_nuevo OR transportadora_anterior <> transportadora_nueva)) OR (tipo = 'cambio_envio' AND detalle IS NOT NULL))");
    }

    public function down(): void
    {
        if (DB::table('bylopez_lg_guia_correcciones')->where('tipo', 'cambio_envio')->exists()) {
            throw new RuntimeException('Hay cambios de envío registrados: no se revierte para no perder historial.');
        }

        DB::statement('ALTER TABLE bylopez_lg_guia_correcciones DROP CONSTRAINT bylggc_cambio_chk');
        DB::statement('ALTER TABLE bylopez_lg_guia_correcciones DROP CONSTRAINT bylggc_tipo_chk');

        Schema::table('bylopez_lg_guia_correcciones', function (Blueprint $table) {
            $table->dropColumn('detalle');
            $table->string('numero_nuevo', 100)->nullable(false)->change();
        });

        DB::statement("ALTER TABLE bylopez_lg_guia_correcciones ADD CONSTRAINT bylggc_tipo_chk CHECK (tipo IN ('correccion', 'incorporacion'))");
        DB::statement("ALTER TABLE bylopez_lg_guia_correcciones ADD CONSTRAINT bylggc_cambio_chk CHECK ((tipo = 'incorporacion' AND numero_anterior IS NULL) OR (tipo = 'correccion' AND numero_anterior IS NOT NULL AND (numero_anterior <> numero_nuevo OR transportadora_anterior <> transportadora_nueva)))");
    }
};
