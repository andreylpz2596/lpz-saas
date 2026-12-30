<?php

namespace ByLopez\CorteConfeccion\Comprobantes;

use ByLopez\CorteConfeccion\Support\Dinero;

/**
 * Convierte el TEXTO de un comprobante (salida de un OCR o texto de un PDF) en un borrador. Reconoce por ETIQUETA y contexto
 * (nunca por posicion en la imagen): un dato solo se toma si esta junto a una etiqueta conocida o en una seccion reconocible
 * («Origen», «Destino»). Lo que no aparece queda en null con una advertencia; no usa la fecha de hoy ni rellena medios.
 *
 * Para soportar un formato nuevo se agregan etiquetas a las listas de abajo (ver docs/LECTURA_COMPROBANTES_PAGOS.md); no hace
 * falta una plantilla por comprobante. Subir VERSION cuando cambien las reglas: las lecturas guardadas con otra version se
 * vuelven a procesar.
 */
class ParserTextoComprobante
{
    public const VERSION = '3.5';

    /** v3.4: el importe se leyo con el simbolo $ convertido en «5» o «S» (se corrigio; hay que verificarlo). */
    protected bool $simboloCorregido = false;

    /** Etiquetas del importe transferido (se prueban en este orden). */
    protected const ETIQUETAS_VALOR = ['usted envio', 'valor de venta', 'valor enviado', 'valor transferido', 'valor pagado', 'valor de la transferencia', 'cuanto', 'valor', 'monto', 'importe', 'total'];

    /** Identificador de la operacion. */
    protected const ETIQUETAS_REFERENCIA = ['numero de comprobante id mol', 'id mol', 'referencia no', 'referencia nro', 'referencia', 'rrn', 'numero de referencia', 'id de la transaccion', 'id de transaccion', 'id transaccion', 'numero de transaccion', 'no de transaccion', 'numero de comprobante', 'comprobante no', 'comprobante n', 'numero de operacion', 'codigo de transaccion', 'codigo de la transaccion', 'codigo de operacion', 'id de la operacion', 'numero de movimiento', 'id de movimiento', 'cus'];

    /**
     * v3: lo que va bajo estas etiquetas NUNCA es el identificador de la operacion (celulares, llaves Bre-B, cuentas, codigo del
     * comercio que recibe, codigo del punto corresponsal, IP). Se usan para descartar candidatos.
     */
    protected const ETIQUETAS_NO_REFERENCIA = ['llave', 'tipo de llave', 'codigo del comercio', 'numero de cuenta', 'n cuenta', 'no cuenta', 'cuenta', 'c unico', 'ip del dispositivo', 'numero nequi', 'numero daviplata', 'numero de celular', 'celular', 'telefono', 'desde donde se hizo el envio', 'linea de atencion personalizada', 'linea de atencion'];

    /** v3: tipo de identificador segun la etiqueta que lo acompana. */
    protected const TIPO_POR_ETIQUETA = ['mol' => 'id_mol', 'rrn' => 'rrn', 'cus' => 'cus', 'comprobante' => 'comprobante', 'operacion' => 'operacion', 'movimiento' => 'movimiento', 'transaccion' => 'id_transaccion', 'referencia' => 'referencia'];

    /** Codigo de autorizacion o aprobacion (puede venir ademas del ID). */
    protected const ETIQUETAS_AUTORIZACION = ['numero de aprobacion', 'no de aprobacion', 'codigo de aprobacion', 'cod autorizacion', 'codigo de autorizacion', 'numero de autorizacion', 'autorizacion', 'aprobacion', 'aprob'];

    protected const ETIQUETAS_DESTINATARIO = ['para', 'destinatario', 'beneficiario', 'nombre del destinatario', 'nombre del beneficiario', 'a nombre de'];

    protected const ETIQUETAS_REMITENTE = ['remitente', 'enviado por', 'ordenante'];

    protected const ETIQUETAS_BANCO_DESTINO = ['banco destino', 'entidad destino', 'banco del destinatario'];

    protected const ETIQUETAS_BANCO_ORIGEN = ['banco origen', 'entidad origen', 'desde'];

    /** Cualquier linea cuya etiqueta contenga una de estas palabras NUNCA es el importe transferido. */
    protected const NO_VALOR = ['saldo', 'comision', 'costo', 'cupo', 'limite', 'disponible', 'gmf', 'iva', 'impuesto', '4x1', 'cuenta', 'celular', 'telefono', 'llave'];

    /** v3: palabras de OTRAS etiquetas que cortan un valor cuando un recibo pone varios campos en la misma linea. */
    protected const CORTE_DE_CAMPO = ['aprob', 'aprobacion', 'autorizacion', 'unico', 'ter', 'recibo', 'rrn', 'fecha', 'hora', 'valor', 'monto', 'titular', 'cuenta'];

    /** v3: texto promocional del banco (no describe la operacion: no sirve para saber la plataforma). */
    protected const PROMOCIONAL = ['no tienen costo', 'te cuesta', 'descubre tu plan', 'plan oro', 'plan pension', 'sin costo'];

    /** Medios/entidades conocidos: texto a buscar (sin tildes, minusculas) => nombre mostrado. */
    protected const MEDIOS = [
        'nequi' => 'Nequi', 'daviplata' => 'DaviPlata', 'bancolombia' => 'Bancolombia', 'davivienda' => 'Davivienda',
        'bbva' => 'BBVA', 'banco de bogota' => 'Banco de Bogotá', 'banco popular' => 'Banco Popular', 'av villas' => 'AV Villas',
        'scotiabank' => 'Scotiabank Colpatria', 'colpatria' => 'Scotiabank Colpatria', 'banco agrario' => 'Banco Agrario',
        'bancoomeva' => 'Bancoomeva', 'itau' => 'Itaú', 'lulo bank' => 'Lulo Bank', 'nubank' => 'Nu', 'nu c f' => 'Nu', 'nuc f' => 'Nu',
        'nu colombia' => 'Nu', 'movii' => 'Movii',
        'bold' => 'Bold',
    ];

