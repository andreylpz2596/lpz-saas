<?php

namespace ByLopez\Cargues\Support\Prueba99;

use Carbon\CarbonInterface;
use InvalidArgumentException;

/**
 * Escenarios SINTÉTICOS de la conciliación 99 Envíos (Cargues doc 21 §13): filas de los 4 archivos de 99 (Envíos completos, Cartera completa,
 * Extracto de cartera, Historial de retiros) y la matriz de resultados esperados, a partir de las guías REALES de pedidos de prueba.
 * Una sola fuente para el comando de pruebas (cargues:c99-escenarios-prueba) y para las pruebas automáticas (Log29, Cargues): lo que Camilo
 * carga a mano es exactamente lo que las pruebas ejecutan. Es puro (no lee ni escribe la base).
 *
 * Importes en CENTAVOS. R = recaudo esperado de la guía en ByLopez. Patrones tomados de los archivos reales (BYL-387, BYL-291, BYL-264).
 */
final class Escenarios99
{
    /**
     * letra => [nombre, estado del envío, estado de pago en cartera, ajuste del valor cobrado sobre R, servicio (flete) de 99, ¿acredita en el extracto?]
     * La E (guía sin pedido) no tiene pedido en ByLopez y se arma aparte.
     */
    public const CASOS = [
        'A' => ['Cobro exacto', 'Entregada', 'pagado', 1500000, 1500000, true],
        'B' => ['Diferencia pequeña de recaudo (como BYL-387)', 'Entregada', 'pagado', 1514900, 1531478, true],
        'C' => ['Excedente de dinero (como BYL-264)', 'Entregada', 'pagado', 2313900, 1601430, true],
        'D' => ['Cobro parcial', 'Entregada', 'pagado', -2000000, 1000000, true],
        'F' => ['Devolución ratificada pendiente de recepción', 'Devolución ratificada', 'Seguro Antidevoluciones', 0, 333700, false],
        'G' => ['Entrega sin acreditación', 'Entregada', 'pagado', 1500000, 1500000, false],
        'H' => ['Retiro parcial', 'Entregada', 'pagado', 1500000, 1500000, true],
        'I' => ['Pedido cubierto por varios retiros', 'Entregada', 'pagado', 1500000, 1500000, true],
        'J' => ['Retiro con comisión', 'Entregada', 'pagado', 1500000, 1500000, true],
    ];

    /** E: guía que no existe en ByLopez (vínculo manual con evidencia). */
    public const E = ['cobrado' => 5000000, 'servicio' => 1000000];

    /** Primera parte del pedido I (retiro R2); el resto va en R3. Comisión de 99 por el retiro R5 (escenario J). */
    public const I_PRIMERA_PARTE = 3000000;

    public const COMISION_J = 250000;

    /** Retiro rechazado por 99 (no se puede recibir ni distribuir). */
    public const RECHAZADO = 1500000;

    public const ENCABEZADOS = [
        'envios' => ['Transportadora (código o nombre de 99 Envíos)', 'Número de guía', 'Fecha de envío', 'Fecha de actualización del estado', 'Estado del envío (texto del proveedor)', 'Valor comercial', 'Valor del servicio (literal)', 'Valor del seguro', 'Seguro', 'Aplica contrapago'],
        'cartera' => ['Cód. Sucursal', 'Nº Guía', 'Valor Comercial', 'Flete', 'Consignado', 'Fecha Consig.', 'Estado Envío', 'Estado Pago'],
        'extracto' => ['Fecha', 'Tipo', 'Concepto', 'Número guía', 'Valor', 'Sucursal'],
        'retiros' => ['Fecha', 'Valor Solicitado', 'Estado', 'ID', 'Fecha proceso', 'Comisión', 'Neto', 'Referencia', 'Cuenta', 'Sucursal'],
        'matriz' => ['Escenario', 'Pedido', 'Guía', 'Valor esperado (R)', 'Valor cobrado al cliente', 'Neto acreditado por 99', 'Diferencia', 'Clasificación esperada', 'Resultado en Morosos', 'Resultado en custodia', 'Resultado en banco', 'Resultado en comisiones'],
    ];

