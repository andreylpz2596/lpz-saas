<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Doc. 38: cuenta de recaudo donde llego cada pago. ADITIVA y nullable: los pagos historicos quedan en NULL («sin cuenta asignada»)
 * y no se rellenan solos. La asignacion no cambia el estado del pago, la cartera, las comisiones ni la deteccion de duplicados.
 *
 * - `cuenta_asignacion`: pendiente | numero | ultimos4 | titular | manual | sin_identificar (NULL = nunca procesado).
 * - `cuenta_motivo`: por que quedo sin identificar (texto corto para el administrador).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('bylopez_va_pagos', function (Blueprint $table) {
            $table->foreignId('cuenta_recaudo_id')->nullable()->after('plataforma')
                ->constrained('bylopez_va_cuentas_recaudo', 'id', 'bvapag_cuenta_recaudo_fk')->restrictOnDelete();
            $table->string('cuenta_asignacion', 20)->nullable()->after('cuenta_recaudo_id');
            $table->string('cuenta_motivo', 160)->nullable()->after('cuenta_asignacion');
            $table->timestamp('cuenta_asignada_en')->nullable()->after('cuenta_motivo');
            $table->unsignedInteger('cuenta_asignada_por_admin_id')->nullable()->after('cuenta_asignada_en');
            $table->index(['cuenta_asignacion', 'created_at'], 'bvapag_cuenta_asignacion_idx');
        });
    }

    public function down(): void
    {
        Schema::table('bylopez_va_pagos', function (Blueprint $table) {
            $table->dropForeign('bvapag_cuenta_recaudo_fk');
            $table->dropIndex('bvapag_cuenta_asignacion_idx');
            $table->dropColumn(['cuenta_recaudo_id', 'cuenta_asignacion', 'cuenta_motivo', 'cuenta_asignada_en', 'cuenta_asignada_por_admin_id']);
        });
    }
};
