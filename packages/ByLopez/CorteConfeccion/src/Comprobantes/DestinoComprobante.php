<?php

namespace ByLopez\CorteConfeccion\Comprobantes;

/**
 * v3.5 (Doc. 38): numero, ultimos 4 digitos o llave de la cuenta DESTINO (a donde llego el dinero). Nunca toma datos del ORIGEN
 * («Desde», «¿Desde dónde se hizo el envío?», «desde tu cuenta», bloque «De»/«Origen»), lineas de atencion ni codigos de la operacion.
 *
 * Orden: (1) bloque destino del comprobante («Destino», «Para» con rotulos, «Producto destino»), (2) etiquetas propias del destino
 * («Número Nequi», «Llave», «N°. Cuenta», «Celular destino»...), (3) frases («a la llave X», «conectado a la llave X», «a la cuenta
 * *1234», «en tu cuenta *1234»), (4) DaviPlata «A <nombre>» seguido del celular. El primero que aparece gana.
 */
class DestinoComprobante
{
    /** Rotulos (texto plano) cuyo valor es el numero o la llave del destino. */
    protected const ETIQUETAS = ['numero nequi', 'numero daviplata', 'n cuenta', 'no cuenta', 'numero de cuenta destino', 'cuenta destino',
        'celular destino', 'numero destino', 'llave destino', 'llave'];

    /** Rotulos que se ignoran aunque contengan una etiqueta («Tipo de llave Número de celular»). */
    protected const IGNORAR = ['tipo de llave'];

    /** Lineas cuyo numero es del ORIGEN o ajeno a la operacion: se descarta la linea y la siguiente. */
    protected const ORIGEN = ['desde', 'desde donde se hizo el envio', 'cuenta origen', 'producto origen', 'numero de cuenta origen'];

    protected const AJENOS = ['linea de atencion', 'dudas al', 'nit', 'c unico', 'codigo del comercio', 'recibo', 'rrn', 'terminal'];

    /**
     * @param  list<string>  $lineas  lineas del texto (ya limpias por el parser)
     * @param  array{origen: list<string>, destino: list<string>}  $secciones
     * @return array{numero: ?string, ultimos4: ?string, llave: ?string}
     */
    public function extraer(array $lineas, array $secciones): array
    {
        $res = ['numero' => null, 'ultimos4' => null, 'llave' => null];

        if ($secciones['destino'] !== []) {
            $this->llenar($res, $this->porEtiquetas($secciones['destino']) ?? $this->primerValorSuelto($secciones['destino']));
        }

        $permitidas = $this->sinOrigen($lineas, $secciones['origen']);

        $this->llenar($res, $this->porEtiquetas($permitidas));
        $this->llenar($res, $this->porFrases($lineas));
        $this->llenar($res, $this->daviplata($permitidas));

        if ($res['numero'] !== null && $res['ultimos4'] === null) {
            $res['ultimos4'] = substr($res['numero'], -4);
        }

        return $res;
    }

    /** @param  array{numero: ?string, ultimos4: ?string, llave: ?string}|null  $valor */
    protected function llenar(array &$res, ?array $valor): void
    {
        if ($valor === null) {
            return;
        }

        foreach ($valor as $k => $v) {
            if ($v !== null && $res[$k] === null) {
                $res[$k] = $v;
            }
        }
    }

    /**
     * @param  list<string>  $lineas
     * @param  list<string>  $origen
     * @return list<string>
     */
    protected function sinOrigen(array $lineas, array $origen): array
    {
        $fuera = array_flip($origen);
        $res = [];
        $saltar = false;

        foreach ($lineas as $l) {
            $p = self::plano($l);

            if ($saltar) {
                $saltar = false;

                continue;
            }

            if (isset($fuera[$l])) {
                continue;
            }

            if (in_array($p, self::ORIGEN, true)) {
                $saltar = true;

                continue;
            }

            if ($this->empiezaCon($p, self::ORIGEN) || $this->empiezaCon($p, self::AJENOS)) {
                continue;
            }

            $res[] = $l;
        }

        return $res;
    }

    /**
     * «Etiqueta valor» en la misma linea o «Etiqueta» y el valor en la siguiente.
     *
     * @param  list<string>  $lineas
     * @return array{numero: ?string, ultimos4: ?string, llave: ?string}|null
     */
    protected function porEtiquetas(array $lineas): ?array
    {
        foreach ($lineas as $i => $l) {
            $p = self::plano($l);

            if ($this->empiezaCon($p, self::IGNORAR)) {
                continue;
            }

            foreach (self::ETIQUETAS as $e) {
                if ($p === $e) {
                    $v = $this->valor($lineas[$i + 1] ?? '');

                    if ($v !== null) {
                        return $v;
                    }
                } elseif (str_starts_with($p, $e.' ')) {
                    $resto = $this->despuesDeEtiqueta($l, $e);
                    $v = $resto === null ? null : $this->valor($resto);

                    if ($v !== null) {
                        return $v;
                    }
                }
            }
        }

        return null;
    }

    /**
     * Bloque destino sin rotulo para el numero (Bancolombia «Producto destino»: nombre, entidad, numero).
     *
     * @param  list<string>  $lineas
     * @return array{numero: ?string, ultimos4: ?string, llave: ?string}|null
     */
    protected function primerValorSuelto(array $lineas): ?array
    {
        foreach ($lineas as $l) {
            $v = $this->valor($l, true);

            if ($v !== null) {
                return $v;
            }
        }

        return null;
    }