    protected const MESES = [
        'enero' => 1, 'febrero' => 2, 'marzo' => 3, 'abril' => 4, 'mayo' => 5, 'junio' => 6, 'julio' => 7, 'agosto' => 8,
        'septiembre' => 9, 'setiembre' => 9, 'octubre' => 10, 'noviembre' => 11, 'diciembre' => 12,
        'ene' => 1, 'feb' => 2, 'mar' => 3, 'abr' => 4, 'may' => 5, 'jun' => 6, 'jul' => 7, 'ago' => 8, 'sep' => 9, 'sept' => 9, 'oct' => 10, 'nov' => 11, 'dic' => 12,
    ];

    public function parsear(string $texto): BorradorOperacion
    {
        $lineas = $this->lineas($texto);
        $adv = [];
        $this->simboloCorregido = false;

        $secciones = $this->secciones($lineas);

        [$valor, $monedaVista, $variosImportes] = $this->valor($lineas);
        [$fecha, $hora, $fechaAmbigua] = $this->fechaHora($lineas);

        $bancoOrigen = $this->banco($secciones['origen'], ['banco', 'entidad']) ?? $this->bancoDeDesde($lineas) ?? $this->bancoPorEtiqueta($lineas, self::ETIQUETAS_BANCO_ORIGEN)
            ?? $this->bancoMismaLinea($lineas, ['banco origen', 'entidad origen']);
        $bancoDestino = $this->banco($secciones['destino'], ['entidad', 'banco']) ?? $this->bancoPorEtiqueta($lineas, self::ETIQUETAS_BANCO_DESTINO)
            ?? $this->bancoMismaLinea($lineas, ['banco destino', 'entidad destino', 'banco del destinatario'])
            ?? $this->entidadSolaEn($secciones['destino']) ?? $this->destinoPorFrase($lineas);
        $bancoOrigen ??= $this->entidadSolaEn($secciones['origen']);
        $remitente = $this->nombre($secciones['origen'], ['dueno', 'titular', 'nombre'], false) ?? $this->nombrePorEtiqueta($lineas, self::ETIQUETAS_REMITENTE);
        $destinatario = $this->nombre($secciones['destino'], ['dueno', 'titular', 'nombre'], false) ?? $this->nombrePorEtiqueta($lineas, self::ETIQUETAS_DESTINATARIO, true) ?? $this->destinatarioDaviplata($lineas);
        $medio = $bancoOrigen && $secciones['origen'] ? $bancoOrigen : $this->medio($this->sinEntidadDestino($lineas, $secciones));

        // v3: identificadores por candidatos (con exclusiones), en vez de «la primera cadena con etiqueta».
        [$referencia, $autorizacion, $candidatos, $advRef] = $this->identificadores($lineas, $medio);
        array_push($adv, ...$advRef);

        // v3: fecha numerica con dia y mes intercambiables. Con una entidad colombiana reconocida rige el formato dia/mes y se
        // pide verificar; sin contexto no se adivina.
        if ($fecha !== null && $fechaAmbigua) {
            if ($medio !== null) {
                $adv[] = 'fecha numérica ambigua: se interpretó día/mes (formato colombiano); verifícala';
            } else {
                $fecha = null;
                $hora = null;
                $adv[] = 'fecha ambigua: no se puede saber cuál es el día y cuál el mes; revísala';
            }
        }

        $valor === null && $adv[] = 'valor no legible';
        $fecha === null && $adv[] = 'fecha no legible';
        ($referencia === null && $autorizacion === null) && $adv[] = 'referencia ilegible';
        $medio === null && $adv[] = 'medio no identificado';
        $variosImportes && $adv[] = 'el comprobante muestra importes distintos: verifica cuál es el transferido';
        ($valor !== null && ! $monedaVista) && $adv[] = 'moneda no indicada (se asume COP)';
        ($valor !== null && $this->simboloCorregido) && $adv[] = 'el símbolo $ se leyó como «5» o «S» y se corrigió: verifica el valor';

        return new BorradorOperacion(
            valor: $valor, fecha: $fecha, hora: $hora, bancoOrigen: $bancoOrigen, bancoDestino: $bancoDestino, medio: $medio,
            referencia: $referencia, autorizacion: $autorizacion, contraparte: $destinatario, remitente: $remitente, advertencias: $adv,
            candidatos: $candidatos, red: $this->red($lineas),
            destino: (new DestinoComprobante)->extraer($lineas, $secciones),
        );
    }

    // ------------------------------------------------------------------ texto

    /** @return list<string> */
    protected function lineas(string $texto): array
    {
        $texto = str_replace(["\r\n", "\r", "\f", "\u{00A0}"], ["\n", "\n", "\n", ' '], $texto);
        $lineas = [];

        foreach (explode("\n", $texto) as $l) {
            $l = $this->quitarColumnaVecina($this->corregirEtiquetasOcr(trim(preg_replace('/\s+/u', ' ', $l) ?? '')));

            if ($l !== '') {
                $lineas[] = $l;
            }
        }

        return $this->unirPartidas($lineas);
    }

    /**
     * v3.3: la pantalla del banco parte en dos lineas lo que es UNO:
     *  - una etiqueta con parentesis: «Número de comprobante (ID» / «MOL)» → una sola linea (solo si la siguiente es corta y cierra);
     *  - el ID MOL de Bre-B, demasiado largo para el ancho: «20261205…151426» / «245» → un solo codigo, solo justo debajo de la
     *    etiqueta «ID MOL», con un primer tramo de 20+ caracteres y un segundo tramo corto con digitos.
     *
     * @param  list<string>  $lineas
     * @return list<string>
     */
    protected function unirPartidas(array $lineas): array
    {
        $res = [];

        for ($i = 0, $n = count($lineas); $i < $n; $i++) {
            $l = $lineas[$i];
            $sig = $lineas[$i + 1] ?? null;

            if ($sig !== null && substr_count($l, '(') > substr_count($l, ')') && mb_strlen($sig) <= 20
                && str_contains($sig, ')') && ! str_contains($sig, '(')) {
                $l .= ' '.$sig;
                $i++;
            }

            $res[] = $l;

            if (preg_match('/(?:^| )id mol$/', $this->plano($l)) && isset($lineas[$i + 1], $lineas[$i + 2])
                && preg_match('/^[A-Za-z0-9]{20,}$/', $lineas[$i + 1]) && preg_match('/^[A-Za-z0-9]{1,20}$/', $lineas[$i + 2])
                && preg_match('/\d/', $lineas[$i + 2])) {
                $res[] = $lineas[$i + 1].$lineas[$i + 2];
                $i += 2;
            }
        }

        return $res;
    }

