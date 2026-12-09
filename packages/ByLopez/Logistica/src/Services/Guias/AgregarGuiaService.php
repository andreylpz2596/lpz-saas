<?php

namespace ByLopez\Logistica\Services\Guias;

use ByLopez\Logistica\Contracts\AccesoGuiaPedido;
use ByLopez\Logistica\Enums\OrigenArchivoGuia;
use ByLopez\Logistica\Exceptions\OperacionLogisticaInvalidaException as Invalida;
use ByLopez\Logistica\Models\Guia;
use ByLopez\Logistica\Models\GuiaCorreccion;
use ByLopez\Logistica\Services\Cuentas\GeneradorMovimientosCuenta;
use ByLopez\Logistica\Services\Despachos\DespachoService;
use ByLopez\Logistica\Support\AutorizacionLogistica;
use ByLopez\Logistica\Support\ConsecutivoGuiaInterna;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Throwable;
use Webkul\User\Contracts\Admin;

/**
 * E4 (2026-12-08) «Agregar guia»: el numero que remite la transportadora para un envio que salio con la guia PENDIENTE.
 *
 * Quien puede (decision de Camilo): cualquier administrador o asesora.
 *  - quien despacha (`logistica.despachos.despachar`) o ve guias (`logistica.guias.ver`): cualquier pedido;
 *  - la asesora: los pedidos que ya puede ver (contrato AccesoGuiaPedido: propiedad comercial del pedido).
 *
 * Escribe el numero, el flete (si no se fijo al despachar es OBLIGATORIO y lo escribe quien agrega la guia) y el PDF opcional
 * como version 1: NO crea Shipment, no mueve cantidades, inventario, recaudo ni Cartera. Cambiar un flete YA fijado al despachar
 * exige `logistica.guias.corregir` y motivo. El flete queda en el historial y la cuenta de la transportadora se recalcula.
 *
 * Idempotente: repetir con el MISMO numero devuelve lo ya registrado; otro numero sobre una guia ya registrada se rechaza
 * (para eso esta «Corregir guia», con motivo).
 */
class AgregarGuiaService
{
    public function __construct(
        protected AutorizacionLogistica $autorizacion,
        protected AccesoGuiaPedido $acceso,
        protected GuiaArchivoService $archivos,
        protected GeneradorMovimientosCuenta $cuentas,
    ) {}

