<?php

namespace ByLopez\Logistica\Services\Guias;

use ByLopez\Logistica\Contracts\AlcancePedidoLogistica;
use ByLopez\Logistica\Contracts\CobroEnvioPedido;
use ByLopez\Logistica\DataObjects\SolicitudCambioEnvio;
use ByLopez\Logistica\Enums\EstadoRecaudo;
use ByLopez\Logistica\Enums\OrigenGuia;
use ByLopez\Logistica\Enums\TipoTransportadora;
use ByLopez\Logistica\Exceptions\OperacionLogisticaInvalidaException as Invalida;
use ByLopez\Logistica\Models\Guia;
use ByLopez\Logistica\Models\GuiaCorreccion;
use ByLopez\Logistica\Models\Transportadora;
use ByLopez\Logistica\Services\Cuentas\GeneradorMovimientosCuenta;
use ByLopez\Logistica\Services\Despachos\CondicionDespacho;
use ByLopez\Logistica\Services\Despachos\DespachoService;
use ByLopez\Logistica\Services\Despachos\SugerenciaDomiciliario;
use ByLopez\Logistica\Services\Tarifas\ZonasYTarifasService;
use ByLopez\Logistica\Services\Transportadoras\TransportadorasService;
use ByLopez\Logistica\Support\AutorizacionLogistica;
use ByLopez\Logistica\Support\CobroEnvioBagisto;
use ByLopez\Logistica\Support\ConsecutivoGuiaInterna;
use ByLopez\Logistica\Support\FuentePanel;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Webkul\Sales\Models\OrderProxy;
use Webkul\User\Contracts\Admin;

/**
 * «CAMBIAR ENVÍO» (2026-12-11, pedido de Camilo tras el pedido 471): un envío YA despachado pasa a otra transportadora mientras
 * no haya pasado nada después del despacho (ni entrega, ni retorno, ni devolución, ni liquidación). Casos:
 *  - el domiciliario elegido no fue (Jeison → Brian): misma clase, se conserva la guía interna GI;
 *  - salió por otra vía (domicilio local → Inter Rapidísimo): el pedido pasa a ENVÍO NACIONAL como los demás nacionales:
 *    el domicilio cobrado sale del pedido (total y factura), el cliente paga el flete a la transportadora al recibir, y la guía
 *    externa se escribe ya o queda PENDIENTE (E3–E5: se agrega después con su flete);
 *  - al revés (nacional → domiciliario): el pedido pasa a DOMICILIO LOCAL y la asesora escribe el domicilio que se le cobra.
 *
 * Quién (decisión de Camilo): administrador y asesora, cada una en los pedidos que ve. Permiso `logistica.guias.corregir` +
 * alcance del pedido (AlcancePedidoLogistica: VentasAsesor lo limita a lo que esa persona ve). Motivo siempre obligatorio.
 *
 * Qué toca, en UNA transacción con el pedido y la guía bloqueados:
 *  - la guía (transportadora, clase, número / pendiente, flete, zona, pagador, recaudo) dentro de Guia::cambiandoEnvio, con la
 *    fila de historial `cambio_envio` (antes y después completos);
 *  - el Shipment nativo: solo los textos (número, código y nombre de la transportadora); nunca cantidades ni inventario;
 *  - si cambia el tipo: el envío cobrado y el total del pedido y su factura (CobroEnvioPedido, con las guardas de Cartera) y el
 *    recaudo esperado de la guía en la misma diferencia (71.500 − 16.000 = 55.500);
 *  - la cuenta corriente: lo generado a la transportadora anterior se revierte y pasa a la nueva si liquida cuenta.
 * La comisión se reevalúa sola (la guía guardada dispara la bandeja). No crea otro Shipment ni mueve stock.
 */
class CambiarEnvioService
{
    public const METODO_LOCAL = 'domicilio_local';

    public const METODO_NACIONAL = 'envio_nacional';

