<?php

namespace ByLopez\Logistica\Services\Despachos;

use ByLopez\Logistica\Exceptions\OperacionLogisticaInvalidaException as Invalida;
use ByLopez\Logistica\Support\AutorizacionLogistica;
use ByLopez\Logistica\Support\PuntosRecogida;
use ByLopez\VentasAsesor\Exceptions\RegistroPagoInvalidoException as Rechazo;
use ByLopez\VentasAsesor\Services\Cartera\RegistrarPagoService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Webkul\User\Contracts\Admin;

/**
 * E1: EFECTIVO RECIBIDO EN EL MOSTRADOR antes de entregar una recogida. Es el PRIMER paso de dos, cada uno con su propia
 * idempotencia: (1) este registro en Cartera y (2) la entrega. No se anidan: RegistrarPagoService toma su cerrojo de
 * comprobantes y despues bloquea `orders`; meterlo dentro de la transaccion de la entrega (que bloquea `orders` primero)
 * invertiria el orden de bloqueos frente a otro registro concurrente.
 *
 * Logistica NO escribe pagos: delega en Cartera, que valida permiso (`ventas_asesor.cartera.registrar` + alcance), monto ≤ saldo,
 * medio y la repeticion por clave. Solo se registra lo que la persona escribe (el dinero que recibio); no confirma nada por su
 * cuenta (si el actor no puede revisar pagos, el efectivo queda «sin revisar» y Administracion lo confirma).
 * Si el pago queda registrado y la entrega falla, la entrega se reintenta sola: el mismo pago nunca se repite (misma clave).
 */
class CobroMostradorService
{
    public const OBSERVACION = 'Cobro en mostrador · entrega en bodega';

    public function __construct(
        protected AutorizacionLogistica $autorizacion,
        protected RegistrarPagoService $registrar,
    ) {}

    /** @return array{pago_id: int, estado: string, duplicado: bool} */
    public function registrarEfectivo(?Admin $actor, int $orderId, string $monto, string $idempotencyKey): array
    {
        foreach ([AutorizacionLogistica::PERMISO_DESPACHAR, AutorizacionLogistica::PERMISO_ENTREGAS_REGISTRAR] as $permiso) {
            if (! $this->autorizacion->tienePermiso($actor, $permiso)) {
                throw new Invalida(Invalida::SIN_PERMISO);
            }
        }

        $metodo = DB::table('orders')->where('id', $orderId)->value('shipping_method');

        if ($metodo === null) {
            throw new Invalida(Invalida::PEDIDO_INEXISTENTE);
        }

        // Solo en la recogida: el cliente esta en el mostrador. En un envio por transportadora no hay efectivo en Bodega.
        if ($metodo !== PuntosRecogida::METODO) {
            throw new Invalida(Invalida::NO_ES_RECOGIDA);
        }

        try {
            $r = $this->registrar->registrar($actor, $orderId, [
                'monto' => trim($monto),
                'medio_cobro' => 'efectivo',
                'fecha_pago' => CarbonImmutable::today()->format('Y-m-d'),
                'observacion' => self::OBSERVACION,
            ], 'mostrador:'.trim($idempotencyKey));
        } catch (Rechazo $e) {
            throw new Invalida(Invalida::COBRO_RECHAZADO, ['causa' => $e->getMessage()]);
        }

        return ['pago_id' => (int) $r->pagoId, 'estado' => (string) $r->estado, 'duplicado' => (bool) $r->duplicado];
    }
}