    /**
     * v3: errores de OCR conocidos EN ETIQUETAS (nunca en los datos): «1D de transaccion» → «ID…», «Negui» → «Nequi»,
     * «Valor deventa»/«Valordeventa» → «Valor de venta». No es una correccion global de caracteres.
     */
    protected function corregirEtiquetasOcr(string $l): string
    {
        $l = preg_replace('/^[1lI|]D(?=\s+de\s+(?:la\s+)?transacc)/u', 'ID', $l) ?? $l;
        // v3.3: «(1D MOL)» → «(ID MOL)» (solo dentro del parentesis de la etiqueta).
        $l = preg_replace('/\(\s*[1lI|]D(?=\s+MOL\b|\s*$)/u', '(ID', $l) ?? $l;
        $l = preg_replace('/\bNEGUI\b/u', 'NEQUI', preg_replace('/\bNegui\b/u', 'Nequi', $l) ?? $l) ?? $l;

        return preg_replace('/\bValor\s?de\s?venta\b|\bValordeventa\b/iu', 'Valor de venta', $l) ?? $l;
    }

    /**
     * v3.4: foto de una pantalla con OTRA columna al lado (p. ej. el comprobante de Puntored/DaviPlata abierto sobre una tabla):
     * el OCR pega al inicio de la linea un numero de esa columna: «5380,000 Valor 5380,000», «380,001 Aprobación 1680101020».
     * Solo si lo que sigue al numero suelto es una etiqueta conocida de importe, codigo, fecha u hora se descarta ese numero.
     */
    protected function quitarColumnaVecina(string $l): string
    {
        if (! preg_match('/^[$S]?\d[\d.,]*\s+(\p{L}.*)$/u', $l, $m)) {
            return $l;
        }

        $resto = $this->plano($m[1]);

        foreach ([...self::ETIQUETAS_VALOR, ...self::ETIQUETAS_AUTORIZACION, ...self::ETIQUETAS_REFERENCIA, 'fecha', 'hora'] as $etiqueta) {
            if ($resto === $etiqueta || str_starts_with($resto, $etiqueta.' ')) {
                return $m[1];
            }
        }

        return $l;
    }

    protected function plano(string $s): string
    {
        $ascii = strtr($s, ['á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ü' => 'u', 'ñ' => 'n', 'Á' => 'A', 'É' => 'E', 'Í' => 'I', 'Ó' => 'O', 'Ú' => 'U', 'Ü' => 'U', 'Ñ' => 'N']);

        return trim(preg_replace('/\s+/', ' ', preg_replace('/[^a-z0-9 ]/', ' ', strtolower($ascii)) ?? '') ?? '');
    }