    public function __construct(
        protected AutorizacionLogistica $autorizacion,
        protected AlcancePedidoLogistica $alcance,
        protected TransportadorasService $transportadoras,
        protected CondicionDespacho $condicion,
        protected ZonasYTarifasService $zonas,
        protected ConsecutivoGuiaInterna $consecutivos,
        protected CobroEnvioPedido $cobro,
        protected GeneradorMovimientosCuenta $cuentas,
    ) {}

    /** Permiso de corregir guías + el pedido dentro de lo que esa persona ve. */
    public function puedeCambiar(?Admin $actor, int $orderId): bool
    {
        return $actor !== null
            && $this->autorizacion->tienePermiso($actor, AutorizacionLogistica::PERMISO_GUIAS_CORREGIR)
            && $this->alcance->alcanza($actor, $orderId);
    }

    /**
     * Por qué este envío ya NO se puede cambiar (causa estable para el mensaje), o null. Solo lectura.
     */
    public function bloqueo(Guia $guia): ?string
    {
        $envio = (int) $guia->shipment_id;
        $estado = (string) DB::table('orders')->where('id', $guia->order_id)->value('status');

        return match (true) {
            in_array($estado, ['canceled', 'closed', 'fraud'], true) => 'pedido',
            $guia->recaudo_estado === EstadoRecaudo::LIQUIDADO => 'liquidado',
            DB::table('bylopez_lg_entregas')->where('shipment_id', $envio)->where('estado', 'confirmado')->exists() => 'entregado',
            DB::table('bylopez_lg_retornos')->where('shipment_id', $envio)->where('estado', 'confirmado')->exists() => 'retornado',
            DB::table('bylopez_lg_recepciones_devolucion')->where('shipment_id', $envio)->where('estado', 'confirmado')->exists() => 'devolucion',
            DB::table('bylopez_lg_validaciones_entrega')->where('shipment_id', $envio)->where('estado', 'confirmado')->exists() => 'validado',
            DB::table('bylopez_lg_unidades_defectuosas')->where('shipment_id', $envio)->exists() => 'defectuosa',
            DB::table('bylopez_lg_cuenta_movimientos')->where('shipment_id', $envio)->where('estado', 'liquidado')->exists() => 'liquidado',
            default => null,
        };
    }

    /**
     * Datos para la ventana: lo actual, si se puede y con qué opciones (las mismas reglas que aplica cambiar()).
     *
     * @return array<string, mixed>
     */
    public function contexto(?Admin $actor, int $guiaId, ?int $pedidoId = null): array
    {
        $guia = $this->guiaDe($guiaId, $pedidoId);

        if (! $this->puedeCambiar($actor, (int) $guia->order_id)) {
            throw new Invalida(Invalida::SIN_PERMISO);
        }

        $pedido = DB::table('orders')->where('id', $guia->order_id)->first(['id', 'increment_id', 'shipping_method', 'base_shipping_amount', 'base_grand_total']);
        $zona = $this->zonas->zonaAutomatica((int) $guia->order_id);
        $tarifas = $this->zonas->tarifasVigentes();
        $guias = Guia::query()->where('order_id', $guia->order_id)->count();

        return [
            'guia_id' => (int) $guia->id,
            'pedido' => (string) $pedido->increment_id,
            'bloqueo' => ($causa = $this->bloqueo($guia)) === null ? null : trans('logistica::app.errores.envio_no_cambiable', ['causa' => trans('logistica::app.cambiar-envio.causas.'.$causa)]),
            'actual' => [
                'transportadora' => $guia->transportadora_codigo,
                'transportadora_nombre' => $this->transportadoras->nombreDe($guia->transportadora_codigo) ?? $guia->transportadora_codigo,
                'numero_guia' => $guia->numero_guia,
                'pendiente' => $guia->esPendiente(),
                'interna' => $guia->esInterna(),
                'metodo' => (string) $pedido->shipping_method,
                'cobro_cliente' => round((float) $pedido->base_shipping_amount, 2),
                'total' => round((float) $pedido->base_grand_total, 2),
                'recaudo' => round((float) $guia->recaudo_esperado, 2),
                'flete' => $guia->valor_flete === null ? null : round((float) $guia->valor_flete, 2),
            ],
            // El tipo (y su cobro) es del pedido entero: con varias guías solo se cambia la transportadora dentro de la misma clase.
            'varias_guias' => $guias > 1,
            'zona' => $zona ? ['id' => (int) $zona->id, 'nombre' => $zona->nombre] : null,
            'transportadoras' => $this->transportadoras->activas()
                ->reject(fn (Transportadora $t) => $this->esRecogida($t))
                ->map(fn (Transportadora $t) => [
                    'codigo' => $t->codigo,
                    'nombre' => $t->nombre,
                    'interna' => (bool) $t->genera_guia_interna,
                    'metodo' => $this->metodoPara($t, (string) $pedido->shipping_method),
                    'tarifa' => $zona ? ($tarifas[$t->codigo][(int) $zona->id] ?? null) : null,
                    'liquida' => (bool) $t->liquida_cuenta_corriente,
                ])->values()->all(),
        ];
    }

