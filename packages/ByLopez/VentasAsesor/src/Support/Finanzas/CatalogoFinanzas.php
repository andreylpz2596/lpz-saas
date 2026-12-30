<?php

namespace ByLopez\VentasAsesor\Support\Finanzas;

/**
 * Doc. 38 — catalogos fijos de Finanzas (los VALORES son configurables en pantalla; estos son los tipos que deciden como cuenta
 * cada peso). Regla clave: los tipos «solo caja» (compras de inventario, inversiones, retiros del dueño) NUNCA restan de la
 * utilidad, porque la camiseta ya trae su costo; restarlos ademas contaria el costo dos veces.
 */
final class CatalogoFinanzas
{
    public const FIJO = 'fijo';

    public const PERSONAL = 'personal';

    public const VARIABLE = 'variable';

    public const FINANCIERO = 'financiero';

    public const IMPUESTOS = 'impuestos';

    public const PERDIDA = 'perdida';

    public const INVENTARIO = 'inventario';

    public const INVERSION = 'inversion';

    public const RETIRO = 'retiro';

    /** Tipos de categoria, en el orden en que se muestran. */
    public const TIPOS = [
        self::FIJO => 'Gasto fijo',
        self::PERSONAL => 'Personal (no asesoras)',
        self::VARIABLE => 'Gasto variable',
        self::FINANCIERO => 'Financiero',
        self::IMPUESTOS => 'Impuestos',
        self::PERDIDA => 'Pérdida',
        self::INVENTARIO => 'Compra de inventario (solo caja)',
        self::INVERSION => 'Inversión o abono a deuda (solo caja)',
        self::RETIRO => 'Retiro del dueño (solo caja)',
    ];

    public const AYUDA_TIPOS = [
        self::FIJO => 'Se paga igual vendas o no: arriendo, servicios, internet, contador.',
        self::PERSONAL => 'Sueldos y pagos a personas que no son asesoras de venta.',
        self::VARIABLE => 'Sube o baja con la operación: publicidad, empaques, mensajería.',
        self::FINANCIERO => 'Intereses, 4x1000, comisiones del banco y del datáfono.',
        self::IMPUESTOS => 'Industria y comercio, Régimen Simple, predial, renta.',
        self::PERDIDA => 'Plata o mercancía que se perdió: robos, daños, dinero no recuperado.',
        self::INVENTARIO => 'Tela, talleres, mercancía. Sale de la caja pero NO es gasto del mes: ya está en el costo de cada camiseta.',
        self::INVERSION => 'Equipos o abono a capital de un crédito. Sale de la caja pero no es gasto del mes.',
        self::RETIRO => 'Plata que saca el dueño. Sale de la caja pero no es gasto del negocio.',
    ];

    /** Restan de la utilidad (y salen de la caja cuando se pagan). */
    public const DE_RESULTADO = [self::FIJO, self::PERSONAL, self::VARIABLE, self::FINANCIERO, self::IMPUESTOS, self::PERDIDA];

    /** Solo salen de la caja. */
    public const SOLO_CAJA = [self::INVENTARIO, self::INVERSION, self::RETIRO];

    /** Costos FIJOS para el punto de equilibrio (ademas del pago fijo de las asesoras). */
    public const FIJOS_EQUILIBRIO = [self::FIJO, self::PERSONAL];

    public const MEDIOS = [
        'efectivo' => 'Efectivo',
        'transferencia' => 'Transferencia bancaria',
        'nequi' => 'Nequi',
        'daviplata' => 'Daviplata',
        'tarjeta' => 'Tarjeta',
        'otro' => 'Otro',
    ];

    public const CONCEPTOS_ABONO = [
        'basico' => 'Básico / sueldo',
        'comision' => 'Comisión',
        'auxilio' => 'Auxilio de transporte',
        'bono' => 'Bono',
        'anticipo' => 'Anticipo',
        'otro' => 'Otro',
    ];

    /**
     * Conceptos de pago que NO abonan a lo que se le debe a la asesora: son plata EXTRA (no esta en su pago fijo ni en la
     * comision), asi que suman a lo que se le debe y a lo que cuesta. Los demas conceptos (incluido el anticipo) abonan al saldo.
     */
    public const CONCEPTOS_EXTRA = ['bono'];

    public const FRECUENCIAS = [
        'diaria' => 'Diaria',
        'semanal' => 'Semanal',
        'quincenal' => 'Quincenal',
        'mensual' => 'Mensual',
    ];

    public const CADA_MESES = [
        1 => 'Cada mes',
        2 => 'Cada 2 meses',
        3 => 'Cada 3 meses',
        6 => 'Cada 6 meses',
        12 => 'Una vez al año',
    ];

    public static function afectaResultado(string $tipo): bool
    {
        return in_array($tipo, self::DE_RESULTADO, true);
    }

    public static function etiquetaTipo(string $tipo): string
    {
        return self::TIPOS[$tipo] ?? $tipo;
    }
}
