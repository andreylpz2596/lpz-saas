<?php

namespace ByLopez\VentasAsesor\Console\Commands;

use ByLopez\VentasAsesor\Models\CuentaRecaudo;
use ByLopez\VentasAsesor\Services\CuentasRecaudo\AsignadorCuentaRecaudo;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Doc. 38: asigna la cuenta de recaudo a las transferencias.
 *  - Sin opciones (programado cada 10 min): termina los pagos `pendiente` de hace mas de 2 minutos (lectura local del comprobante).
 *  - --historicos: pagos anteriores a las cuentas (sin procesar nunca). VISTA PREVIA por defecto (D-CR-1): solo muestra la
 *    propuesta; --aplicar la guarda. La lectura es LOCAL (Tesseract del servidor): ningun comprobante sale del servidor.
 */
class AsignarCuentasRecaudoCommand extends Command
{
    protected $signature = 'ventas-asesor:cuentas-recaudo:asignar
        {--historicos : Pagos antiguos que nunca se procesaron}
        {--desde= : (historicos) Fecha minima del pago, AAAA-MM-DD}
        {--limite=200 : Maximo de pagos por corrida}
        {--aplicar : (historicos) Guarda la propuesta. Sin esto solo informa}';

    protected $description = 'Asigna la cuenta de recaudo de las transferencias leyendo su comprobante (local)';

    public function handle(AsignadorCuentaRecaudo $asignador): int
    {
        $limite = max(1, min(5000, (int) $this->option('limite')));

        if (! $this->option('historicos')) {
            $ids = DB::table('bylopez_va_pagos')->where('cuenta_asignacion', AsignadorCuentaRecaudo::PENDIENTE)
                ->where('updated_at', '<=', now()->subMinutes(2))->orderBy('id')->limit($limite)->pluck('id');

            foreach ($ids as $id) {
                $asignador->asignar((int) $id, true);
            }

            $this->info('Pendientes procesados: '.$ids->count());

            return self::SUCCESS;
        }

        $aplicar = (bool) $this->option('aplicar');
        $desde = $this->option('desde');
        $this->info('Base: '.DB::connection()->getDatabaseName().($aplicar ? ' — APLICANDO' : ' — vista previa (nada se guarda en los pagos)'));

        $ids = DB::table('bylopez_va_pagos')->whereNull('cuenta_asignacion')
            ->whereNotIn('estado', ['rechazado', 'reversado'])
            ->when(is_string($desde) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $desde), fn ($q) => $q->where('fecha_pago', '>=', $desde))
            ->orderByDesc('id')->limit($limite)->pluck('id');

        $alias = CuentaRecaudo::query()->pluck('alias', 'id');
        $cuenta = [];

        foreach ($ids as $id) {
            $r = $asignador->asignar((int) $id, true, $aplicar);

            if ($r === null) {
                continue;
            }

            $nombre = $r['cuenta_id'] ? ($alias[$r['cuenta_id']] ?? '#'.$r['cuenta_id']) : 'SIN IDENTIFICAR';
            $cuenta[$nombre] = ($cuenta[$nombre] ?? 0) + 1;
            $this->line("  pago #{$id}: {$nombre}".($r['cuenta_id'] ? " (por {$r['asignacion']})" : ' — '.$r['motivo']));
        }

        $this->newLine();
        foreach ($cuenta as $nombre => $n) {
            $this->line("  {$nombre}: {$n}");
        }

        return self::SUCCESS;
    }
}