    /**
     * @return array{guia: Guia, correccion: GuiaCorreccion, total_anterior: float, total_nuevo: float, cambio_tipo: bool}
     */
    public function cambiar(?Admin $actor, SolicitudCambioEnvio $s): array
    {
        $previa = $this->guiaDe($s->guiaId, $s->pedidoId);

        if (! $this->puedeCambiar($actor, (int) $previa->order_id)) {
            throw new Invalida(Invalida::SIN_PERMISO);
        }

        $motivo = trim((string) $s->motivo);

        if ($motivo === '') {
            throw new Invalida(Invalida::MOTIVO_REQUERIDO);
        }

        $flete = $this->monto($s->valorFlete, Invalida::FLETE_INVALIDO, permiteCero: false);
        $cobroEscrito = $this->monto($s->cobroCliente, Invalida::VALOR_INVALIDO, permiteCero: true);

        try {
            return DB::transaction(function () use ($actor, $s, $motivo, $flete, $cobroEscrito) {
                // Mismo orden de bloqueo que el despacho: primero el pedido, luego la guía.
                $pedido = OrderProxy::modelClass()::query()->lockForUpdate()->find($this->guiaDe($s->guiaId, $s->pedidoId)->order_id)
                    ?? throw new Invalida(Invalida::PEDIDO_INEXISTENTE);
                $guia = Guia::query()->lockForUpdate()->findOrFail($s->guiaId);

                if ($causa = $this->bloqueo($guia)) {
                    throw new Invalida(Invalida::ENVIO_NO_CAMBIABLE, ['causa' => trans('logistica::app.cambiar-envio.causas.'.$causa)]);
                }

                $destino = $this->destino($s->transportadora);
                $metodoActual = (string) $pedido->shipping_method;
                $metodoNuevo = $this->metodoPara($destino, $metodoActual);
                $cambiaTipo = $metodoNuevo !== $metodoActual;
                $cobroAnterior = $this->cobro->cobroActual((int) $pedido->id);

                if ($cambiaTipo && Guia::query()->where('order_id', $pedido->id)->count() > 1) {
                    throw new Invalida(Invalida::ENVIO_TIPO_CON_VARIAS_GUIAS);
                }

                // Nacional: como todos los nacionales, el envío NO va en el pedido (el cliente paga el flete al recibir).
                // Local desde otro tipo: el domicilio que escribe la asesora (obligatorio). Sin cambio de tipo, el cobro no cambia.
                $cobroNuevo = match (true) {
                    ! $cambiaTipo => $cobroAnterior,
                    $metodoNuevo === self::METODO_NACIONAL => 0.0,
                    default => $cobroEscrito ?? throw new Invalida(Invalida::DATOS_INVALIDOS, ['campo' => 'cobro_cliente']),
                };

                [$numero, $origen, $consecutivo, $pendiente] = $this->numeroNuevo($guia, $destino, $s);

                if (! $cambiaTipo && $destino->codigo === $guia->transportadora_codigo && $numero === $guia->numero_guia
                    && $pendiente === $guia->esPendiente() && ($flete === null || abs($flete - (float) $guia->valor_flete) < 0.005)) {
                    throw new Invalida(Invalida::CAMBIO_ENVIO_SIN_CAMBIOS);
                }

                $antes = $this->foto($guia, $metodoActual, $cobroAnterior, (float) $pedido->base_grand_total);
                $totales = ['total_anterior' => round((float) $pedido->base_grand_total, 2), 'total_nuevo' => round((float) $pedido->base_grand_total, 2)];

                if ($cambiaTipo) {
                    $totales = $this->cobro->aplicar((int) $pedido->id, $cobroNuevo, $metodoNuevo);
                    $pedido->refresh();
                }

                // Pagador, zona, tarifa y costo con la MISMA regla del despacho, ya con el método nuevo del pedido. La zona manual
                // elegida al despachar se conserva; el motivo del cambio cubre un costo distinto de la tarifa sugerida.
                $zonaManual = $guia->zona_origen === 'manual' ? (int) $guia->zona_id : null;
                $c = $this->condicion->resolver($pedido, $destino, '', null, $zonaManual, $flete ?? ($pendiente ? null : $this->fleteConservado($guia, $destino)), $motivo);

                if ($c['pagador']->exigeValor() && ! $pendiente && ($c['valor_flete'] === null || $c['valor_flete'] <= 0)) {
                    throw new Invalida(Invalida::FLETE_REQUERIDO);
                }

                // Recaudo: lo que cambia el envío cobrado cambia, en la misma diferencia, lo que la transportadora debe cobrar.
                $delta = round($cobroNuevo - $cobroAnterior, 2);
                $recaudo = (float) $guia->recaudo_esperado > 0 ? round(max(0.0, (float) $guia->recaudo_esperado + $delta), 2) : 0.0;
                $sugerido = (float) $guia->recaudo_sugerido > 0 ? round(max(0.0, (float) $guia->recaudo_sugerido + $delta), 2) : 0.0;

                if (! $pendiente && Guia::query()->where('transportadora_codigo', $destino->codigo)->where('numero_guia', $numero)->whereKeyNot($guia->id)->exists()) {
                    throw new Invalida(Invalida::GUIA_DUPLICADA, ['numero_guia' => $numero]);
                }

                Guia::cambiandoEnvio(fn () => $guia->forceFill([
                    'transportadora_codigo' => $destino->codigo,
                    'transportadora_tipo' => $destino->tipo?->value,
                    'liquida_cuenta_corriente' => (bool) $destino->liquida_cuenta_corriente,
                    'numero_guia' => $pendiente ? null : $numero,
                    'estado_guia' => $pendiente ? 'pendiente' : 'registrada',
                    'consecutivo_interno' => $consecutivo,
                    'origen_guia' => $origen,
                    'generada_por' => $origen === OrigenGuia::INTERNA ? 'sistema' : 'operaria',
                    'tracking' => $origen === OrigenGuia::INTERNA ? null : $guia->tracking,
                    'valor_flete' => $c['valor_flete'],
                    'flete_pagador' => $c['pagador'],
                    'condicion_envio' => $c['condicion']->value,
                    'pagador_deducido' => $c['pagador_deducido'],
                    'motivo_pagador' => $c['motivo_pagador'],
                    'zona_id' => $c['zona_id'],
                    'zona_nombre_snapshot' => $c['zona_nombre'],
                    'zona_origen' => $c['zona_origen'],
                    'tarifa_sugerida' => $c['tarifa_sugerida'],
                    'costo_adicional' => $c['costo_adicional'],
                    'motivo_costo' => $c['motivo_costo'],
                    'recaudo_esperado' => $recaudo,
                    'recaudo_estado' => $recaudo > 0 ? EstadoRecaudo::PENDIENTE_LIQUIDAR : EstadoRecaudo::NO_APLICA,
                    'recaudo_sugerido' => $sugerido,
                    'guia_registrada_en' => null,
                    'guia_registrada_por_admin_id' => null,
                    'guia_registrada_por_name_snapshot' => null,
                ])->save());

                $guia->refresh();

                $correccion = GuiaCorreccion::query()->create([
                    'guia_id' => $guia->id,
                    'order_id' => $guia->order_id,
                    'shipment_id' => $guia->shipment_id,
                    'tipo' => 'cambio_envio',
                    'numero_anterior' => $antes['numero_guia'],
                    'numero_nuevo' => $guia->numero_guia,
                    'transportadora_anterior' => $antes['transportadora'],
                    'transportadora_nueva' => $guia->transportadora_codigo,
                    'flete_anterior' => $antes['valor_flete'],
                    'flete_nuevo' => $guia->valor_flete === null ? null : (float) $guia->valor_flete,
                    'detalle' => ['antes' => $antes, 'despues' => $this->foto($guia, $metodoNuevo, $cobroNuevo, $totales['total_nuevo'])],
                    'motivo' => mb_substr($motivo, 0, 500),
                    'actor_admin_id' => (int) $actor->id,
                    'actor_name_snapshot' => mb_substr((string) $actor->name, 0, 191),
                ]);

                // El Shipment nativo refleja la guía vigente: solo texto (ni cantidades, ni inventario, ni estado del pedido).
                DB::table('shipments')->where('id', $guia->shipment_id)->update([
                    'track_number' => (string) ($guia->numero_guia ?? ''),
                    'carrier_code' => $destino->codigo,
                    'carrier_title' => $destino->nombre,
                ]);

                // Cuenta corriente: lo de la transportadora anterior se revierte; pasa a la nueva si liquida cuenta.
                $this->cuentas->sincronizarEnvio((int) $guia->shipment_id, $actor);

                return ['guia' => $guia, 'correccion' => $correccion, 'cambio_tipo' => $cambiaTipo] + $totales;
            });
        } catch (UniqueConstraintViolationException) {
            throw new Invalida(Invalida::GUIA_DUPLICADA, ['numero_guia' => (string) $s->numeroGuia]);
        }
    }

