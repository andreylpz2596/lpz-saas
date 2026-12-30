<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * Doc. 38: catalogo de CUENTAS DE RECAUDO (donde entra el dinero de las transferencias). Cada cuenta tiene un dueno: ByLopez o un
 * tercero (taller, cortador u otro). Solo las de ByLopez pueden mostrarse a los clientes (cotizaciones, WhatsApp, factura,
 * «Mis pedidos»); el CHECK lo asegura tambien en la base. Una cuenta con pagos se inactiva, nunca se borra (FK restrict en pagos).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('bylopez_va_cuentas_recaudo', function (Blueprint $table) {
            $table->id();
            $table->string('tipo', 20);                 // nequi | daviplata | llave | banco | otro
            $table->string('plataforma', 30)->nullable(); // codigo de ventasasesor.pagos.plataformas_transferencia
            $table->string('banco', 60)->nullable();
            $table->string('tipo_cuenta', 20)->nullable(); // ahorros | corriente (solo banco)
            $table->string('numero', 80);                // dato privado: celular, numero de cuenta o llave
            $table->string('numero_normalizado', 80);
            $table->char('ultimos4', 4)->nullable();
            $table->string('titular', 120)->nullable();
            $table->string('titular_normalizado', 120)->nullable();
            $table->string('alias', 80);
            $table->string('dueno_tipo', 20)->default('bylopez'); // bylopez | taller | cortador | tercero
            $table->unsignedBigInteger('taller_id')->nullable();
            $table->unsignedBigInteger('cortador_id')->nullable();
            $table->string('dueno_nombre', 120)->nullable(); // tercero sin ficha en el sistema
            $table->boolean('mostrar_a_clientes')->default(false);
            $table->unsignedSmallInteger('orden')->default(0);
            $table->boolean('activa')->default(true);
            $table->unsignedInteger('creado_por_admin_id')->nullable();
            $table->unsignedInteger('actualizado_por_admin_id')->nullable();
            $table->timestamps();

            $table->unique(['tipo', 'numero_normalizado'], 'bvacr_tipo_numero_unique');
            $table->index(['activa', 'ultimos4'], 'bvacr_activa_ultimos4_idx');
            $table->index(['mostrar_a_clientes', 'orden'], 'bvacr_mostrar_orden_idx');
        });

        DB::statement("ALTER TABLE bylopez_va_cuentas_recaudo ADD CONSTRAINT bvacr_mostrar_solo_bylopez CHECK (mostrar_a_clientes = 0 OR (dueno_tipo = 'bylopez' AND activa = 1))");
    }

    public function down(): void
    {
        Schema::dropIfExists('bylopez_va_cuentas_recaudo');
    }
};
