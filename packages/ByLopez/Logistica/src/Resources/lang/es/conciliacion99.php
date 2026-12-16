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
        'entregado_sin_acreditar' => 'Entregado sin acreditar',
        'acreditado_99' => 'Acreditado por 99',
        'por_conciliar' => 'Por aprobar',
        'en_custodia' => 'En custodia de 99',
        'disponible' => 'Disponible informado',
        'retiros_en_proceso' => 'Retiros en proceso',
        'recibido_banco' => 'Recibido en banco',
        'diferencias' => 'Con diferencia',
        'sin_pedido' => 'Guías sin pedido',
        'devoluciones' => 'Devoluciones sin recibir',
        'guias' => 'guías',
    ],

    'kpi_ayuda' => [
        'entregado_sin_acreditar' => 'Guías de 99 entregadas en ByLopez sin acreditación ni cobro registrado (recaudo esperado).',
        'acreditado_99' => 'Lo que 99 acreditó en su plataforma por guías de pedidos ByLopez (no es dinero en el banco).',
        'por_conciliar' => 'Propuestas de cobro pendientes de aprobación del administrador.',
        'en_custodia' => 'Cobros al cliente ya registrados que 99 aún no ha entregado a ByLopez (pendientes de recepción).',
        'disponible' => 'Disponible INFORMADO por 99 en el último corte (:corte). Saldo reconstruido del extracto cargado: :extracto (sin saldo inicial: no son comparables directamente).',
        'retiros_en_proceso' => 'Retiros solicitados en 99 aún no pagados.',
        'recibido_banco' => 'Retiros con recepción bancaria registrada y comprobante. Sin distribuir: :resto.',
        'diferencias' => 'Guías con diferencia económica, cobro insuficiente o vínculo dudoso: requieren revisión individual.',
        'sin_pedido' => 'Guías acreditadas por 99 que no existen en ByLopez (históricas o de otro remitente). No se asignan a pedidos.',
        'devoluciones' => 'Devoluciones reportadas por 99 sin recepción confirmada en bodega.',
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
    ],

    'col' => [
        'guia' => 'Guía', 'pedido' => 'Pedido', 'cliente' => 'Cliente', 'estado_99' => 'Estado en 99', 'valor_comercial' => 'Cobrado por 99', 'acreditado' => 'Acreditado',
        'propuesta' => 'Se aplicaría', 'diferencia' => 'Diferencia', 'situacion' => 'Situación', 'fecha' => 'Fecha', 'tipo' => 'Tipo', 'concepto' => 'Concepto',
        'valor' => 'Valor', 'solicitado' => 'Solicitado', 'neto' => 'Neto', 'estado' => 'Estado', 'recibido' => 'Recibido en banco', 'distribuido' => 'Distribuido',
        'consecutivo' => 'Corte', 'periodo' => 'Período', 'saldo_inicial' => 'Saldo inicial', 'saldo_final' => 'Saldo final calculado', 'reportado' => 'Disponible informado',
        'acreditaciones' => 'Acreditaciones', 'descuentos' => 'Devoluciones y descuentos', 'retiros' => 'Retiros', 'reintegros' => 'Reintegros', 'otros' => 'Otros', 'movimientos' => 'Movimientos',
        'cuenta' => 'Cuenta destino', 'transportadora' => 'Transportadora efectiva', 'flete' => 'Flete cobrado al cliente', 'esperado' => 'Recaudo esperado', 'exigible' => 'Saldo exigible',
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
    ],

    'detalle' => [
        'guia' => 'Guía :n', 'motivo' => 'Por qué', 'vinculo' => 'Vínculo con ByLopez', 'importes' => 'Importes', 'consecuencias' => 'Si aprueba',
        'saldo_antes' => 'Saldo del pedido hoy', 'saldo_despues' => 'Saldo tras aprobar', 'cobro' => 'Se registra un cobro contra entrega en Cartera por', 'custodia' => 'El dinero queda «Recaudado por 99 Envíos · pendiente de recepción» hasta distribuir un retiro recibido en el banco.',
        'comision' => 'La comisión no se libera con la aprobación: exige el dinero recibido (retiro distribuido).',
        'motivo_aprobar' => 'Motivo de la aprobación (obligatorio si hay diferencia)', 'motivo_descartar' => 'Motivo del descarte', 'motivo_reabrir' => 'Motivo para reabrir',
        'no_aprobable' => 'No se puede aprobar: :motivo', 'pago' => 'Cobro registrado (pago #:id)', 'revisado' => 'Revisado por administrador #:id el :fecha', 'sin_pedido' => 'Sin pedido en ByLopez',
        'diferencia_nota' => 'La diferencia no se ajusta ni se convierte en costo: queda registrada para revisión (flete, costo de 99, seguro, redondeo).',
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
    ],
    'error_inesperado' => 'No se pudo completar la operación. Referencia: :ref',

    'morosos' => [
        'titulo' => 'Cobro por 99 Envíos',
    ],
];
