<?php

namespace ByLopez\Cargues\Support\Prueba99;

use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

/**
 * Escribe la tanda de escenarios 99 (Cargues doc 21 §13) para cargarla a mano: los 4 Excel con los encabezados reales de 99 Envíos (todas las
 * celdas como TEXTO, igual que llegan en los archivos del proveedor), la matriz de resultados esperados, un comprobante PDF SINTÉTICO por retiro
 * pagado y un LEEME con el orden de carga. No toca la base.
 */
final class ArchivosEscenarios99
{
    public const ARCHIVOS = [
        'envios' => '1_envios_completos.xlsx',
        'cartera' => '2_cartera_completa.xlsx',
        'extracto' => '3_extracto_cartera.xlsx',
        'retiros' => '4_historial_retiros.xlsx',
        'matriz' => 'matriz_escenarios.xlsx',
    ];

    /** @return list<string> rutas escritas */
    public static function escribir(array $x, string $dir, string $corrida, string $sucursal): array
    {
        if (! is_dir($dir) && ! mkdir($dir, 0770, true) && ! is_dir($dir)) {
            throw new \RuntimeException("No se pudo crear {$dir}.");
        }

        $rutas = [];

        foreach (self::ARCHIVOS as $clave => $nombre) {
            $rutas[] = self::xlsx("{$dir}/{$nombre}", Escenarios99::ENCABEZADOS[$clave], $x[$clave]);
        }

        foreach ($x['retiros_det'] as $codigo => $d) {
            if ($d['estado'] === 'pagado') {
                $rutas[] = self::pdf("{$dir}/comprobante_{$codigo}_SINTETICO.pdf", [
                    'COMPROBANTE SINTETICO - NO ES UN DOCUMENTO BANCARIO',
                    'Escenarios de conciliacion 99 Envios C99P '.$corrida,
                    'Retiro '.$d['id'].' ('.$d['escenarios'].')',
                    'Neto recibido: '.Escenarios99::pesos($d['neto']),
                    'Uso exclusivo del ambiente de pruebas.',
                ]);
            }
        }

        file_put_contents("{$dir}/LEEME.txt", self::leeme($x, $corrida, $sucursal));
        $rutas[] = "{$dir}/LEEME.txt";

        return $rutas;
    }

    protected static function xlsx(string $ruta, array $encabezado, array $filas): string
    {
        $libro = new Spreadsheet;
        $hoja = $libro->getActiveSheet();

        foreach ([$encabezado, ...$filas] as $i => $fila) {
            foreach (array_values($fila) as $j => $valor) {
                $hoja->setCellValueExplicit([$j + 1, $i + 1], (string) $valor, DataType::TYPE_STRING);
            }
        }

        foreach (range(1, count($encabezado)) as $j) {
            $hoja->getColumnDimensionByColumn($j)->setAutoSize(true);
        }

        $hoja->getStyle([1, 1, count($encabezado), 1])->getFont()->setBold(true);
        (new Xlsx($libro))->save($ruta);

        return $ruta;
    }

