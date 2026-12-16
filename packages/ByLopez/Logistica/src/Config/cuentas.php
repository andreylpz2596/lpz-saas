<?php

/*
 * C6 — transicion del RECAUDO de la cuenta corriente. Una guia creada a partir de esta fecha (inclusive) es una guia C6: su
 * movimiento `recaudo` nace del COBRO REAL (origen_tipo = 'cobro'), nunca del `recaudo_esperado`. Sin fecha (por defecto) todo
 * sigue como antes de C6. Una guia que ya tiene un recaudo de origen `envio` es SIEMPRE legado, sin importar la fecha: nada
 * historico se reinterpreta. La fecha solo decide hacia adelante; el origen del movimiento es lo que lo distingue despues.
 */
return [
    'recaudo_desde_cobro_desde' => env('LOGISTICA_RECAUDO_DESDE_COBRO'),

    /*
     * Conciliación 99 Envíos (Cargues doc 21, D5): `origen_guia` de un INTERMEDIARIO de recaudo => código de su cuenta. Una guía con ese
     * origen guarda la transportadora EFECTIVA (p. ej. Inter Rapidísimo), pero el dinero cobrado al destinatario lo custodia y liquida el
     * intermediario: su recaudo C6 va a la cuenta del intermediario y se rige por SU bandera `liquida_cuenta_corriente`, nunca a la
     * transportadora efectiva (sin doble obligación). Ver CuentaResponsableGuia.
     */
    'intermediarios' => [
        '99envios' => '99ENVIOS',
    ],
];
