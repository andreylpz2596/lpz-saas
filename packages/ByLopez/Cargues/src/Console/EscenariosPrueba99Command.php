<?php

namespace ByLopez\Cargues\Console;

use ByLopez\Cargues\Support\Prueba99\ArchivosEscenarios99;
use ByLopez\Cargues\Support\Prueba99\Escenarios99;
use ByLopez\Cargues\Support\Prueba99\PreparadorEscenarios99;
use Illuminate\Console\Command;
use Throwable;
use Webkul\User\Models\Admin;

/**
 * Escenarios SINTÉTICOS A–J de la conciliación 99 Envíos para validar a mano en PRUEBAS (Cargues doc 21 §13).
 *
 *   php artisan cargues:c99-escenarios-prueba --admin=1 [--corrida=AAAAMMDDHHMM] [--salida=storage/app/c99-escenarios/<corrida>]
 *
 * 1. Crea, con los servicios oficiales, un producto C99P de prueba, su stock, 9 clientes y 9 pedidos (envío nacional, contra entrega) y los
 *    despacha con guía de 99 Envíos (PreparadorEscenarios99). No registra entregas, pagos, cobros, retiros ni movimientos de cuenta.
 * 2. Escribe los 4 Excel de 99 (envíos, cartera, extracto, retiros), la matriz de resultados, los comprobantes SINTÉTICOS y el LEEME.
 * Nunca se ejecuta en producción. No necesita la cuenta VALIDAR (sí la necesitan los cargues que Camilo hace después).
 */
class EscenariosPrueba99Command extends Command
{
    protected $signature = 'cargues:c99-escenarios-prueba {--admin= : id del administrador que actúa (rol con todos los permisos)} {--corrida= : identificador de la tanda} {--salida= : carpeta de salida}';

    protected $description = 'Prepara en pruebas los pedidos sintéticos A–J de la conciliación 99 y genera los 4 Excel, la matriz y los comprobantes sintéticos';

    public function handle(PreparadorEscenarios99 $preparador): int
    {
        if (app()->environment('production')) {
            $this->error('No se ejecuta en producción.');

            return self::FAILURE;
        }

        $admin = Admin::query()->find((int) $this->option('admin'));

        if (! $admin) {
            $this->error('Indique un administrador existente: --admin=ID');

            return self::FAILURE;
        }

        $corrida = (string) ($this->option('corrida') ?: now()->format('YmdHi'));

        if (! preg_match('/^[A-Za-z0-9]{4,16}$/', $corrida)) {
            $this->error('La corrida admite solo letras y números (4 a 16).');

            return self::FAILURE;
        }

        $sucursal = (string) config('logistica.conciliacion_99.sucursal', '');

        try {
            $datos = $preparador->preparar($admin, $corrida, fn (string $m) => $this->line('  '.$m));
        } catch (Throwable $e) {
            $this->error('Se detuvo la preparación: '.$e->getMessage());
            $this->warn('Lo creado antes del error queda identificado con «'.PreparadorEscenarios99::PREFIJO.' '.$corrida.'». Repita con otra --corrida.');

            return self::FAILURE;
        }

        $x = Escenarios99::construir($datos['guias'], $sucursal, now(), $datos['sin_pedido'], PreparadorEscenarios99::PREFIJO.$corrida);
        $dir = (string) ($this->option('salida') ?: storage_path('app/c99-escenarios/'.$corrida));
        $rutas = ArchivosEscenarios99::escribir($x, $dir, $corrida, $sucursal);

        $this->info("Escenario E (sin pedido): guía {$datos['sin_pedido']}.");
        $this->table(['Escenario', 'Pedido', 'Guía', 'R', 'Cobrado', 'Neto acreditado', 'Diferencia'], array_map(fn ($f) => array_slice($f, 0, 7), $x['matriz']));
        $this->info('Archivos en '.$dir.':');

        foreach ($rutas as $r) {
            $this->line('  '.basename($r));
        }

        $this->info('Siga el LEEME.txt (orden de carga 1 → 2 → 3 → 4).');

        return self::SUCCESS;
    }
}
