<?php

namespace ByLopez\Cargues\Console;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Archivos SINTÉTICOS de 99 Envíos para validar a mano la conciliación en PRUEBAS (Cargues doc 21 §12). Solo LEE la base.
 *
 *   php artisan cargues:c99-archivos-prueba --pedidos=ID_A,ID_B,ID_C,ID_D [--salida=storage/app/c99-prueba]
 *
 * Cada pedido debe estar DESPACHADO con una guía de 99 Envíos (origen 99, contra entrega). Los importes salen del recaudo esperado R de
 * cada guía, con los mismos patrones de los archivos reales:
 *   A «como BYL-387»  cobro completo; 99 descuenta 165,78 más que el flete cobrado          → diferencia −165,78
 *   B «como BYL-291»  cobro completo; el servicio de 99 supera el flete cobrado en 22.765,45 → diferencia −22.765,45
 *   C «como BYL-264»  cobro completo; 99 acredita 7.124,70 de más                            → diferencia +7.124,70
 *   D «cobro parcial»  99 cobró 20.000 menos de lo que debe el cliente                        → el resto sigue en Cartera
 *   E guía SIN pedido en ByLopez (número que no existe)                                       → incidencia, vínculo manual
 * Retiros: uno «pagado» por la suma acreditada de A–D (para recibirlo y distribuirlo) y uno «Rechazado» (no se puede recibir).
 * Nunca se ejecuta en producción.
 */
class ArchivosPrueba99Command extends Command
{
    protected $signature = 'cargues:c99-archivos-prueba {--pedidos= : Cuatro ids de pedido (casos A,B,C,D), despachados con guía de 99} {--salida= : Carpeta de salida}';

    protected $description = 'Genera los 4 archivos sintéticos de 99 Envíos (envíos, cartera, extracto, retiros) para validar la conciliación en pruebas';

    /** [caso, ajuste del valor cobrado sobre R, servicio de 99 (flete)] — importes de los archivos reales. */
    protected const CASOS = [
        'A' => ['como BYL-387', 15149.00, 15314.78],
        'B' => ['como BYL-291', 12966.00, 35731.45],
        'C' => ['como BYL-264', 23139.00, 16014.30],
        'D' => ['cobro parcial', -20000.00, 10000.00],
    ];

