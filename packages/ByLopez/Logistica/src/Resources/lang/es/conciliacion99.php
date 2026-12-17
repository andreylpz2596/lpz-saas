<?php

return [
    'titulo' => '99 Envíos · conciliación',
    'subtitulo' => 'Recaudos, cartera, retiros y cortes de la cuenta de 99 Envíos frente a lo registrado en ByLopez.',
    'volver' => 'Cuentas de transportadoras',
    'entrada' => '99 Envíos · conciliación',
    'solo_lectura' => 'Puede consultar. Solo el administrador aprueba cobros, registra recepciones bancarias, distribuye retiros y cierra cortes.',
    'cuenta_inactiva' => 'La cuenta 99ENVIOS no liquida por cuenta corriente. Hasta activarla en Logística › Transportadoras no se aprueban propuestas (el cobro no quedaría en custodia de 99).',
    'etapas' => 'Cada indicador es una etapa del dinero: no se suman entre sí. Toque uno para ver su detalle.',
    'aviso_fifo' => 'Sugerencia FIFO interna: 99 Envíos no informa qué guías incluye cada retiro. Revise antes de confirmar.',
    'cargar' => 'Cargar archivos de 99 (Cargues)',

    'tabs' => [
        'resumen' => 'Resumen financiero',
        'guias' => 'Guías y recaudos',
        'movimientos' => 'Movimientos de cartera',
        'retiros' => 'Retiros',
        'cortes' => 'Cortes y conciliaciones',
        'diferencias' => 'Diferencias e incidencias',
    ],

    'kpi' => [
        'deuda_nacional' => 'Me deben los clientes (99)',
        'por_acreditar' => 'Pendiente de acreditar en 99',
        'en_custodia' => 'En custodia de 99',
        'disponible' => 'Puedo retirar (según 99)',
        'retiros_en_proceso' => 'En proceso de retiro',
        'recibido_banco' => 'Recibido en banco',
        'sin_distribuir' => 'Pendiente de distribuir',
        'diferencias' => 'Dinero con diferencias',
        'intervencion' => 'Requieren mi intervención',
        'sin_pedido' => 'Guías sin pedido',
        'guias' => 'guías',
    ],

    'kpi_pregunta' => [
        'deuda_nacional' => '¿Cuánto me deben los clientes nacionales?',
        'por_acreditar' => '¿Cuánto falta que 99 acredite?',
        'en_custodia' => '¿Cuánto tiene 99 en custodia?',
        'disponible' => '¿Cuánto puedo retirar según la plataforma?',
        'retiros_en_proceso' => '¿Cuánto está en proceso de retiro?',
        'recibido_banco' => '¿Cuánto recibí en el banco?',
        'sin_distribuir' => '¿Cuánto falta por distribuir?',
        'diferencias' => '¿Cuánto dinero tiene diferencias?',
        'intervencion' => '¿Qué pedidos requieren mi intervención?',
        'sin_pedido' => '¿Qué acreditó 99 sin pedido en ByLopez?',
    ],

    'kpi_sin_acreditar' => 'de ello :valor sin acreditar por 99',
    'kpi_unidad' => ['deuda_nacional' => 'pedido|pedidos', 'por_acreditar' => 'guía|guías', 'en_custodia' => 'partida|partidas', 'disponible' => '', 'retiros_en_proceso' => 'retiro|retiros', 'recibido_banco' => 'retiro|retiros', 'sin_distribuir' => 'retiro|retiros', 'diferencias' => 'guía|guías', 'intervencion' => 'caso|casos', 'sin_pedido' => 'guía|guías'],
    'kpi_ayuda' => [
        'deuda_nacional' => 'Saldo real de Cartera de los pedidos con guía de 99 (lo que el cliente todavía debe). Un cobro aprobado ya no cuenta aquí.',
        'por_acreditar' => 'Guías de 99 entregadas en ByLopez, con recaudo, sin acreditación comprobada en el extracto ni cobro registrado.',
        'en_custodia' => 'Saldo vivo de la cuenta 99ENVIOS: cobros al cliente aprobados (y sus diferencias justificadas) que 99 aún no ha entregado a ByLopez.',
        'en_custodia_faltante' => 'De esto, :valor son descuentos que 99 hizo y NO acreditó (diferencias negativas sin justificar): no es dinero confirmado en 99. Revíselos en Diferencias: se justifican como costo o se reclaman a 99.',
        'disponible' => 'Disponible INFORMADO por 99 en el último corte (:corte). Saldo reconstruido del extracto cargado: :extracto (sin saldo inicial: no son comparables directamente).',
        'retiros_en_proceso' => 'Retiros solicitados en 99 aún no pagados.',
        'recibido_banco' => 'Retiros con recepción bancaria registrada y comprobante.',
        'sin_distribuir' => 'Dinero recibido en el banco que todavía no se asignó a recaudos (histórico, guías sin pedido u otros).',
        'diferencias' => 'Diferencias abiertas (sin aprobar) y diferencias de cobros aprobados aún sin justificar.',
        'intervencion' => ':propuestas propuestas por aprobar y :incidencias pedidos con incidencia (sin entrega, sin acreditación, vínculo dudoso, cobro parcial, devolución).',
        'sin_pedido' => 'Guías acreditadas por 99 que no existen en ByLopez (históricas o de otro remitente). Se vinculan solo manualmente, con evidencia.',
    ],

    'saldos' => [
        'titulo' => 'Saldos de la cuenta (D4)',
        'extracto' => 'Saldo reconstruido del extracto cargado',
        'extracto_ayuda' => 'Σ entradas − Σ salidas de los movimientos cargados. Sin saldo inicial: no es el disponible.',
        'disponible' => 'Disponible informado por 99',
        'disponible_ayuda' => 'El que 99 muestra en su plataforma, registrado en el último corte.',
        'sin_dato' => 'Sin dato',
    ],

    'filtro' => [
        'pedido' => 'Pedido', 'guia' => 'Guía', 'cliente' => 'Cliente', 'transportadora' => 'Transportadora', 'asesor' => 'Asesor (id)',
        'desde' => 'Desde', 'hasta' => 'Hasta', 'estado' => 'Estado', 'corte' => 'Corte', 'solo_diferencia' => 'Solo con diferencia',
        'concepto' => 'Concepto', 'todos' => 'Todos', 'filtrar' => 'Filtrar', 'limpiar' => 'Limpiar',
        'pendiente' => 'Por aprobar', 'aprobada' => 'Aprobadas', 'descartada' => 'Descartadas', 'diferencias' => 'Con diferencias', 'acreditado' => 'Acreditadas con pedido', 'con_pedido' => 'Con pedido',
        'intervencion' => 'Requieren intervención', 'por_justificar' => 'Diferencia por justificar', 'con_saldo' => 'Cliente con saldo', 'por_acreditar' => 'Entregado sin acreditar',
    ],

    'col' => [
        'guia' => 'Guía', 'pedido' => 'Pedido', 'cliente' => 'Cliente', 'estado_99' => 'Estado en 99', 'valor_comercial' => 'Cobrado por 99', 'acreditado' => 'Acreditado',
        'propuesta' => 'Se aplicaría', 'diferencia' => 'Diferencia', 'situacion' => 'Situación', 'fecha' => 'Fecha', 'tipo' => 'Tipo', 'concepto' => 'Concepto',
        'valor' => 'Valor', 'solicitado' => 'Solicitado', 'neto' => 'Neto', 'estado' => 'Estado', 'recibido' => 'Recibido en banco', 'distribuido' => 'Distribuido',
        'consecutivo' => 'Corte', 'periodo' => 'Período', 'saldo_inicial' => 'Saldo inicial', 'saldo_final' => 'Saldo final calculado', 'reportado' => 'Disponible informado',
        'acreditaciones' => 'Acreditaciones', 'descuentos' => 'Devoluciones y descuentos', 'retiros' => 'Retiros', 'reintegros' => 'Reintegros', 'otros' => 'Otros', 'movimientos' => 'Movimientos',
        'cuenta' => 'Cuenta destino', 'transportadora' => 'Transportadora efectiva', 'flete' => 'Flete cobrado al cliente', 'esperado' => 'Recaudo esperado', 'exigible' => 'Saldo exigible',
        'comision' => 'Comisión del retiro', 'entregado' => 'entregado :f',
    ],

    'clasificaciones' => [
        'conciliable' => 'Cobro comprobado',
        'conciliable_con_diferencia' => 'Cobro comprobado con diferencia',
        'cobro_insuficiente' => 'Cobro insuficiente',
        'ya_cobrado' => 'Ya cobrado',
        'sin_entrega' => 'Acreditado sin entrega registrada',
        'sin_acreditacion' => 'Pagado sin acreditación en el extracto',
        'acreditacion_ambigua' => 'Acreditación duplicada',
        'sin_pedido' => 'Guía sin pedido',
        'guia_ambigua' => 'Guía repetida en ByLopez',
        'origen_distinto' => 'La guía no es de 99 en ByLopez',
        'fuera_de_cartera' => 'Pedido fuera de Cartera',
        'devolucion_reportada' => 'Devolución reportada',
        'no_pagado' => 'No pagado por 99',
        'aprobada' => 'Aprobada',
        'sin_clasificar' => 'Sin clasificar',
    ],

    'propuesta' => [
        'pendiente' => 'Por aprobar', 'aprobada' => 'Aprobada', 'descartada' => 'Descartada', 'sin_propuesta' => 'Sin propuesta',
    ],

    'retiro_estado' => [
        'pagado' => 'Pagado por 99', 'parcial' => 'Pagado parcial', 'pendiente' => 'En proceso', 'rechazado' => 'Rechazado', 'desconocido' => 'Estado desconocido',
        'sin_recepcion' => 'Sin recepción bancaria', 'recibido' => 'Recibido en banco', 'recibido_con_diferencia' => 'Recibido con diferencia',
        'reintegrado' => 'Reintegrado',
    ],

    'corte_estado' => [
        'borrador' => 'Borrador', 'en_conciliacion' => 'En conciliación', 'con_diferencias' => 'Con diferencias', 'conciliado' => 'Conciliado', 'cerrado' => 'Cerrado',
    ],

    'saldo_fuente' => [
        'corte_anterior' => 'Del corte anterior', 'manual_con_soporte' => 'Manual con soporte', 'desconocido' => 'Desconocido',
    ],

    'acciones' => [
        'revisar' => 'Revisar', 'cerrar' => 'Cerrar', 'aprobar' => 'Aprobar cobro', 'descartar' => 'Descartar', 'reabrir' => 'Reabrir',
        'aprobar_lote' => 'Revisar aprobación por lote', 'confirmar_lote' => 'Confirmar aprobación de :n propuestas', 'seleccionar_todas' => 'Seleccionar todas las de la página',
        'ver_comprobante' => 'Ver comprobante', 'registrar_recepcion' => 'Registrar recepción bancaria', 'reversar_recepcion' => 'Reversar recepción',
        'distribuir' => 'Distribuir en recaudos', 'sugerir_fifo' => 'Sugerir (FIFO)', 'nuevo_corte' => 'Nuevo corte', 'recalcular' => 'Recalcular / guardar',
        'reclasificar' => 'Reclasificar todo', 'guardar_tolerancia' => 'Guardar tolerancia', 'anterior' => 'Anterior', 'siguiente' => 'Siguiente', 'ver' => 'Ver',
        'justificar' => 'Justificar diferencia', 'reversar' => 'Reversar', 'reversar_distribucion' => 'Reversar distribución',
    ],

    'detalle' => [
        'guia' => 'Guía :n', 'motivo' => 'Por qué', 'vinculo' => 'Vínculo con ByLopez', 'importes' => 'Importes', 'consecuencias' => 'Si aprueba',
        'saldo_antes' => 'Saldo del pedido hoy', 'saldo_despues' => 'Saldo tras aprobar', 'cobro' => 'Se registra un cobro contra entrega en Cartera por', 'custodia' => 'El dinero queda «Recaudado por 99 Envíos · pendiente de recepción» hasta distribuir un retiro recibido en el banco.',
        'comision' => 'La comisión no se libera con la aprobación: exige el dinero recibido (retiro distribuido).',
        'motivo_aprobar' => 'Motivo de la aprobación (obligatorio si hay diferencia)', 'motivo_descartar' => 'Motivo del descarte', 'motivo_reabrir' => 'Motivo para reabrir',
        'no_aprobable' => 'No se puede aprobar: :motivo', 'pago' => 'Cobro registrado (pago #:id)', 'revisado' => 'Revisado por administrador #:id el :fecha', 'sin_pedido' => 'Sin pedido en ByLopez',
        'diferencia_nota' => 'La diferencia no se ajusta ni se convierte en costo: queda registrada para revisión (flete, costo de 99, seguro, redondeo).',
        'intermediario' => 'responsable del recaudo: 99 Envíos', 'diferencia_despues' => 'Diferencia entre lo acreditado y lo aplicado: :v. Se podrá justificar después de aprobar; si no se justifica, queda pendiente del intermediario.',
    ],

    'lote' => [
        'titulo' => 'Vista previa de la aprobación por lote',
        'ayuda' => 'Solo se aprueban las propuestas sin diferencia (o dentro de la tolerancia). Las demás se omiten y se revisan una por una.',
        'total' => 'Total a registrar como cobro: :total en :n propuestas',
        'excluida' => 'Se omite',
        'nada' => 'Seleccione al menos una propuesta.',
    ],

    'retiro' => [
        'titulo' => 'Retiro #:id', 'externo' => 'Id en 99', 'solicitud' => 'Solicitado el', 'salida' => 'Salida en el extracto', 'sin_salida' => 'Sin salida vinculada en el extracto',
        'recepcion' => 'Recepción en el banco', 'valor' => 'Valor recibido', 'fecha' => 'Fecha del abono', 'referencia' => 'Referencia bancaria', 'comprobante' => 'Comprobante (PDF o imagen)',
        'motivo' => 'Observación', 'motivo_reverso' => 'Motivo del reverso', 'sin_recibir' => 'Registre primero la recepción bancaria con su comprobante.',
        'distribucion' => 'Distribución en recaudos en custodia', 'disponible' => 'Disponible para distribuir: :v', 'importe' => 'Importe a distribuir', 'sin_recaudos' => 'No hay recaudos en custodia de 99.',
        'historial' => 'Historial', 'no_pagado' => '99 no reporta este retiro como pagado: no se registra recepción.', 'nunca_ejecuta' => 'El aplicativo no solicita ni ejecuta retiros: solo registra los existentes y su recepción.',
        'verbal' => 'Un retiro confirmado solo verbalmente no se registra como recibido: hace falta el comprobante.',
        'reintegrado_con_recepcion' => '99 ya no reporta este retiro como pagado (rechazado o reintegrado), pero tiene recepción registrada. Reverse sus distribuciones y la recepción si el dinero no llegó.',
        'partidas_n' => ':n partidas', 'reversada' => 'Reversada el :fecha: :motivo', 'reversar_ayuda' => 'Deshace la distribución con registros de reverso (no borra nada): las guías vuelven a custodia de 99 y el importe vuelve a «sin distribuir» en el retiro.',
        'reversar_confirmar' => '¿Reversar la distribución de :v? Las guías vuelven a custodia de 99.', 'motivo_reverso_dist' => 'Motivo del reverso de la distribución',
        'incluir_comision' => 'Incluir la comisión del retiro (:v) como descuento de 99: compensa recaudos sin inventar efectivo.',
        'diferencias_auto' => 'Las diferencias justificadas de las guías elegidas entran solas con su recaudo.',
        'filtro' => ['todos' => 'Todos', 'sin_recepcion' => 'Pagados sin recepción', 'recibido' => 'Recibidos', 'sin_distribuir' => 'Con dinero sin distribuir', 'pendiente' => 'En proceso', 'rechazado' => 'Rechazados / reintegrados', 'custodia' => 'Partidas en custodia'],
    ],

    'corte' => [
        'titulo' => 'Corte :n', 'nuevo' => 'Nuevo corte', 'sucursal' => 'Sucursal', 'desde' => 'Desde', 'hasta' => 'Hasta', 'saldo_inicial' => 'Saldo inicial (con soporte)',
        'saldo_inicial_ayuda' => 'Vacío = se toma del corte cerrado anterior; si no hay, queda desconocido (no se asume cero).',
        'disponible' => 'Disponible informado por 99', 'notas' => 'Notas / soportes', 'reemplaza' => 'Corrige el corte cerrado', 'ninguno' => '— ninguno —',
        'estado' => 'Cambiar estado', 'motivo' => 'Motivo (obligatorio para cerrar con diferencias)', 'cerrado' => 'Corte cerrado: no se modifica. Para corregirlo cree un corte que lo reemplace.',
        'historial' => 'Historial', 'sin_cortes' => 'Todavía no hay cortes.', 'reemplazado' => 'Reemplazado por un corte posterior',
    ],

    'tolerancia' => [
        'titulo' => 'Tolerancia de diferencias (99 Envíos)', 'pesos' => 'Pesos', 'porcentaje' => 'Porcentaje', 'lote' => 'Permitir aprobación por lote dentro de la tolerancia',
        'motivo' => 'Motivo del cambio', 'ayuda' => 'Dentro de la tolerancia solo se permite aprobar por lote. Nunca se ajusta dinero automáticamente.',
    ],

    'movs' => ['entradas' => 'Total entradas (con los filtros)', 'salidas' => 'Total salidas (con los filtros)'],

    'vacio' => 'No hay registros con estos filtros.',
    'pagina' => 'Página :p de :t · :n registros',
    'ok' => [
        'aprobada' => 'Cobro aprobado y registrado en Cartera (pago #:id).',
        'lote' => 'Lote: :a aprobadas, :o omitidas.',
        'descartada' => 'Propuesta descartada.',
        'reabierta' => 'Propuesta reabierta y reclasificada.',
        'recepcion' => 'Recepción bancaria registrada.',
        'reverso' => 'Recepción reversada. El comprobante se conserva en el historial.',
        'distribuido' => 'Distribución registrada (liquidación #:n). Sin distribuir: :resto.',
        'corte' => 'Corte :n guardado.',
        'estado' => 'Estado del corte actualizado.',
        'tolerancia' => 'Tolerancia actualizada. Las propuestas se reclasificaron.',
        'reclasificado' => ':n guías reclasificadas.',
        'distribucion_reversada' => 'Distribución reversada. Sin distribuir en el retiro: :resto.', 'justificada' => 'Diferencia justificada. Ya no queda como dinero pendiente de 99.', 'justificacion_reversada' => 'Justificación reversada: la diferencia vuelve a quedar pendiente del intermediario.',
        'vinculada' => 'Guía vinculada manualmente. Nueva clasificación: :c.', 'desvinculada' => 'Vínculo manual retirado.',
    ],
    'error_inesperado' => 'No se pudo completar la operación. Referencia: :ref',

    'desglose' => [
        'titulo' => 'Cómo se compone el dinero',
        'a' => 'Valor comercial del pedido', 'b' => 'Saldo pendiente del cliente (hoy)', 'c' => 'Recaudado al cliente por 99', 'd' => 'Flete cobrado al cliente (C − recaudo esperado)',
        'e' => 'Descuentos de 99 (C − F)', 'e_servicio' => 'servicio reportado :v', 'f' => 'Neto acreditado en 99', 'aplicado' => 'Aplicado al pedido (cobro aprobado o propuesto)',
        'g' => 'Diferencia económica (F − aplicado)', 'g_justificada' => 'justificada :v', 'h' => 'Recibido en banco (atribuido a esta guía)', 'i' => 'Distribuido desde retiros',
        'i_compensado' => 'incluye compensado :v', 'custodia' => 'Sigue en custodia de 99',
        'hipotesis' => 'Posible explicación (no demostrada): flete cobrado al cliente :d − servicio de 99 :e = :r. No se clasifica sola: justifíquela con evidencia o déjela abierta.',
    ],
    'dif' => [
        'titulo' => 'Diferencia sin justificar: :v', 'por_justificar' => 'Diferencia por justificar :v',
        'explica_negativa' => '99 acreditó menos de lo que el cliente pagó. Si la justifica (costo de 99, flete…), queda como descuento de 99 en la cuenta y el recaudo se concilia con lo que realmente llegue al banco. Si no, queda pendiente del intermediario.',
        'explica_positiva' => '99 acreditó más de lo aplicado al pedido. Si la justifica (excedente del cliente, flete a favor…), queda como valor que 99 debe y se distribuye con el retiro. Nunca se suma al pedido.',
        'categoria' => 'Categoría', 'motivo' => 'Motivo', 'evidencia' => 'Evidencia', 'evidencia_ph' => 'Ej.: extracto 99 fila 9; captura del detalle de la guía',
        'confirmar' => '¿Justificar la diferencia de :v?', 'sin_justificar' => 'Sin justificar, la diferencia sigue visible en «Diferencias» y en la cuenta de 99. Nada se ajusta automáticamente.',
        'historial' => 'Justificaciones', 'reversada' => 'Reversada el :fecha: :motivo', 'motivo_reverso' => 'Motivo del reverso',
    ],
    'dif_categoria' => [
        'costo_recaudo_99' => 'Costo de recaudo / comisión de 99', 'flete_descontado_99' => 'Flete o servicio descontado por 99', 'retencion_impuesto' => 'Retención o impuesto',
        'redondeo' => 'Redondeo', 'excedente_cliente' => 'Excedente pagado por el cliente', 'flete_a_favor' => 'Flete a favor de ByLopez', 'otro' => 'Otro (explíquelo en el motivo)',
    ],
    'vinculo' => [
        'titulo' => 'Vincular manualmente con una guía de ByLopez', 'quitar' => 'Quitar vínculo manual', 'manual' => 'Vínculo manual',
        'ayuda' => 'Solo con evidencia (soporte de 99, rótulo, conversación). Nunca por teléfono, nombre o valor. Queda en el historial y se puede quitar mientras el cobro no esté aprobado.',
        'guia' => 'Guía de ByLopez (número o id)', 'guia_ph' => 'Número completo de la guía o id interno', 'evidencia' => 'Evidencia', 'motivo' => 'Motivo',
        'vincular' => 'Vinculada a', 'desvincular' => 'Vínculo retirado de',
    ],
    'partida' => [
        'titulo' => 'Partidas en custodia de 99', 'ayuda' => 'Lo que 99 tiene de ByLopez hoy, partida por partida. Las diferencias justificadas restan.', 'total' => 'Saldo vivo: :v',
        'recaudo' => 'Recaudo', 'resto' => 'Resto de distribución parcial', 'reverso' => 'Reabierto por reverso', 'diferencia' => 'Diferencia justificada', 'comision_retiro' => 'Comisión de retiro', 'ajuste' => 'Ajuste',
        'diferencia_ayuda' => 'entra sola con el recaudo de su guía', 'comision_retiro_ayuda' => 'se incluye con la casilla de comisión',
    ],
    'traza' => [
        'titulo' => 'Trazabilidad', 'pedido' => 'Pedido', 'mov99' => 'Acreditación en el extracto de 99', 'carga' => 'cargue #:id', 'carga_tecnica' => 'carga técnica (fuera del motor de Cargues)',
        'cobro' => 'Cobro aprobado en Cartera', 'movimiento' => 'Movimiento de custodia #:id', 'retiro' => 'retiro #:id', 'efectivo' => 'efectivo', 'compensado' => 'compensado', 'reverso' => 'reverso',
        'banco' => 'Banco (retiro #:id)', 'corte' => 'Corte',
    ],

    'morosos' => [
        'titulo' => 'Cobro por 99 Envíos',
    ],
];
