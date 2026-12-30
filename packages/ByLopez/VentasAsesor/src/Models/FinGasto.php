<?php

namespace ByLopez\VentasAsesor\Models;

use ByLopez\VentasAsesor\Exceptions\FinanzasInvalidaException as Invalida;
use ByLopez\VentasAsesor\Support\Finanzas\CatalogoFinanzas;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Doc. 38 — un GASTO registrado (o una perdida, una compra de inventario, un retiro del dueño...). `periodo` = mes al que
 * corresponde (cuenta en la utilidad de ese mes); `fecha_pago` = dia en que salio la plata (cuenta en la caja de ese mes).
 * Estados: pendiente → pagado; pendiente|pagado → anulado (con motivo); `no_aplica` = un gasto fijo que ese mes no se paga.
 * El valor y la categoria no se editan: se anula y se registra de nuevo. No se borra.
 */
class FinGasto extends Model
{
    public const PENDIENTE = 'pendiente';

    public const PAGADO = 'pagado';

    public const ANULADO = 'anulado';

    public const NO_APLICA = 'no_aplica';

    /** Estados que cuentan como gasto del mes. */
    public const VIVOS = [self::PENDIENTE, self::PAGADO];

    private const CAMBIABLES = [
        'estado', 'fecha_pago', 'medio', 'referencia', 'soporte_ruta', 'soporte_nombre', 'soporte_mime', 'anulado_en', 'anulado_por_admin_id',
        'anulado_por_name_snapshot', 'motivo_anulacion', 'pagado_por_admin_id', 'pagado_por_name_snapshot', 'clave_fijo', 'updated_at',
    ];

    protected $table = 'bylopez_va_fin_gastos';

    protected $fillable = [
        'categoria_id', 'gasto_fijo_id', 'clave_fijo', 'periodo', 'descripcion', 'proveedor', 'valor', 'estado', 'fecha_pago', 'medio',
        'referencia', 'nota', 'soporte_ruta', 'soporte_nombre', 'soporte_mime', 'anulado_en', 'anulado_por_admin_id',
        'anulado_por_name_snapshot', 'motivo_anulacion', 'idempotency_key', 'registrado_por_admin_id', 'registrado_por_name_snapshot',
        'pagado_por_admin_id', 'pagado_por_name_snapshot',
    ];

    protected $casts = [
        'categoria_id' => 'integer',
        'gasto_fijo_id' => 'integer',
        'valor' => 'decimal:2',
        'fecha_pago' => 'immutable_date',
        'anulado_en' => 'immutable_datetime',
    ];

    protected static function booted(): void
    {
        static::updating(function (self $m) {
            foreach (array_keys($m->getDirty()) as $campo) {
                if (! in_array($campo, self::CAMBIABLES, true)) {
                    throw new Invalida(Invalida::ESTADO_INVALIDO, 'El valor, la categoría y el mes de un gasto no se editan: anúlalo y regístralo de nuevo.');
                }
            }
        });

        static::deleting(function () {
            throw new Invalida(Invalida::ESTADO_INVALIDO, 'Un gasto no se borra: se anula con motivo.');
        });
    }

    public static function claveFijo(int $gastoFijoId, string $periodo): string
    {
        return $gastoFijoId.':'.$periodo;
    }

    public function categoria(): BelongsTo
    {
        return $this->belongsTo(FinCategoria::class, 'categoria_id');
    }

    public function gastoFijo(): BelongsTo
    {
        return $this->belongsTo(FinGastoFijo::class, 'gasto_fijo_id');
    }

    public function vivo(): bool
    {
        return in_array($this->estado, self::VIVOS, true);
    }

    public function etiquetaMedio(): string
    {
        return $this->medio === null ? '—' : (CatalogoFinanzas::MEDIOS[$this->medio] ?? $this->medio);
    }
}
