<?php

namespace ByLopez\VentasAsesor\Console\Commands;

use ByLopez\VentasAsesor\Services\CuentasRecaudo\CuentasRecaudoService;
use Illuminate\Console\Command;

/**
 * Doc. 38: crea las cuentas de ByLopez a partir de los datos de pago de Configuracion › Cotizaciones (Nequi, banco, llaves),
 * marcadas para clientes. Repetible: un numero que ya existe no se duplica. No borra ni cambia la Configuracion.
 */
class ImportarCuentasRecaudoCommand extends Command
{
    protected $signature = 'ventas-asesor:cuentas-recaudo:importar-configuracion';

    protected $description = 'Crea las cuentas de recaudo de ByLopez desde los datos de pago de Configuracion (sin duplicar)';

    public function handle(CuentasRecaudoService $servicio): int
    {
        $creadas = $servicio->importarDeConfiguracion();

        $this->info($creadas === [] ? 'No había cuentas nuevas para crear.' : 'Cuentas creadas: '.implode(', ', $creadas));

        return self::SUCCESS;
    }
}
