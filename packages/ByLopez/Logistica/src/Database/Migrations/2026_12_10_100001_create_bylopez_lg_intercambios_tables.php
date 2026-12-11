<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * INTERCAMBIO CON TERCEROS (2026-12-10): trueque de prendas con otro negocio (p. ej. un colega/competidor): «te doy XL blanca,
 * me das L blanca». No hay cliente, pedido ni dinero: solo inventario con trazabilidad.
 *
 * - `bylopez_lg_intercambios`: cabecera. Tercero (nombre + clave normalizada para agrupar su historial), bodega, nota, quien lo
 *   registro y, si se anula, quien/por que. El efecto en inventario nace al REGISTRAR (estado `aplicado`).
 * - `bylopez_lg_intercambio_lineas`: lo que SALE (entregamos) y lo que ENTRA (recibimos), por variante. Cada linea apunta al
 *   movimiento del libro de inventario que la aplico y, si se anula, al movimiento que la revirtio (UNIQUE, sin FK: frontera).
 *
 * Saldo con un tercero = unidades que salieron − unidades que entraron (de intercambios aplicados): positivo = nos debe prendas.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('bylopez_lg_intercambios', function (Blueprint $table) {
            $table->id();
            $table->string('tercero_nombre', 120);
            $table->string('tercero_clave', 120);
            $table->string('tercero_contacto', 120)->nullable();
            $table->unsignedInteger('inventory_source_id');
            $table->string('estado', 12);
            $table->string('nota', 500)->nullable();
            $table->date('fecha');
            $table->unsignedInteger('actor_admin_id');
            $table->string('actor_name_snapshot', 191);
            $table->string('idempotency_key', 100);
            $table->string('motivo_anulacion', 500)->nullable();
            $table->unsignedInteger('anulada_por_admin_id')->nullable();
            $table->string('anulada_por_name_snapshot', 191)->nullable();
            $table->timestamp('anulada_en')->nullable();
            $table->timestamps();

            $table->unique('idempotency_key', 'bylgint_idem_unique');
            $table->index(['tercero_clave', 'estado'], 'bylgint_tercero_idx');
            $table->index(['estado', 'created_at'], 'bylgint_estado_idx');

            $table->foreign('inventory_source_id', 'bylgint_source_fk')->references('id')->on('inventory_sources')->restrictOnDelete();
        });

        DB::statement("ALTER TABLE bylopez_lg_intercambios ADD CONSTRAINT bylgint_estado_chk CHECK (estado IN ('aplicado', 'anulado'))");
        DB::statement("ALTER TABLE bylopez_lg_intercambios ADD CONSTRAINT bylgint_anulacion_chk CHECK ((estado = 'anulado') = (anulada_en IS NOT NULL AND motivo_anulacion IS NOT NULL AND anulada_por_admin_id IS NOT NULL))");

        Schema::create('bylopez_lg_intercambio_lineas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('intercambio_id');
            $table->string('direccion', 6);
            $table->unsignedInteger('product_id');
            $table->unsignedInteger('cantidad');
            $table->unsignedBigInteger('movimiento_inventario_id')->nullable();
            $table->unsignedBigInteger('movimiento_reverso_id')->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->unique(['intercambio_id', 'direccion', 'product_id'], 'bylgintl_linea_unique');
            $table->unique('movimiento_inventario_id', 'bylgintl_mov_unique');
            $table->unique('movimiento_reverso_id', 'bylgintl_rev_unique');
            $table->index('product_id', 'bylgintl_product_idx');

            $table->foreign('intercambio_id', 'bylgintl_intercambio_fk')->references('id')->on('bylopez_lg_intercambios')->restrictOnDelete();
            $table->foreign('product_id', 'bylgintl_product_fk')->references('id')->on('products')->restrictOnDelete();
        });

        DB::statement("ALTER TABLE bylopez_lg_intercambio_lineas ADD CONSTRAINT bylgintl_direccion_chk CHECK (direccion IN ('sale', 'entra'))");
        DB::statement('ALTER TABLE bylopez_lg_intercambio_lineas ADD CONSTRAINT bylgintl_cantidad_chk CHECK (cantidad > 0)');
    }

    public function down(): void
    {
        Schema::dropIfExists('bylopez_lg_intercambio_lineas');
        Schema::dropIfExists('bylopez_lg_intercambios');
    }
};
