<?php

namespace ByLopez\Cargues\Console;

use ByLopez\Cargues\Models\Tipo;
use ByLopez\Cargues\Models\TipoVersion;
use ByLopez\Cargues\Services\Configuracion\ActivarTipoService;
use ByLopez\Cargues\Services\Configuracion\TiposService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Throwable;
use Webkul\User\Models\Admin;

/**
 * Instala (idempotente) los tipos de la conciliación 99 Envíos (docs/21): procedimiento VERSIONADO + tipo con su map, contrato confirmado y
 * versión activa, todo por los servicios del módulo (el motor no instala procedimientos). No crea cargas ni toca datos de negocio.
 *
 *   php artisan cargues:instalar-99 --admin=1
 */
class InstalarTipos99Command extends Command
{
    protected $signature = 'cargues:instalar-99 {--admin= : id del administrador que figura como creador}
        {--recrear : recrea un procedimiento existente cuyo cuerpo difiere del archivo (borra sus permisos EXECUTE: hay que volver a concederlos a VALIDAR)}';

    protected $description = 'Instala o completa los tipos de cargue de la conciliación 99 Envíos (cartera, extracto, retiros).';

    public const TIPOS = [
        'sp_cg_99_cartera_v1' => ['99 Envíos — Cartera completa', 'registrar_cartera', 'Estado de pago por guía (Cartera completa de 99). Vincula con ByLopez por guía completa y propone el cobro al cliente. NO crea pagos: los aprueba el administrador en Logística › Cuentas › 99 Envíos.'],
        'sp_cg_99_extracto_v1' => ['99 Envíos — Extracto de cartera', 'registrar_movimientos', 'Movimientos de la cuenta de 99 (acreditaciones, devoluciones, retiros…). No duplica archivos repetidos o superpuestos. Fuente del importe acreditado con centavos.'],
        'sp_cg_99_retiros_v1' => ['99 Envíos — Historial de retiros', 'registrar_retiros', 'Retiros solicitados en 99 y su estado. El aplicativo NUNCA ejecuta retiros; la recepción bancaria se registra con comprobante en Logística.'],
    ];

    public function handle(TiposService $tipos, ActivarTipoService $activar): int
    {
        $admin = Admin::query()->find((int) $this->option('admin')) ?? Admin::query()->where('role_id', (int) config('cargues.rol_administrador_id'))->orderBy('id')->first();

        if ($admin === null) {
            $this->error('No hay un administrador para figurar como creador.');

            return self::FAILURE;
        }

        $dir = dirname(__DIR__).'/Database/Procedures/';

        // Primero TODOS los procedimientos: así existen para conceder EXECUTE a VALIDAR aunque la activación de un tipo falle.
        foreach (array_keys(self::TIPOS) as $proc) {
            $sql = str_replace('END$$', 'END', preg_replace('/^DELIMITER.*$/m', '', (string) file_get_contents($dir.$proc.'.sql')));
            $this->instalarProcedimiento($proc, trim(preg_split('/^DROP PROCEDURE IF EXISTS '.$proc.';/m', $sql)[1]));
        }

        foreach (self::TIPOS as $proc => [$nombre, $accion, $descripcion]) {
            $tipo = Tipo::query()->whereIn('id', DB::table('bylopez_cg_tipo_versiones')->where('procedimiento', $proc)->pluck('tipo_id'))->first();

            if ($tipo === null) {
                $tipo = $tipos->crear($admin, [
                    'nombre' => $nombre, 'descripcion' => $descripcion, 'conexion' => 'mysql', 'procedimiento' => $proc, 'accion' => $accion,
                    'politica_errores' => 'procesar_validas', 'limites' => null, 'map' => json_decode((string) file_get_contents($dir.$proc.'.map.json'), true),
                ]);
            }

            $v = $tipo->versiones()->orderByDesc('id')->first();

            if ($v->estado !== TipoVersion::ACTIVA) {
                try {
                    $tipos->confirmarContrato($admin, $v);
                } catch (Throwable $e) {
                    $this->line('  contrato: '.mb_substr($e->getMessage(), 0, 160));
                }

                $v = $activar->activar($admin, $v->fresh());
            }

            $this->info($nombre.': tipo '.$tipo->id.', versión '.$v->id.' ('.$v->estado.')');
        }

        return self::SUCCESS;
    }

    /**
     * DROP + CREATE borra los permisos EXECUTE concedidos a la cuenta restringida de VALIDAR (doc 12): por eso solo se crea si falta y
     * no se toca si el cuerpo instalado es el del archivo. Un procedimiento versionado no debería cambiar (un cambio es un _v2); si difiere,
     * se avisa y solo se recrea con --recrear.
     */
    protected function instalarProcedimiento(string $proc, string $crear): void
    {
        $actual = DB::selectOne("SELECT ROUTINE_DEFINITION AS d FROM information_schema.ROUTINES WHERE ROUTINE_SCHEMA = DATABASE() AND ROUTINE_TYPE = 'PROCEDURE' AND ROUTINE_NAME = ?", [$proc]);

        if ($actual === null) {
            DB::unprepared($crear);
            $this->line('  '.$proc.': creado. Conceda EXECUTE a la cuenta de VALIDAR (doc 12).');

            return;
        }

        $normalizar = fn (string $s) => preg_replace('/\s+/', ' ', trim($s));
        $cuerpo = substr($crear, (int) strpos($crear, "\nBEGIN") + 1);

        if ($normalizar((string) $actual->d) === $normalizar($cuerpo)) {
            $this->line('  '.$proc.': sin cambios (se conservan sus permisos).');

            return;
        }

        if (! $this->option('recrear')) {
            $this->warn('  '.$proc.': el instalado difiere del archivo; NO se recrea. Use --recrear y vuelva a conceder EXECUTE a VALIDAR.');

            return;
        }

        DB::unprepared('DROP PROCEDURE IF EXISTS '.$proc);
        DB::unprepared($crear);
        $this->warn('  '.$proc.': recreado. Sus permisos EXECUTE se perdieron: vuelva a concederlos a la cuenta de VALIDAR.');
    }
}
