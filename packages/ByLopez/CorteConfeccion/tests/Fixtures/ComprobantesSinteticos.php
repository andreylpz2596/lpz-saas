<?php

/*
| Comprobantes SINTETICOS (datos ficticios) que reproducen la ESTRUCTURA de los formatos reales revisados el 2026-11-29
| (docs/LECTOR_COMPROBANTES_CENTRALIZADO.md §16). Ningun nombre, telefono, cuenta ni referencia es real.
| El texto imita la SALIDA del OCR, con sus errores tipicos («1D», «Negui», «Valor deventa», «alas», coma de miles).
|
| `esperado` = verdad del comprobante. `brechas_v2` = campos que el analizador v2 NO resuelve bien hoy (se excluyen de la
| regresion y quedan como objetivo del v3). Campos: medio, valor, fecha, hora, referencia, origen, destino.
*/

return [
    'davivienda_compra_qr_redeban' => [
        'formato' => 'Davivienda · compra por QR (red Redeban); la entidad solo aparece en texto vertical que el OCR no lee',
        'texto' => "Compra exitosa\nConfirma la autenticidad del comprobante escaneand...\nCompra\nComercio Prueba\nCompartir\nCódigo del comercio\n0012345678\nIVA Impoconsumo Propina\n\$ 0,00 \$ 0,00 \$ 0,00\nValor\n\$ 774.900,00\nFecha y hora de la transacción\nNoviembre 27 de 2026 - 09:18 a.m.\nIP del dispositivo\n10.20.30.40\nRed de pago\nRedeban\nNúmero de aprobación\n11112222333344445555666677778888999\nCosto de la transacción\n\$0",
        'esperado' => ['medio' => null, 'valor' => '774900.00', 'fecha' => '2026-11-27', 'hora' => '09:18', 'referencia' => '11112222333344445555666677778888999'],
        'brechas_v2' => [],
    ],
    'nequi_envio' => [
        'formato' => 'Nequi · envío entre cuentas («¿Cuánto?», «Número Nequi», «Referencia» M…)',
        'texto' => "Comprobante de pago\nEnvío Realizado\n¡Escanea este QR con Nequi para verificar tu envío al instante!\nPara\nPersona Ficticia\n¿Cuánto?\n\$ 133.500,00\nNúmero Nequi\n300 000 0001\nFecha\n19 de noviembre de 2026 a las 11:44 a. m.\nReferencia\nM00000101",
        'esperado' => ['medio' => 'Nequi', 'valor' => '133500.00', 'fecha' => '2026-11-19', 'hora' => '11:44', 'referencia' => 'M00000101'],
        'brechas_v2' => [],
    ],
    'daviplata_a_daviplata' => [
        'formato' => 'DaviPlata · «Pasaste Plata a otro DaviPlata»; sin ID: solo número de aprobación',
        'texto' => "DAVI plata\nTransacción exitosa\nConfirma la autenticidad del comprobante escaneando este QR desde tu app DaviPlata\nPasaste Plata a otro DaviPlata\nA Persona Ficticia Dos\n300 000 0002\nValor\n\$396.800\nDesde\nDaviPlata - 300 000 0003\nMensaje\nCamisetas\nFecha y hora de la transacción\nOctubre 19 de 2026 - 12:18 p.m.\nNúmero de aprobación\n800001\nCosto de la transacción\n\$0",
        'esperado' => ['medio' => 'DaviPlata', 'valor' => '396800.00', 'fecha' => '2026-10-19', 'hora' => '12:18', 'referencia' => '800001'],
        'brechas_v2' => [],
    ],
    'bold_llaves_bre_b' => [
        'formato' => 'Bold · «Transferencia por llaves» (Bre-B) a DaviPlata; etiqueta y valor en la MISMA línea; OCR lee «1D»',
        'texto' => "Transferencia enviada\n\$124.000,00\n26/10/2026 - 09:20:03\nCosto de la transacción \$0\nSe debitará de la cuenta Bold \$124.000,00\nDescripción Transferencia por llaves\n1D de transacción AB8CD8EF12\nOrigen\nDueño Persona Ficticia Tres\nBanco S Bold\nNúmero de cuenta 100000000001\nDestino\nDueño PERSONA FICTICIA CUATRO\nEntidad Daviplata\nTipo de llave Número de celular\nLlave 3000000004",
        'esperado' => ['medio' => 'Bold', 'valor' => '124000.00', 'fecha' => '2026-10-26', 'hora' => '09:20:03', 'referencia' => 'AB8CD8EF12', 'origen' => 'Bold', 'destino' => 'Daviplata'],
        // v2 solo reconoce «ID de transacción»; el OCR suele leer «1D»/«lD» y entonces la referencia se pierde.
        'brechas_v2' => ['referencia'],
    ],
    'nequi_corresponsal_puntored' => [
        'formato' => 'Punto Nequi · corresponsal (Puntored), recibo impreso: valor con COMA de miles, «N°. Cuenta» = celular, «C.UNICO», ID y autorización M… separados',
        'texto' => "Punto Nequi\nCorresponsal Bancario\nDeposito Nequi\nTRANSACCIÓN EXITOSA\nFecha 2026-10-30\nHora 10:10:40\nID Transacción 1600000005\nValor \$250,000 : |\nN”. Cuenta 3100000006\nC.UNICO 200007\nCód. Autorización M00000108\nLínea de atención personalizada: 300 6000 100\nCosto de esta operación \$0\nNegui no cobra por esta transacción",
        'esperado' => ['medio' => 'Nequi', 'valor' => '250000.00', 'fecha' => '2026-10-30', 'hora' => '10:10:40', 'referencia' => '1600000005'],
        'brechas_v2' => [],
    ],
    'nequi_llave_a_bancolombia' => [
        'formato' => 'Nequi · envío por LLAVE (Bre-B) a Bancolombia; foto de pantalla: «Valor deventa», «alas», importe sin punto de miles',
        'texto' => "¡Escanea este QR con Nequi para verificar tu envío al instante!\nPara\nBy Lop**\nLlave\n0012345678\nBanco destino\nBancolombia\nFecha -\n26 de octubre de 2026 alas 07:10 p. m-\nValor deventa —\n\$33500,00\nReferencia\nM00000209\n¿Desde dónde se hizo el envío?\n300 000 0010",
        'esperado' => ['medio' => 'Nequi', 'valor' => '33500.00', 'fecha' => '2026-10-26', 'hora' => '19:10', 'referencia' => 'M00000209', 'destino' => 'Bancolombia'],
        'brechas_v2' => [],
    ],
    // ---- casos de las brechas (Fase A) ----
    'brecha_celular_tras_referencia' => [
        'formato' => 'celular sin etiqueta propia justo después de «Referencia»',
        'texto' => "Nequi\nValor\n\$ 20.000\nReferencia\n3001234567\nFecha\n29/11/2026 10:00 a. m.",
        'esperado' => ['medio' => 'Nequi', 'valor' => '20000.00', 'fecha' => '2026-11-29', 'hora' => '10:00', 'referencia' => null],
        'brechas_v2' => ['referencia'],
    ],
    'brecha_origen_destino_misma_linea' => [
        'formato' => 'interbancaria con «Banco origen X» y «Banco destino Y» en la misma línea',
        'texto' => "Transferencia interbancaria\nBanco origen Davivienda\nBanco destino Bancolombia\nValor \$ 300.000\nCUS 2026112901234\nFecha 29/11/2026",
        'esperado' => ['valor' => '300000.00', 'fecha' => '2026-11-29', 'referencia' => '2026112901234', 'origen' => 'Davivienda', 'destino' => 'Bancolombia'],
        'brechas_v2' => ['origen', 'destino'],
    ],
    'brecha_codigo_m_sin_etiqueta' => [
        'formato' => 'Nequi con el código M… sin la palabra «Referencia»',
        'texto' => "Nequi\nComprobante de pago\n\$ 50.000\nM00000311\n29 de noviembre de 2026",
        'esperado' => ['medio' => 'Nequi', 'valor' => '50000.00', 'fecha' => '2026-11-29', 'referencia' => 'M00000311'],
        'brechas_v2' => ['referencia'],
    ],
    'brecha_fecha_ambigua' => [
        'formato' => 'fecha numérica con día y mes <= 12 (03/04/2026)',
        'texto' => "Nequi\nValor\n\$ 10.000\nFecha\n03/04/2026\nReferencia\nM00000412",
        'esperado' => ['medio' => 'Nequi', 'valor' => '10000.00', 'fecha' => null, 'referencia' => 'M00000412'],
        'brechas_v2' => ['fecha'],
    ],
];
