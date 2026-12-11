<?php

/*
 * POSVENTA (devoluciones y cambios despues de la entrega). Politicas COMERCIALES configurables: no estan cableadas en el codigo.
 *
 *  - plazo_dias: plazo para devoluciones y cambios COMERCIALES voluntarios (D-PV-02). Fuera de plazo no se rechaza: queda en
 *    `pendiente_aprobacion` para administracion. Garantia, retracto y error de despacho NO estan sujetos a este plazo.
 *  - revision_fiscal: si hay efecto en dinero sobre un pedido con factura, la posventa queda marcada «pendiente de revision
 *    fiscal» (la nota credito o el ajuste fiscal, si corresponde, se emiten FUERA de este aplicativo). Nunca se marca sola como
 *    regularizada.
 */
return [
    'plazo_dias' => (int) env('LOGISTICA_POSVENTA_PLAZO_DIAS', 30),
    'revision_fiscal' => (bool) env('LOGISTICA_POSVENTA_REVISION_FISCAL', true),
];
