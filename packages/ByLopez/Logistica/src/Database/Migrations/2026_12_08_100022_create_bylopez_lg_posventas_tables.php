<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * POSVENTA (2026-12-08): devoluciones y cambios DESPUES de la entrega. No es el Retorno de transportadora (que solo existe
 * para unidades NO entregadas): aqui la mercancia ya salio y el cliente la regresa o la cambia.
 *
 * - `bylopez_lg_posventas`: cabecera = fuente de trazabilidad. Cliente, estado explicito, quien registro / aprobo / recibio,
 *   plazo aplicado, revision fiscal, pedido de cambio asociado y snapshot financiero. Registrar NO mueve inventario ni
 *   Cartera: el efecto nace al RECIBIR (`estado` pasa a recibida/completada).
 * - `bylopez_lg_posventa_lineas`: lo que ENTRA (devuelto), por linea del pedido original. `valor_unitario` es el valor
 *   historico (ValorDevolucionesEnvio); `valor_devuelto` solo se fija al recibir y es lo que Cartera suma como «devuelto».
 *   Solo las `aptas` vuelven al stock vendible; la `novedad` (defectuosa) queda NO vendible y clasificada con el catalogo
 *   `bylopez_lg_catalogo_defectos`. `movimiento_inventario_id` apunta al libro SIN FK (frontera) y es UNIQUE.
 * - `bylopez_lg_posventa_salidas`: lo que SALE (prenda nueva de un cambio), con el precio vigente del grupo del cliente
 *   congelado al registrar.
 * - `bylopez_lg_posventa_eventos`: historial de acciones (registro, aprobacion, recepcion, pedido de cambio, anulacion).
 *
 * Sin backfill: no hay datos historicos de posventa. Actor sin FK + nombre snapshot, como el resto de Logistica.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('bylopez_lg_posventas', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('customer_id');
            $table->string('tipo', 12);
            $table->string('categoria', 24);
            $table->string('estado', 28);
            $table->string('canal', 12);
            $table->unsignedInteger('inventory_source_id')->nullable();
            $table->string('motivo', 500);
            $table->string('observacion', 500)->nullable();
            $table->boolean('fuera_de_plazo')->default(false);
            $table->unsignedSmallInteger('plazo_dias')->nullable();
            $table->boolean('requiere_aprobacion')->default(false);
            $table->string('motivo_aprobacion', 500)->nullable();
            $table->unsignedInteger('decidida_por_admin_id')->nullable();
            $table->string('decidida_por_name_snapshot', 191)->nullable();
            $table->timestamp('decidida_en')->nullable();
            $table->string('motivo_decision', 500)->nullable();
            $table->string('revision_fiscal', 24)->default('no_aplica');
            $table->string('nota_fiscal', 500)->nullable();
            $table->string('pagador_flete', 12)->nullable();
            $table->unsignedInteger('order_cambio_id')->nullable();
            $table->unsignedInteger('actor_admin_id');
            $table->string('actor_name_snapshot', 191);
            $table->date('fecha_solicitud');
            $table->date('fecha_recepcion')->nullable();
            $table->unsignedInteger('recibida_por_admin_id')->nullable();
            $table->string('recibida_por_name_snapshot', 191)->nullable();
            $table->timestamp('recibida_en')->nullable();
            $table->json('financiero')->nullable();
            $table->string('idempotency_key', 100);
            $table->char('huella', 64);
            $table->string('motivo_anulacion', 500)->nullable();
            $table->unsignedInteger('anulada_por_admin_id')->nullable();
            $table->string('anulada_por_name_snapshot', 191)->nullable();
            $table->timestamp('anulada_en')->nullable();
            $table->timestamps();

            $table->unique('idempotency_key', 'bylgpv_idem_unique');
            $table->unique('order_cambio_id', 'bylgpv_cambio_unique');
            $table->index(['customer_id', 'estado'], 'bylgpv_cliente_idx');
            $table->index(['estado', 'created_at'], 'bylgpv_estado_idx');

            $table->foreign('customer_id', 'bylgpv_customer_fk')->references('id')->on('customers')->restrictOnDelete();
            $table->foreign('order_cambio_id', 'bylgpv_cambio_fk')->references('id')->on('orders')->restrictOnDelete();
            $table->foreign('inventory_source_id', 'bylgpv_source_fk')->references('id')->on('inventory_sources')->restrictOnDelete();
        });

        DB::statement("ALTER TABLE bylopez_lg_posventas ADD CONSTRAINT bylgpv_tipo_chk CHECK (tipo IN ('devolucion', 'cambio'))");
        DB::statement("ALTER TABLE bylopez_lg_posventas ADD CONSTRAINT bylgpv_categoria_chk CHECK (categoria IN ('devolucion_comercial', 'cambio_comercial', 'garantia', 'retracto', 'error_despacho'))");
        DB::statement("ALTER TABLE bylopez_lg_posventas ADD CONSTRAINT bylgpv_estado_chk CHECK (estado IN ('pendiente_aprobacion', 'pendiente_recepcion', 'recibida', 'completada', 'rechazada', 'anulada'))");
        DB::statement("ALTER TABLE bylopez_lg_posventas ADD CONSTRAINT bylgpv_canal_chk CHECK (canal IN ('mostrador', 'envio'))");
        DB::statement("ALTER TABLE bylopez_lg_posventas ADD CONSTRAINT bylgpv_fiscal_chk CHECK (revision_fiscal IN ('no_aplica', 'pendiente_revision', 'regularizada'))");
        DB::statement("ALTER TABLE bylopez_lg_posventas ADD CONSTRAINT bylgpv_anulacion_chk CHECK ((estado = 'anulada') = (anulada_en IS NOT NULL AND motivo_anulacion IS NOT NULL AND anulada_por_admin_id IS NOT NULL))");

        Schema::create('bylopez_lg_posventa_lineas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('posventa_id');
            $table->unsignedInteger('order_id');
            $table->unsignedInteger('order_item_id');
            $table->unsignedInteger('product_id');
            $table->unsignedInteger('inventory_source_id')->nullable();
            $table->unsignedInteger('cantidad');
            $table->decimal('valor_unitario', 14, 4);
            $table->unsignedInteger('recibidas')->nullable();
            $table->unsignedInteger('aptas')->nullable();
            $table->unsignedInteger('novedad')->nullable();
            $table->decimal('valor_devuelto', 12, 2)->nullable();
            $table->string('motivo_codigo', 40)->nullable();
            $table->string('origen_codigo', 40)->nullable();
            $table->string('detalle', 500)->nullable();
            $table->string('reingreso_estado', 20)->nullable();
            $table->unsignedBigInteger('movimiento_inventario_id')->nullable();
            $table->timestamp('reingresado_en')->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->unique('movimiento_inventario_id', 'bylgpvl_movimiento_unique');
            $table->unique(['posventa_id', 'order_item_id'], 'bylgpvl_posventa_item_unique');
            $table->index(['order_item_id'], 'bylgpvl_item_idx');
            $table->index(['order_id'], 'bylgpvl_order_idx');
            $table->index('product_id', 'bylgpvl_product_idx');

            $table->foreign('posventa_id', 'bylgpvl_posventa_fk')->references('id')->on('bylopez_lg_posventas')->restrictOnDelete();
            $table->foreign('order_id', 'bylgpvl_order_fk')->references('id')->on('orders')->restrictOnDelete();
            $table->foreign('order_item_id', 'bylgpvl_order_item_fk')->references('id')->on('order_items')->restrictOnDelete();
            $table->foreign('product_id', 'bylgpvl_product_fk')->references('id')->on('products')->restrictOnDelete();
        });

        DB::statement('ALTER TABLE bylopez_lg_posventa_lineas ADD CONSTRAINT bylgpvl_cantidad_chk CHECK (cantidad > 0)');
        DB::statement('ALTER TABLE bylopez_lg_posventa_lineas ADD CONSTRAINT bylgpvl_recibidas_chk CHECK (recibidas IS NULL OR (recibidas <= cantidad AND aptas IS NOT NULL AND novedad IS NOT NULL AND aptas + novedad = recibidas AND valor_devuelto IS NOT NULL))');
        DB::statement("ALTER TABLE bylopez_lg_posventa_lineas ADD CONSTRAINT bylgpvl_reingreso_chk CHECK (reingreso_estado IS NULL OR (reingreso_estado IN ('reingresado', 'sin_aptas', 'no_aplica') AND ((reingreso_estado = 'reingresado') = (movimiento_inventario_id IS NOT NULL))))");

        Schema::create('bylopez_lg_posventa_salidas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('posventa_id');
            $table->unsignedInteger('product_id');
            $table->unsignedInteger('cantidad');
            $table->decimal('precio_unitario', 14, 4);
            $table->unsignedInteger('customer_group_id')->nullable();
            $table->unsignedInteger('order_item_id')->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->unique(['posventa_id', 'product_id'], 'bylgpvs_posventa_producto_unique');

            $table->foreign('posventa_id', 'bylgpvs_posventa_fk')->references('id')->on('bylopez_lg_posventas')->restrictOnDelete();
            $table->foreign('product_id', 'bylgpvs_product_fk')->references('id')->on('products')->restrictOnDelete();
        });

        DB::statement('ALTER TABLE bylopez_lg_posventa_salidas ADD CONSTRAINT bylgpvs_cantidad_chk CHECK (cantidad > 0)');

        Schema::create('bylopez_lg_posventa_eventos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('posventa_id');
            $table->string('tipo', 40);
            $table->json('detalle')->nullable();
            $table->unsignedInteger('actor_admin_id')->nullable();
            $table->string('actor_name_snapshot', 191)->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['posventa_id', 'id'], 'bylgpve_posventa_idx');

            $table->foreign('posventa_id', 'bylgpve_posventa_fk')->references('id')->on('bylopez_lg_posventas')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bylopez_lg_posventa_eventos');
        Schema::dropIfExists('bylopez_lg_posventa_salidas');
        Schema::dropIfExists('bylopez_lg_posventa_lineas');
        Schema::dropIfExists('bylopez_lg_posventas');
    }
};