    /**
     * @param  array<string, array{pedido: string, numero: string, recaudo: float|int|string, enviada: string}>  $guias  letra => guía (todas las de CASOS)
     * @param  string  $guiaSinPedido  número de guía que NO existe en ByLopez (escenario E)
     * @param  string  $prefijo  prefijo de los ID de retiro (identifica la tanda)
     * @return array{envios: list<list<string>>, cartera: list<list<string>>, extracto: list<list<string>>, retiros: list<list<string>>,
     *               matriz: list<list<string>>, casos: array<string, array<string, int|string|bool>>, retiros_det: array<string, array<string, int|string>>,
     *               corte: array<string, int|string>}
     */
    public static function construir(array $guias, string $sucursal, CarbonInterface $momento, string $guiaSinPedido, string $prefijo): array
    {
        foreach (array_keys(self::CASOS) as $letra) {
            if (! isset($guias[$letra])) {
                throw new InvalidArgumentException("Falta la guía del escenario {$letra}.");
            }
        }

        $dia = $momento->toDateString();
        $envios = $cartera = $extracto = $casos = [];
        $minuto = 0;
        $hora = fn () => $momento->copy()->subMinutes(40 - $minuto++)->format('d/m/Y, H:i:s');

        foreach (self::CASOS as $letra => [$nombre, $estadoEnvio, $estadoPago, $ajuste, $servicio, $acredita]) {
            $g = $guias[$letra];
            $r = (int) round(((float) $g['recaudo']) * 100);
            $cobrado = $r + $ajuste;
            $devolucion = $estadoPago !== 'pagado';
            $acreditado = $devolucion ? 0 : $cobrado - $servicio;
            $casos[$letra] = ['nombre' => $nombre, 'pedido' => $g['pedido'], 'guia' => $g['numero'], 'r' => $r, 'cobrado' => $cobrado, 'servicio' => $servicio,
                'acreditado' => $acreditado, 'en_extracto' => $acredita, 'devolucion' => $devolucion,
                'propuesta' => min($r, $cobrado), 'diferencia' => $acredita ? $acreditado - min($r, $cobrado) : null];

            $envios[] = ['1', $g['numero'], date('Y-m-d H:i:s', strtotime($g['enviada'])), $momento->format('Y-m-d H:i:s'), $estadoEnvio,
                self::plano($cobrado), self::plano($servicio), '3337', 'Seguro 99', '1'];
            $cartera[] = [$sucursal, $g['numero'], self::plano($cobrado), self::plano($servicio), self::plano($acreditado), $dia, $estadoEnvio, $estadoPago];

            if ($acredita) {
                $extracto[] = [$hora(), 'Entrada', 'preenvio pagado', $g['numero'], self::pesos($acreditado), $sucursal];
            }
        }

        // E: guía sin pedido.
        $eAcreditado = self::E['cobrado'] - self::E['servicio'];
        $cartera[] = [$sucursal, $guiaSinPedido, self::plano(self::E['cobrado']), self::plano(self::E['servicio']), self::plano($eAcreditado), $dia, 'Entregada', 'pagado'];
        $extracto[] = [$hora(), 'Entrada', 'preenvio pagado', $guiaSinPedido, self::pesos($eAcreditado), $sucursal];

        // Retiros: R1 = A+B+C+D (sin comisión) · R2/R3 = el pedido I en dos partes · R4 = la mitad de H · R5 = J con comisión · R6 rechazado.
        $sumaAD = array_sum(array_map(fn ($l) => $casos[$l]['acreditado'], ['A', 'B', 'C', 'D']));
        $mitadH = intdiv($casos['H']['acreditado'], 200) * 100;              // mitad, en pesos enteros
        $det = [
            'R1' => ['escenarios' => 'A, B, C, D', 'solicitado' => $sumaAD, 'comision' => 0, 'estado' => 'pagado'],
            'R2' => ['escenarios' => 'I (primera parte)', 'solicitado' => self::I_PRIMERA_PARTE, 'comision' => 0, 'estado' => 'pagado'],
            'R3' => ['escenarios' => 'I (resto)', 'solicitado' => $casos['I']['acreditado'] - self::I_PRIMERA_PARTE, 'comision' => 0, 'estado' => 'pagado'],
            'R4' => ['escenarios' => 'H (mitad: retiro parcial)', 'solicitado' => $mitadH, 'comision' => 0, 'estado' => 'pagado'],
            'R5' => ['escenarios' => 'J (con comisión de 99)', 'solicitado' => $casos['J']['acreditado'], 'comision' => self::COMISION_J, 'estado' => 'pagado'],
            'R6' => ['escenarios' => 'Ninguno (rechazado por 99)', 'solicitado' => self::RECHAZADO, 'comision' => 0, 'estado' => 'Rechazado'],
        ];
        $retiros = [];

        foreach ($det as $codigo => &$d) {
            $d['id'] = $prefijo.'-'.$codigo;
            $d['neto'] = $d['solicitado'] - $d['comision'];
            $pagado = $d['estado'] === 'pagado';
            $retiros[] = [$dia, self::pesos($d['solicitado']), $d['estado'], $d['id'], $pagado ? $dia : '', self::pesos($d['comision']), self::pesos($d['neto']),
                'Escenario sintético C99P '.$codigo, '****0000', $sucursal];

            // La salida del extracto es lo SOLICITADO (99 descuenta del saldo el valor pedido; la comisión sale de ahí).
            if ($pagado) {
                $extracto[] = [$hora(), 'Salida', 'Retiro', '', self::pesos($d['solicitado']), $sucursal];
            }
        }
        unset($d);

        $entradas = array_sum(array_map(fn ($c) => $c['en_extracto'] ? $c['acreditado'] : 0, $casos)) + $eAcreditado;
        $salidas = array_sum(array_map(fn ($d) => $d['estado'] === 'pagado' ? $d['solicitado'] : 0, $det));
        $corte = ['desde' => $dia, 'hasta' => $dia, 'saldo_inicial' => 0, 'entradas' => $entradas, 'salidas' => $salidas, 'disponible' => $entradas - $salidas];

        return ['envios' => $envios, 'cartera' => $cartera, 'extracto' => $extracto, 'retiros' => $retiros, 'casos' => $casos, 'retiros_det' => $det,
            'corte' => $corte, 'e' => ['guia' => $guiaSinPedido, 'cobrado' => self::E['cobrado'], 'acreditado' => $eAcreditado],
            'matriz' => self::matriz($casos, $det, $guiaSinPedido, $eAcreditado)];
    }