    /**
     * Método de entrega que corresponde a la transportadora: domiciliarios y plataformas = domicilio local; transportadoras
     * = envío nacional; las demás (propia, otra) no cambian el tipo del pedido.
     */
    public function metodoPara(Transportadora $t, string $metodoActual): string
    {
        return match (true) {
            in_array($t->tipo, SugerenciaDomiciliario::SELECCIONABLES, true) => self::METODO_LOCAL,
            $t->tipo === TipoTransportadora::TRANSPORTADORA => self::METODO_NACIONAL,
            default => in_array($metodoActual, CobroEnvioBagisto::METODOS, true) ? $metodoActual : self::METODO_NACIONAL,
        };
    }

    private function guiaDe(int $guiaId, ?int $pedidoId): Guia
    {
        $guia = Guia::query()->find($guiaId);

        if ($guia === null || ($pedidoId !== null && (int) $guia->order_id !== $pedidoId)) {
            throw new Invalida(Invalida::GUIA_INEXISTENTE);
        }

        return $guia;
    }

    private function destino(string $codigo): Transportadora
    {
        $destino = $codigo === '' ? null : $this->transportadoras->activaPorCodigo($codigo);

        if ($destino === null || $this->esRecogida($destino)) {
            throw new Invalida($codigo === '' ? Invalida::TRANSPORTADORA_REQUERIDA : Invalida::TRANSPORTADORA_INVALIDA, ['codigo' => $codigo]);
        }

        return $destino;
    }

