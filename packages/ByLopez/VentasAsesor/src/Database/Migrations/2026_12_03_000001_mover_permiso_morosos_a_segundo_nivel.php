<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * «Clientes morosos» pasa de tercer nivel (bajo Cartera) a opcion propia de Ventas Asesor. En Bagisto la clave del menu es tambien
 * el permiso, asi que la hoja cambia de `ventas_asesor.cartera.morosos` a `ventas_asesor.morosos`. Esta migracion la renombra
 * SOLO en los roles que ya la tenian: nadie gana ni pierde acceso. Reversible.
 */
return new class extends Migration
{
    private const ANTES = 'ventas_asesor.cartera.morosos';

    private const AHORA = 'ventas_asesor.morosos';

    public function up(): void
    {
        $this->renombrar(self::ANTES, self::AHORA);
    }

    public function down(): void
    {
        $this->renombrar(self::AHORA, self::ANTES);
    }

    private function renombrar(string $de, string $a): void
    {
        foreach (DB::table('roles')->get(['id', 'permissions']) as $rol) {
            $permisos = json_decode((string) $rol->permissions, true);

            if (! is_array($permisos) || ! in_array($de, $permisos, true)) {
                continue;
            }

            $nuevos = array_values(array_unique(array_map(fn ($p) => $p === $de ? $a : $p, $permisos)));

            DB::table('roles')->where('id', $rol->id)->update(['permissions' => json_encode($nuevos)]);
        }
    }
};