    /** PDF mínimo de una página con texto (sin dependencias). */
    protected static function pdf(string $ruta, array $lineas): string
    {
        $texto = "BT /F1 13 Tf 50 780 Td 18 TL\n";

        foreach ($lineas as $l) {
            $texto .= '('.str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], $l).") Tj T*\n";
        }

        $texto .= 'ET';
        $obj = ['<< /Type /Catalog /Pages 2 0 R >>', '<< /Type /Pages /Kids [3 0 R] /Count 1 >>',
            '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 612 842] /Resources << /Font << /F1 5 0 R >> >> /Contents 4 0 R >>',
            '<< /Length '.strlen($texto)." >>\nstream\n{$texto}\nendstream", '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>'];
        $pdf = "%PDF-1.4\n";
        $pos = [];

        foreach ($obj as $i => $o) {
            $pos[] = strlen($pdf);
            $pdf .= ($i + 1)." 0 obj\n{$o}\nendobj\n";
        }

        $xref = strlen($pdf);
        $pdf .= 'xref'."\n0 ".(count($obj) + 1)."\n0000000000 65535 f \n";

        foreach ($pos as $p) {
            $pdf .= sprintf("%010d 00000 n \n", $p);
        }

        file_put_contents($ruta, $pdf.'trailer << /Size '.(count($obj) + 1)." /Root 1 0 R >>\nstartxref\n{$xref}\n%%EOF\n");

        return $ruta;
    }

    protected static function leeme(array $x, string $corrida, string $sucursal): string
    {
        $c = $x['corte'];
        $r = $x['retiros_det'];
        $lineas = [
            'ESCENARIOS SINTÉTICOS DE CONCILIACIÓN 99 ENVÍOS — tanda C99P '.$corrida.' (sucursal '.$sucursal.')',
            'Solo para el ambiente de PRUEBAS. Pedidos, clientes, producto y comprobantes son sintéticos. No hay dinero real.',
            '',
            'ANTES DE CARGAR: la cuenta VALIDAR de Cargues debe estar operativa (conceder_validar_pruebas.sh «verificar» = TODO CORRECTO)',
            'y los tipos 99 instalados (php artisan cargues:instalar-99). Sin eso los cargues se detienen en «Validar».',
            '',
            'ORDEN DE CARGA (Cargues → Nuevo cargue; un archivo por vez; revise el análisis antes de aplicar):',
            '  1. '.self::ARCHIVOS['envios'].'  → tipo «Envíos completos». Registra la entrega de A, B, C, D, G, H, I, J y la devolución ratificada de F.',
            '  2. '.self::ARCHIVOS['cartera'].'   → tipo «99 Envíos — Cartera completa». E aparece como guía SIN pedido (no se vincula sola).',
            '  3. '.self::ARCHIVOS['extracto'].'  → tipo «99 Envíos — Extracto de cartera». G no trae entrada (sin acreditación).',
            '  4. '.self::ARCHIVOS['retiros'].' → tipo «99 Envíos — Historial de retiros». R6 llega «Rechazado».',
            '',
            'DESPUÉS, EN LOGÍSTICA › CUENTAS › 99 ENVÍOS (solo administradores):',
            '  5. Propuestas: apruebe A, H, I, J (exactas). B, C y D piden motivo (diferencia). F, G y E no se pueden aprobar.',
            '  6. Diferencias: justifique B (flete descontado por 99), C (excedente del cliente) y D (flete descontado por 99).',
            '  7. Retiros: registre la recepción de R1–R5 por su NETO con el comprobante SINTÉTICO de su retiro (R6 no se puede recibir):',
        ];

        foreach (['R1', 'R2', 'R3', 'R4', 'R5'] as $k) {
            $lineas[] = '       '.$r[$k]['id'].' · '.$r[$k]['escenarios'].' · neto '.Escenarios99::pesos($r[$k]['neto']).' · comprobante_'.$k.'_SINTETICO.pdf';
        }

        array_push($lineas,
            '  8. Distribuya: R1 → A, B, C, D · R4 → H (queda la mitad pendiente) · R2 → I y luego R3 → el resto de I · R5 → J con «incluir comisión».',
            '  9. Corte: cree el corte del día con saldo inicial $0,00 y disponible reportado '.Escenarios99::pesos($c['disponible']).' (entradas '.Escenarios99::pesos($c['entradas']).', salidas '.Escenarios99::pesos($c['salidas']).').',
            '     Páselo a conciliación, concílielo y ciérrelo. Un reverso posterior NO cambia el corte cerrado: la corrección es un corte nuevo que lo reemplaza.',
            '',
            'Resultado esperado de cada escenario: '.self::ARCHIVOS['matriz'].' (Morosos, custodia, banco y comisiones).',
            'Reglas de prueba: tolerancia cero; nada se ajusta solo; las diferencias quedan abiertas hasta justificarlas; sin comprobante no hay recepción;',
            'una guía ambigua o sin pedido nunca se asigna automáticamente.',
        );

        return implode(PHP_EOL, $lineas).PHP_EOL;
    }
}
