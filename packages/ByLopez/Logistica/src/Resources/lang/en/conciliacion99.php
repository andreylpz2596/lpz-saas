<?php

return [
    'titulo' => '99 Envíos · reconciliation',
    'subtitulo' => 'Collections, portfolio, withdrawals and cut-offs of the 99 Envíos account against what is recorded in ByLopez.',
    'volver' => 'Carrier accounts',
    'entrada' => '99 Envíos · reconciliation',
    'solo_lectura' => 'You can view. Only the administrator approves collections, records bank receipts, distributes withdrawals and closes cut-offs.',
    'cuenta_inactiva' => 'The 99ENVIOS account does not settle by current account. Until it is enabled in Logistics › Carriers, proposals cannot be approved (the collection would not stay in 99 custody).',
    'etapas' => 'Each indicator is one stage of the money: they do not add up. Tap one to see its detail.',
    'aviso_fifo' => 'Internal FIFO suggestion: 99 Envíos does not report which waybills a withdrawal includes. Review before confirming.',
    'cargar' => 'Upload 99 files (Imports)',

    'tabs' => [
        'resumen' => 'Financial summary',
        'guias' => 'Waybills and collections',
        'movimientos' => 'Account movements',
        'retiros' => 'Withdrawals',
        'cortes' => 'Cut-offs and reconciliations',
        'diferencias' => 'Differences and incidents',
    ],

    'kpi' => [
        'deuda_nacional' => 'Customers owe me (99)',
        'por_acreditar' => 'Pending credit in 99',
        'en_custodia' => 'In 99 custody',
        'disponible' => 'I can withdraw (per 99)',
        'retiros_en_proceso' => 'Withdrawals in progress',
        'recibido_banco' => 'Received in bank',
        'sin_distribuir' => 'Pending distribution',
        'diferencias' => 'Money with differences',
        'intervencion' => 'Need my action',
        'sin_pedido' => 'Waybills without order',
        'guias' => 'waybills',
    ],

    'kpi_pregunta' => [
        'deuda_nacional' => 'How much do national customers owe me?',
        'por_acreditar' => 'How much has 99 yet to credit?',
        'en_custodia' => 'How much does 99 hold in custody?',
        'disponible' => 'How much can I withdraw per the platform?',
        'retiros_en_proceso' => 'How much is being withdrawn?',
        'recibido_banco' => 'How much did I receive in the bank?',
        'sin_distribuir' => 'How much is left to distribute?',
        'diferencias' => 'How much money has differences?',
        'intervencion' => 'Which orders need my action?',
        'sin_pedido' => 'What did 99 credit without a ByLopez order?',
    ],

    'kpi_sin_acreditar' => 'of which :valor not credited by 99',
    'kpi_unidad' => ['deuda_nacional' => 'order|orders', 'por_acreditar' => 'waybill|waybills', 'en_custodia' => 'item|items', 'disponible' => '', 'retiros_en_proceso' => 'withdrawal|withdrawals', 'recibido_banco' => 'withdrawal|withdrawals', 'sin_distribuir' => 'withdrawal|withdrawals', 'diferencias' => 'waybill|waybills', 'intervencion' => 'case|cases', 'sin_pedido' => 'waybill|waybills'],
    'kpi_ayuda' => [
        'deuda_nacional' => 'Real Receivables balance of orders with a 99 waybill (what the customer still owes). An approved collection no longer counts here.',
        'por_acreditar' => '99 waybills delivered in ByLopez, with collection, without verified credit in the statement or recorded collection.',
        'en_custodia' => 'Live balance of the 99ENVIOS account: approved customer collections (and their justified differences) that 99 has not yet handed to ByLopez.',
        'en_custodia_faltante' => 'Of this, :valor are deductions 99 made and did NOT credit (unjustified negative differences): not money confirmed at 99. Review them under Differences: justify them as a cost or claim them from 99.',
        'disponible' => 'Available REPORTED by 99 in the latest cut-off (:corte). Balance rebuilt from the loaded statement: :extracto (no opening balance: not directly comparable).',
        'retiros_en_proceso' => 'Withdrawals requested in 99 not yet paid.',
        'recibido_banco' => 'Withdrawals with recorded bank receipt and proof.',
        'sin_distribuir' => 'Money received in the bank not yet assigned to collections (historical, waybills without order or other).',
        'diferencias' => 'Open differences (not approved) and differences of approved collections not yet justified.',
        'intervencion' => ':propuestas proposals to approve and :incidencias orders with an incident (no delivery, no credit, doubtful link, partial collection, return).',
        'sin_pedido' => 'Waybills credited by 99 that do not exist in ByLopez (historical or another sender). Linked only manually, with evidence.',
    ],

    'saldos' => [
        'titulo' => 'Account balances (D4)',
        'extracto' => 'Balance rebuilt from the loaded statement',
        'extracto_ayuda' => 'Σ inflows − Σ outflows of the loaded movements. No opening balance: it is not the available balance.',
        'disponible' => 'Available reported by 99',
        'disponible_ayuda' => 'The one 99 shows on its platform, recorded in the latest cut-off.',
        'sin_dato' => 'No data',
    ],

    'filtro' => [
        'pedido' => 'Order', 'guia' => 'Waybill', 'cliente' => 'Customer', 'transportadora' => 'Carrier', 'asesor' => 'Advisor (id)',
        'desde' => 'From', 'hasta' => 'To', 'estado' => 'Status', 'corte' => 'Cut-off', 'solo_diferencia' => 'Only with difference',
        'concepto' => 'Concept', 'todos' => 'All', 'filtrar' => 'Filter', 'limpiar' => 'Clear',
        'pendiente' => 'To approve', 'aprobada' => 'Approved', 'descartada' => 'Discarded', 'diferencias' => 'With differences', 'acreditado' => 'Credited with order', 'con_pedido' => 'With order',
        'intervencion' => 'Need action', 'por_justificar' => 'Difference to justify', 'con_saldo' => 'Customer with balance', 'por_acreditar' => 'Delivered, not credited',
    ],

    'col' => [
        'guia' => 'Waybill', 'pedido' => 'Order', 'cliente' => 'Customer', 'estado_99' => 'Status in 99', 'valor_comercial' => 'Collected by 99', 'acreditado' => 'Credited',
        'propuesta' => 'Would apply', 'diferencia' => 'Difference', 'situacion' => 'Situation', 'fecha' => 'Date', 'tipo' => 'Type', 'concepto' => 'Concept',
        'valor' => 'Amount', 'solicitado' => 'Requested', 'neto' => 'Net', 'estado' => 'Status', 'recibido' => 'Received in bank', 'distribuido' => 'Distributed',
        'consecutivo' => 'Cut-off', 'periodo' => 'Period', 'saldo_inicial' => 'Opening balance', 'saldo_final' => 'Calculated closing balance', 'reportado' => 'Reported available',
        'acreditaciones' => 'Credits', 'descuentos' => 'Returns and deductions', 'retiros' => 'Withdrawals', 'reintegros' => 'Refunds', 'otros' => 'Other', 'movimientos' => 'Movements',
        'cuenta' => 'Destination account', 'transportadora' => 'Effective carrier', 'flete' => 'Freight charged to customer', 'esperado' => 'Expected collection', 'exigible' => 'Collectible balance',
        'comision' => 'Withdrawal fee', 'entregado' => 'delivered :f',
    ],

    'clasificaciones' => [
        'conciliable' => 'Collection verified',
        'conciliable_con_diferencia' => 'Collection verified with difference',
        'cobro_insuficiente' => 'Insufficient collection',
        'ya_cobrado' => 'Already collected',
        'sin_entrega' => 'Credited without recorded delivery',
        'sin_acreditacion' => 'Paid without credit in the statement',
        'acreditacion_ambigua' => 'Duplicate credit',
        'sin_pedido' => 'Waybill without order',
        'guia_ambigua' => 'Waybill repeated in ByLopez',
        'origen_distinto' => 'Not a 99 waybill in ByLopez',
        'fuera_de_cartera' => 'Order outside Receivables',
        'devolucion_reportada' => 'Return reported',
        'no_pagado' => 'Not paid by 99',
        'aprobada' => 'Approved',
        'sin_clasificar' => 'Unclassified',
    ],

    'propuesta' => [
        'pendiente' => 'To approve', 'aprobada' => 'Approved', 'descartada' => 'Discarded', 'sin_propuesta' => 'No proposal',
    ],

    'retiro_estado' => [
        'pagado' => 'Paid by 99', 'parcial' => 'Partially paid', 'pendiente' => 'In progress', 'rechazado' => 'Rejected', 'desconocido' => 'Unknown status',
        'sin_recepcion' => 'No bank receipt', 'recibido' => 'Received in bank', 'recibido_con_diferencia' => 'Received with difference',
        'reintegrado' => 'Refunded',
    ],

    'corte_estado' => [
        'borrador' => 'Draft', 'en_conciliacion' => 'Reconciling', 'con_diferencias' => 'With differences', 'conciliado' => 'Reconciled', 'cerrado' => 'Closed',
    ],

    'saldo_fuente' => [
        'corte_anterior' => 'From previous cut-off', 'manual_con_soporte' => 'Manual with support', 'desconocido' => 'Unknown',
    ],

    'acciones' => [
        'revisar' => 'Review', 'cerrar' => 'Close', 'aprobar' => 'Approve collection', 'descartar' => 'Discard', 'reabrir' => 'Reopen',
        'aprobar_lote' => 'Review batch approval', 'confirmar_lote' => 'Confirm approval of :n proposals', 'seleccionar_todas' => 'Select all on this page',
        'ver_comprobante' => 'View receipt', 'registrar_recepcion' => 'Record bank receipt', 'reversar_recepcion' => 'Reverse receipt',
        'distribuir' => 'Distribute to collections', 'sugerir_fifo' => 'Suggest (FIFO)', 'nuevo_corte' => 'New cut-off', 'recalcular' => 'Recalculate / save',
        'reclasificar' => 'Reclassify all', 'guardar_tolerancia' => 'Save tolerance', 'anterior' => 'Previous', 'siguiente' => 'Next', 'ver' => 'View',
        'justificar' => 'Justify difference', 'reversar' => 'Reverse', 'reversar_distribucion' => 'Reverse distribution',
    ],

    'detalle' => [
        'guia' => 'Waybill :n', 'motivo' => 'Why', 'vinculo' => 'Link with ByLopez', 'importes' => 'Amounts', 'consecuencias' => 'If you approve',
        'saldo_antes' => 'Order balance today', 'saldo_despues' => 'Balance after approval', 'cobro' => 'A cash-on-delivery collection is recorded in Receivables for', 'custodia' => 'The money stays «Collected by 99 Envíos · pending receipt» until a withdrawal received in the bank is distributed.',
        'comision' => 'Approval does not release the commission: it requires the money received (withdrawal distributed).',
        'motivo_aprobar' => 'Approval reason (required when there is a difference)', 'motivo_descartar' => 'Discard reason', 'motivo_reabrir' => 'Reason to reopen',
        'no_aprobable' => 'Cannot be approved: :motivo', 'pago' => 'Collection recorded (payment #:id)', 'revisado' => 'Reviewed by administrator #:id on :fecha', 'sin_pedido' => 'No order in ByLopez',
        'diferencia_nota' => 'The difference is not adjusted or turned into a cost: it stays recorded for review (freight, 99 cost, insurance, rounding).',
        'intermediario' => 'collection responsible: 99 Envíos', 'diferencia_despues' => 'Difference between credited and applied: :v. It can be justified after approval; if not justified, it stays pending from the intermediary.',
    ],

    'lote' => [
        'titulo' => 'Batch approval preview',
        'ayuda' => 'Only proposals without difference (or within tolerance) are approved. The rest are skipped and reviewed one by one.',
        'total' => 'Total to record as collection: :total in :n proposals',
        'excluida' => 'Skipped',
        'nada' => 'Select at least one proposal.',
    ],

    'retiro' => [
        'titulo' => 'Withdrawal #:id', 'externo' => 'Id in 99', 'solicitud' => 'Requested on', 'salida' => 'Outflow in the statement', 'sin_salida' => 'No linked outflow in the statement',
        'recepcion' => 'Bank receipt', 'valor' => 'Amount received', 'fecha' => 'Deposit date', 'referencia' => 'Bank reference', 'comprobante' => 'Receipt (PDF or image)',
        'motivo' => 'Note', 'motivo_reverso' => 'Reversal reason', 'sin_recibir' => 'First record the bank receipt with its proof.',
        'distribucion' => 'Distribution to collections in custody', 'disponible' => 'Available to distribute: :v', 'importe' => 'Amount to distribute', 'sin_recaudos' => 'There are no collections in 99 custody.',
        'historial' => 'History', 'no_pagado' => '99 does not report this withdrawal as paid: no receipt is recorded.', 'nunca_ejecuta' => 'The application never requests or executes withdrawals: it only records existing ones and their receipt.',
        'verbal' => 'A withdrawal confirmed only verbally is not recorded as received: the proof is required.',
        'reintegrado_con_recepcion' => '99 no longer reports this withdrawal as paid (rejected or refunded), but it has a recorded receipt. Reverse its distributions and the receipt if the money did not arrive.',
        'partidas_n' => ':n items', 'reversada' => 'Reversed on :fecha: :motivo', 'reversar_ayuda' => 'Undoes the distribution with reversal records (nothing is deleted): the waybills go back to 99 custody and the amount returns to «not distributed» in the withdrawal.',
        'reversar_confirmar' => 'Reverse the distribution of :v? The waybills go back to 99 custody.', 'motivo_reverso_dist' => 'Reason for reversing the distribution',
        'incluir_comision' => 'Include the withdrawal fee (:v) as a 99 deduction: it offsets collections without inventing cash.',
        'diferencias_auto' => 'Justified differences of the chosen waybills are included with their collection.',
        'filtro' => ['todos' => 'All', 'sin_recepcion' => 'Paid without receipt', 'recibido' => 'Received', 'sin_distribuir' => 'With undistributed money', 'pendiente' => 'In progress', 'rechazado' => 'Rejected / refunded', 'custodia' => 'Items in custody'],
    ],

    'corte' => [
        'titulo' => 'Cut-off :n', 'nuevo' => 'New cut-off', 'sucursal' => 'Branch', 'desde' => 'From', 'hasta' => 'To', 'saldo_inicial' => 'Opening balance (with support)',
        'saldo_inicial_ayuda' => 'Empty = taken from the previous closed cut-off; if none, it stays unknown (zero is not assumed).',
        'disponible' => 'Available reported by 99', 'notas' => 'Notes / supports', 'reemplaza' => 'Corrects the closed cut-off', 'ninguno' => '— none —',
        'estado' => 'Change status', 'motivo' => 'Reason (required to close with differences)', 'cerrado' => 'Closed cut-off: it is not modified. To correct it create a cut-off that replaces it.',
        'historial' => 'History', 'sin_cortes' => 'There are no cut-offs yet.', 'reemplazado' => 'Replaced by a later cut-off',
    ],

    'tolerancia' => [
        'titulo' => 'Difference tolerance (99 Envíos)', 'pesos' => 'Pesos', 'porcentaje' => 'Percentage', 'lote' => 'Allow batch approval within tolerance',
        'motivo' => 'Reason for the change', 'ayuda' => 'Within tolerance only batch approval is allowed. Money is never adjusted automatically.',
    ],

    'movs' => ['entradas' => 'Total inflows (with filters)', 'salidas' => 'Total outflows (with filters)'],

    'vacio' => 'No records with these filters.',
    'pagina' => 'Page :p of :t · :n records',
    'ok' => [
        'aprobada' => 'Collection approved and recorded in Receivables (payment #:id).',
        'lote' => 'Batch: :a approved, :o skipped.',
        'descartada' => 'Proposal discarded.',
        'reabierta' => 'Proposal reopened and reclassified.',
        'recepcion' => 'Bank receipt recorded.',
        'reverso' => 'Receipt reversed. The proof is kept in the history.',
        'distribuido' => 'Distribution recorded (settlement #:n). Not distributed: :resto.',
        'corte' => 'Cut-off :n saved.',
        'estado' => 'Cut-off status updated.',
        'tolerancia' => 'Tolerance updated. Proposals were reclassified.',
        'reclasificado' => ':n waybills reclassified.',
        'distribucion_reversada' => 'Distribution reversed. Not distributed in the withdrawal: :resto.', 'justificada' => 'Difference justified. It no longer remains as money pending from 99.', 'justificacion_reversada' => 'Justification reversed: the difference is pending from the intermediary again.',
        'vinculada' => 'Waybill linked manually. New classification: :c.', 'desvinculada' => 'Manual link removed.',
    ],
    'error_inesperado' => 'The operation could not be completed. Reference: :ref',

    'desglose' => [
        'titulo' => 'How the money is made up',
        'a' => 'Order commercial value', 'b' => 'Customer outstanding balance (today)', 'c' => 'Collected from the customer by 99', 'd' => 'Freight charged to the customer (C − expected collection)',
        'e' => '99 deductions (C − F)', 'e_servicio' => 'reported service :v', 'f' => 'Net credited in 99', 'aplicado' => 'Applied to the order (approved or proposed collection)',
        'g' => 'Economic difference (F − applied)', 'g_justificada' => 'justified :v', 'h' => 'Received in bank (attributed to this waybill)', 'i' => 'Distributed from withdrawals',
        'i_compensado' => 'includes offset :v', 'custodia' => 'Still in 99 custody',
        'hipotesis' => 'Possible explanation (not proven): freight charged to customer :d − 99 service :e = :r. It is not classified automatically: justify it with evidence or leave it open.',
    ],
    'dif' => [
        'titulo' => 'Unjustified difference: :v', 'por_justificar' => 'Difference to justify :v',
        'explica_negativa' => '99 credited less than the customer paid. If you justify it (99 cost, freight…), it is recorded as a 99 deduction in the account and the collection is reconciled with what actually reaches the bank. Otherwise it stays pending from the intermediary.',
        'explica_positiva' => '99 credited more than what was applied to the order. If you justify it (customer surplus, freight in favor…), it is recorded as an amount 99 owes and is distributed with the withdrawal. It is never added to the order.',
        'categoria' => 'Category', 'motivo' => 'Reason', 'evidencia' => 'Evidence', 'evidencia_ph' => 'E.g.: 99 statement row 9; waybill detail screenshot',
        'confirmar' => 'Justify the difference of :v?', 'sin_justificar' => 'If not justified, the difference stays visible in «Differences» and in the 99 account. Nothing is adjusted automatically.',
        'historial' => 'Justifications', 'reversada' => 'Reversed on :fecha: :motivo', 'motivo_reverso' => 'Reversal reason',
    ],
    'dif_categoria' => [
        'costo_recaudo_99' => '99 collection cost / fee', 'flete_descontado_99' => 'Freight or service deducted by 99', 'retencion_impuesto' => 'Withholding or tax',
        'redondeo' => 'Rounding', 'excedente_cliente' => 'Surplus paid by the customer', 'flete_a_favor' => 'Freight in favor of ByLopez', 'otro' => 'Other (explain in the reason)',
    ],
    'vinculo' => [
        'titulo' => 'Link manually with a ByLopez waybill', 'quitar' => 'Remove manual link', 'manual' => 'Manual link',
        'ayuda' => 'Only with evidence (99 support, label, conversation). Never by phone, name or amount. It stays in the history and can be removed while the collection is not approved.',
        'guia' => 'ByLopez waybill (number or id)', 'guia_ph' => 'Full waybill number or internal id', 'evidencia' => 'Evidence', 'motivo' => 'Reason',
        'vincular' => 'Linked to', 'desvincular' => 'Link removed from',
    ],
    'partida' => [
        'titulo' => 'Items in 99 custody', 'ayuda' => 'What 99 holds for ByLopez today, item by item. Justified differences subtract.', 'total' => 'Live balance: :v',
        'recaudo' => 'Collection', 'resto' => 'Remainder of a partial distribution', 'reverso' => 'Reopened by reversal', 'diferencia' => 'Justified difference', 'comision_retiro' => 'Withdrawal fee', 'ajuste' => 'Adjustment',
        'diferencia_ayuda' => 'included automatically with its waybill collection', 'comision_retiro_ayuda' => 'included with the fee checkbox',
    ],
    'traza' => [
        'titulo' => 'Traceability', 'pedido' => 'Order', 'mov99' => 'Credit in the 99 statement', 'carga' => 'import #:id', 'carga_tecnica' => 'technical load (outside the Imports engine)',
        'cobro' => 'Collection approved in Receivables', 'movimiento' => 'Custody movement #:id', 'retiro' => 'withdrawal #:id', 'efectivo' => 'cash', 'compensado' => 'offset', 'reverso' => 'reversal',
        'banco' => 'Bank (withdrawal #:id)', 'corte' => 'Cut-off',
    ],

    'morosos' => [
        'titulo' => 'Collection by 99 Envíos',
    ],
];
