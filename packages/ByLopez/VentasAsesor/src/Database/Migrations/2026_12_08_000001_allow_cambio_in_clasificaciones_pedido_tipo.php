<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/*
 * POSVENTA (D-PV-06): el tipo de operacion `cambio` para el pedido que nace de un cambio de prenda. Solo amplia el CHECK de
 * `bylopez_va_clasificaciones_pedido.tipo_operacion`; no toca ningun dato existente.
 *
 * Antes de desplegar a produccion esta migracion es OBLIGATORIA: sin ella, crear un pedido de cambio falla en el CHECK.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE bylopez_va_clasificaciones_pedido DROP CONSTRAINT bvacp_tipo_chk');
        DB::statement("ALTER TABLE bylopez_va_clasificaciones_pedido ADD CONSTRAINT bvacp_tipo_chk CHECK (tipo_operacion IN ('venta_normal', 'muestra', 'reposicion', 'garantia', 'cambio'))");
    }

    public function down(): void
    {
        DB::table('bylopez_va_clasificaciones_pedido')->where('tipo_operacion', 'cambio')->limit(1)->get()->isNotEmpty()
            && throw new RuntimeException('Hay pedidos de cambio: no se puede volver al CHECK anterior sin reclasificarlos.');

        DB::statement('ALTER TABLE bylopez_va_clasificaciones_pedido DROP CONSTRAINT bvacp_tipo_chk');
        DB::statement("ALTER TABLE bylopez_va_clasificaciones_pedido ADD CONSTRAINT bvacp_tipo_chk CHECK (tipo_operacion IN ('venta_normal', 'muestra', 'reposicion', 'garantia'))");
    }
};
