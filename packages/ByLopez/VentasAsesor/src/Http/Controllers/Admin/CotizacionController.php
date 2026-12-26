<?php

namespace ByLopez\VentasAsesor\Http\Controllers\Admin;

use ByLopez\VentasAsesor\Exceptions\CotizacionInvalidaException;
use ByLopez\VentasAsesor\Models\Cotizacion;
use ByLopez\VentasAsesor\Services\Cotizaciones\CotizacionService;
use ByLopez\VentasAsesor\Services\Cotizaciones\DocumentoCotizacionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Routing\Controller;
use Webkul\User\Models\Admin;

/**
 * Cotizaciones de una venta en curso (Nueva venta). Cada ruta esta autorizada en Config/acl.php bajo la clave de «Nueva venta»;
 * ademas el servicio exige ser el propietario de la venta (o ver todas las ventas) y falla con un codigo estable.
 */
class CotizacionController extends Controller
{
    public function __construct(
        protected CotizacionService $cotizaciones,
        protected DocumentoCotizacionService $documento,
    ) {}

    /**
     * Enlace del menu «Datos de cotizacion»: lleva a Configuracion > Ventas Asesor > Cotizaciones, donde el administrador edita
     * datos bancarios, Nequi, llaves, vigencia y condiciones. Esa pantalla es la de Bagisto y exige su propia clave `configuration`.
     */
    public function datos(): RedirectResponse
    {
        return redirect()->route('admin.configuration.index', ['ventas_asesor', 'cotizacion']);
    }

    /** Crea la cotizacion (o devuelve la vigente si nada cambio) y entrega todo lo que la UI necesita para abrirla o compartirla. */
    public function store(int $borrador): JsonResponse
    {
        return $this->responder(function () use ($borrador) {
            $cotizacion = $this->cotizaciones->crear($borrador, $this->actor());

            return $this->cotizaciones->resumen($cotizacion) + $this->enlaces($cotizacion) + [
                'texto' => $this->cotizaciones->textoParaCompartir($cotizacion),
            ];
        });
    }

    /** Historial de cotizaciones de la venta (para «Ver cotizacion» en Ventas en curso). */
    public function index(int $borrador): JsonResponse
    {
        return $this->responder(fn () => array_map(
            fn (array $r) => $r + $this->enlaces((int) $r['id'], $r['numero']),
            $this->cotizaciones->deLaVenta($borrador, $this->actor()),
        ));
    }

    /** El PDF se renderiza SIEMPRE desde la foto guardada: reabrirla muestra exactamente lo que se envio. `?descargar=1` lo baja directo. */
    public function pdf(int $cotizacion, Request $request): Response|JsonResponse
    {
        try {
            $c = $this->cotizaciones->obtener($cotizacion, $this->actor());
        } catch (CotizacionInvalidaException $e) {
            return $this->error($e);
        }

        $modo = $request->boolean('descargar') ? 'attachment' : 'inline';

        return response($this->documento->pdf($c), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => $modo.'; filename="'.$this->documento->nombreArchivo($c).'"',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    /** La hoja del PDF como imagen PNG (para copiarla o compartirla por WhatsApp). La cabecera X-Cotizacion-Paginas dice cuantas hay. */
    public function imagen(int $cotizacion, Request $request): Response|JsonResponse
    {
        try {
            $c = $this->cotizaciones->obtener($cotizacion, $this->actor());
            $r = $this->documento->imagen($c, max(1, (int) $request->query('pagina', 1)));
        } catch (CotizacionInvalidaException $e) {
            return $this->error($e);
        }

        return response($r['png'], 200, [
            'Content-Type' => 'image/png',
            'Content-Disposition' => 'inline; filename="'.$this->documento->nombreArchivo($c, 'png').'"',
            'X-Cotizacion-Paginas' => (string) $r['paginas'],
            'Cache-Control' => 'private, max-age=300',
        ]);
    }

    /** Enlaces que la UI usa para abrir, bajar o compartir la cotizacion. */
    protected function enlaces(Cotizacion|int $c, ?string $numero = null): array
    {
        $id = $c instanceof Cotizacion ? (int) $c->id : $c;
        $pdf = route('admin.ventas_asesor.nueva_venta.cotizaciones.pdf', $id);

        return [
            'url_pdf' => $pdf,
            'url_pdf_descargar' => $pdf.'?descargar=1',
            'url_imagen' => route('admin.ventas_asesor.nueva_venta.cotizaciones.imagen', $id),
            'archivo_imagen' => ($c instanceof Cotizacion ? $c->numero() : $numero).'.png',
        ];
    }

    protected function responder(callable $accion): JsonResponse
    {
        try {
            return response()->json($accion());
        } catch (CotizacionInvalidaException $e) {
            return $this->error($e);
        }
    }

    protected function error(CotizacionInvalidaException $e): JsonResponse
    {
        return response()->json(['codigo' => $e->codigo, 'mensaje' => $e->getMessage()], $e->estadoHttp());
    }

    protected function actor(): Admin
    {
        return auth()->guard('admin')->user();
    }
}
