<?php

namespace ByLopez\VentasAsesor\Http\Controllers\Admin;

use ByLopez\VentasAsesor\Exceptions\ComprobanteFinancieroException;
use ByLopez\VentasAsesor\Services\Comprobantes\ComprobanteFinancieroService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;

/**
 * Liberacion administrativa de un comprobante financiero (registro global). Controlador delgado: permiso, motivo y la regla
 * «la operacion original ya no esta activa» viven en ComprobanteFinancieroService::liberar().
 */
class ComprobantesController extends Controller
{
    public function liberar(Request $request, ComprobanteFinancieroService $central): JsonResponse
    {
        $d = $request->validate(['sha256' => ['required', 'string', 'size:64'], 'motivo' => ['required', 'string', 'max:500']]);
        $actor = auth()->guard('admin')->user();

        try {
            $r = $central->liberar($actor, $d['sha256'], $d['motivo']);
        } catch (ComprobanteFinancieroException $e) {
            return response()->json(['codigo' => $e->codigo, 'mensaje' => $e->getMessage(),
                'coincidencias' => $central->presentar($actor, $e->detalles['coincidencias'] ?? [])], 422);
        }

        return response()->json(['liberadas' => $r['liberadas'], 'mensaje' => 'Comprobante liberado: puede usarse UNA vez en una operación nueva.']);
    }
}
