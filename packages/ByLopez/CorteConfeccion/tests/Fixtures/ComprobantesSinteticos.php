<?php

/*
| Comprobantes SINTETICOS (datos ficticios) que reproducen la ESTRUCTURA de los formatos reales revisados el 2026-11-29
| (docs/LECTOR_COMPROBANTES_CENTRALIZADO.md §16). Ningun nombre, telefono, cuenta ni referencia es real.
| El texto imita la SALIDA del OCR, con sus errores tipicos («1D», «Negui», «Valor deventa», «alas», coma de miles).
|
| `esperado` = verdad del comprobante (analizador v3). `v2_fallaba` = campos que el v2 no resolvia (historico, solo informativo).
| `debe_avisar` = texto que DEBE aparecer en las advertencias. Campos: medio, valor, fecha, hora, referencia, origen, destino, red.
*/

return [
    'davivienda_compra_qr_redeban' => [
        'formato' => 'Davivienda · compra por QR (red Redeban); la entidad solo aparece en texto vertical que el OCR no lee',
        'texto' => "Compra exitosa\nConfirma la autenticidad del comprobante escaneand...\nCompra\nComercio Prueba\nCompartir\nCódigo del comercio\n0012345678\nIVA Impoconsumo Propina\n\$ 0,00 \$ 0,00 \$ 0,00\nValor\n\$ 774.900,00\nFecha y hora de la transacción\nNoviembre 27 de 2026 - 09:18 a.m.\nIP del dispositivo\n10.20.30.40\nRed de pago\nRedeban\nNúmero de aprobación\n11112222333344445555666677778888999\nCosto de la transacción\n\$0",
        'esperado' => ['medio' => null, 'valor' => '774900.00', 'fecha' => '2026-11-27', 'hora' => '09:18', 'referencia' => '11112222333344445555666677778888999'],
        'v2_fallaba' => [],
    ],
    'nequi_envio' => [
        'formato' => 'Nequi · envío entre cuentas («¿Cuánto?», «Número Nequi», «Referencia» M…)',
        'texto' => "Comprobante de pago\nEnvío Realizado\n¡Escanea este QR con Nequi para verificar tu envío al instante!\nPara\nPersona Ficticia\n¿Cuánto?\n\$ 133.500,00\nNúmero Nequi\n300 000 0001\nFecha\n19 de noviembre de 2026 a las 11:44 a. m.\nReferencia\nM00000101",
        'esperado' => ['medio' => 'Nequi', 'valor' => '133500.00', 'fecha' => '2026-11-19', 'hora' => '11:44', 'referencia' => 'M00000101'],
        'v2_fallaba' => [],
    ],
    'daviplata_a_daviplata' => [
        'formato' => 'DaviPlata · «Pasaste Plata a otro DaviPlata»; sin ID: solo número de aprobación',
        'texto' => "DAVI plata\nTransacción exitosa\nConfirma la autenticidad del comprobante escaneando este QR desde tu app DaviPlata\nPasaste Plata a otro DaviPlata\nA Persona Ficticia Dos\n300 000 0002\nValor\n\$396.800\nDesde\nDaviPlata - 300 000 0003\nMensaje\nCamisetas\nFecha y hora de la transacción\nOctubre 19 de 2026 - 12:18 p.m.\nNúmero de aprobación\n800001\nCosto de la transacción\n\$0",
        'esperado' => ['medio' => 'DaviPlata', 'valor' => '396800.00', 'fecha' => '2026-10-19', 'hora' => '12:18', 'referencia' => '800001'],
        'v2_fallaba' => [],
    ],
    'bold_llaves_bre_b' => [
        'formato' => 'Bold · «Transferencia por llaves» (Bre-B) a DaviPlata; etiqueta y valor en la MISMA línea; OCR lee «1D»',
        'texto' => "Transferencia enviada\n\$124.000,00\n26/10/2026 - 09:20:03\nCosto de la transacción \$0\nSe debitará de la cuenta Bold \$124.000,00\nDescripción Transferencia por llaves\n1D de transacción AB8CD8EF12\nOrigen\nDueño Persona Ficticia Tres\nBanco S Bold\nNúmero de cuenta 100000000001\nDestino\nDueño PERSONA FICTICIA CUATRO\nEntidad Daviplata\nTipo de llave Número de celular\nLlave 3000000004",
        'esperado' => ['medio' => 'Bold', 'valor' => '124000.00', 'fecha' => '2026-10-26', 'hora' => '09:20:03', 'referencia' => 'AB8CD8EF12', 'origen' => 'Bold', 'destino' => 'Daviplata', 'red' => 'Bre-B'],
        // v2 solo reconoce «ID de transacción»; el OCR suele leer «1D»/«lD» y entonces la referencia se pierde.
        'v2_fallaba' => ['referencia'],
    ],
    'nequi_corresponsal_puntored' => [
        'formato' => 'Punto Nequi · corresponsal (Puntored), recibo impreso: valor con COMA de miles, «N°. Cuenta» = celular, «C.UNICO», ID y autorización M… separados',
        'texto' => "Punto Nequi\nCorresponsal Bancario\nDeposito Nequi\nTRANSACCIÓN EXITOSA\nFecha 2026-10-30\nHora 10:10:40\nID Transacción 1600000005\nValor \$250,000 : |\nN”. Cuenta 3100000006\nC.UNICO 200007\nCód. Autorización M00000108\nLínea de atención personalizada: 300 6000 100\nCosto de esta operación \$0\nNegui no cobra por esta transacción",
        'esperado' => ['medio' => 'Nequi', 'valor' => '250000.00', 'fecha' => '2026-10-30', 'hora' => '10:10:40', 'referencia' => '1600000005'],
        'v2_fallaba' => [],
    ],
    'nequi_llave_a_bancolombia' => [
        'formato' => 'Nequi · envío por LLAVE (Bre-B) a Bancolombia; foto de pantalla: «Valor deventa», «alas», importe sin punto de miles',
        'texto' => "¡Escanea este QR con Nequi para verificar tu envío al instante!\nPara\nBy Lop**\nLlave\n0012345678\nBanco destino\nBancolombia\nFecha -\n26 de octubre de 2026 alas 07:10 p. m-\nValor deventa —\n\$33500,00\nReferencia\nM00000209\n¿Desde dónde se hizo el envío?\n300 000 0010",
        'esperado' => ['medio' => 'Nequi', 'valor' => '33500.00', 'fecha' => '2026-10-26', 'hora' => '19:10', 'referencia' => 'M00000209', 'destino' => 'Bancolombia', 'red' => 'Bre-B'],
        'v2_fallaba' => [],
    ],
    // ---- casos de las brechas (Fase A) ----
    'brecha_celular_tras_referencia' => [
        'formato' => 'celular sin etiqueta propia justo después de «Referencia»',
        'texto' => "Nequi\nValor\n\$ 20.000\nReferencia\n3001234567\nFecha\n29/11/2026 10:00 a. m.",
        'esperado' => ['medio' => 'Nequi', 'valor' => '20000.00', 'fecha' => '2026-11-29', 'hora' => '10:00', 'referencia' => null],
        'debe_avisar' => 'se descartó un número de celular',
        'v2_fallaba' => ['referencia'],
    ],
    'brecha_origen_destino_misma_linea' => [
        'formato' => 'interbancaria con «Banco origen X» y «Banco destino Y» en la misma línea',
        'texto' => "Transferencia interbancaria\nBanco origen Davivienda\nBanco destino Bancolombia\nValor \$ 300.000\nCUS 2026112901234\nFecha 29/11/2026",
        'esperado' => ['valor' => '300000.00', 'fecha' => '2026-11-29', 'referencia' => '2026112901234', 'origen' => 'Davivienda', 'destino' => 'Bancolombia'],
        'v2_fallaba' => ['origen', 'destino'],
    ],
    'brecha_codigo_m_sin_etiqueta' => [
        'formato' => 'Nequi con el código M… sin la palabra «Referencia»',
        'texto' => "Nequi\nComprobante de pago\n\$ 50.000\nM00000311\n29 de noviembre de 2026",
        'esperado' => ['medio' => 'Nequi', 'valor' => '50000.00', 'fecha' => '2026-11-29', 'referencia' => 'M00000311'],
        'debe_avisar' => 'referencia tomada sin etiqueta',
        'v2_fallaba' => ['referencia'],
    ],
    'brecha_fecha_ambigua' => [
        'formato' => 'fecha numérica con día y mes <= 12 (03/04/2026)',
        'texto' => "Nequi\nValor\n\$ 10.000\nFecha\n03/04/2026\nReferencia\nM00000412",
        // Con una entidad colombiana reconocida rige dia/mes, pero se pide verificar.
        'esperado' => ['medio' => 'Nequi', 'valor' => '10000.00', 'fecha' => '2026-04-03', 'referencia' => 'M00000412'],
        'v2_fallaba' => [],
        'debe_avisar' => 'fecha numérica ambigua',
    ],
    // ---- casos nuevos del v3 ----
    'v3_confusion_cero_o_nequi' => [
        'formato' => 'Nequi: el OCR leyó la letra O en vez del cero en el código M',
        'texto' => "Envío Realizado\nNequi\n¿Cuánto?\n\$ 15.000,00\nFecha\n20 de noviembre de 2026 a las 08:00 a. m.\nReferencia\nMO0000513",
        'esperado' => ['medio' => 'Nequi', 'valor' => '15000.00', 'fecha' => '2026-11-20', 'referencia' => 'M00000513'],
        'v2_fallaba' => ['referencia'],
        'debe_avisar' => 'posible confusión del lector',
    ],
    'v3_codigo_m_en_otro_banco_sin_etiqueta' => [
        'formato' => 'Bancolombia con un código M suelto sin etiqueta: NO se toma (el patrón M solo vale para Nequi)',
        'texto' => "Bancolombia\nTransferencia exitosa\nValor transferido: \$ 80.000\nFecha: 21/11/2026\nM12345678",
        'esperado' => ['medio' => 'Bancolombia', 'valor' => '80000.00', 'fecha' => '2026-11-21', 'referencia' => null],
        'v2_fallaba' => [],
    ],
    'v3_dos_referencias_en_conflicto' => [
        'formato' => 'dos valores distintos bajo «Referencia»: no se elige ninguno',
        'texto' => "Nequi\nValor\n\$ 9.000\nFecha\n22 de noviembre de 2026\nReferencia\nM00000614\nReferencia\nM00000715",
        'esperado' => ['medio' => 'Nequi', 'valor' => '9000.00', 'fecha' => '2026-11-22', 'referencia' => null],
        'v2_fallaba' => ['referencia'],
        'debe_avisar' => 'varias referencias posibles',
    ],
    'v3_fecha_ambigua_sin_plataforma' => [
        'formato' => 'fecha 03/04/2026 sin entidad reconocida: se deja vacía',
        'texto' => "Comprobante\nValor\n\$ 7.000\nFecha\n03/04/2026\nReferencia\nX9988776",
        'esperado' => ['medio' => null, 'valor' => '7000.00', 'fecha' => null, 'referencia' => 'X9988776'],
        'v2_fallaba' => ['fecha'],
        'debe_avisar' => 'fecha ambigua',
    ],
    // ---- formatos de la segunda entrega (2026-11-29), datos ficticios ----
    'davivienda_transferir_a_llave_bre_b' => [
        'formato' => 'Davivienda · «Transferir a una llave» (Bre-B): «Usted envió», «a la llave <entidad> <celular>», «Referencia No.» con UUID',
        'texto' => "DAVIVIENDA
Miércoles 16 septiembre, 2026 - 9:04 p.m.
Transferencia exitosa
Usted envió
$45.000,00
a la llave Bancolombia 3000000020
de Persona Ficticia Cinco
Referencia No. 1a2b3c4d-5e6f-4a1b-9c2d-3e4f5a6b7c8d",
        'esperado' => ['medio' => 'Davivienda', 'valor' => '45000.00', 'fecha' => '2026-09-16', 'hora' => '21:04', 'referencia' => '1a2b3c4d-5e6f-4a1b-9c2d-3e4f5a6b7c8d', 'destino' => 'Bancolombia', 'red' => 'Bre-B'],
        'v2_fallaba' => ['referencia', 'destino', 'red'],
    ],
    'daviplata_recortado_sin_aprobacion' => [
        'formato' => 'DaviPlata con la captura cortada antes del número de aprobación: no se inventa identificador',
        'texto' => "DAVI plata
Transacción exitosa
Pasaste Plata a otro DaviPlata
A Persona Ficticia Seis
300 000 0022
Valor
$668.000
Desde
DaviPlata - 300 000 0023
Mensaje
Fecha y hora de la transacción
Septiembre 05 de 2026 - 04:36 p.m.
Número de aprobación",
        'esperado' => ['medio' => 'DaviPlata', 'valor' => '668000.00', 'fecha' => '2026-09-05', 'hora' => '16:36', 'referencia' => null],
        'v2_fallaba' => [],
        'debe_avisar' => 'referencia ilegible',
    ],
    'wompi_corresponsal_bancolombia_recarga_nequi' => [
        'formato' => 'Recibo impreso de corresponsal Bancolombia (Wompi) «Recarga Nequi»: varios campos por línea (Recibo/Ter, RRN/Aprob/C. Único)',
        'texto' => "Wompi
Corresponsal Bancolombia
TIENDA FICTICIA
TRANSACCIÓN EXITOSA
Monto: $418.000,00
Fecha NOV 09 2026 - 09:42:16
Transacción Recarga Nequi
Número Nequi 3000000024
Titular PERSONA FICTICIA
Recibo 300001 Ter 4KMD0W0001
RRN 300000000002 Aprob 100001 C Único 60001
El Corresponsal no debe cobrarte por realizar esta transacción
NEQUI S.A. COMPAÑÍA DE FINANCIAMIENTO ES RESPONSABLE",
        'esperado' => ['medio' => 'Bancolombia', 'valor' => '418000.00', 'fecha' => '2026-11-09', 'hora' => '09:42:16', 'referencia' => '300000000002', 'destino' => 'Nequi'],
        'v2_fallaba' => ['referencia', 'destino'],
    ],
    'bancolombia_app_producto_destino_con_promocion' => [
        'formato' => 'App de transferencias con «Producto destino/origen» y texto promocional que menciona otras entidades: la plataforma queda por verificar',
        'texto' => "¡Transferencia exitosa!
Tus transferencias a Nequi y cuentas Bancolombia no tienen costo.
A otros bancos te cuesta $7.590 + IVA cada una. Si tienes Plan Oro o Plan Pensión 035, tienes transferencias sin costo.
Descubre tu plan
Datos de la transferencia
Valor de la transferencia
$ 448.500
Producto destino
Persona Ficticia Siete
Nequi
3000000025
Producto origen",
        'esperado' => ['medio' => null, 'valor' => '448500.00', 'referencia' => null, 'destino' => 'Nequi'],
        'v2_fallaba' => ['medio', 'destino'],
        'debe_avisar' => 'medio no identificado',
    ],
    'bancolombia_app_producto_destino' => [
        'formato' => 'App de transferencias con «Producto destino/origen» sin fecha ni referencia visibles (captura parcial)',
        'texto' => "¡Transferencia exitosa!
Datos de la transferencia
Valor de la transferencia
$ 312.200
Producto destino
Persona Ficticia Siete
Nequi
3000000025
Producto origen
Cuenta de Ahorros
Ahorros
*7179
Nuevo saldo disponible
$ * * *",
        'esperado' => ['medio' => null, 'valor' => '312200.00', 'fecha' => null, 'referencia' => null, 'destino' => 'Nequi'],
        'v2_fallaba' => ['medio', 'destino'],
        'debe_avisar' => 'fecha no legible',
    ],
    'bancolombia_correo_pago_recibido_llave' => [
        'formato' => 'Bancolombia · correo «Todo salió bien con tus movimientos»: pago recibido a una llave (Bre-B); el valor va DENTRO de la frase, en formato $366,000.00, y la hora queda en la línea siguiente a «a las»; sin referencia (la llave, la cuenta *NNNN y la línea 01 8000 no lo son)',
        'texto' => "~ Bancolombia\niListo!\nTodo salio bien con tus\nmovimientos\nBancolombia: Comercio Prueba, recibiste un pago de PERSONA FICTICIA OCHO\nPOR APELLIDO por \$366,000.00 en tu cuenta\n*1234 conectado a la llave 0011223344 el 02/12/2026 a las\n08:52. Con Ilaves esde una y gratis. Dudas al\n018000912345.\nPara que enviar plata siempre sea un\néxito, estos consejos de seguridad:\ne éDebes digitar el valor? Confirma que esté bien.\ne Este proceso de eleccién de llaves es diferente al\nque operará con Bre-B, el Sistema de Pagos",
        'esperado' => ['medio' => 'Bancolombia', 'valor' => '366000.00', 'fecha' => '2026-12-02', 'hora' => '08:52', 'referencia' => null, 'red' => 'Bre-B'],
        'v2_fallaba' => ['valor', 'hora'],
        'debe_avisar' => 'referencia ilegible',
    ],
    'bancolombia_sms_transferencia_enviada' => [
        'formato' => 'Bancolombia · SMS de transferencia enviada: valor en la frase con punto de miles; el saldo de la misma frase NO es el valor',
        'texto' => "Bancolombia: Transferiste por \$1.250.000 desde tu cuenta *5678 a la cuenta *9012 el 15/11/2026 a las 14:05. Tu saldo es \$3.400.000",
        'esperado' => ['medio' => 'Bancolombia', 'valor' => '1250000.00', 'fecha' => '2026-11-15', 'hora' => '14:05'],
        'v2_fallaba' => ['valor'],
    ],
    'bancolombia_correo_llave_ocr_alas_partida' => [
        'formato' => 'Bancolombia · mismo correo de llave con el OCR pegando «alas» y la hora en la línea siguiente (v3.1 la perdía)',
        'texto' => "Bancolombia: Comercio Prueba, recibiste un pago de PERSONA FICTICIA NUEVE por \$85,500.00 en tu cuenta\n*1234 conectado a la llave 0011223344 el 01/12/2026 alas\n19:07. Dudas al 018000912345.",
        'esperado' => ['medio' => 'Bancolombia', 'valor' => '85500.00', 'fecha' => '2026-12-01', 'hora' => '19:07', 'referencia' => null, 'red' => 'Bre-B'],
        'v2_fallaba' => ['valor', 'hora'],
    ],
    'bancolombia_correo_llave_ocr_hora_con_punto' => [
        'formato' => 'Bancolombia · correo de llave con el OCR leyendo «8.52 a. m.» (punto en vez de dos puntos) justo después de «a las»',
        'texto' => "~ Bancolombia\niListo!\nBancolombia: Comercio Prueba, recibiste un pago de PERSONA FICTICIA DIEZ por \$120,000.00 en tu cuenta *1234 conectado a la llave 0011223344 el 30/11/2026 a las 8.52 p. m.",
        'esperado' => ['medio' => 'Bancolombia', 'valor' => '120000.00', 'fecha' => '2026-11-30', 'hora' => '20:52', 'referencia' => null, 'red' => 'Bre-B'],
        'v2_fallaba' => ['valor', 'hora'],
    ],
    // ---- v3.3 (2026-12-05): comprobante real de Nu reproducido con datos ficticios (texto tal como lo entrega Tesseract) ----
    'nu_bre_b_llave_con_4x1000' => [
        'formato' => 'Nu · «Comprobante de transferencia» por Bre-B a una llave: «Monto total» incluye el 4x1.000 (lo paga quien envía; llega el «Monto»), bloques «Para»/«De» con «Nombre»/«Entidad», etiqueta «Número de comprobante (ID MOL)» y el ID partidos en dos líneas, OCR «(1D»',
        'texto' => "nu
Comprobante de
transferencia
05 DIC 2026 - 13:27:25
Monto total \$54.718,00
Monto
\$54.500,00
Impuesto 4x1.000
\$218,00
Vía
Bre-B
Número de comprobante (1D
MOL)
20261205900000001ENT100000000000
001
Para
Nombre
Comercio Prueba
Entidad
Bancolombia
Llave
0011223344
Estado
Completada
De
Nombre
Persona Ficticia Once
Entidad
Nu C.F.
Número de cuenta
....0000
NuC.F.
NIT: 900.000.000-1
Referencia interna
a1b2c3d4-0000-4000-8000-
000000000001
Más información >",
        'esperado' => ['medio' => 'Nu', 'valor' => '54500.00', 'fecha' => '2026-12-05', 'hora' => '13:27:25', 'referencia' => '20261205900000001ENT100000000000001', 'origen' => 'Nu', 'destino' => 'Bancolombia', 'red' => 'Bre-B'],
        'v2_fallaba' => ['medio', 'valor', 'referencia', 'origen', 'destino'],
    ],
    'monto_total_sin_impuesto' => [
        'formato' => 'Control v3.3: sin impuesto 4x1.000 visible, «Monto total» sigue siendo el valor',
        'texto' => "Transferencia exitosa\nMonto total \$80.000\nFecha 01/12/2026 10:00\nReferencia 99887766",
        'esperado' => ['valor' => '80000.00', 'referencia' => '99887766'],
        'v2_fallaba' => [],
    ],
    'para_seguido_del_nombre' => [
        'formato' => 'Control v3.3: «Para» seguido directamente del nombre sigue siendo la etiqueta del destinatario (no abre bloque)',
        'texto' => "Envío realizado\nNequi\nPara\nPersona Ficticia Doce\n¿Cuánto?\n\$ 25.000,00\nFecha\n01 de diciembre de 2026 a las 09:15 a. m.\nReferencia\nM00000614",
        'esperado' => ['medio' => 'Nequi', 'valor' => '25000.00', 'fecha' => '2026-12-01', 'referencia' => 'M00000614', 'destino' => null],
        'v2_fallaba' => [],
    ],
];