    /**
     * @param  list<string>  $lineas
     * @return array{numero: ?string, ultimos4: ?string, llave: ?string}|null
     */
    protected function porFrases(array $lineas): ?array
    {
        $texto = preg_replace('/\s+/u', ' ', implode(' ', $lineas)) ?? '';
        $res = ['numero' => null, 'ultimos4' => null, 'llave' => null];
        $hay = false;

        // «a la llave Bancolombia 3000000020», «conectado a la llave 0011223344», «a la llave @tienda».
        if (preg_match('/\b(?:a|conectad[oa] a) la llave\s+(?:[A-Za-zÁÉÍÓÚáéíóúñÑ.]+\s+){0,3}?(@[\w.\-]{3,60}|[\w.\-]+@[\w.\-]+\.[a-z]{2,}|\d[\d ]{5,22}\d)/iu', $texto, $m)) {
            $v = $this->valor($m[1]);
            if ($v !== null) {
                $this->llenar($res, $v);
                $hay = true;
            }
        }

        // «a la cuenta *9012» (enviada) o «en tu cuenta *1234» (recibida: la cuenta es la de quien recibe). Nunca «desde tu cuenta».
        if (preg_match('/\b(?:a la cuenta|en tu cuenta)\s*[*•.·]{1,8}\s?(\d{4})\b/iu', $texto, $m)) {
            $res['ultimos4'] ??= $m[1];
            $hay = true;
        }

        return $hay ? $res : null;
    }

    /**
     * DaviPlata: «A Persona Ficticia» y en la linea siguiente el celular del destinatario.
     *
     * @param  list<string>  $lineas
     * @return array{numero: ?string, ultimos4: ?string, llave: ?string}|null
     */
    protected function daviplata(array $lineas): ?array
    {
        foreach ($lineas as $i => $l) {
            if (preg_match('/^A\s+\p{L}[\p{L} .]{2,}$/u', trim($l)) && ($v = $this->valor($lineas[$i + 1] ?? '', true)) && $v['numero'] !== null) {
                return $v;
            }
        }

        return null;
    }

    /**
     * Valor de una cuenta: celular o cuenta (digitos), enmascarado («*1234», «....0000», «•••• 1234») o llave de texto (@alias, correo).
     *
     * @return array{numero: ?string, ultimos4: ?string, llave: ?string}|null
     */
    protected function valor(string $texto, bool $soloLineaCompleta = false): ?array
    {
        $t = trim($texto);

        if ($t === '') {
            return null;
        }

        if (preg_match('/^(@[\w.\-]{3,60}|[\w.\-]+@[\w.\-]+\.[a-z]{2,})$/iu', $t, $m) || (! $soloLineaCompleta && preg_match('/(@[\w.\-]{3,60})/u', $t, $m))) {
            return ['numero' => null, 'ultimos4' => null, 'llave' => mb_strtolower($m[1])];
        }

        $patronEnmascarado = '/^[*•.·xX]{1,12}\s?(\d{3,4})$/u';
        if (preg_match($patronEnmascarado, $t, $m) || (! $soloLineaCompleta && preg_match('/[*•·]{2,12}\s?(\d{4})\b/u', $t, $m))) {
            return ['numero' => null, 'ultimos4' => substr($m[1], -4), 'llave' => null];
        }

        $digitos = $soloLineaCompleta
            ? (preg_match('/^\+?[\d ()\-]{7,26}$/', $t) ? preg_replace('/\D/', '', $t) : null)
            : (preg_match('/^\+?(\d[\d ]{5,24}\d)\b/', $t, $m) ? preg_replace('/\D/', '', $m[1]) : null);

        if ($digitos === null || strlen($digitos) < 7 || strlen($digitos) > 20) {
            return null;
        }

        return ['numero' => self::normalizarNumero($digitos), 'ultimos4' => null, 'llave' => null];
    }

    protected function despuesDeEtiqueta(string $linea, string $etiqueta): ?string
    {
        // Se recorre la linea original consumiendo tantas «palabras» como tiene la etiqueta plana.
        $palabras = count(explode(' ', $etiqueta));
        $partes = preg_split('/[\s:]+/u', trim($linea)) ?: [];
        $partes = array_values(array_filter($partes, fn ($x) => self::plano($x) !== ''));

        return count($partes) > $palabras ? implode(' ', array_slice($partes, $palabras)) : null;
    }

    /** @param  list<string>  $prefijos */
    protected function empiezaCon(string $plano, array $prefijos): bool
    {
        foreach ($prefijos as $p) {
            if ($plano === $p || str_starts_with($plano, $p.' ')) {
                return true;
            }
        }

        return false;
    }

    /** Celular colombiano con indicativo 57 → 10 digitos. */
    public static function normalizarNumero(string $digitos): string
    {
        $d = preg_replace('/\D/', '', $digitos) ?? '';

        return (strlen($d) === 12 && str_starts_with($d, '573')) ? substr($d, 2) : $d;
    }

    public static function plano(string $s): string
    {
        $ascii = strtr($s, ['á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ü' => 'u', 'ñ' => 'n', 'Á' => 'A', 'É' => 'E', 'Í' => 'I', 'Ó' => 'O', 'Ú' => 'U', 'Ü' => 'U', 'Ñ' => 'N']);

        return trim(preg_replace('/\s+/', ' ', preg_replace('/[^a-z0-9 ]/', ' ', strtolower($ascii)) ?? '') ?? '');
    }
}
