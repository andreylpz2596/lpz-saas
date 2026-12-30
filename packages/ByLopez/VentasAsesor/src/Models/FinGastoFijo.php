<?php

namespace ByLopez\VentasAsesor\Models;

use ByLopez\VentasAsesor\Exceptions\FinanzasInvalidaException as Invalida;
use ByLopez\VentasAsesor\Support\Finanzas\CatalogoFinanzas;
use ByLopez\VentasAsesor\Support\Finanzas\MesFinanzas;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Doc. 38 — GASTO FIJO (plantilla): arriendo, internet, contador... Cada mes en que aplica aparece en «Gastos del mes» como
 * «sin registrar» hasta que se registra, se paga o se marca «no aplica». Editarlo NO cambia los meses ya registrados (cada
 * registro guarda su propio valor). Se desactiva; nunca se borra.
 */
class FinGastoFijo extends Model
{
    protected $table = 'bylopez_va_fin_gastos_fijos';

    protected $fillable = [
        'categoria_id', 'nombre', 'proveedor', 'valor_estimado', 'dia_pago', 'cada_meses', 'desde', 'hasta', 'nota', 'activo',
        'creado_por_admin_id', 'creado_por_name_snapshot',
    ];

    protected $casts = [
        'categoria_id' => 'integer',
        'valor_estimado' => 'decimal:2',
        'dia_pago' => 'integer',
        'cada_meses' => 'integer',
        'activo' => 'boolean',
    ];

    protected static function booted(): void
    {
        static::deleting(function () {
            throw new Invalida(Invalida::ESTADO_INVALIDO, 'Un gasto fijo no se borra: desactívalo.');
        });
    }

    public function categoria(): BelongsTo
    {
        return $this->belongsTo(FinCategoria::class, 'categoria_id');
    }

    /** ¿Le toca a este mes? (activo, dentro de desde–hasta y en su frecuencia). */
    public function aplicaEn(string $periodo): bool
    {
        if (! $this->activo || $periodo < $this->desde || ($this->hasta !== null && $periodo > $this->hasta)) {
            return false;
        }

        return MesFinanzas::distancia($this->desde, $periodo) % max(1, (int) $this->cada_meses) === 0;
    }

    public function etiquetaFrecuencia(): string
    {
        return CatalogoFinanzas::CADA_MESES[(int) $this->cada_meses] ?? 'Cada '.$this->cada_meses.' meses';
    }
}