    /** Resultados esperados por escenario (comprobados por Log29 con los servicios reales). */
    protected static function matriz(array $c, array $r, string $guiaE, int $eAcreditado): array
    {
        $p = fn (?int $v) => $v === null ? '—' : self::pesos($v);
        $fila = fn (string $l, string $clasif, string $morosos, string $custodia, string $banco, string $comision) => [
            $l.' · '.$c[$l]['nombre'], $c[$l]['pedido'], $c[$l]['guia'], $p($c[$l]['r']), $p($c[$l]['cobrado']), $c[$l]['devolucion'] ? '$0,00 (devolución)' : $p($c[$l]['acreditado']),
            $p($c[$l]['diferencia']), $clasif, $morosos, $custodia, $banco, $comision];
        $saleMorosos = 'Sale de Morosos al aprobar el cobro (saldo $0).';
        $comElegible = 'No elegible mientras el recaudo esté en custodia de 99; elegible cuando el retiro que lo cubre se distribuye (liquidado). La base no cambia.';

        return [
            $fila('A', 'conciliable (coincide al centavo)', $saleMorosos, 'Entra '.$p($c['A']['r']).' al aprobar; queda en $0 al distribuir R1.', 'Llega dentro de R1.', $comElegible),
            $fila('B', 'conciliable_con_diferencia (aprobar exige motivo)', $saleMorosos,
                'Entra '.$p($c['B']['r']).'; el indicador muestra '.$p(-$c['B']['diferencia']).' «sin acreditar por 99» hasta justificarla (flete/costo de 99). Nunca se vuelve deuda automática de 99.',
                'Llega '.$p($c['B']['acreditado']).' dentro de R1 (solo lo recibido).', $comElegible),
            $fila('C', 'conciliable_con_diferencia (excedente)', $saleMorosos.' Sin saldo a favor.',
                'Entra '.$p($c['C']['r']).'; el excedente '.$p($c['C']['diferencia']).' queda identificado por justificar (excedente del cliente / flete a favor). No es ingreso ni ganancia.',
                'Llega '.$p($c['C']['acreditado']).' dentro de R1.', 'Base de comisión = lo aplicado al pedido ('.$p($c['C']['r']).'), nunca el excedente. '.$comElegible),
            $fila('D', 'cobro_insuficiente (aprobación individual con motivo)', 'Sigue en Morosos con '.$p($c['D']['r'] - $c['D']['cobrado']).' (lo que 99 no cobró).',
                'Entra '.$p($c['D']['propuesta']).'; '.$p(-$c['D']['diferencia']).' sin acreditar hasta justificar.', 'Llega '.$p($c['D']['acreditado']).' dentro de R1.',
                'No elegible: el pedido conserva saldo.'),
            ['E · Guía sin pedido', '—', $guiaE, '—', self::pesos(self::E['cobrado']), self::pesos($eAcreditado), '—', 'sin_pedido (no se vincula por nombre ni teléfono)', 'No aplica.',
                'Nada hasta un vínculo MANUAL con evidencia; después se clasifica como cualquier guía.', 'No entra en ningún retiro de esta tanda.', 'No aplica.'],
            $fila('F', 'no_pagado (99: «Seguro Antidevoluciones»); envío: devolución ratificada → retorno pendiente de recepción', 'Sigue en Morosos hasta recibir la devolución en bodega; al recibirla el saldo deja de contar.',
                'Nada (no hubo cobro).', 'Nada.', 'No elegible (no hubo venta cobrada).'),
            $fila('G', 'sin_acreditacion (cartera dice pagado; el extracto no lo trae)', 'Sigue en Morosos: no hay cobro comprobado.', 'Nada.', 'Nada.', 'No elegible.'),
            $fila('H', 'conciliable', $saleMorosos, 'Entra '.$p($c['H']['r']).'; al distribuir R4 ('.$p($r['R4']['solicitado']).') quedan '.$p($c['H']['acreditado'] - $r['R4']['solicitado']).' pendientes del intermediario.',
                'Llega '.$p($r['R4']['solicitado']).' (R4); el resto sigue en 99.', 'No elegible hasta liquidar el total (el resto sigue en custodia).'),
            $fila('I', 'conciliable', $saleMorosos, 'Entra '.$p($c['I']['r']).'; R2 deja '.$p($c['I']['acreditado'] - self::I_PRIMERA_PARTE).' pendiente y R3 lo completa.',
                'Llega en dos retiros: '.$p($r['R2']['solicitado']).' (R2) + '.$p($r['R3']['solicitado']).' (R3).', 'Elegible solo después de R3.'),
            $fila('J', 'conciliable', $saleMorosos, 'Entra '.$p($c['J']['r']).'; R5 la liquida con '.$p($r['R5']['neto']).' en efectivo + '.$p(self::COMISION_J).' compensados por la comisión del retiro (marque «incluir comisión»).',
                'Llega '.$p($r['R5']['neto']).' (neto de R5).', $comElegible),
        ];
    }

    /** 12345.6 → «12345.60» (formato de Envíos completos y Cartera). */
    public static function plano(int $centavos): string
    {
        return number_format($centavos / 100, 2, '.', '');
    }

    /** 1234567 → «$12.345,67» (formato del extracto y del historial de retiros). */
    public static function pesos(int $centavos): string
    {
        return ($centavos < 0 ? '-' : '').'$'.number_format(abs($centavos) / 100, 2, ',', '.');
    }
}
