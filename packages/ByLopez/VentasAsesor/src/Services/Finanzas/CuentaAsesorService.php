<?php

namespace ByLopez\VentasAsesor\Services\Finanzas;

use ByLopez\VentasAsesor\Models\AsesorAbono;
use ByLopez\VentasAsesor\Models\AsesorEsquemaPago;
use ByLopez\VentasAsesor\Models\ComisionAbono;
use ByLopez\VentasAsesor\Services\Tableros\TableroGerencialService;
use ByLopez\VentasAsesor\Support\Finanzas\CatalogoFinanzas;
use ByLopez\VentasAsesor\Support\Finanzas\MesFinanzas;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Doc. 38 — CUENTA DEL MES de una asesora: lo que se le debe (devengado) frente a lo que se le pago, y lo que le cuesta a la
 * empresa.
 *
 *  - Pago fijo (basico, auxilio y otros pagos fijos) del mes COMPLETO, prorrateado por los dias en que rige cada version del
 *    esquema (dias calendario / dias del mes). Si entra el 16 de un mes de 30 dias, se causa la mitad.
 *  - Carga prestacional = basico causado × %. Es costo de la empresa, no plata que recibe la asesora.
 *  - Comision del mes = la misma que el Tablero gerencial (una vez por linea; estimada o habilitada), por pedidos del mes.
 *  - Pagado = pagos registrados aqui con ese MES al que corresponden + comisiones pagadas por Liquidaciones con fecha en el mes.
 *  - Bonos (CatalogoFinanzas::CONCEPTOS_EXTRA) = plata extra: se suman a lo que se le debe y a lo que cuesta (no reducen el saldo).
 */
class CuentaAsesorService
{
    public function __construct(
        protected EsquemaPagoService $esquemas,
        protected TableroGerencialService $tableros,
    ) {}

    /**
     * @return array{configurado: bool, tipo: ?string, basico: float, auxilio: float, otros: float, carga: float, fijo: float,
     *               tramos: list<array{desde: string, hasta: string, dias: int, esquema: AsesorEsquemaPago}>}
     */
    public function fijoDelMes(int $asesorAdminId, MesFinanzas $mes): array
    {
        $salida = ['configurado' => false, 'tipo' => null, 'basico' => 0.0, 'auxilio' => 0.0, 'otros' => 0.0, 'carga' => 0.0, 'fijo' => 0.0, 'tramos' => []];
        $diasMes = $mes->dias();
        $inicioMes = $mes->inicio->toDateString();
        $finMes = $mes->fin->toDateString();

        foreach ($this->esquemas->vigentesEnMes($asesorAdminId, $mes) as $e) {
            $desde = max($e->vigente_desde->toDateString(), $inicioMes);
            $hasta = min($e->vigente_hasta?->toDateString() ?? $finMes, $finMes);
            $dias = (int) CarbonImmutable::parse($desde, MesFinanzas::ZONA)->diffInDays(CarbonImmutable::parse($hasta, MesFinanzas::ZONA));

            if ($dias <= 0) {
                continue;
            }

            $f = $dias / $diasMes;
            $basico = (float) $e->basico_mensual * $f;
            $salida['configurado'] = true;
            $salida['tipo'] = $e->tipo;
            $salida['basico'] += $basico;
            $salida['auxilio'] += (float) $e->auxilio_transporte * $f;
            $salida['otros'] += $e->totalOtros() * $f;
            $salida['carga'] += $basico * (float) $e->carga_prestacional_pct / 100;
            $salida['tramos'][] = ['desde' => $desde, 'hasta' => $hasta, 'dias' => $dias, 'esquema' => $e];
        }

        foreach (['basico', 'auxilio', 'otros', 'carga'] as $k) {
            $salida[$k] = round($salida[$k], 2);
        }

        $salida['fijo'] = round($salida['basico'] + $salida['auxilio'] + $salida['otros'], 2);

        return $salida;
    }

