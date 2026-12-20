<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * DEFECTUOSAS DE POSVENTA (ADITIVA; lo historico no se toca).
 *
 * La bodega de defectuosas (`bylopez_lg_unidades_defectuosas`) nacio solo para la devolucion por transportadora y exigia
 * recepcion + envio. Una prenda danada que llega por POSVENTA (mostrador o envio) no tiene recepcion de devolucion ni
 * shipment: se vuelve opcional esa referencia y se agrega la de la posventa. Una fila nace de UNA de las dos fuentes.
 * Las filas existentes quedan identicas (todas tienen recepcion).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('bylopez_lg_unidades_defectuosas', function (Blueprint $table) {
            $table->unsignedBigInteger('recepcion_id')->nullable()->change();
            $table->unsignedBigInteger('recepcion_item_id')->nullable()->change();
            $table->unsignedInteger('shipment_id')->nullable()->change();
            $table->unsignedBigInteger('posventa_id')->nullable()->after('shipment_id');
            $table->unsignedBigInteger('posventa_linea_id')->nullable()->after('posventa_id');
            $table->index('posventa_id', 'bylgud_posventa_idx');
            $table->unique(['posventa_linea_id', 'grupo'], 'bylgud_posventa_linea_grupo_unique');
        });
    }

    public function down(): void
    {
        // Sin reversa destructiva: borrar las columnas perderia el historial de defectuosas de posventa.
    }
};
