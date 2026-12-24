<?php

namespace ByLopez\VentasAsesor\Exceptions;

use RuntimeException;

/**
 * Una operacion de Editar pedido (doc 36) fue rechazada. `codigo` es estable (pruebas, pantalla, API) y el mensaje esta escrito
 * para quien edita (simple, sin terminos tecnicos). Ninguna causa deja cambios a medias: cada operacion es atomica o se restaura.
 */
class EdicionPedidoInvalidaException extends RuntimeException
{
    public const SIN_PERMISO = 'sin_permiso';

    public const PEDIDO_INEXISTENTE = 'pedido_inexistente';

    public const NO_ES_SUYO = 'pedido_ajeno';

    public const ESTADO_NO_EDITABLE = 'estado_no_editable';

    public const YA_REEMPLAZADO = 'ya_reemplazado';

    public const CON_DESPACHO = 'con_despacho';

    public const CON_DEVOLUCION_O_CANCELACION = 'con_devolucion_o_cancelacion';

    public const EN_EDICION_POR_OTRO = 'en_edicion_por_otro';

    public const PAGO_VERIFICADO_CLIENTE = 'pago_verificado_cliente';

    public const MOTIVO_REQUERIDO = 'motivo_requerido';

    public const EDICION_INEXISTENTE = 'edicion_inexistente';

    public const EDICION_NO_ACTIVA = 'edicion_no_activa';

    public const SIN_CAMBIOS = 'sin_cambios';

    public const NO_DISPONIBLE = 'edicion_no_disponible';

    public const BORRADOR_NO_ES_EDICION = 'borrador_no_es_edicion';

    public const PAGOS_NO_TRASLADABLES = 'pagos_no_trasladables';

    private const MENSAJES = [
        self::SIN_PERMISO => 'No tienes permiso para editar este pedido.',
        self::PEDIDO_INEXISTENTE => 'El pedido no existe.',
        self::NO_ES_SUYO => 'Solo puedes editar tus propios pedidos.',
        self::ESTADO_NO_EDITABLE => 'Este pedido ya no se puede editar porque está cancelado, cerrado o completado.',
        self::YA_REEMPLAZADO => 'Este pedido ya fue reemplazado por uno corregido. Edita el pedido nuevo.',
        self::CON_DESPACHO => 'Este pedido ya tiene un despacho. Por ahora solo se puede editar antes de despachar.',
        self::CON_DEVOLUCION_O_CANCELACION => 'Este pedido ya tiene unidades canceladas o devueltas, por eso no se puede editar.',
        self::EN_EDICION_POR_OTRO => 'Este pedido ya lo está editando otra persona.',
        self::PAGO_VERIFICADO_CLIENTE => 'Este pedido ya tiene un pago verificado. Escríbenos para corregirlo.',
        self::MOTIVO_REQUERIDO => 'Escribe por qué editas este pedido (mínimo 5 letras).',
        self::EDICION_INEXISTENTE => 'No encontramos esa edición.',
        self::EDICION_NO_ACTIVA => 'Esta edición ya terminó (se guardó, se canceló o venció).',
        self::SIN_CAMBIOS => 'No hay cambios para guardar. Cambia una prenda, una talla o una cantidad.',
        self::NO_DISPONIBLE => 'La edición de pedidos aún no está disponible en este sistema.',
        self::BORRADOR_NO_ES_EDICION => 'Esta venta no es la edición de un pedido.',
        self::PAGOS_NO_TRASLADABLES => 'No se pudieron pasar los pagos al pedido corregido.',
    ];

    /** @param  array<string, mixed>  $detalles */
    public function __construct(
        public readonly string $codigo,
        public readonly array $detalles = [],
        ?string $mensaje = null,
    ) {
        parent::__construct($mensaje ?? self::MENSAJES[$codigo] ?? 'No se pudo editar el pedido.');
    }

    public function estadoHttp(): int
    {
        return match ($this->codigo) {
            self::SIN_PERMISO, self::NO_ES_SUYO, self::PAGO_VERIFICADO_CLIENTE => 403,
            self::PEDIDO_INEXISTENTE, self::EDICION_INEXISTENTE => 404,
            self::YA_REEMPLAZADO, self::CON_DESPACHO, self::EN_EDICION_POR_OTRO, self::EDICION_NO_ACTIVA, self::ESTADO_NO_EDITABLE,
            self::CON_DEVOLUCION_O_CANCELACION => 409,
            default => 422,
        };
    }
}
