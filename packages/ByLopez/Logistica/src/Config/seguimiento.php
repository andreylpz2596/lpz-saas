<?php

/*
 * Seguimiento de guias y despachos (pendientes de 99 Envios). Solo LECTURA: nada de esto crea, cambia ni bloquea datos.
 *
 * - `arranque_operacion`: fecha desde la que el aplicativo registra los despachos. Las guias de 99 Envios con fecha de envio
 *   ANTERIOR son historicas: no se pueden cruzar con nada y no se muestran como pendientes (no tapan las que si importan).
 * - `horas_pedido_sin_guia`: un pedido de envio nacional con unidades por despachar y sin guia despues de estas horas se avisa.
 */
return [
    'arranque_operacion' => env('LOGISTICA_ARRANQUE_OPERACION', '2026-11-16'),
    'horas_pedido_sin_guia' => (int) env('LOGISTICA_HORAS_PEDIDO_SIN_GUIA', 24),
];
