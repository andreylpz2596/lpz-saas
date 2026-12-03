<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Hora del pago segun el comprobante (HH:MM). En una transferencia SIN referencia (p. ej. un pago recibido a una llave Bre-B,
 * que solo trae valor, fecha y hora) la hora es lo unico que distingue un pago de otro igual: se exige en ese caso y sirve para
 * avisar de posibles duplicados (monto + fecha + hora).
 * ADITIVA y nullable: los pagos historicos no tienen hora y no se tocan.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('bylopez_va_pagos', function (Blueprint $table) {
            $table->time('hora_pago')->nullable()->after('fecha_pago');
            $table->index(['fecha_pago', 'hora_pago'], 'bvapag_fecha_hora_idx');
        });
    }

    public function down(): void
    {
        Schema::table('bylopez_va_pagos', function (Blueprint $table) {
            $table->dropIndex('bvapag_fecha_hora_idx');
            $table->dropColumn('hora_pago');
        });
    }
};