    /**
     * `extras` = lo pagado con conceptos EXTRA (bonos): plata adicional que no abona al saldo, sino que se suma a lo que se le debe.
     *
     * @return array{registrado: float, por_concepto: array<string, float>, extras: float, liquidaciones: float, total: float}
     */
    public function pagadoDelMes(int $asesorAdminId, MesFinanzas $mes): array
    {
        $porConcepto = AsesorAbono::query()->where('asesor_admin_id', $asesorAdminId)->where('periodo', $mes->clave)->where('estado', AsesorAbono::VIGENTE)
            ->groupBy('concepto')->selectRaw('concepto, SUM(valor) as total')->pluck('total', 'concepto')->map(fn ($v) => round((float) $v, 2))->all();

        $liquidaciones = $this->comisionesPagadasPorLiquidacion($asesorAdminId, $mes->inicio->toDateString(), $mes->fin->toDateString());
        $registrado = round(array_sum($porConcepto), 2);
        $extras = round(array_sum(array_intersect_key($porConcepto, array_flip(CatalogoFinanzas::CONCEPTOS_EXTRA))), 2);

        return ['registrado' => $registrado, 'por_concepto' => $porConcepto, 'extras' => $extras, 'liquidaciones' => $liquidaciones, 'total' => round($registrado + $liquidaciones, 2)];
    }

    /** Ventas, ganancia bruta y comision de la asesora en el mes (mismas reglas del Tablero gerencial). @return array{unidades: int, venta: float, costo: float, comision: float} */
    public function ventasDelMes(int $asesorAdminId, MesFinanzas $mes): array
    {
        $t = ['unidades' => 0, 'venta' => 0.0, 'costo' => 0.0, 'comision' => 0.0];
        [$desde, $hasta] = $mes->limitesApp();

        $this->tableros->recorrer($desde, $hasta, function (array $l) use (&$t, $asesorAdminId) {
            if ($l['asesora_id'] !== $asesorAdminId) {
                return;
            }

            $t['unidades'] += $l['unidades'];
            $t['venta'] += $l['venta'];
            $t['costo'] += $l['costo'];
            $t['comision'] += $l['comision'];
        });

        return ['unidades' => $t['unidades'], 'venta' => round($t['venta'], 2), 'costo' => round($t['costo'], 2), 'comision' => round($t['comision'], 2)];
    }

    /**
     * Cuenta completa del mes para la ficha de la asesora.
     *
     * @param  ?array{unidades: int, venta: float, costo: float, comision: float}  $ventas  si ya se calcularon (Finanzas del mes)
     * @return array<string, mixed>
     */
    public function cuenta(int $asesorAdminId, MesFinanzas $mes, ?array $ventas = null): array
    {
        $fijo = $this->fijoDelMes($asesorAdminId, $mes);
        $pagado = $this->pagadoDelMes($asesorAdminId, $mes);
        $ventas ??= $this->ventasDelMes($asesorAdminId, $mes);
        // Lo que se le debe = pago fijo + comision + bonos (plata extra: se paga y se causa a la vez, no reduce el saldo).
        $devengado = round($fijo['fijo'] + $ventas['comision'] + $pagado['extras'], 2);

        return [
            'mes' => $mes,
            'fijo' => $fijo,
            'ventas' => $ventas,
            'comision' => $ventas['comision'],
            'bonos' => $pagado['extras'],
            'devengado' => $devengado,
            'pagado' => $pagado,
            'saldo' => round($devengado - $pagado['total'], 2),
            'costo_empresa' => round($devengado + $fijo['carga'], 2),
            'ganancia_bruta' => round($ventas['venta'] - $ventas['costo'], 2),
            'deja' => round($ventas['venta'] - $ventas['costo'] - $devengado - $fijo['carga'], 2),
            'abonos' => AsesorAbono::query()->where('asesor_admin_id', $asesorAdminId)->where('periodo', $mes->clave)
                ->orderByDesc('fecha_pago')->orderByDesc('id')->get(),
        ];
    }

    /** Comisiones pagadas por «Comisiones › Liquidaciones» (abonos − reversos) con fecha de pago en [desde, hasta). */
    public function comisionesPagadasPorLiquidacion(?int $asesorAdminId, string $desde, string $hasta): float
    {
        $filas = DB::table('bylopez_va_comision_abonos')
            ->when($asesorAdminId !== null, fn ($q) => $q->where('asesor_admin_id', $asesorAdminId))
            ->where('fecha_pago', '>=', $desde)->where('fecha_pago', '<', $hasta)
            ->groupBy('tipo')->selectRaw('tipo, SUM(monto) as total')->pluck('total', 'tipo');

        return round((float) ($filas[ComisionAbono::ABONO] ?? 0) - (float) ($filas[ComisionAbono::REVERSO] ?? 0), 2);
    }
}
