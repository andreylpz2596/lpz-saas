<?php

namespace ByLopez\VentasAsesor\Models;

use ByLopez\VentasAsesor\Exceptions\FinanzasInvalidaException as Invalida;
use Illuminate\Database\Eloquent\Model;

/**
 * Doc. 38 — COMO SE LE PAGA a una asesora: solo comision, basico + comision, solo basico o sin pago (ya no trabaja). Versionado
 * por fechas [vigente_desde, vigente_hasta). Los valores de una version nunca cambian: un cambio crea otra version; solo se
 * cierra la vigencia o se marca «reemplazada» (activo = false). No se borra.
 *
 * La COMISION (% y umbral) vive en su acuerdo de siempre (`bylopez_va_comision_acuerdos`); el formulario del esquema la programa
 * con AcuerdosComisionService para que haya una sola fuente.
 */
class AsesorEsquemaPago extends Model
{
    public const SOLO_COMISION = 'solo_comision';

    public const BASICO_COMISION = 'basico_comision';

    public const SOLO_BASICO = 'solo_basico';

    public const SIN_PAGO = 'sin_pago';

    public const TIPOS = [
        self::SOLO_COMISION => 'Solo comisión',
        self::BASICO_COMISION => 'Básico + comisión',
        self::SOLO_BASICO => 'Solo básico (sin comisión)',
        self::SIN_PAGO => 'Sin pago (ya no trabaja)',
    ];

    public const CON_COMISION = [self::SOLO_COMISION, self::BASICO_COMISION];

    public const CON_BASICO = [self::BASICO_COMISION, self::SOLO_BASICO];

    private const CAMBIABLES = ['vigente_hasta', 'activo', 'reemplazado_por_admin_id', 'updated_at'];

    protected $table = 'bylopez_va_asesor_esquemas_pago';

    protected $fillable = [
        'asesor_admin_id', 'version', 'tipo', 'basico_mensual', 'auxilio_transporte', 'carga_prestacional_pct', 'otros_conceptos',
        'frecuencia_pago', 'vigente_desde', 'vigente_hasta', 'activo', 'motivo', 'creado_por_admin_id', 'creado_por_name_snapshot',
        'reemplazado_por_admin_id',
    ];

    protected $casts = [
        'asesor_admin_id' => 'integer',
        'version' => 'integer',
        'basico_mensual' => 'decimal:2',
        'auxilio_transporte' => 'decimal:2',
        'carga_prestacional_pct' => 'decimal:3',
        'otros_conceptos' => 'array',
        'vigente_desde' => 'immutable_date',
        'vigente_hasta' => 'immutable_date',
        'activo' => 'boolean',
    ];

    protected static function booted(): void
    {
        static::updating(function (self $m) {
            foreach (array_keys($m->getDirty()) as $campo) {
                if (! in_array($campo, self::CAMBIABLES, true)) {
                    throw new Invalida(Invalida::ESTADO_INVALIDO, "El campo «{$campo}» de un esquema de pago no se modifica: se crea una versión nueva.");
                }
            }
        });

        static::deleting(function () {
            throw new Invalida(Invalida::ESTADO_INVALIDO, 'Un esquema de pago no se borra: queda en el historial.');
        });
    }

    public function etiquetaTipo(): string
    {
        return self::TIPOS[$this->tipo] ?? $this->tipo;
    }

    public function tieneComision(): bool
    {
        return in_array($this->tipo, self::CON_COMISION, true);
    }

    public function tieneBasico(): bool
    {
        return in_array($this->tipo, self::CON_BASICO, true);
    }

    /** @return list<array{nombre: string, valor: float}> */
    public function otros(): array
    {
        return array_values(array_map(
            fn ($o) => ['nombre' => (string) ($o['nombre'] ?? ''), 'valor' => (float) ($o['valor'] ?? 0)],
            is_array($this->otros_conceptos) ? $this->otros_conceptos : [],
        ));
    }

    public function totalOtros(): float
    {
        return round(array_sum(array_column($this->otros(), 'valor')), 2);
    }

    /** Pago fijo de un mes completo (sin carga prestacional). */
    public function fijoMensual(): float
    {
        return round((float) $this->basico_mensual + (float) $this->auxilio_transporte + $this->totalOtros(), 2);
    }
}
