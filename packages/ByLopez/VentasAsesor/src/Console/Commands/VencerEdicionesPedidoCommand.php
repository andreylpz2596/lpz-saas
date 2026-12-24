<?php

namespace ByLopez\VentasAsesor\Console\Commands;

use ByLopez\VentasAsesor\Services\Edicion\EditarPedidoService;
use Illuminate\Console\Command;

/**
 * Editar pedido (doc 36): vence las ediciones que llevan mas de 2 horas sin guardarse. Devuelve al stock la reserva que retenian y
 * descarta su borrador; el pedido original no cambia. Se programa cada 10 minutos (`schedule:run`); ademas, abrir una edicion revisa
 * las vencidas, asi que el cron solo es la red de seguridad cuando nadie edita.
 */
class VencerEdicionesPedidoCommand extends Command
{
    protected $signature = 'ventas-asesor:ediciones:vencer';

    protected $description = 'Vence las ediciones de pedido sin guardar (devuelve el stock retenido y descarta su borrador)';

    public function handle(EditarPedidoService $ediciones): int
    {
        $n = $ediciones->vencerVencidas();
        $this->info($n === 0 ? 'No hay ediciones vencidas.' : "Ediciones vencidas: {$n}.");

        return self::SUCCESS;
    }
}