    private function esRecogida(Transportadora $t): bool
    {
        return $t->codigo === FuentePanel::TRANSPORTADORA_RECOGIDA || $t->tipo === TipoTransportadora::RECOGIDA;
    }

    /**
     * Número de la guía con la transportadora nueva:
     *  - interna → interna: se conserva el GI (como «Corregir guía»); externa → interna: GI nuevo del contador;
     *  - externa: el número escrito, o PENDIENTE (lo remite la transportadora). Misma transportadora sin número = se conserva.
     *
     * @return array{0: ?string, 1: OrigenGuia, 2: ?int, 3: bool} número, origen, consecutivo GI, pendiente
     */
    private function numeroNuevo(Guia $guia, Transportadora $destino, SolicitudCambioEnvio $s): array
    {
        if ($destino->genera_guia_interna) {
            if ($guia->esInterna()) {
                return [$guia->numero_guia, OrigenGuia::INTERNA, (int) $guia->consecutivo_interno, false];
            }

            [$consecutivo, $numero] = $this->consecutivos->siguiente();

            return [$numero, OrigenGuia::INTERNA, (int) $consecutivo, false];
        }

        if ($s->guiaPendiente) {
            return [null, OrigenGuia::DIRECTA_TRANSPORTADORA, null, true];
        }

        $numero = trim((string) $s->numeroGuia);

        if ($numero === '' && ! $guia->esInterna() && $destino->codigo === $guia->transportadora_codigo) {
            return [$guia->numero_guia, $guia->origen_guia, null, $guia->esPendiente()];
        }

        if ($numero === '') {
            throw new Invalida(Invalida::GUIA_REQUERIDA);
        }

        if (! preg_match(DespachoService::PATRON_GUIA, $numero)) {
            throw new Invalida(Invalida::DATOS_INVALIDOS, ['campo' => 'numero_guia']);
        }

        if (ConsecutivoGuiaInterna::esReservado($numero)) {
            throw new Invalida(Invalida::GUIA_RESERVADA, ['numero_guia' => $numero]);
        }

        $origen = (! $guia->esInterna() && $guia->origen_guia !== OrigenGuia::DIRECTA_TRANSPORTADORA) ? $guia->origen_guia : OrigenGuia::MANUAL;

        return [$numero, $origen, null, false];
    }