    protected function alfanum(string $s): string
    {
        return strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $s) ?? '');
    }

    /**
     * Candidatos que acompanan a una etiqueta, en orden de prioridad de etiqueta: primero lo que sigue en la MISMA linea
     * («Etiqueta: valor» o «Etiqueta valor») y despues la linea siguiente («Etiqueta» / «valor»).
     *
     * @param  list<string>  $lineas
     * @param  list<string>  $etiquetas
     * @return \Generator<int, string>
     */
    protected function candidatos(array $lineas, array $etiquetas, bool $exacta = false)
    {
        foreach ($etiquetas as $etiqueta) {
            $compacta = str_replace(' ', '', $etiqueta);
            $palabras = count(explode(' ', $etiqueta));

            foreach ($lineas as $i => $linea) {
                $completo = $this->plano($linea);

                if ($this->contieneNoValor($completo, $etiqueta)) {
                    continue;
                }

                $igual = fn (string $r) => $r === $etiqueta || str_replace(' ', '', $r) === $compacta;

                // A) «Etiqueta: valor»  (lo que va ANTES de los dos puntos es exactamente la etiqueta)
                if (preg_match('/^([^:]{1,40}):\s*(\S.*)$/u', $linea, $previo) === 1 && $igual($this->plano($previo[1]))) {
                    yield trim($previo[2]);

                    continue;
                }

                // B) «Etiqueta» sola en su linea: el dato esta en la linea siguiente.
                if ($igual($completo)) {
                    if (isset($lineas[$i + 1])) {
                        yield $lineas[$i + 1];
                    }

                    continue;
                }

                // C) «Etiqueta valor» en la misma linea: se saltan las palabras de la etiqueta.
                if (! $exacta && str_starts_with($completo, $etiqueta.' ')) {
                    $resto = trim(implode(' ', array_slice(preg_split('/\s+/', $linea) ?: [], $palabras)), ' :.');

                    if ($resto !== '') {
                        yield $resto;
                    }
                }
            }
        }
    }

    protected function contieneNoValor(string $rotulo, string $etiqueta): bool
    {
        // Solo aplica a etiquetas de importe: «Valor del costo», «Saldo disponible» nunca son el valor transferido.
        if (! in_array($etiqueta, self::ETIQUETAS_VALOR, true)) {
            return false;
        }

        foreach (self::NO_VALOR as $n) {
            if (str_contains(' '.$rotulo.' ', ' '.$n.' ') || str_contains($rotulo, $n)) {
                return true;
            }
        }

        return false;
    }

    // ------------------------------------------------------------------ importe

    /**
     * @param  list<string>  $lineas
     * @return array{0: ?string, 1: bool, 2: bool} [valor, se vio el simbolo de moneda, hay importes distintos sin etiqueta]
     */
    protected function valor(array $lineas): array
    {
        // v3.3: si el comprobante muestra el impuesto 4x1.000 (lo paga quien envia), el «Monto total» incluye ese impuesto: lo que
        // llega a la cuenta es el «Monto» sin el. El total no se toma como valor transferido.
        $conImpuesto = preg_match('/\bimpuesto\b|\b4 ?x ?1 ?000\b|\bgmf\b/', $this->plano(implode(' ', $lineas))) === 1;

        foreach ($this->candidatos($lineas, self::ETIQUETAS_VALOR) as $c) {
            if ($conImpuesto && str_starts_with($this->plano($c), 'total')) {
                continue;
            }

            $r = $this->importeDe($c);

            if ($r !== null) {
                return [$r[0], $r[1], false];
            }
        }

        // Sin etiqueta (p. ej. el importe grande bajo el titulo): lineas que son SOLO un importe con simbolo de moneda. Si el mismo
        // importe aparece repetido se cuenta una vez; si hay importes distintos se toma el primero y se avisa.
        $encontrados = [];

        foreach ($lineas as $i => $l) {
            if (! preg_match('/^(?:\$|COP)\s?\d[\d.,]*$/iu', $l)) {
                continue;
            }

            $previa = $this->plano($lineas[$i - 1] ?? '');

            if (preg_match('/costo|comision|saldo|cupo|limite|disponible/', $previa)) {
                continue;
            }

            $r = $this->importeDe($l);

            if ($r !== null && bccomp($r[0], '0', 2) > 0) {
                $encontrados[] = $r[0];
            }
        }

        if (! $encontrados) {
            return $this->valorEnFrase($lineas);
        }

        return [$encontrados[0], true, count(array_unique($encontrados)) > 1];
    }

    /**
     * v3.1: importe dentro de una frase de notificacion (correo o SMS del banco), p. ej. Bancolombia: «recibiste un pago de NOMBRE
     * por $366,000.00 en tu cuenta…». Solo con un verbo de la operacion (recibiste, enviaste, transferiste, pagaste, te enviaron, pago
     * de, transferencia de) seguido de «por» + simbolo de moneda; nunca saldos ni costos. Si hay dos importes distintos asi, se avisa.
     *
     * @param  list<string>  $lineas
     * @return array{0: ?string, 1: bool, 2: bool}
     */
    protected function valorEnFrase(array $lineas): array
    {
        $texto = implode(' ', $lineas);
        $patron = '/\b(?:recibiste|enviaste|transferiste|pagaste|te\s+enviaron|te\s+envi[oó]|pago\s+de|transferencia\s+de)\b[^$]{0,120}?\bpor\s+((?:\$|COP)\s?\d{1,3}(?:[.,]\d{3})+(?:[.,]\d{1,2})?|(?:\$|COP)\s?\d+(?:[.,]\d{1,2})?)(?!\d)/iu';

        if (! preg_match_all($patron, $texto, $m)) {
            return [null, false, false];
        }

        $valores = array_values(array_filter(array_map(fn ($c) => $this->importeDe($c)[0] ?? null, $m[1])));

        return $valores ? [$valores[0], true, count(array_unique($valores)) > 1] : [null, false, false];
    }

    /** @return ?array{0: string, 1: bool} */
    protected function importeDe(string $texto): ?array
    {
        // v3.4: el OCR leyo el «$» pegado como «5» o «S»: «$380,000» → «5380,000». Un importe con separador de miles NUNCA empieza
        // con un grupo de 4 cifras, asi que ese «5» inicial es el simbolo. («$38,000» → «538,000» no se puede distinguir.)
        if (preg_match('/(?<![\p{L}\d.,])(?:5(\d{3}(?:[.,]\d{3})+(?:[.,]\d{1,2})?)|S(\d{1,3}(?:[.,]\d{3})+(?:[.,]\d{1,2})?))(?![\d])/u', $texto, $s)) {
            $valor = Dinero::parsear(($s[1] ?? '') !== '' ? $s[1] : $s[2]);

            if ($valor !== null && bccomp($valor, '0', 2) > 0) {
                $this->simboloCorregido = true;

                return [$valor, true];
            }
        }

        if (! preg_match('/(\$|COP)?\s*(\d{1,3}(?:[.,]\d{3})+(?:[.,]\d{1,2})?|\d+(?:[.,]\d{1,2})?)(?![\d])/iu', $texto, $m)) {
            return null;
        }

        $valor = Dinero::parsear($m[2]);

        return $valor !== null && bccomp($valor, '0', 2) > 0 ? [$valor, $m[1] !== ''] : null;
    }

    // ------------------------------------------------------------------ codigos

    /**
     * v3: identificadores de la operacion por candidatos.
     *  - Con etiqueta (referencia, ID de transaccion, CUS, comprobante...): confianza alta; prioridad por el orden de etiquetas.
     *  - Sin etiqueta: solo el patron Nequi «M» + digitos y solo si el documento ya se reconocio como Nequi (confianza media).
     *  - Se descartan celulares, llaves, cuentas, codigo del comercio, C.UNICO e IP (ETIQUETAS_NO_REFERENCIA).
     *  - 0/O, 1/I, 5/S, 8/B: solo en codigos Nequi «M»+digitos; se propone la forma corregida, el original queda en candidatos.
     *  - Dos valores distintos con la MISMA etiqueta: no se elige ninguno (se pide elegir).
     *
     * @param  list<string>  $lineas
     * @return array{0: ?string, 1: ?string, 2: list<array<string, mixed>>, 3: list<string>}
     */
    protected function identificadores(array $lineas, ?string $medio): array
    {
        $esNequi = $medio !== null && str_contains(strtolower($medio), 'nequi');
        $excluidos = $this->valoresExcluidos($lineas);
        $candidatos = [];
        $adv = [];

        $agregar = function (string $valor, string $tipo, ?string $etiqueta, string $fuente, float $confianza) use (&$candidatos, &$adv, $excluidos, $esNequi): void {
            $alfa = $this->alfanum($valor);

            if (isset($excluidos[$alfa])) {
                return;
            }

            if ($this->esCelular($valor)) {
                $adv[] = 'se descartó un número de celular como referencia';

                return;
            }

            $propuesto = $valor;
            $avisos = [];

            if ($esNequi && ($corregido = $this->corregirCodigoNequi($valor)) !== null && $corregido !== $valor) {
                $propuesto = $corregido;
                $avisos[] = "posible confusión del lector: se leyó «{$valor}» y se propone «{$corregido}»; verifica";
            }

            foreach ($candidatos as $c) {
                if ($c['normalizado'] === $this->alfanum($propuesto)) {
                    return;
                }
            }

            $candidatos[] = ['original' => $valor, 'propuesto' => $propuesto, 'normalizado' => $this->alfanum($propuesto), 'tipo' => $tipo,
                'etiqueta' => $etiqueta, 'fuente' => $fuente, 'confianza' => $confianza, 'advertencias' => $avisos];
        };

        foreach (self::ETIQUETAS_REFERENCIA as $etiqueta) {
            foreach ($this->candidatos($lineas, [$etiqueta]) as $c) {
                if (($codigo = $this->formaDeCodigo($c)) !== null) {
                    $agregar($codigo, $this->tipoDeEtiqueta($etiqueta), $etiqueta, 'etiqueta', 0.9);
                }
            }
        }

        $refs = array_values(array_filter($candidatos, fn ($c) => $c['fuente'] === 'etiqueta'));

        foreach (self::ETIQUETAS_AUTORIZACION as $etiqueta) {
            foreach ($this->candidatos($lineas, [$etiqueta]) as $c) {
                if (($codigo = $this->formaDeCodigo($c)) !== null) {
                    $agregar($codigo, 'autorizacion', $etiqueta, 'etiqueta', 0.85);
                }
            }
        }

        $auts = array_values(array_filter($candidatos, fn ($c) => $c['tipo'] === 'autorizacion'));

        // Sin etiqueta: el codigo Nequi «M»+digitos (el OCR puede haber perdido la palabra «Referencia»).
        if ($esNequi && $refs === []) {
            foreach ($lineas as $l) {
                $t = trim($l, " \t.:;,'\"|[]()");

                if (preg_match('/^M[0-9OoIlSB]{7,9}$/', $t) && preg_match_all('/\d/', $t) >= 5) {
                    $antes = count($candidatos);
                    $agregar($t, 'referencia', null, 'patron', 0.7);

                    if (count($candidatos) > $antes) {
                        $candidatos[count($candidatos) - 1]['advertencias'][] = 'referencia tomada sin etiqueta: verifica';
                        $refs[] = $candidatos[count($candidatos) - 1];
                    }
                }
            }
        }

        $referencia = null;

        if ($refs !== []) {
            $primera = $refs[0];
            $rivales = array_filter($refs, fn ($c) => $c['etiqueta'] === $primera['etiqueta'] && $c['normalizado'] !== $primera['normalizado']);

            if ($rivales) {
                $adv[] = 'hay varias referencias posibles: elige la correcta';
            } else {
                $referencia = $primera['propuesto'];
                array_push($adv, ...$primera['advertencias']);
            }
        }

        $autorizacion = $auts[0]['propuesto'] ?? null;

        if ($autorizacion !== null) {
            array_push($adv, ...$auts[0]['advertencias']);
        }

        // El mismo codigo con dos etiquetas no es un ID distinto.
        if ($referencia !== null && $autorizacion !== null && $this->alfanum($referencia) === $this->alfanum($autorizacion)) {
            $autorizacion = null;
        }

        return [$referencia, $autorizacion, $candidatos, array_values(array_unique($adv))];
    }

    /** Valor de un candidato con forma de codigo (letras/digitos, al menos un digito, no una fecha), sin espacios. */
    protected function formaDeCodigo(string $c): ?string
    {
        $c = trim($c, " \t.:;,'\"|[]()");

        // «No. 1a2b…», «N° 123»: el prefijo de numero no es parte del codigo.
        $c = preg_replace('/^(?:no|nro|n°|n)\.?\s+(?=\S*\d)/iu', '', $c) ?? $c;

        // Recibos con varios campos en la misma linea («382… Aprob 172159 C Unico 60482»): se corta en la siguiente etiqueta.
        $tokens = preg_split('/\s+/', $c) ?: [];
        $hasta = count($tokens);

        foreach ($tokens as $i => $t) {
            if ($i > 0 && in_array($this->plano($t), self::CORTE_DE_CAMPO, true)) {
                $hasta = $i;
                break;
            }
        }

        $c = implode(' ', array_slice($tokens, 0, $hasta));
        $compacto = preg_replace('/\s+/', '', $c) ?? '';

        if (preg_match('/^[A-Za-z0-9][A-Za-z0-9\-_.\/]{3,39}$/', $compacto) && preg_match('/\d/', $compacto) && ! preg_match('/^\d{1,2}[\/\-.]\d{1,2}[\/\-.]\d{4}$/', $compacto)) {
            return $compacto;
        }

        return null;
    }

    protected function tipoDeEtiqueta(string $etiqueta): string
    {
        foreach (self::TIPO_POR_ETIQUETA as $clave => $tipo) {
            if (str_contains($etiqueta, $clave)) {
                return $tipo;
            }
        }

        return 'referencia';
    }

    /** @return array<string, true> valores (alfanumericos) que aparecen bajo etiquetas que nunca son la referencia */
    protected function valoresExcluidos(array $lineas): array
    {
        $fuera = [];

        foreach (self::ETIQUETAS_NO_REFERENCIA as $etiqueta) {
            foreach ($this->candidatos($lineas, [$etiqueta], true) as $c) {
                foreach ([$c, preg_replace('/^.*?-\s*/', '', $c) ?? $c] as $v) {
                    $a = $this->alfanum($v);

                    if (strlen($a) >= 5) {
                        $fuera[$a] = true;
                    }
                }
            }
        }

        foreach ($lineas as $l) {
            // «Llave 3000000004», «Número de cuenta 1000…»: misma linea.
            if (preg_match('/^(?:llave|numero de cuenta|n cuenta|no cuenta|codigo del comercio|c unico|ip del dispositivo)\s+(.+)$/', $this->plano($l), $m)) {
                $fuera[$this->alfanum($m[1])] = true;
            }
        }

        return $fuera;
    }

    /** Celular colombiano: 10 digitos que empiezan por 3 (con o sin espacios). Nunca es un identificador de operacion. */
    protected function esCelular(string $valor): bool
    {
        $sinEspacios = preg_replace('/[\s\-]/', '', $valor) ?? '';

        return preg_match('/^3\d{9}$/', $sinEspacios) === 1;
    }

    /** Nequi «M»+digitos: corrige letras que el OCR confunde con digitos (O/o→0, I/l→1, S→5, B→8) SOLO en esa forma. */
    protected function corregirCodigoNequi(string $valor): ?string
    {
        if (! preg_match('/^M([0-9OoIlSB]{7,9})$/', $valor, $m) || preg_match_all('/\d/', $m[1]) < 5) {
            return null;
        }

        return 'M'.strtr($m[1], ['O' => '0', 'o' => '0', 'I' => '1', 'l' => '1', 'S' => '5', 'B' => '8']);
    }

    /** v3: red de la transferencia cuando es distinta de la entidad. Bre-B se reconoce por las llaves (rara vez dice «Bre-B»). */
    protected function red(array $lineas): ?string
    {
        $plano = ' '.$this->plano(implode(' ', $lineas)).' ';

        return preg_match('/ bre b | breb | tipo de llave | transferencia por llaves? | transferencias? con llave | a la llave | transferir a una llave /', $plano)
            || (bool) array_filter($lineas, fn ($l) => preg_match('/^llave(\s|$)/', $this->plano($l)))
            ? 'Bre-B' : null;
    }

    /** @param  list<string>  $lineas */
    protected function telefono(array $lineas): ?string
    {
        foreach ($this->candidatos($lineas, ['numero nequi', 'numero daviplata', 'numero de celular', 'celular', 'telefono']) as $c) {
            $digitos = preg_replace('/\D/', '', $c) ?? '';

            if (strlen($digitos) >= 10) {
                return $digitos;
            }
        }

        return null;
    }

    // ------------------------------------------------------------------ personas y entidades

    /**
     * Secciones «Origen» y «Destino» (lineas hasta la siguiente seccion).
     *
     * @param  list<string>  $lineas
     * @return array{origen: list<string>, destino: list<string>}
     */
    protected function secciones(array $lineas): array
    {
        $res = ['origen' => [], 'destino' => []];
        $actual = null;

        foreach ($lineas as $i => $l) {
            $p = $this->plano($l);

            if ($p === 'origen' || $p === 'destino' || $p === 'producto origen' || $p === 'producto destino') {
                $actual = str_replace('producto ', '', $p);

                continue;
            }

            // v3.3: «Para» / «De» solos como encabezado de bloque (Nu): solo si debajo viene un rotulo del bloque («Nombre»,
            // «Entidad»...). Si debajo viene directamente el nombre, «Para» sigue siendo la etiqueta del destinatario.
            if (($p === 'para' || $p === 'de') && in_array($this->plano($lineas[$i + 1] ?? ''), ['nombre', 'entidad', 'banco', 'titular', 'llave'], true)) {
                $actual = $p === 'para' ? 'destino' : 'origen';

                continue;
            }

            // v3: un encabezado de otro bloque cierra la seccion («Datos de la transferencia»).
            if ($p === 'datos de la transferencia') {
                $actual = null;

                continue;
            }

            if ($actual !== null) {
                $res[$actual][] = $l;
            }
        }

        return $res;
    }

    /**
     * @param  list<string>  $seccion
     * @param  list<string>  $etiquetas
     */
    protected function banco(array $seccion, array $etiquetas): ?string
    {
        foreach ($this->candidatos($seccion, $etiquetas) as $c) {
            $b = $this->limpiarEntidad($c);

            if ($b !== null) {
                // v3.3: «Nu C.F.» → «Nu»: solo cuando lo leido trae algo mas que el nombre de una entidad conocida; si es el
                // nombre mismo («Daviplata») o algo desconocido, queda como se leyo.
                $e = $this->entidadConocida($b);

                return $e !== null && str_replace(' ', '', $this->plano($e)) !== str_replace(' ', '', $this->plano($b)) ? $e : $b;
            }
        }

        return null;
    }

    /** @param  list<string>  $etiquetas */
    protected function bancoPorEtiqueta(array $lineas, array $etiquetas): ?string
    {
        foreach ($this->candidatos($lineas, $etiquetas, true) as $c) {
            $b = $this->limpiarEntidad(explode(' - ', $c)[0]);

            if ($b !== null) {
                return $b;
            }
        }

        return null;
    }

    /**
     * v3: «Banco origen Davivienda» / «Entidad destino Bancolombia» en la MISMA linea (sin dos puntos). Solo se acepta si lo que
     * sigue es una entidad conocida: asi una frase cualquiera nunca se toma por banco.
     *
     * @param  list<string>  $lineas
     * @param  list<string>  $etiquetas
     */
    protected function bancoMismaLinea(array $lineas, array $etiquetas): ?string
    {
        foreach ($lineas as $l) {
            $p = $this->plano($l);

            foreach ($etiquetas as $e) {
                if (str_starts_with($p, $e.' ') && ($entidad = $this->entidadConocida(substr($p, strlen($e) + 1))) !== null) {
                    return $entidad;
                }
            }
        }

        return null;
    }

    /** Nombre mostrado de una entidad conocida que aparece en el texto (o null). Publico: lo usa el lector para el texto girado. */
    public function entidad(string $texto): ?string
    {
        return $this->entidadConocida($texto);
    }

    /** v3: una linea que es SOLO el nombre de una entidad dentro de una seccion («Producto destino» › «Nequi»). */
    protected function entidadSolaEn(array $seccion): ?string
    {
        foreach ($seccion as $l) {
            $p = $this->plano($l);

            if (isset(self::MEDIOS[$p])) {
                return self::MEDIOS[$p];
            }
        }

        return null;
    }

    /** v3: frases que nombran a quien RECIBE: «a la llave Bancolombia …», «Recarga Nequi», «Deposito Nequi». */
    protected function destinoPorFrase(array $lineas): ?string
    {
        foreach ($lineas as $l) {
            if (preg_match('/\ba la llave ([a-z ]+?)(?: \d|$)/', $this->plano($l), $m) && ($e = $this->entidadConocida($m[1])) !== null) {
                return $e;
            }

            if (preg_match('/\b(?:recarga|deposito) (nequi|daviplata)\b/', $this->plano($l), $m)) {
                return self::MEDIOS[$m[1]];
            }
        }

        return null;
    }

    protected function entidadConocida(string $texto): ?string
    {
        $p = ' '.$this->plano($texto).' ';

        foreach (self::MEDIOS as $clave => $nombre) {
            if (str_contains($p, ' '.$clave.' ')) {
                return $nombre;
            }
        }

        return null;
    }

    /** «Desde: DaviPlata - 300 000 0002» → DaviPlata. */
    protected function bancoDeDesde(array $lineas): ?string
    {
        foreach ($this->candidatos($lineas, ['desde'], true) as $c) {
            if (preg_match('/^([A-Za-zÁÉÍÓÚáéíóúñÑ ]{3,30})\s+-\s+[\d ]{7,}$/u', $c, $m)) {
                return $this->limpiarEntidad($m[1]);
            }
        }

        return null;
    }

    /** Quita el ruido que el OCR deja en el logo («S Bold» → «Bold»); una entidad son palabras de letras. */
    protected function limpiarEntidad(string $texto): ?string
    {
        $palabras = array_values(array_filter(preg_split('/\s+/', trim($texto)) ?: [], fn ($w) => mb_strlen($w) >= 2 && preg_match('/^[\p{L}.]+$/u', $w)));
        $b = trim(implode(' ', $palabras));

        return $b !== '' && mb_strlen($b) <= 40 ? $b : null;
    }

    /**
     * @param  list<string>  $seccion
     * @param  list<string>  $etiquetas
     */
    protected function nombre(array $seccion, array $etiquetas, bool $exacta = false): ?string
    {
        foreach ($this->candidatos($seccion, $etiquetas, $exacta) as $c) {
            $n = $this->limpiarNombre($c);

            if ($n !== null) {
                return $n;
            }
        }

        return null;
    }

    /** @param  list<string>  $etiquetas */
    protected function nombrePorEtiqueta(array $lineas, array $etiquetas, bool $exacta = false): ?string
    {
        return $this->nombre($lineas, $etiquetas, true);
    }

    protected function limpiarNombre(string $c): ?string
    {
        $c = trim($c, " \t|:;");

        if ($c === '' || preg_match('/\d{4,}/', $c) || mb_strlen($c) > 80 || ! preg_match('/\p{L}{2}/u', $c)) {
            return null;
        }

        return $c;
    }

    /** DaviPlata: «Pasaste Plata a otro DaviPlata» y debajo «A <nombre>» (el OCR suele pegar la «A» al nombre). */
    protected function destinatarioDaviplata(array $lineas): ?string
    {
        foreach ($lineas as $i => $l) {
            if (! preg_match('/pasaste\s*plata/i', $this->plano($l))) {
                continue;
            }

            $siguiente = $lineas[$i + 1] ?? '';

            if (preg_match('/\bA\s?([A-ZÁÉÍÓÚÑ][a-záéíóúñ]+(?: [A-ZÁÉÍÓÚÑ][a-záéíóúñ]+){1,4})/u', $siguiente, $m)) {
                return $m[1];
            }
        }

        return null;
    }

    /**
     * Quita las lineas que solo nombran la entidad que RECIBE («Banco destino: Bancolombia», seccion «Destino»): no son el medio
     * con el que se hizo el pago.
     *
     * @param  list<string>  $lineas
     * @param  array{origen: list<string>, destino: list<string>}  $secciones
     * @return list<string>
     */
    protected function sinEntidadDestino(array $lineas, array $secciones): array
    {
        $excluir = $secciones['destino'];

        foreach ($this->candidatos($lineas, self::ETIQUETAS_BANCO_DESTINO, true) as $c) {
            $excluir[] = $c;
        }

        // v3: tambien la linea «Banco destino Bancolombia» (etiqueta y entidad juntas), las frases que nombran al receptor
        // («a la llave Bancolombia», «Recarga Nequi») y el texto promocional del banco.
        foreach ($lineas as $l) {
            $p = $this->plano($l);

            foreach (self::ETIQUETAS_BANCO_DESTINO as $e) {
                if (str_starts_with($p, $e.' ')) {
                    $excluir[] = $l;
                }
            }

            if (preg_match('/\ba la llave\b|\b(?:recarga|deposito) (?:nequi|daviplata)\b/', $p)) {
                $excluir[] = $l;
            }

            foreach (self::PROMOCIONAL as $promo) {
                if (str_contains($p, $promo)) {
                    $excluir[] = $l;
                }
            }
        }

        return array_values(array_filter($lineas, fn ($l) => ! in_array($l, $excluir, true)));
    }

    /**
     * Primer medio conocido en el texto (por posicion). Tolera UNA letra mal leida por el OCR en palabras de 5+ letras.
     *
     * @param  list<string>  $lineas
     */
    protected function medio(array $lineas): ?string
    {
        $plano = $this->plano(implode(' ', $lineas));
        $mejor = null;
        $posMejor = PHP_INT_MAX;

        foreach (self::MEDIOS as $clave => $nombre) {
            if (preg_match('/\b'.preg_quote($clave, '/').'\b/', $plano, $m, PREG_OFFSET_CAPTURE) && $m[0][1] < $posMejor) {
                $mejor = $nombre;
                $posMejor = $m[0][1];
            }
        }

        $pos = 0;

        foreach (preg_split('/\s+/', $plano) ?: [] as $palabra) {
            $pos = strpos($plano, $palabra, $pos) ?: $pos;

            foreach (self::MEDIOS as $clave => $nombre) {
                if (strlen($clave) >= 5 && ! str_contains($clave, ' ') && strlen($palabra) >= 5 && $palabra !== $clave && levenshtein($palabra, $clave) === 1 && $pos < $posMejor) {
                    $mejor = $nombre;
                    $posMejor = $pos;
                }
            }
        }

        return $mejor;
    }

    // ------------------------------------------------------------------ fecha y hora

    /**
     * @param  list<string>  $lineas
     * @return array{0: ?string, 1: ?string, 2: bool} [fecha AAAA-MM-DD, hora HH:MM(:SS), fecha numerica ambigua (dia y mes <= 12)]
     */
    protected function fechaHora(array $lineas): array
    {
        $fecha = null;
        $hora = null;
        $origen = null;

        foreach ($this->candidatos($lineas, ['fecha y hora de la transaccion', 'fecha y hora', 'fecha de la transaccion', 'fecha de pago', 'fecha']) as $c) {
            $f = $this->fecha($c);

            if ($f !== null) {
                $fecha = $f;
                $hora = $this->hora($c);
                $origen = $c;
                break;
            }
        }

        // Sin etiqueta legible (el OCR a veces pierde la palabra «Fecha»): primera linea que sea una fecha completa.
        if ($fecha === null) {
            foreach ($lineas as $i => $l) {
                $f = $this->fecha($l);

                if ($f !== null) {
                    $fecha = $f;
                    $hora = $this->hora($l) ?? $this->horaTrasALas($l);
                    $origen = $l;

                    // v3.1: «…el 02/12/2026 a las» / «08:52.»: el texto del correo partio la hora a la linea siguiente.
                    // v3.2: el OCR tambien pega «alas».
                    if ($hora === null && isset($lineas[$i + 1]) && preg_match('/\b(?:a\s*las?|hora:?)\s*$/iu', $l)) {
                        $hora = $this->hora($lineas[$i + 1]) ?? $this->horaTrasALas('a las '.$lineas[$i + 1]);
                    }

                    break;
                }
            }
        }

        if ($hora === null) {
            foreach ($this->candidatos($lineas, ['hora']) as $c) {
                $hora = $this->hora($c);

                if ($hora !== null) {
                    break;
                }
            }
        }

        return [$fecha, $fecha === null ? null : $hora, $origen !== null && $this->fechaNumericaAmbigua($origen)];
    }

    /** «03/04/2026»: numerica, sin mes en letras, con dia y mes <= 12 y distintos. «2026-10-30» (ISO) no es ambigua. */
    protected function fechaNumericaAmbigua(string $linea): bool
    {
        $plano = $this->plano($linea);

        foreach (array_keys(self::MESES) as $mes) {
            if (preg_match('/\b'.$mes.'\b/', $plano)) {
                return false;
            }
        }

        return preg_match('/\b(\d{1,2})[\/\-.](\d{1,2})[\/\-.]\d{4}\b/', $linea, $m) === 1
            && (int) $m[1] <= 12 && (int) $m[2] <= 12 && (int) $m[1] !== (int) $m[2];
    }

    protected function fecha(string $linea): ?string
    {
        $plano = $this->plano($linea);

        // «30 de septiembre de 2026», «30 sep 2026»
        if (preg_match('/\b(\d{1,2}) (?:de )?([a-z]{3,10}) (?:de |del )?(\d{4})\b/', $plano, $m) && isset(self::MESES[$m[2]])) {
            return $this->armar((int) $m[3], self::MESES[$m[2]], (int) $m[1]);
        }

        // «Octubre 19 de 2026»
        if (preg_match('/\b([a-z]{3,10}) (\d{1,2}) (?:de |del )?(\d{4})\b/', $plano, $m) && isset(self::MESES[$m[1]])) {
            return $this->armar((int) $m[3], self::MESES[$m[1]], (int) $m[2]);
        }

        // «30/09/2026» o «30-09-2026» (dia primero, formato colombiano)
        if (preg_match('/\b(\d{1,2})[\/\-.](\d{1,2})[\/\-.](\d{4})\b/', $linea, $m)) {
            return $this->armar((int) $m[3], (int) $m[2], (int) $m[1]);
        }

        if (preg_match('/\b(\d{4})-(\d{2})-(\d{2})\b/', $linea, $m)) {
            return $this->armar((int) $m[1], (int) $m[2], (int) $m[3]);
        }

        return null;
    }

    protected function armar(int $a, int $m, int $d): ?string
    {
        return checkdate($m, $d, $a) ? sprintf('%04d-%02d-%02d', $a, $m, $d) : null;
    }

    /**
     * v3.2: «a las 08.52»: el OCR leyo el «:» como punto. Solo justo despues de «a las» (en cualquier otro lugar «3.40» es un importe).
     */
    protected function horaTrasALas(string $linea): ?string
    {
        return preg_match('/\ba\s*las?\s+(\d{1,2})[.,](\d{2})(?!\d)(.*)$/iu', $linea, $m) ? $this->hora($m[1].':'.$m[2].$m[3]) : null;
    }

    protected function hora(string $linea): ?string
    {
        if (! preg_match('/\b(\d{1,2}):(\d{2})(?::(\d{2}))?\s*((?:[ap])\.?\s?(?:m|rn|n)\.?(?![a-zñ]))?/iu', $linea, $m)) {
            return null;
        }

        $h = (int) $m[1];
        $min = (int) $m[2];
        $seg = isset($m[3]) && $m[3] !== '' ? (int) $m[3] : null;
        // v3: el OCR suele leer «p. m.» como «p.n» o «p.rn» (la m se parte o se confunde con n).
        $sufijo = isset($m[4]) && $m[4] !== '' ? preg_replace('/(rn|n)$/', 'm', strtolower(str_replace([' ', '.'], '', $m[4]))) : null;

        if ($sufijo === 'pm' && $h < 12) {
            $h += 12;
        } elseif ($sufijo === 'am' && $h === 12) {
            $h = 0;
        }

        if ($h > 23 || $min > 59 || ($seg !== null && $seg > 59)) {
            return null;
        }

        return $seg === null ? sprintf('%02d:%02d', $h, $min) : sprintf('%02d:%02d:%02d', $h, $min, $seg);
    }
}
