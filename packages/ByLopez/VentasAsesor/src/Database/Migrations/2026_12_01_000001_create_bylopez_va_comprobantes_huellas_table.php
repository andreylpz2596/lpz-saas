<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Registro GLOBAL de comprobantes financieros (sha256 del CONTENIDO). Aditiva y propia de ByLopez. Lo usa solo
 * ComprobanteFinancieroService (Cartera, abonos, C6, reembolsos D10, abonos a asesoras, cartera de cortadores/talleres).
 *
 * - Cada fila = un comprobante respaldando UN movimiento financiero (`ambito` + `registro_id` + `movimiento`).
 * - `activa_sha` UNICO (= sha256 mientras la fila esta activa; NULL cuando se libera): en todo el sistema, un mismo archivo
 *   respalda un solo movimiento a la vez, sin importar el modulo. Es la barrera final contra la carrera entre modulos.
 * - Varias aplicaciones de UN movimiento (un pago repartido entre pedidos, una transferencia que paga varias liquidaciones)
 *   no crean filas nuevas: comparten `movimiento`.
 * - Nada se borra: la liberacion administrativa deja quien, cuando y por que, y libera la huella para UN solo uso nuevo.
 * - Sin backfill: los comprobantes anteriores se detectan leyendo sus tablas de origen (sin modificarlas).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('bylopez_va_comprobantes_huellas', function (Blueprint $table) {
            $table->id();
            $table->char('sha256', 64);
            $table->string('ambito', 30);
            $table->unsignedBigInteger('registro_id');
            $table->string('movimiento', 120);
            $table->char('activa_sha', 64)->nullable();
            $table->unsignedInteger('registrado_por_admin_id')->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->timestamp('liberada_en')->nullable();
            $table->unsignedInteger('liberada_por_admin_id')->nullable();
            $table->string('motivo_liberacion', 500)->nullable();

            $table->unique('activa_sha', 'bvacomph_activa_unique');
            $table->index('sha256', 'bvacomph_sha_idx');
            $table->index(['ambito', 'registro_id'], 'bvacomph_registro_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bylopez_va_comprobantes_huellas');
    }
};
