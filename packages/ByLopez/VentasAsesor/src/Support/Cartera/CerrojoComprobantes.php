<?php

namespace ByLopez\VentasAsesor\Support\Cartera;

use ByLopez\VentasAsesor\Exceptions\ComprobanteFinancieroException as Falla;
use Illuminate\Support\Facades\DB;

/**
 * Cerrojos con nombre (GET_LOCK de MySQL/MariaDB) que serializan el registro de dinero con el MISMO comprobante (sha256) o la
 * MISMA referencia (plataforma + referencia normalizada), aunque vengan de pedidos, clientes o usuarios distintos.
 *
 * Por que: «consultar duplicados → insertar» no basta con dos solicitudes simultaneas (ambas ven «no existe»). Con el cerrojo la
 * segunda espera a que la primera haga COMMIT y entonces SI ve el pago. El indice unico de huellas es la segunda barrera.
 *
 * Anidado (pago combinado / abono combinado): las operaciones internas toman cerrojos, pero se SUELTAN TODOS al salir de la mas
 * externa (despues de su COMMIT o ROLLBACK), nunca antes: si se soltaran tras la parte 1, otra solicitud podria pasar antes del
 * COMMIT de todo el combinado.
 */
class CerrojoComprobantes
{
    private const ESPERA_SEGUNDOS = 15;

    private int $profundidad = 0;

    /** @var array<string, true> */
    private array $tomados = [];

    /**
     * Ejecuta $accion con los cerrojos de esas huellas y referencias tomados (en orden, para no cruzarse con otra solicitud).
     *
     * @template T
     *
     * @param  list<?string>  $huellas  sha256 de los archivos
     * @param  list<?string>  $referencias  clave «plataforma|referencia_normalizada» (o null)
     * @param  callable(): T  $accion
     * @return T
     */
    public function con(array $huellas, array $referencias, callable $accion): mixed
    {
        $this->profundidad++;

        try {
            $nombres = array_merge(
                array_map(fn ($h) => 'va_cmp_'.substr((string) $h, 0, 40), array_filter($huellas)),
                array_map(fn ($r) => 'va_ref_'.substr(hash('sha1', (string) $r), 0, 40), array_filter($referencias)),
            );
            sort($nombres);

            foreach (array_unique($nombres) as $nombre) {
                if (isset($this->tomados[$nombre])) {
                    continue;
                }

                if (! (int) (DB::selectOne('SELECT GET_LOCK(?, ?) AS l', [$nombre, self::ESPERA_SEGUNDOS])->l ?? 0)) {
                    throw new Falla(Falla::EN_CURSO, 'Otro registro con este mismo comprobante o referencia está en curso. Espera unos segundos y revisa si ya quedó registrado.');
                }

                $this->tomados[$nombre] = true;
            }

            return $accion();
        } finally {
            $this->profundidad--;

            if ($this->profundidad === 0) {
                foreach (array_keys($this->tomados) as $nombre) {
                    DB::selectOne('SELECT RELEASE_LOCK(?) AS l', [$nombre]);
                }

                $this->tomados = [];
            }
        }
    }
}
