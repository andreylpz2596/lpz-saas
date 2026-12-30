<?php

namespace ByLopez\VentasAsesor\Services\Finanzas;

use ByLopez\CorteConfeccion\Comprobantes\BorradorOperacion;
use ByLopez\CorteConfeccion\Comprobantes\ComprobanteLector;
use ByLopez\CorteConfeccion\Comprobantes\LectorNoDisponible;
use ByLopez\CorteConfeccion\Comprobantes\LecturaComprobanteException;
use ByLopez\VentasAsesor\Exceptions\FinanzasInvalidaException as Invalida;
use ByLopez\VentasAsesor\Models\AsesorAbono;
use ByLopez\VentasAsesor\Models\FinGasto;
use ByLopez\VentasAsesor\Services\Comprobantes\ComprobanteFinancieroService;
use ByLopez\VentasAsesor\Support\AutorizacionVentasAsesor;
use ByLopez\VentasAsesor\Support\Finanzas\MesFinanzas;
use ByLopez\VentasAsesor\Support\Tableros\FormatoTablero as F;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Webkul\User\Contracts\Admin;

/**
 * Doc. 38 — lectura asistida del comprobante al registrar un GASTO o un PAGO A UNA ASESORA en Finanzas. Solo LEE y PROPONE:
 * no guarda el archivo, no registra nada ni toca cifras. El archivo se adjunta despues, por el campo `soporte` de siempre, al
 * guardar el formulario (y alli el registro global vuelve a decidir con el cerrojo tomado).
 *
 * Reutiliza, sin modificarlas, las mismas piezas que Cartera, Comisiones y Corte:
 *  - el lector local de CorteConfeccion (ComprobanteLector: OCR Tesseract en el propio servidor; el archivo no sale de el);
 *  - el registro global de comprobantes (ComprobanteFinancieroService): avisa ANTES de guardar si ese archivo ya respalda
 *    otro movimiento de dinero, en cualquier modulo.
 * Ademas avisa (sin bloquear) si la referencia leida ya aparece en otro pago de ByLopez: el mismo pago con otro pantallazo.
 *
 * La lectura es una AYUDA: no verifica la autenticidad del comprobante ni que el dinero salio del banco.
 */
class LecturaComprobanteFinanzasService
{
    public const AMBITOS = [ComprobanteFinancieroService::FIN_GASTO, ComprobanteFinancieroService::FIN_PAGO_ASESORA];

    public function __construct(
        protected AutorizacionVentasAsesor $autorizacion,
        protected ComprobanteFinancieroService $central,
        protected SoporteFinanzasService $soportes,
    ) {}

    /**
     * @param  mixed  $huella  sha256 del archivo ORIGINAL calculado en el navegador (se lee una copia liviana de las fotos pesadas)
     * @return array{estado: string, mensaje: ?string, lectura: ?array<string, mixed>, comprobante_global: array<string, mixed>, referencia_repetida: list<array<string, mixed>>}
     *
     * @throws Invalida
     */
    public function leer(?Admin $actor, UploadedFile $archivo, mixed $ambito, mixed $huella = null): array
    {
        if (! $this->autorizacion->esAdministradorAutorizado($actor)) {
            throw new Invalida(Invalida::SIN_PERMISO, 'Solo el administrador lee comprobantes de Finanzas.');
        }

        if (! in_array($ambito, self::AMBITOS, true)) {
            throw new Invalida(Invalida::DATOS_INVALIDOS, 'No se sabe a qué registro corresponde el comprobante: recarga la página.');
        }

        $sha = is_string($huella) && preg_match('/^[a-f0-9]{64}$/i', $huella) ? strtolower($huella) : ComprobanteFinancieroService::huella($archivo);
        $global = $this->global($actor, $sha, $ambito);
        $mime = (string) $archivo->getMimeType();

        if (! isset(SoporteFinanzasService::TIPOS[$mime])) {
            return $this->respuesta('no_leible', 'Solo se leen fotos (JPG, PNG, WEBP) o PDF.', $global);
        }

        if ($archivo->getSize() > $this->soportes->maximoBytes()) {
            return $this->respuesta('no_leible', 'El comprobante pesa más de '.round($this->soportes->maximoBytes() / 1048576).' MB.', $global);
        }

        $lector = $this->lector();

        if (! $lector->disponible()) {
            return $this->respuesta('no_disponible', 'La lectura automática no está disponible en este servidor. Completa los datos mirando el comprobante.', $global);
        }

        try {
            @set_time_limit((int) config('corteconfeccion.comprobantes.tiempo_max', 120) + 30);
            $borradores = $lector->leer((string) file_get_contents($archivo->getRealPath()), $mime, (string) $archivo->getClientOriginalName());
        } catch (LecturaComprobanteException) {
            return $this->respuesta('error', 'No se pudo leer el comprobante. Completa los datos mirando la imagen o vuelve a intentarlo.', $global);
        }

        $borrador = $borradores[0] ?? null;

        if ($borrador === null) {
            return $this->respuesta('sin_datos', 'No se encontraron datos legibles. Completa los datos mirando el comprobante.', $global);
        }

        // Un gasto o un pago a una asesora es dinero que SALE de ByLopez.
        $borrador->direccion = BorradorOperacion::EGRESO;
        $lectura = $this->aLectura($borrador);

        return [
            'estado' => 'leida',
            'mensaje' => null,
            'lectura' => $lectura,
            'comprobante_global' => $global,
            'referencia_repetida' => $this->referenciaRepetida($lectura['referencia']),
        ];
    }

