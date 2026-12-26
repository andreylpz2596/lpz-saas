<?php

namespace ByLopez\VentasAsesor\Services\Cotizaciones;

use ByLopez\VentasAsesor\Exceptions\CotizacionInvalidaException as Invalida;
use ByLopez\VentasAsesor\Models\Cotizacion;
use ByLopez\VentasAsesor\Support\Cotizaciones\AjustesCotizacion;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Symfony\Component\Process\ExecutableFinder;
use Symfony\Component\Process\Process;
use Webkul\Core\Traits\PDFHandler;

/**
 * El documento de una cotizacion: el PDF (siempre desde la foto guardada) y su version en IMAGEN para pegarla o compartirla por
 * WhatsApp. La imagen es la MISMA hoja del PDF convertida a PNG con `pdftoppm` (poppler), una por pagina; no hay un segundo diseño
 * que mantener. Las imagenes se guardan por la huella del HTML: si cambia el logo o las condiciones, nace otra y la vieja se borra.
 */
class DocumentoCotizacionService
{
    use PDFHandler;

    /** Resolucion de la imagen: A4 a 120 ppp ≈ 992 × 1403 px, nitida en el celular sin pesar de mas. */
    private const PPP = 120;

    public function __construct(
        protected CotizacionService $cotizaciones,
        protected AjustesCotizacion $ajustes,
    ) {}

    public function html(Cotizacion $c): string
    {
        return view('ventasasesor::admin.cotizaciones.pdf', [
            'cotizacion' => $c,
            'filas' => $this->cotizaciones->filasPdf($c),
            'encabezado' => $this->ajustes->encabezado(),
            'medios' => $c->datos_pago['medios'] ?? [],
            'condiciones' => $this->ajustes->condiciones(),
            'aviso' => $this->ajustes->aviso(),
        ])->render();
    }

    public function pdf(Cotizacion $c): string
    {
        return $this->generatePdf($this->html($c));
    }

    /** Nombre claro para descargar: «Cotizacion-COT-000123-Laura.pdf» (sin tildes ni espacios). */
    public function nombreArchivo(Cotizacion $c, string $extension = 'pdf'): string
    {
        $nombre = Str::of(explode(' ', trim((string) ($c->cliente['nombre'] ?? '')))[0] ?? '')->ascii()->replaceMatches('/[^A-Za-z0-9]+/', '')->limit(20, '');

        return 'Cotizacion-'.$c->numero().($nombre->isNotEmpty() ? '-'.ucfirst(strtolower((string) $nombre)) : '').'.'.$extension;
    }

    /**
     * PNG de una pagina y cuantas paginas tiene la cotizacion.
     *
     * @return array{png: string, paginas: int}
     */
    public function imagen(Cotizacion $c, int $pagina = 1): array
    {
        $html = $this->html($c);
        $base = storage_path('app/cotizaciones/imagenes/'.(int) $c->id);
        $carpeta = $base.'/'.substr(sha1($html), 0, 16);

        if (! File::isDirectory($carpeta) || ($archivos = $this->paginas($carpeta)) === []) {
            $archivos = $this->convertir($this->generatePdf($html), $base, $carpeta);
        }

        $pagina = max(1, min($pagina, count($archivos)));

        return ['png' => (string) File::get($archivos[$pagina - 1]), 'paginas' => count($archivos)];
    }

    /** @return list<string> */
    private function convertir(string $pdf, string $base, string $carpeta): array
    {
        $programa = (new ExecutableFinder)->find('pdftoppm') ?? throw new Invalida(Invalida::IMAGEN_NO_DISPONIBLE);

        // Una version nueva reemplaza a las viejas de la misma cotizacion (logo o condiciones cambiaron).
        foreach (File::isDirectory($base) ? File::directories($base) : [] as $vieja) {
            File::deleteDirectory($vieja);
        }

        File::ensureDirectoryExists($carpeta);
        File::put($carpeta.'/documento.pdf', $pdf);

        $proceso = new Process([$programa, '-png', '-r', (string) self::PPP, $carpeta.'/documento.pdf', $carpeta.'/pagina']);
        $proceso->setTimeout(30)->run();

        File::delete($carpeta.'/documento.pdf');
        $archivos = $this->paginas($carpeta);

        foreach ($archivos as $archivo) {
            $this->recortarBlanco($archivo);
        }

        if (! $proceso->isSuccessful() || $archivos === []) {
            File::deleteDirectory($carpeta);

            throw new Invalida(Invalida::IMAGEN_NO_DISPONIBLE);
        }

        return $archivos;
    }

    /** Quita el blanco sobrante de la hoja A4 (sobre todo abajo) y deja un margen parejo: la imagen se ve mas grande en el chat. */
    private function recortarBlanco(string $archivo): void
    {
        if (! class_exists(\Imagick::class)) {
            return;
        }

        try {
            $img = new \Imagick($archivo);
            $img->trimImage(0.02 * \Imagick::getQuantum());
            $img->setImagePage(0, 0, 0, 0);
            $img->borderImage('white', 40, 40);
            $img->writeImage($archivo);
            $img->clear();
        } catch (\Throwable) {
            // Sin recorte: la hoja completa tambien sirve.
        }
    }

    /** pdftoppm nombra «pagina-1.png» o «pagina-01.png» segun el total: se ordenan por numero. @return list<string> */
    private function paginas(string $carpeta): array
    {
        $archivos = File::glob($carpeta.'/pagina-*.png') ?: [];
        usort($archivos, fn ($a, $b) => (int) preg_replace('/\D/', '', basename($a)) <=> (int) preg_replace('/\D/', '', basename($b)));

        return array_values($archivos);
    }
}
