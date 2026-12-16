<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
| Conciliación integral 99 Envíos (Cargues doc 21). Aditiva: no toca tablas existentes ni reinterpreta datos históricos.
| Importes DECIMAL(14,2) (nunca FLOAT). Los hechos externos (extracto, cartera, retiros) se guardan tal como llegan, con su procedencia
| (carga y fila); las decisiones (propuestas, recepciones, distribuciones, cortes) son filas propias con actor, motivo e historial.
*/
return new class extends Migration
{
    public function up(): void
    {
        // Extracto de la cuenta del intermediario: un movimiento por línea. Sin identificador externo estable, la identidad es una
        // huella de (proveedor, sucursal, fecha, tipo, concepto, guía, importe, ordinal); el ordinal distingue líneas idénticas dentro
        // del mismo archivo, de modo que un archivo repetido o superpuesto no duplica movimientos.
        Schema::create('bylopez_lg_99_movimientos', function (Blueprint $t) {
            $t->id();
            $t->string('proveedor', 20)->default('99envios');
            $t->string('sucursal', 40);
            $t->dateTime('fecha');
            $t->string('tipo', 10);
            $t->string('concepto', 120);
            $t->string('concepto_norm', 30);
            $t->string('numero_guia', 40)->nullable();
            $t->decimal('importe', 14, 2);
            $t->unsignedSmallInteger('ordinal')->default(1);
            $t->char('huella', 64)->unique();
            $t->unsignedBigInteger('primera_carga_id')->nullable();
            $t->unsignedBigInteger('ultima_carga_id')->nullable();
            $t->unsignedInteger('fila_origen')->nullable();
            $t->unsignedBigInteger('retiro_id')->nullable();
            $t->timestamps();
            $t->index(['proveedor', 'sucursal', 'fecha']);
            $t->index(['numero_guia']);
            $t->index(['concepto_norm']);
        });

        // Cartera del intermediario: una fila por (proveedor, sucursal, guía) con el último estado reportado, el vínculo con ByLopez y
        // la propuesta de conciliación del cobro. La propuesta nunca crea un pago por sí sola: la aprueba un administrador.
        Schema::create('bylopez_lg_99_cartera', function (Blueprint $t) {
            $t->id();
            $t->string('proveedor', 20)->default('99envios');
            $t->string('sucursal', 40);
            $t->string('numero_guia', 40);
            $t->string('estado_pago', 60)->nullable();
            $t->string('estado_pago_norm', 20);
            $t->decimal('valor_comercial', 14, 2)->nullable();
            $t->decimal('flete', 14, 2)->nullable();
            $t->decimal('consignado', 14, 2)->nullable();
            $t->dateTime('fecha_consignacion')->nullable();
            $t->string('transportadora_codigo', 40)->nullable();
            $t->unsignedBigInteger('guia_id')->nullable();
            $t->unsignedInteger('order_id')->nullable();
            $t->unsignedInteger('shipment_id')->nullable();
            $t->unsignedInteger('customer_id')->nullable();
            $t->unsignedBigInteger('movimiento_id')->nullable();
            $t->decimal('acreditado', 14, 2)->nullable();
            $t->decimal('recaudo_esperado', 14, 2)->nullable();
            $t->decimal('exigible', 14, 2)->nullable();
            $t->decimal('flete_cobrado_cliente', 14, 2)->nullable();
            $t->decimal('diferencia', 14, 2)->nullable();
            $t->string('clasificacion', 40)->default('sin_clasificar');
            $t->string('motivo', 500)->nullable();
            $t->string('propuesta_estado', 20)->default('sin_propuesta');
            $t->decimal('propuesta_importe', 14, 2)->nullable();
            $t->boolean('requiere_revision_individual')->default(false);
            $t->unsignedBigInteger('pago_id')->nullable();
            $t->unsignedInteger('revisado_por_admin_id')->nullable();
            $t->dateTime('revisado_en')->nullable();
            $t->string('motivo_revision', 500)->nullable();
            $t->unsignedBigInteger('ultima_carga_id')->nullable();
            $t->unsignedInteger('fila_origen')->nullable();
            $t->char('huella_fuente', 64)->nullable();
            $t->timestamps();
            $t->unique(['proveedor', 'sucursal', 'numero_guia'], 'lg99_cartera_guia_unica');
            $t->index(['order_id']);
            $t->index(['clasificacion']);
            $t->index(['propuesta_estado']);
        });

        // Retiros solicitados en la plataforma del intermediario. El aplicativo NUNCA ejecuta retiros: solo registra los existentes, su
        // recepción en banco (con comprobante) y su distribución interna (liquidaciones C6 de la cuenta del intermediario).
        Schema::create('bylopez_lg_99_retiros', function (Blueprint $t) {
            $t->id();
            $t->string('proveedor', 20)->default('99envios');
            $t->string('sucursal', 40);
            $t->string('id_externo', 60)->nullable();
            $t->char('huella', 64)->unique();
            $t->dateTime('fecha_solicitud');
            $t->dateTime('fecha_proceso')->nullable();
            $t->decimal('solicitado', 14, 2);
            $t->decimal('comision', 14, 2)->default(0);
            $t->decimal('neto', 14, 2);
            $t->string('estado_externo', 60)->nullable();
            $t->string('estado_norm', 20);
            $t->string('referencia', 120)->nullable();
            $t->string('cuenta_mask', 20)->nullable();
            $t->unsignedBigInteger('movimiento_id')->nullable();
            $t->decimal('recibido_banco', 14, 2)->nullable();
            $t->date('fecha_recepcion')->nullable();
            $t->string('referencia_banco', 120)->nullable();
            $t->string('comprobante_ruta', 255)->nullable();
            $t->char('comprobante_sha', 64)->nullable();
            $t->string('estado_conciliacion', 30)->default('sin_recepcion');
            $t->decimal('distribuido', 14, 2)->default(0);
            $t->unsignedInteger('recepcion_por_admin_id')->nullable();
            $t->dateTime('recepcion_en')->nullable();
            $t->unsignedBigInteger('ultima_carga_id')->nullable();
            $t->unsignedInteger('fila_origen')->nullable();
            $t->timestamps();
            $t->index(['proveedor', 'sucursal', 'id_externo'], 'lg99_retiros_externo');
            $t->index(['estado_conciliacion']);
        });

        Schema::create('bylopez_lg_99_retiro_eventos', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('retiro_id');
            $t->string('tipo', 40);
            $t->json('antes')->nullable();
            $t->json('despues')->nullable();
            $t->string('motivo', 500)->nullable();
            $t->unsignedInteger('actor_admin_id')->nullable();
            $t->dateTime('created_at');
            $t->index(['retiro_id']);
        });

        // Distribución interna de un retiro = una liquidación C6 de la cuenta del intermediario (efectivo = importe distribuido).
        Schema::create('bylopez_lg_99_retiro_liquidaciones', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('retiro_id');
            $t->unsignedBigInteger('liquidacion_id')->unique();
            $t->decimal('importe', 14, 2);
            $t->unsignedInteger('actor_admin_id')->nullable();
            $t->dateTime('created_at');
            $t->index(['retiro_id']);
        });

        Schema::create('bylopez_lg_99_cortes', function (Blueprint $t) {
            $t->id();
            $t->string('consecutivo', 20)->unique();
            $t->string('proveedor', 20)->default('99envios');
            $t->string('sucursal', 40);
            $t->dateTime('desde');
            $t->dateTime('hasta');
            $t->unsignedBigInteger('corte_anterior_id')->nullable();
            $t->unsignedBigInteger('reemplaza_a_id')->nullable();
            $t->unsignedBigInteger('retiro_id')->nullable();
            $t->decimal('saldo_inicial', 14, 2)->nullable();
            $t->string('saldo_inicial_fuente', 30);
            $t->decimal('acreditaciones', 14, 2)->default(0);
            $t->decimal('devoluciones_descuentos', 14, 2)->default(0);
            $t->decimal('retiros', 14, 2)->default(0);
            $t->decimal('reintegros', 14, 2)->default(0);
            $t->decimal('otros', 14, 2)->default(0);
            $t->decimal('saldo_final_calculado', 14, 2)->nullable();
            $t->decimal('disponible_reportado', 14, 2)->nullable();
            $t->decimal('diferencia', 14, 2)->nullable();
            $t->unsignedInteger('movimientos')->default(0);
            $t->string('estado', 20)->default('borrador');
            $t->json('soportes')->nullable();
            $t->text('notas')->nullable();
            $t->unsignedInteger('creado_por_admin_id')->nullable();
            $t->unsignedInteger('cerrado_por_admin_id')->nullable();
            $t->dateTime('cerrado_en')->nullable();
            $t->timestamps();
            $t->index(['proveedor', 'sucursal', 'desde']);
        });

        Schema::create('bylopez_lg_99_corte_eventos', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('corte_id');
            $t->string('tipo', 40);
            $t->json('antes')->nullable();
            $t->json('despues')->nullable();
            $t->string('motivo', 500)->nullable();
            $t->unsignedInteger('actor_admin_id')->nullable();
            $t->dateTime('created_at');
            $t->index(['corte_id']);
        });

        Schema::create('bylopez_lg_99_tolerancias', function (Blueprint $t) {
            $t->id();
            $t->string('proveedor', 20)->unique();
            $t->decimal('pesos', 14, 2)->default(0);
            $t->decimal('porcentaje', 6, 3)->default(0);
            $t->boolean('lote_permitido')->default(true);
            $t->boolean('activo')->default(true);
            $t->unsignedInteger('actualizado_por_admin_id')->nullable();
            $t->timestamps();
        });

        Schema::create('bylopez_lg_99_tolerancia_historial', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('tolerancia_id');
            $t->json('antes')->nullable();
            $t->json('despues');
            $t->string('motivo', 500);
            $t->unsignedInteger('actor_admin_id')->nullable();
            $t->dateTime('created_at');
            $t->index(['tolerancia_id']);
        });

        // Configuración segura inicial: tolerancia CERO (toda diferencia exige revisión individual). La cambia un administrador con motivo.
        DB::table('bylopez_lg_99_tolerancias')->insert([
            'proveedor' => '99envios', 'pesos' => 0, 'porcentaje' => 0, 'lote_permitido' => true, 'activo' => true,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    /**
     * Solo sin evidencia financiera: cobros aprobados (pago_id), recepciones bancarias, distribuciones o cortes. Con evidencia falla
     * —la reversa segura (doc 21 §11) desactiva y conserva—. Lo cargado desde los archivos de 99 se puede volver a cargar.
     */
    public function down(): void
    {
        if (Schema::hasTable('bylopez_lg_99_cartera')) {
            $evidencia = DB::table('bylopez_lg_99_cartera')->whereNotNull('pago_id')->count()
                + DB::table('bylopez_lg_99_retiros')->whereNotNull('recibido_banco')->count()
                + DB::table('bylopez_lg_99_retiro_liquidaciones')->count()
                + DB::table('bylopez_lg_99_cortes')->count();

            if ($evidencia > 0) {
                throw new RuntimeException('Hay '.$evidencia.' registros financieros de la conciliación 99 (cobros aprobados, recepciones, distribuciones o cortes). No se borran: ver doc 21 §11.');
            }
        }

        foreach (['bylopez_lg_99_tolerancia_historial', 'bylopez_lg_99_tolerancias', 'bylopez_lg_99_corte_eventos', 'bylopez_lg_99_cortes',
            'bylopez_lg_99_retiro_liquidaciones', 'bylopez_lg_99_retiro_eventos', 'bylopez_lg_99_retiros', 'bylopez_lg_99_cartera',
            'bylopez_lg_99_movimientos'] as $tabla) {
            Schema::dropIfExists($tabla);
        }
    }
};
