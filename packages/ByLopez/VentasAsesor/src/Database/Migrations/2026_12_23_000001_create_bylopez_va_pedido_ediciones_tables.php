<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Editar pedido (doc 36, 2026-12-23). SOLO ADITIVA, sin backfill, sin tocar tablas del core ni datos historicos.
 *
 * Una EDICION es el proceso de corregir un pedido que aun no se despacha: se arma un borrador con sus prendas, el asesor o el
 * cliente lo cambia, y al guardar nace un pedido CORREGIDO que reemplaza al original (que se retira sin perder nada: sus lineas,
 * factura, pagos y mensajes quedan). Mientras se edita, la reserva de stock del original se libera y las unidades se anotan como
 * RETENIDAS (`bylopez_va_pedido_edicion_lineas`) para que nadie mas las venda ni el despacho las consuma; si la edicion se cancela
 * o vence, se restauran exactas.
 *
 * `activa_order_id` es el candado de «una sola edicion activa por pedido»: vale el id del original mientras la edicion esta
 * `en_edicion` y NULL en cualquier otro estado (UNIQUE admite varios NULL).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('bylopez_va_pedido_ediciones', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('original_order_id');
            $table->unsignedInteger('activa_order_id')->nullable();
            $table->unsignedInteger('nuevo_order_id')->nullable();
            $table->unsignedBigInteger('borrador_id')->nullable();
            // en_edicion | completada | cancelada | vencida
            $table->string('estado', 20)->default('en_edicion');
            // asesor | administrador | cliente
            $table->string('actor_tipo', 20);
            $table->unsignedInteger('actor_admin_id');
            $table->string('actor_name_snapshot', 191);
            $table->string('motivo', 500)->nullable();
            // Foto de la comparacion al guardar (prendas quitadas/agregadas/cambiadas, totales, pagos).
            $table->json('comparacion')->nullable();
            $table->timestamp('vence_en')->nullable(); // nullable: sin esto MariaDB (explicit_defaults_for_timestamp apagado) le pone ON UPDATE CURRENT_TIMESTAMP y el plazo se movia en cada UPDATE
            $table->timestamp('finalizada_en')->nullable();
            $table->timestamps();

            $table->unique('activa_order_id', 'bvaped_activa_unique');
            $table->unique('nuevo_order_id', 'bvaped_nuevo_unique');
            $table->index(['original_order_id', 'id'], 'bvaped_original_idx');
            $table->index(['estado', 'vence_en'], 'bvaped_vence_idx');
            $table->foreign('original_order_id', 'bvaped_original_fk')->references('id')->on('orders')->restrictOnDelete();
            $table->foreign('nuevo_order_id', 'bvaped_nuevo_fk')->references('id')->on('orders')->restrictOnDelete();
        });

        Schema::create('bylopez_va_pedido_edicion_lineas', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('edicion_id');
            $table->unsignedInteger('order_item_id');
            // Producto cuya reserva se libero (la variante en un configurable) y canal de esa reserva.
            $table->unsignedInteger('product_id');
            $table->unsignedInteger('channel_id');
            $table->unsignedInteger('cantidad');

            $table->unique(['edicion_id', 'order_item_id', 'product_id'], 'bvaped_lin_unica');
            $table->index(['product_id', 'channel_id'], 'bvaped_lin_producto_idx');
            $table->foreign('edicion_id', 'bvaped_lin_edicion_fk')->references('id')->on('bylopez_va_pedido_ediciones')->restrictOnDelete();
            $table->foreign('order_item_id', 'bvaped_lin_item_fk')->references('id')->on('order_items')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bylopez_va_pedido_edicion_lineas');
        Schema::dropIfExists('bylopez_va_pedido_ediciones');
    }
};
