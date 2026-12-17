<?php

namespace ByLopez\Cargues\Extensiones\Conciliacion99;

use ByLopez\Cargues\Contracts\ExtensionTipo;
use ByLopez\Cargues\Exceptions\OperacionInvalidaException;
use ByLopez\Cargues\Extensiones\Concerns\AplicaPorFila;
use ByLopez\Cargues\Models\Carga;
use ByLopez\Cargues\Services\Configuracion\ConexionTipo;
use ByLopez\Cargues\Support\Estados;
use ByLopez\Logistica\Services\Conciliacion99\Fuentes99;
use Closure;
use Illuminate\Database\DetectsLostConnections;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Throwable;
use Webkul\User\Models\Admin;

/**
 * Base de los tipos «99 Envíos — Cartera / Extracto / Retiros» (Cargues doc 21 §4). La regla vive en Logística (Fuentes99, Clasificador99):
 *  - derivar (al PREPARAR, solo lectura): normaliza importes en centavos, fechas, conceptos y la huella de identidad; decide el plan.
 *  - aplicar (EJECUTAR, después del procedimiento): registra fila por fila en las tablas de 99, una transacción por fila, idempotente.
 * Ningún tipo crea pagos ni movimientos de cuenta: las propuestas las aprueba un administrador en Logística › Cuentas › 99 Envíos.
 */
abstract class Fuente99Extension implements ExtensionTipo
{
    use AplicaPorFila;
    use DetectsLostConnections;

    /** @var array<int, array<int, array<string,mixed>>> */
    protected array $analisis = [];

    public function __construct(protected ConexionTipo $conexiones, protected Fuentes99 $fuentes) {}

    /** @param  array<int, array<string,mixed>>  $filas  @return array<int, array<string,mixed>> */
    abstract protected function analizar(Carga $carga, array $filas): array;

    /** @return array{estado:string, mensaje:string} */
    abstract protected function aplicarFila(Carga $carga, object $f): array;

    /** Al terminar la ejecución (p. ej. reclasificar la cartera). */
    protected function despues(Carga $carga, array $tocadas): void {}

    public function derivar(Carga $carga, array $filas): array
    {
        if (! isset($this->analisis[$carga->id])) {
            $datos = DB::table('bylopez_cg_carga_datos')->where('carga_id', $carga->id)->where('estado_final', Estados::FILA_PENDIENTE)->orderBy('fila_origen')
                ->get(['id', 'datos_normalizados']);
            $todas = [];

            foreach ($datos as $d) {
                $todas[(int) $d->id] = (array) (json_decode((string) $d->datos_normalizados, true)['valores'] ?? []);
            }

            $this->analisis[$carga->id] = $this->analizar($carga, $todas);
        }

        return array_intersect_key($this->analisis[$carga->id], $filas);
    }

    public function aplicar(Carga $carga, array $map, Closure $progreso): void
    {
        $tabla = (string) $map['tabla'];
        $this->exigirMismaBase((string) ((array) $carga->config_congelada)['conexion']);
        $this->exigirAdministrador($carga);
        $total = (int) DB::table($tabla)->where('cg_carga_id', $carga->id)->whereNull('cg_estado')->count();
        $hechas = 0;
        $tocadas = [];
        $progreso(0, $total);

        DB::table($tabla)->where('cg_carga_id', $carga->id)->whereNull('cg_estado')->orderBy('cg_fila_origen')->chunkById(200, function ($lote) use ($carga, $tabla, $total, &$hechas, &$tocadas, $progreso) {
            foreach ($lote as $f) {
                try {
                    // Una transacción por fila; un interbloqueo con otra carga del mismo archivo se reintenta (Fuentes99::INTENTOS_FILA).
                    $this->fuentes->enTransaccionDeFila(function () use ($carga, $tabla, $f, &$tocadas) {
                        $r = $this->aplicarFila($carga, $f);
                        $tocadas[] = $r['ref'] ?? null;
                        $this->marcar($tabla, (int) $f->cg_id, $r['estado'], $r['estado'] === Estados::FILA_APLICADA ? 'registrada' : 'sin_cambio', $r['codigo'] ?? null, $r['mensaje']);
                    });
                } catch (Throwable $e) {
                    if ($this->causedByLostConnection($e)) {
                        throw $e;
                    }

                    report($e);
                    $this->marcar($tabla, (int) $f->cg_id, Estados::FILA_RECHAZADA, null, $e instanceof QueryException ? 'ERROR_BD' : 'ERROR_INESPERADO',
                        'Error '.($e instanceof QueryException ? 'de base de datos' : 'inesperado').' ('.class_basename($e).'): no se registró esta fila.');
                }

                $progreso(++$hechas, $total);
            }
        }, 'cg_id');

        $this->despues($carga, array_values(array_filter($tocadas)));
    }

    /** Los cargues financieros solo los ejecuta un administrador activo (doc 21 §9). */
    protected function exigirAdministrador(Carga $carga): void
    {
        $admin = Admin::query()->find((int) $carga->admin_id);

        if (! $admin || (int) $admin->role_id !== (int) config('cargues.rol_administrador_id') || ! $admin->status) {
            throw new OperacionInvalidaException('ACTOR_NO_ADMINISTRADOR', 'Los cargues financieros de 99 Envíos solo los ejecuta un administrador activo. No se registró nada.');
        }
    }
}
