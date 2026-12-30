<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Doc. 38 — Finanzas del negocio (entra, sale, sobra, pierdo). Todo configurable desde pantallas:
 *  - esquema de pago de cada asesora (solo comision, basico + comision, solo basico, sin pago), versionado con vigencia;
 *  - abonos (pagos) a la asesora: libro inmutable, se anula con motivo, nunca se borra;
 *  - categorias de gastos (con su TIPO, que decide si cuentan en la utilidad o solo en la caja) y presupuesto mensual;
 *  - gastos fijos (plantillas: arriendo, servicios...) que el sistema propone cada mes;
 *  - gastos registrados (pendientes o pagados), con soporte, anulables con motivo.
 * Solo tablas nuevas: no altera ninguna tabla existente.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('bylopez_va_asesor_esquemas_pago', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('asesor_admin_id');
            $table->unsignedInteger('version');
            $table->string('tipo', 20);
            $table->decimal('basico_mensual', 14, 2)->default(0);
            $table->decimal('auxilio_transporte', 14, 2)->default(0);
            $table->decimal('carga_prestacional_pct', 6, 3)->default(0);
            $table->json('otros_conceptos')->nullable();
            $table->string('frecuencia_pago', 20)->default('mensual');
            $table->date('vigente_desde');
            $table->date('vigente_hasta')->nullable();
            $table->boolean('activo')->default(true);
            $table->string('motivo', 500);
            $table->unsignedInteger('creado_por_admin_id')->nullable();
            $table->string('creado_por_name_snapshot', 191)->nullable();
            $table->unsignedInteger('reemplazado_por_admin_id')->nullable();
            $table->timestamps();

            $table->index(['asesor_admin_id', 'activo', 'vigente_desde'], 'bvaep_asesor_vigencia_idx');
            $table->foreign('asesor_admin_id', 'bvaep_admin_fk')->references('id')->on('admins')->restrictOnDelete();
        });

        Schema::create('bylopez_va_asesor_abonos', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('asesor_admin_id');
            $table->date('fecha_pago');
            $table->char('periodo', 7);
            $table->string('concepto', 20);
            $table->decimal('valor', 14, 2);
            $table->string('medio', 30);
            $table->string('referencia', 120)->nullable();
            $table->string('nota', 500)->nullable();
            $table->string('soporte_ruta', 255)->nullable();
            $table->string('soporte_nombre', 191)->nullable();
            $table->string('soporte_mime', 100)->nullable();
            $table->string('estado', 20)->default('vigente');
            $table->timestamp('anulado_en')->nullable();
            $table->unsignedInteger('anulado_por_admin_id')->nullable();
            $table->string('anulado_por_name_snapshot', 191)->nullable();
            $table->string('motivo_anulacion', 500)->nullable();
            $table->string('idempotency_key', 64);
            $table->unsignedInteger('registrado_por_admin_id')->nullable();
            $table->string('registrado_por_name_snapshot', 191)->nullable();
            $table->timestamps();

            $table->unique('idempotency_key', 'bvaab_idem_unique');
            $table->index(['asesor_admin_id', 'periodo', 'estado'], 'bvaab_asesor_periodo_idx');
            $table->index(['fecha_pago', 'estado'], 'bvaab_fecha_idx');
            $table->foreign('asesor_admin_id', 'bvaab_admin_fk')->references('id')->on('admins')->restrictOnDelete();
        });

        Schema::create('bylopez_va_fin_categorias', function (Blueprint $table) {
            $table->id();
            $table->string('codigo', 60);
            $table->string('nombre', 120);
            $table->string('tipo', 20);
            $table->string('descripcion', 255)->nullable();
            $table->decimal('presupuesto_mensual', 14, 2)->nullable();
            $table->boolean('activo')->default(true);
            $table->unsignedSmallInteger('orden')->default(0);
            $table->unsignedInteger('creado_por_admin_id')->nullable();
            $table->timestamps();

            $table->unique('codigo', 'bvafc_codigo_unique');
            $table->index(['tipo', 'activo'], 'bvafc_tipo_idx');
        });

        Schema::create('bylopez_va_fin_gastos_fijos', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('categoria_id');
            $table->string('nombre', 120);
            $table->string('proveedor', 120)->nullable();
            $table->decimal('valor_estimado', 14, 2);
            $table->unsignedTinyInteger('dia_pago')->default(1);
            $table->unsignedTinyInteger('cada_meses')->default(1);
            $table->char('desde', 7);
            $table->char('hasta', 7)->nullable();
            $table->string('nota', 500)->nullable();
            $table->boolean('activo')->default(true);
            $table->unsignedInteger('creado_por_admin_id')->nullable();
            $table->string('creado_por_name_snapshot', 191)->nullable();
            $table->timestamps();

            $table->index(['activo', 'desde'], 'bvafgf_activo_idx');
            $table->foreign('categoria_id', 'bvafgf_categoria_fk')->references('id')->on('bylopez_va_fin_categorias')->restrictOnDelete();
        });

        Schema::create('bylopez_va_fin_gastos', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('categoria_id');
            $table->unsignedBigInteger('gasto_fijo_id')->nullable();
            // "fijo:periodo" mientras el registro esta vivo; NULL al anularlo (asi el mes se puede registrar de nuevo).
            $table->string('clave_fijo', 40)->nullable();
            $table->char('periodo', 7);
            $table->string('descripcion', 200);
            $table->string('proveedor', 120)->nullable();
            $table->decimal('valor', 14, 2);
            $table->string('estado', 20);
            $table->date('fecha_pago')->nullable();
            $table->string('medio', 30)->nullable();
            $table->string('referencia', 120)->nullable();
            $table->string('nota', 500)->nullable();
            $table->string('soporte_ruta', 255)->nullable();
            $table->string('soporte_nombre', 191)->nullable();
            $table->string('soporte_mime', 100)->nullable();
            $table->timestamp('anulado_en')->nullable();
            $table->unsignedInteger('anulado_por_admin_id')->nullable();
            $table->string('anulado_por_name_snapshot', 191)->nullable();
            $table->string('motivo_anulacion', 500)->nullable();
            $table->string('idempotency_key', 64);
            $table->unsignedInteger('registrado_por_admin_id')->nullable();
            $table->string('registrado_por_name_snapshot', 191)->nullable();
            $table->unsignedInteger('pagado_por_admin_id')->nullable();
            $table->string('pagado_por_name_snapshot', 191)->nullable();
            $table->timestamps();

            $table->unique('idempotency_key', 'bvafg_idem_unique');
            // Un gasto fijo aparece UNA vez por mes mientras su registro este vivo (pendiente, pagado o «no aplica»).
            $table->unique('clave_fijo', 'bvafg_clave_fijo_unique');
            $table->index(['gasto_fijo_id', 'periodo'], 'bvafg_fijo_periodo_idx');
            $table->index(['periodo', 'estado'], 'bvafg_periodo_idx');
            $table->index(['fecha_pago', 'estado'], 'bvafg_fecha_idx');
            $table->foreign('categoria_id', 'bvafg_categoria_fk')->references('id')->on('bylopez_va_fin_categorias')->restrictOnDelete();
            $table->foreign('gasto_fijo_id', 'bvafg_fijo_fk')->references('id')->on('bylopez_va_fin_gastos_fijos')->restrictOnDelete();
        });

        $this->sembrarCategorias();
    }

    /**
     * Categorias iniciales (editables y desactivables desde Administracion › Finanzas › Configuracion). El TIPO decide como
     * cuentan: los tipos de resultado restan de la utilidad; `inventario`, `inversion` y `retiro` solo mueven la caja.
     */
    private function sembrarCategorias(): void
    {
        $categorias = [
            // [codigo, nombre, tipo, descripcion]
            ['arriendo', 'Arriendo', 'fijo', 'Local, bodega u oficina'],
            ['administracion_inmueble', 'Administración del inmueble', 'fijo', 'Cuota de propiedad horizontal'],
            ['servicios_publicos', 'Servicios públicos', 'fijo', 'Energía, agua, gas, aseo'],
            ['internet_telefonia', 'Internet y telefonía', 'fijo', 'Planes de internet y celulares'],
            ['software_plataformas', 'Software y plataformas', 'fijo', 'Hosting, dominio, WhatsApp, aplicaciones'],
            ['contador_asesorias', 'Contador y asesorías', 'fijo', 'Honorarios contables, legales'],
            ['seguros', 'Seguros', 'fijo', 'Pólizas del negocio'],
            ['vigilancia', 'Vigilancia y alarma', 'fijo', null],
            ['nomina_administrativa', 'Nómina administrativa', 'personal', 'Sueldos que NO son de asesoras (las asesoras se configuran en su ficha)'],
            ['seguridad_social', 'Seguridad social y parafiscales', 'personal', 'Planilla PILA, si no está incluida en la carga de cada asesora'],
            ['auxiliares_bodega', 'Auxiliares de bodega y empaque', 'personal', 'Pagos por día o por tarea'],
            ['publicidad', 'Publicidad digital', 'variable', 'Meta, TikTok, Google, influenciadores'],
            ['contenido', 'Fotografía y contenido', 'variable', null],
            ['empaques', 'Empaques, bolsas y etiquetas', 'variable', 'Si no están configurados como costo directo por camiseta'],
            ['mensajeria', 'Mensajería y transporte', 'variable', 'Envíos no ligados a un pedido, taxis, acarreos'],
            ['papeleria_aseo', 'Papelería, aseo y cafetería', 'variable', null],
            ['mantenimiento', 'Mantenimiento y reparaciones', 'variable', null],
            ['comisiones_bancarias', 'Comisiones bancarias y datáfono', 'financiero', 'Cuotas de manejo, comisiones de datáfono y pasarelas'],
            ['intereses', 'Intereses de créditos', 'financiero', 'Solo los intereses; el abono a capital va en «Abono a capital de créditos»'],
            ['gmf', 'Gravamen 4x1000', 'financiero', null],
            ['impuestos', 'Impuestos y tasas', 'impuestos', 'Industria y comercio, Régimen Simple, predial, renta'],
            ['perdida_robo', 'Robo o faltante de mercancía', 'perdida', 'Faltantes en conteos, hurtos'],
            ['perdida_dano', 'Mercancía dañada', 'perdida', 'Prendas que se desechan o rematan bajo costo'],
            ['perdida_dinero', 'Dinero no recuperado', 'perdida', 'Cobros que no llegaron, deudas castigadas, faltantes de caja'],
            ['perdida_multas', 'Multas y sanciones', 'perdida', null],
            ['perdida_otras', 'Otras pérdidas', 'perdida', null],
            ['compra_tela', 'Compra de tela e insumos', 'inventario', 'Solo caja: el costo entra a la utilidad cuando se vende la camiseta'],
            ['pago_talleres', 'Pago a cortadores y talleres', 'inventario', 'Solo caja: ya está dentro del costo de cada camiseta'],
            ['compra_mercancia', 'Compra de mercancía terminada', 'inventario', 'Solo caja: ya está dentro del costo de cada camiseta'],
            ['equipos', 'Compra de equipos y muebles', 'inversion', 'Solo caja: máquinas, computadores, estanterías'],
            ['abono_capital', 'Abono a capital de créditos', 'inversion', 'Solo caja: la parte del pago del crédito que no es interés'],
            ['retiro_dueno', 'Retiro del dueño', 'retiro', 'Solo caja: plata que saca el dueño; no es gasto del negocio'],
        ];

        $ahora = now();
        $filas = [];

        foreach ($categorias as $i => [$codigo, $nombre, $tipo, $descripcion]) {
            $filas[] = [
                'codigo' => $codigo, 'nombre' => $nombre, 'tipo' => $tipo, 'descripcion' => $descripcion, 'presupuesto_mensual' => null,
                'activo' => true, 'orden' => ($i + 1) * 10, 'created_at' => $ahora, 'updated_at' => $ahora,
            ];
        }

        DB::table('bylopez_va_fin_categorias')->insertOrIgnore($filas);
    }

    public function down(): void
    {
        Schema::dropIfExists('bylopez_va_fin_gastos');
        Schema::dropIfExists('bylopez_va_fin_gastos_fijos');
        Schema::dropIfExists('bylopez_va_fin_categorias');
        Schema::dropIfExists('bylopez_va_asesor_abonos');
        Schema::dropIfExists('bylopez_va_asesor_esquemas_pago');
    }
};
