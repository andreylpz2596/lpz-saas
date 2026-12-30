<?php

namespace ByLopez\VentasAsesor\Models;

use ByLopez\VentasAsesor\Exceptions\FinanzasInvalidaException as Invalida;
use ByLopez\VentasAsesor\Support\Finanzas\CatalogoFinanzas;
use Illuminate\Database\Eloquent\Model;

/**
 * Doc. 38 — un PAGO hecho a una asesora (abono diario, quincena, comision, anticipo...). Libro inmutable: un error se corrige
 * ANULANDO con motivo (queda en el historial) y registrando de nuevo. No se borra.
 */
class AsesorAbono extends Model
{
    public const VIGENTE = 'vigente';

    public const ANULADO = 'anulado';

    private const CAMBIABLES = ['estado', 'anulado_en', 'anulado_por_admin_id', 'anulado_por_name_snapshot', 'motivo_anulacion', 'updated_at'];

    protected $table = 'bylopez_va_asesor_abonos';

    protected $fillable = [
        'asesor_admin_id', 'fecha_pago', 'periodo', 'concepto', 'valor', 'medio', 'referencia', 'nota', 'soporte_ruta', 'soporte_nombre',
        'soporte_mime', 'estado', 'anulado_en', 'anulado_por_admin_id', 'anulado_por_name_snapshot', 'motivo_anulacion', 'idempotency_key',
        'registrado_por_admin_id', 'registrado_por_name_snapshot',
    ];

    protected $casts = [
        'asesor_admin_id' => 'integer',
        'fecha_pago' => 'immutable_date',
        'valor' => 'decimal:2',
        'anulado_en' => 'immutable_datetime',
    ];

    protected static function booted(): void
    {
        static::updating(function (self $m) {
            foreach (array_keys($m->getDirty()) as $campo) {
                if (! in_array($campo, self::CAMBIABLES, true)) {
                    throw new Invalida(Invalida::ESTADO_INVALIDO, 'Un pago registrado no se edita: anúlalo y regístralo de nuevo.');
                }
            }
        });

        static::deleting(function () {
            throw new Invalida(Invalida::ESTADO_INVALIDO, 'Un pago registrado no se borra: se anula con motivo.');
        });
    }

    public function etiquetaConcepto(): string
    {
        return CatalogoFinanzas::CONCEPTOS_ABONO[$this->concepto] ?? $this->concepto;
    }

    public function etiquetaMedio(): string
    {
        return CatalogoFinanzas::MEDIOS[$this->medio] ?? $this->medio;
    }

    public function vigente(): bool
    {
        return $this->estado === self::VIGENTE;
    }
}