    /** Sin flete escrito: se conserva el de la guía si sigue la misma transportadora; si no, manda la tarifa de la nueva. */
    private function fleteConservado(Guia $guia, Transportadora $destino): ?float
    {
        return $destino->codigo === $guia->transportadora_codigo && $guia->valor_flete !== null ? round((float) $guia->valor_flete, 2) : null;
    }

    /** @return array<string, mixed> lo que el historial guarda de cada lado del cambio */
    private function foto(Guia $guia, string $metodo, float $cobro, float $total): array
    {
        return [
            'transportadora' => $guia->transportadora_codigo,
            'transportadora_tipo' => $guia->transportadora_tipo,
            'numero_guia' => $guia->numero_guia,
            'estado_guia' => $guia->estado_guia,
            'origen_guia' => $guia->origen_guia?->value,
            'consecutivo_interno' => $guia->consecutivo_interno,
            'liquida_cuenta_corriente' => (bool) $guia->liquida_cuenta_corriente,
            'metodo' => $metodo,
            'cobro_cliente' => round($cobro, 2),
            'total_pedido' => round($total, 2),
            'valor_flete' => $guia->valor_flete === null ? null : round((float) $guia->valor_flete, 2),
            'flete_pagador' => $guia->flete_pagador?->value,
            'condicion_envio' => $guia->condicion_envio,
            'zona_id' => $guia->zona_id,
            'recaudo_esperado' => round((float) $guia->recaudo_esperado, 2),
            'recaudo_sugerido' => $guia->recaudo_sugerido === null ? null : round((float) $guia->recaudo_sugerido, 2),
            'recaudo_estado' => $guia->recaudo_estado?->value,
        ];
    }

    private function monto(?string $valor, string $codigo, bool $permiteCero): ?float
    {
        $valor = trim((string) $valor);

        if ($valor === '') {
            return null;
        }

        // «16000» o «16000.00» tal cual; en pesos («16.000», «$ 1.250.000») los puntos son de miles, nunca decimales.
        if (preg_match('/^\d{1,3}(\.\d{3})+$/', $valor) === 1 || ! is_numeric($valor)) {
            $valor = preg_replace('/[^\d]/', '', $valor);
        }

        if ($valor === '' || ! is_numeric($valor)) {
            throw new Invalida($codigo);
        }

        $n = (float) $valor;

        if ((! $permiteCero && $n <= 0) || $n > DespachoService::MAX_MONTO) {
            throw new Invalida($codigo);
        }

        return round($n, 2);
    }
}
