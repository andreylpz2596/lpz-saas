<?php

namespace ByLopez\VentasAsesor\Http\Controllers\Admin;

use ByLopez\VentasAsesor\Exceptions\FinanzasInvalidaException;
use ByLopez\VentasAsesor\Models\Asesor;
use ByLopez\VentasAsesor\Models\AsesorAbono;
use ByLopez\VentasAsesor\Services\Comprobantes\ComprobanteFinancieroService;
use ByLopez\VentasAsesor\Services\Finanzas\AbonosAsesorService;
use ByLopez\VentasAsesor\Services\Finanzas\EsquemaPagoService;
use ByLopez\VentasAsesor\Services\Finanzas\SoporteFinanzasService;
use ByLopez\VentasAsesor\Support\AutorizacionVentasAsesor;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Routing\Controller;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Webkul\User\Contracts\Admin;

/**
 * Doc. 38 — «Pago a la asesora» dentro de su ficha (Ventas Asesor › Asesores): como se le paga (esquema) y los pagos que se le
 * hacen (abonos). SOLO el administrador autorizado; `{asesor}` es el id de la FICHA, como en el resto de Asesores.
 */
class PagoAsesorController extends Controller
{
    public function __construct(
        protected AutorizacionVentasAsesor $autorizacion,
        protected EsquemaPagoService $esquemas,
        protected AbonosAsesorService $abonos,
        protected SoporteFinanzasService $soportes,
    ) {}

    public function guardarEsquema(int $asesor, Request $request): RedirectResponse
    {
        $ficha = $this->ficha($asesor);

        return $this->ejecutar($ficha, function () use ($ficha, $request) {
            $r = $this->esquemas->programar($this->actor(), (int) $ficha->admin_id, $request->only([
                'tipo', 'basico_mensual', 'auxilio_transporte', 'carga_prestacional_pct', 'frecuencia_pago', 'comision_porcentaje', 'comision_umbral',
                'vigente_desde', 'motivo',
            ]) + ['otros' => (array) $request->input('otros', [])]);

            $mensaje = 'Pago de '.$ficha->nombre.' guardado: '.$r['esquema']->etiquetaTipo().' desde el '.$r['esquema']->vigente_desde->format('d/m/Y').'.';

            return $this->aFicha($ficha)->with('success', trim($mensaje.' '.($r['comision'] ?? '')));
        });
    }

    public function registrarAbono(int $asesor, Request $request): RedirectResponse
    {
        $ficha = $this->ficha($asesor);

        return $this->ejecutar($ficha, function () use ($ficha, $request) {
            $archivo = $request->file('soporte');
            $abono = $this->abonos->registrar($this->actor(), (int) $ficha->admin_id, $request->only([
                'clave', 'fecha_pago', 'periodo', 'concepto', 'valor', 'medio', 'referencia', 'nota',
            ]), $archivo instanceof UploadedFile ? $archivo : null);

            return $this->aFicha($ficha, $abono->periodo)->with('success', 'Pago registrado a '.$ficha->nombre.'.');
        });
    }

    public function anularAbono(int $asesor, int $abono, Request $request): RedirectResponse
    {
        $ficha = $this->ficha($asesor);

        return $this->ejecutar($ficha, function () use ($ficha, $abono, $request) {
            $a = $this->abonos->anular($this->actor(), (int) $ficha->admin_id, $abono, $request->input('motivo'));
            $libre = $a->soporte_ruta !== null && $this->soportes->huellaActiva(ComprobanteFinancieroService::FIN_PAGO_ASESORA, (int) $a->id) === null;

            return $this->aFicha($ficha, $a->periodo)->with('success', 'Pago anulado.'.($libre ? ' Su comprobante quedó libre para registrarlo de nuevo.' : ''));
        });
    }

    public function soporteAbono(int $asesor, int $abono): StreamedResponse
    {
        $ficha = $this->ficha($asesor);
        $a = AsesorAbono::query()->whereKey($abono)->where('asesor_admin_id', $ficha->admin_id)->firstOrFail();

        return $this->soportes->descargar($a->soporte_ruta, $a->soporte_nombre, $a->soporte_mime);
    }

    private function ficha(int $asesor): Asesor
    {
        abort_unless($this->autorizacion->esAdministradorAutorizado($this->actor()), 403);

        return Asesor::query()->findOrFail($asesor);
    }

    private function actor(): ?Admin
    {
        return auth()->guard('admin')->user();
    }

    private function aFicha(Asesor $ficha, ?string $mes = null): RedirectResponse
    {
        return redirect()->to(route('admin.ventas_asesor.asesores.index', array_filter(['asesor' => $ficha->id, 'pago_mes' => $mes])).'#pago');
    }

    private function ejecutar(Asesor $ficha, callable $accion): RedirectResponse
    {
        try {
            return $accion();
        } catch (FinanzasInvalidaException $e) {
            abort_if($e->codigo === FinanzasInvalidaException::SIN_PERMISO, 403);
            abort_if($e->codigo === FinanzasInvalidaException::NO_ENCONTRADO, 404);

            return $this->aFicha($ficha, is_string(request('periodo')) ? request('periodo') : null)->withInput()->with('error', $e->getMessage());
        }
    }
}
