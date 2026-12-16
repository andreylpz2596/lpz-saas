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
        'entregado_sin_acreditar' => 'Delivered, not credited',
        'acreditado_99' => 'Credited by 99',
        'por_conciliar' => 'To approve',
        'en_custodia' => 'In 99 custody',
        'disponible' => 'Reported available',
        'retiros_en_proceso' => 'Withdrawals in progress',
        'recibido_banco' => 'Received in bank',
        'diferencias' => 'With difference',
        'sin_pedido' => 'Waybills without order',
        'devoluciones' => 'Returns not received',
        'guias' => 'waybills',
    ],

    'kpi_ayuda' => [
        'entregado_sin_acreditar' => '99 waybills delivered in ByLopez without credit or recorded collection (expected collection).',
        'acreditado_99' => 'What 99 credited on its platform for ByLopez order waybills (not money in the bank).',
        'por_conciliar' => 'Collection proposals pending administrator approval.',
        'en_custodia' => 'Customer collections already recorded that 99 has not yet handed to ByLopez (pending receipt).',
        'disponible' => 'Available REPORTED by 99 in the latest cut-off (:corte). Balance rebuilt from the loaded statement: :extracto (no opening balance: not directly comparable).',
        'retiros_en_proceso' => 'Withdrawals requested in 99 not yet paid.',
        'recibido_banco' => 'Withdrawals with recorded bank receipt and proof. Not distributed: :resto.',
        'diferencias' => 'Waybills with economic difference, insufficient collection or doubtful link: individual review required.',
        'sin_pedido' => 'Waybills credited by 99 that do not exist in ByLopez (historical or another sender). Not assigned to orders.',
        'devoluciones' => 'Returns reported by 99 without confirmed receipt in the warehouse.',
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
    ],

    'col' => [
        'guia' => 'Waybill', 'pedido' => 'Order', 'cliente' => 'Customer', 'estado_99' => 'Status in 99', 'valor_comercial' => 'Collected by 99', 'acreditado' => 'Credited',
        'propuesta' => 'Would apply', 'diferencia' => 'Difference', 'situacion' => 'Situation', 'fecha' => 'Date', 'tipo' => 'Type', 'concepto' => 'Concept',
        'valor' => 'Amount', 'solicitado' => 'Requested', 'neto' => 'Net', 'estado' => 'Status', 'recibido' => 'Received in bank', 'distribuido' => 'Distributed',
        'consecutivo' => 'Cut-off', 'periodo' => 'Period', 'saldo_inicial' => 'Opening balance', 'saldo_final' => 'Calculated closing balance', 'reportado' => 'Reported available',
        'acreditaciones' => 'Credits', 'descuentos' => 'Returns and deductions', 'retiros' => 'Withdrawals', 'reintegros' => 'Refunds', 'otros' => 'Other', 'movimientos' => 'Movements',
        'cuenta' => 'Destination account', 'transportadora' => 'Effective carrier', 'flete' => 'Freight charged to customer', 'esperado' => 'Expected collection', 'exigible' => 'Collectible balance',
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
    ],

    'detalle' => [
        'guia' => 'Waybill :n', 'motivo' => 'Why', 'vinculo' => 'Link with ByLopez', 'importes' => 'Amounts', 'consecuencias' => 'If you approve',
        'saldo_antes' => 'Order balance today', 'saldo_despues' => 'Balance after approval', 'cobro' => 'A cash-on-delivery collection is recorded in Receivables for', 'custodia' => 'The money stays «Collected by 99 Envíos · pending receipt» until a withdrawal received in the bank is distributed.',
        'comision' => 'Approval does not release the commission: it requires the money received (withdrawal distributed).',
        'motivo_aprobar' => 'Approval reason (required when there is a difference)', 'motivo_descartar' => 'Discard reason', 'motivo_reabrir' => 'Reason to reopen',
        'no_aprobable' => 'Cannot be approved: :motivo', 'pago' => 'Collection recorded (payment #:id)', 'revisado' => 'Reviewed by administrator #:id on :fecha', 'sin_pedido' => 'No order in ByLopez',
        'diferencia_nota' => 'The difference is not adjusted or turned into a cost: it stays recorded for review (freight, 99 cost, insurance, rounding).',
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
    ],
    'error_inesperado' => 'The operation could not be completed. Reference: :ref',

    'morosos' => [
        'titulo' => 'Collection by 99 Envíos',
    ],
];