    /** @return array<string, mixed> */
    protected function aLectura(BorradorOperacion $b): array
    {
        return [
            'valor' => $b->valor === null ? null : rtrim(rtrim(number_format((float) $b->valor, 2, '.', ''), '0'), '.'),
            'fecha' => $b->fecha,
            'medio' => $this->medio($b),
            'medio_leido' => $b->medio ?? $b->bancoOrigen ?? $b->bancoDestino,
            'referencia' => $b->referencia ?? $b->autorizacion,
            'destinatario' => $b->contraparte,
            'advertencias' => $b->advertencias,
        ];
    }

    /** Lo leido (Nequi, DaviPlata, Bancolombia...) llevado a «¿Cómo se pagó?» de Finanzas. Sin certeza, null: la persona elige. */
    protected function medio(BorradorOperacion $b): ?string
    {
        $t = strtolower((string) preg_replace('/[^A-Za-z0-9]+/', '', (string) iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', (string) ($b->medio ?? $b->bancoOrigen ?? $b->bancoDestino))));

        return match (true) {
            $t === '' => null,
            str_contains($t, 'nequi') => 'nequi',
            str_contains($t, 'daviplata') => 'daviplata',
            // Pasarela de cobros con tarjeta: no dice como pago ByLopez.
            str_contains($t, 'bold') => null,
            // Banco o billetera conocida (Bancolombia, Davivienda, Nu...): transferencia.
            default => 'transferencia',
        };
    }

    /**
     * Registro GLOBAL: si este archivo ya respalda otro movimiento de dinero (de Finanzas o de otro modulo) no se puede usar. Es
     * un adelanto con la huella del navegador: al guardar se decide otra vez con el archivo real y el cerrojo tomado.
     *
     * @return array{bloquea: bool, mensaje: ?string, coincidencias: list<array<string, mixed>>}
     */
    protected function global(?Admin $actor, ?string $sha, string $ambito): array
    {
        $r = $this->central->verificar([$sha], $ambito);

        return [
            'bloquea' => $r['bloquea'],
            'mensaje' => $r['bloquea'] ? $this->central->mensajePara($actor, $r['coincidencias'][0] ?? null) : null,
            'coincidencias' => $this->central->presentar($actor, $r['coincidencias']),
        ];
    }

    /**
     * Pagos de ByLopez ya registrados con la MISMA referencia (el mismo pago con otro pantallazo): gastos y pagos a asesoras de
     * Finanzas y pagos de comisiones. Solo avisa: dos pagos distintos no comparten referencia, pero la decision es de la persona.
     *
     * @return list<array{tipo: string, texto: string, url: ?string}>
     */
    protected function referenciaRepetida(?string $referencia): array
    {
        $ref = trim((string) $referencia);

        if (mb_strlen($ref) < 4) {
            return [];
        }

        $salida = [];
        $dia = fn ($f) => $f ? CarbonImmutable::parse($f)->format('d/m/Y') : null;

        foreach (FinGasto::query()->where('referencia', $ref)->where('estado', '!=', FinGasto::ANULADO)->orderByDesc('id')->limit(3)->get() as $g) {
            $salida[] = [
                'tipo' => $this->central->tipo(ComprobanteFinancieroService::FIN_GASTO),
                'texto' => '«'.$g->descripcion.'» · '.F::dinero((float) $g->valor).' · '.MesFinanzas::de($g->periodo)->etiqueta(),
                'url' => route('admin.ventas_asesor.finanzas.gastos', ['mes' => $g->periodo]),
            ];
        }

        $abonos = DB::table('bylopez_va_asesor_abonos as a')->leftJoin('bylopez_va_asesores as f', 'f.admin_id', '=', 'a.asesor_admin_id')
            ->where('a.referencia', $ref)->where('a.estado', AsesorAbono::VIGENTE)->orderByDesc('a.id')->limit(3)
            ->get(['a.valor', 'a.fecha_pago', 'a.periodo', 'f.id as ficha_id', 'f.nombre']);

        foreach ($abonos as $a) {
            $salida[] = [
                'tipo' => $this->central->tipo(ComprobanteFinancieroService::FIN_PAGO_ASESORA),
                'texto' => trim(($a->nombre ?? '').' · '.F::dinero((float) $a->valor).' · '.$dia($a->fecha_pago), ' ·'),
                'url' => $a->ficha_id ? route('admin.ventas_asesor.asesores.index', ['asesor' => $a->ficha_id, 'pago_mes' => $a->periodo]).'#pago' : null,
            ];
        }

        $comisiones = DB::table('bylopez_va_comision_abonos as c')->where('c.tipo', 'abono')->where('c.referencia', $ref)
            ->whereNotExists(fn ($q) => $q->from('bylopez_va_comision_abonos as r')->where('r.tipo', 'reverso')->whereColumn('r.revierte_id', 'c.id'))
            ->leftJoin('bylopez_va_asesores as f', 'f.admin_id', '=', 'c.asesor_admin_id')
            ->orderByDesc('c.id')->limit(3)->get(['c.monto', 'c.fecha_pago', 'f.nombre']);

        foreach ($comisiones as $c) {
            $salida[] = [
                'tipo' => 'Pago de comisión',
                'texto' => trim(($c->nombre ?? '').' · '.F::dinero((float) $c->monto).' · '.$dia($c->fecha_pago), ' ·'),
                'url' => null,
            ];
        }

        return $salida;
    }

    protected function lector(): ComprobanteLector
    {
        return interface_exists(ComprobanteLector::class) && app()->bound(ComprobanteLector::class) ? app(ComprobanteLector::class) : new LectorNoDisponible;
    }

    /** @return array{estado: string, mensaje: string, lectura: null, comprobante_global: array<string, mixed>, referencia_repetida: list<never>} */
    protected function respuesta(string $estado, string $mensaje, array $global): array
    {
        return ['estado' => $estado, 'mensaje' => $mensaje, 'lectura' => null, 'comprobante_global' => $global, 'referencia_repetida' => []];
    }
}