    /**
     * @param  int|null  $pedidoId  puerta de Ventas Asesor: la guia debe ser de ESE pedido
     * @param  string|null  $fleteNuevo  null/vacio o igual al registrado = el flete no cambia
     * @return array{guia: Guia, ya_existia: bool, flete_ajustado: bool}
     */
    public function agregar(?Admin $actor, int $guiaId, ?string $numero, ?UploadedFile $archivo = null, int|float|string|null $fleteNuevo = null, ?string $motivoFlete = null, ?int $pedidoId = null): array
    {
        $previa = Guia::query()->find($guiaId);

        if ($previa === null || ($pedidoId !== null && (int) $previa->order_id !== $pedidoId)) {
            throw new Invalida(Invalida::GUIA_INEXISTENTE);
        }

        if (! $this->puedeAgregar($actor, (int) $previa->order_id)) {
            throw new Invalida(Invalida::SIN_PERMISO);
        }

        $numero = $this->numero($numero);
        $flete = $this->flete($fleteNuevo);
        $motivoFlete = trim((string) $motivoFlete);
        $meta = $archivo !== null ? $this->archivos->inspeccionar($archivo) : null;
        $rutaEscrita = null;

        try {
            return DB::transaction(function () use ($actor, $guiaId, $numero, $flete, $motivoFlete, $archivo, $meta, &$rutaEscrita) {
                $guia = Guia::query()->lockForUpdate()->find($guiaId) ?? throw new Invalida(Invalida::GUIA_INEXISTENTE);

                // Reintento (doble clic, red): el mismo numero ya quedo registrado → lo mismo, sin escribir nada.
                if (! $guia->esPendiente()) {
                    if ($guia->numero_guia === $numero) {
                        return ['guia' => $guia, 'ya_existia' => true, 'flete_ajustado' => false];
                    }

                    throw new Invalida(Invalida::GUIA_YA_REGISTRADA, ['numero_guia' => (string) $guia->numero_guia]);
                }

                if (Guia::query()->where('transportadora_codigo', $guia->transportadora_codigo)->where('numero_guia', $numero)->whereKeyNot($guia->id)->exists()) {
                    throw new Invalida(Invalida::GUIA_DUPLICADA, ['numero_guia' => $numero]);
                }

                $fleteAnterior = $guia->valor_flete === null ? null : round((float) $guia->valor_flete, 2);
                $sinFlete = $fleteAnterior === null || $fleteAnterior <= 0;

                // Sin flete al despachar: llega con la guia. Es OBLIGATORIO y lo escribe quien agrega la guia (asesora incluida).
                if ($sinFlete && $flete === null) {
                    throw new Invalida(Invalida::FLETE_REQUERIDO_GUIA_PENDIENTE);
                }

                $ajustaFlete = $flete !== null && ($sinFlete || abs($flete - $fleteAnterior) > 0.004);

                // Cambiar un flete YA registrado al despachar: solo con `guias.corregir` y motivo.
                if ($ajustaFlete && ! $sinFlete) {
                    if (! $this->autorizacion->tienePermiso($actor, AutorizacionLogistica::PERMISO_GUIAS_CORREGIR)) {
                        throw new Invalida(Invalida::SIN_PERMISO);
                    }

                    if ($motivoFlete === '') {
                        throw new Invalida(Invalida::MOTIVO_REQUERIDO);
                    }
                }

                GuiaCorreccion::query()->create([
                    'guia_id' => $guia->id,
                    'order_id' => $guia->order_id,
                    'shipment_id' => $guia->shipment_id,
                    'tipo' => 'incorporacion',
                    'numero_anterior' => null,
                    'numero_nuevo' => $numero,
                    'transportadora_anterior' => $guia->transportadora_codigo,
                    'transportadora_nueva' => $guia->transportadora_codigo,
                    'flete_anterior' => $ajustaFlete ? $fleteAnterior : null,
                    'flete_nuevo' => $ajustaFlete ? $flete : null,
                    'motivo' => mb_substr(($ajustaFlete && $motivoFlete !== '') ? $motivoFlete : trans('logistica::app.guias.agregar.motivo-historial'), 0, 500),
                    'actor_admin_id' => (int) $actor->id,
                    'actor_name_snapshot' => mb_substr((string) $actor->name, 0, 191),
                ]);

                Guia::incorporando(fn () => $guia->forceFill([
                    'numero_guia' => $numero,
                    'estado_guia' => 'registrada',
                    'guia_registrada_en' => now(),
                    'guia_registrada_por_admin_id' => (int) $actor->id,
                    'guia_registrada_por_name_snapshot' => mb_substr((string) $actor->name, 0, 191),
                ] + ($ajustaFlete ? ['valor_flete' => $flete] : []))->save());

                // El Shipment nativo refleja la guia: solo el texto del numero (ni cantidades, ni inventario, ni estado del pedido).
                DB::table('shipments')->where('id', $guia->shipment_id)->update(['track_number' => $numero]);

                // Flete distinto: la cuenta de la transportadora se recalcula con el valor nuevo (si esa guia liquida cuenta).
                if ($ajustaFlete) {
                    $this->cuentas->sincronizarEnvio((int) $guia->shipment_id, $actor);
                }

                if ($meta !== null && $archivo !== null) {
                    $rutaEscrita = $this->archivos->almacenar($guia, $archivo, $meta, OrigenArchivoGuia::MANUAL, $actor, trans('logistica::app.guias.agregar.motivo-historial'))->ruta;
                }

                return ['guia' => $guia->refresh(), 'ya_existia' => false, 'flete_ajustado' => $ajustaFlete];
            });
        } catch (UniqueConstraintViolationException) {
            $this->borrar($rutaEscrita);

            throw new Invalida(Invalida::GUIA_DUPLICADA, ['numero_guia' => $numero]);
        } catch (Throwable $e) {
            $this->borrar($rutaEscrita);

            throw $e;
        }
    }

    /** Cualquier administrador o asesora: quien despacha o ve guias (todo pedido) o la asesora en los pedidos que ve. */
    public function puedeAgregar(?Admin $actor, int $orderId): bool
    {
        if ($actor === null) {
            return false;
        }

        return $this->autorizacion->tienePermiso($actor, AutorizacionLogistica::PERMISO_DESPACHAR)
            || $this->acceso->puedeVer($actor, $orderId);
    }

    /** Puede cambiar el flete al agregar la guia (si la transportadora lo remitio con otro valor). */
    public function puedeAjustarFlete(?Admin $actor): bool
    {
        return $this->autorizacion->tienePermiso($actor, AutorizacionLogistica::PERMISO_GUIAS_CORREGIR);
    }

    private function numero(?string $numero): string
    {
        $numero = trim((string) $numero);

        if ($numero === '') {
            throw new Invalida(Invalida::GUIA_REQUERIDA);
        }

        if (! preg_match(DespachoService::PATRON_GUIA, $numero)) {
            throw new Invalida(Invalida::DATOS_INVALIDOS, ['campo' => 'numero_guia']);
        }

        if (ConsecutivoGuiaInterna::esReservado($numero)) {
            throw new Invalida(Invalida::GUIA_RESERVADA, ['numero_guia' => $numero]);
        }

        return $numero;
    }

    private function flete(int|float|string|null $valor): ?float
    {
        if ($valor === null || (is_string($valor) && trim($valor) === '')) {
            return null;
        }

        if (! is_numeric($valor) || (float) $valor <= 0 || (float) $valor > DespachoService::MAX_MONTO) {
            throw new Invalida(Invalida::FLETE_INVALIDO);
        }

        return round((float) $valor, 2);
    }

    private function borrar(?string $ruta): void
    {
        if ($ruta !== null) {
            Storage::disk(GuiaArchivoService::DISCO)->delete($ruta);
        }
    }
}