    public function handle(): int
    {
        if (app()->environment('production')) {
            $this->error('No se ejecuta en producción.');

            return self::FAILURE;
        }

        $ids = array_values(array_filter(array_map('intval', explode(',', (string) $this->option('pedidos')))));

        if (count($ids) !== 4) {
            $this->error('Indique exactamente 4 pedidos: --pedidos=A,B,C,D');

            return self::FAILURE;
        }

        $sucursal = (string) config('logistica.conciliacion_99.sucursal', '');
        $hoy = now();
        $envios = $cartera = $extracto = [];
        $acreditadoTotal = 0.0;

        foreach (array_combine(array_keys(self::CASOS), $ids) as $caso => $orderId) {
            $g = DB::table('bylopez_lg_guias')->where('order_id', $orderId)->where('origen_guia', '99envios')->orderByDesc('id')->first(['numero_guia', 'recaudo_esperado', 'created_at']);

            if (! $g || ! $g->numero_guia || (float) $g->recaudo_esperado <= 0) {
                $this->error("Pedido {$orderId} (caso {$caso}): no tiene guía de 99 Envíos contra entrega con recaudo esperado.");

                return self::FAILURE;
            }

            [$nombre, $ajuste, $servicio] = self::CASOS[$caso];
            $r = (float) $g->recaudo_esperado;
            $cobrado = round($r + $ajuste, 2);
            $acreditado = round($cobrado - $servicio, 2);
            $acreditadoTotal += $acreditado;

            $envios[] = ['interrapidisimo', $g->numero_guia, date('Y-m-d H:i:s', strtotime((string) $g->created_at)), $hoy->format('Y-m-d H:i:s'), 'Entregada', $this->n($cobrado), $this->n($servicio), '0', 'Seguro 99', '1'];
            $cartera[] = [$sucursal, $g->numero_guia, $this->n($cobrado), $this->n($servicio), $this->n($acreditado), $hoy->toDateString(), 'Entregada', 'pagado'];
            $extracto[] = [$hoy->format('d/m/Y, H:i:s'), 'Entrada', 'preenvio pagado', $g->numero_guia, $this->pesos($acreditado), $sucursal];
            $this->line("Caso {$caso} ({$nombre}) · pedido {$orderId} · guía {$g->numero_guia} · R ".$this->pesos($r).' · cobrado '.$this->pesos($cobrado).' · acreditado '.$this->pesos($acreditado).' · diferencia '.$this->pesos($acreditado - min($r, $cobrado)));
        }

        // E: guía que no existe en ByLopez.
        $sinPedido = '24099'.str_pad((string) random_int(0, 99999999), 8, '0', STR_PAD_LEFT);
        $cartera[] = [$sucursal, $sinPedido, '50000', '10000', '40000', $hoy->toDateString(), 'Entregada', 'pagado'];
        $extracto[] = [$hoy->format('d/m/Y, H:i:s'), 'Entrada', 'preenvio pagado', $sinPedido, $this->pesos(40000), $sucursal];
        $this->line("Caso E (sin pedido) · guía {$sinPedido} · acreditado $ 40.000");

        $retiros = [
            [$hoy->toDateString(), $this->pesos($acreditadoTotal), 'pagado', 'C99P-'.$hoy->format('His').'-1', $hoy->toDateString(), '0', $this->pesos($acreditadoTotal), 'Prueba C99', '****0000', $sucursal],
            [$hoy->toDateString(), $this->pesos(15000), 'Rechazado', 'C99P-'.$hoy->format('His').'-2', '', '0', $this->pesos(15000), 'Prueba C99 rechazado', '****0000', $sucursal],
        ];

        $dir = (string) ($this->option('salida') ?: storage_path('app/c99-prueba/'.$hoy->format('Ymd-His')));
        @mkdir($dir, 0770, true);
        $this->csv("{$dir}/1_envios_completos.csv", ['Transportadora (código o nombre de 99 Envíos)', 'Número de guía', 'Fecha de envío', 'Fecha de actualización del estado', 'Estado del envío (texto del proveedor)', 'Valor comercial', 'Valor del servicio (literal)', 'Valor del seguro', 'Seguro', 'Aplica contrapago'], $envios);
        $this->csv("{$dir}/2_cartera_completa.csv", ['Cód. Sucursal', 'Nº Guía', 'Valor Comercial', 'Flete', 'Consignado', 'Fecha Consig.', 'Estado Envío', 'Estado Pago'], $cartera);
        $this->csv("{$dir}/3_extracto_cartera.csv", ['Fecha', 'Tipo', 'Concepto', 'Número guía', 'Valor', 'Sucursal'], $extracto);
        $this->csv("{$dir}/4_historial_retiros.csv", ['Fecha', 'Valor Solicitado', 'Estado', 'ID', 'Fecha proceso', 'Comisión', 'Neto', 'Referencia', 'Cuenta', 'Sucursal'], $retiros);
        $this->info("Archivos en {$dir} (orden de carga: 1 → 2 → 3 → 4). Retiro pagado por ".$this->pesos($acreditadoTotal).'.');

        return self::SUCCESS;
    }

    protected function n(float $v): string
    {
        return number_format($v, 2, '.', '');
    }

    protected function pesos(float $v): string
    {
        return '$'.number_format($v, 2, ',', '.');
    }

    protected function csv(string $ruta, array $encabezado, array $filas): void
    {
        $h = fopen($ruta, 'wb');
        fwrite($h, "\xEF\xBB\xBF");
        fputcsv($h, $encabezado, ';');

        foreach ($filas as $f) {
            fputcsv($h, $f, ';');
        }

        fclose($h);
    }
}
