<?php

namespace ByLopez\VentasAsesor\Models;

use ByLopez\VentasAsesor\Exceptions\FinanzasInvalidaException as Invalida;
use ByLopez\VentasAsesor\Support\Finanzas\CatalogoFinanzas;
use Illuminate\Database\Eloquent\Model;

/** Doc. 38 — categoria de gasto configurable (nombre, tipo, presupuesto mensual). Se desactiva; nunca se borra. */
class FinCategoria extends Model
{
    protected $table = 'bylopez_va_fin_categorias';

    protected $fillable = ['codigo', 'nombre', 'tipo', 'descripcion', 'presupuesto_mensual', 'activo', 'orden', 'creado_por_admin_id'];

    protected $casts = [
        'presupuesto_mensual' => 'decimal:2',
        'activo' => 'boolean',
        'orden' => 'integer',
    ];

    protected static function booted(): void
    {
        static::deleting(function () {
            throw new Invalida(Invalida::ESTADO_INVALIDO, 'Una categoría no se borra: desactívala.');
        });
    }

    public function etiquetaTipo(): string
    {
        return CatalogoFinanzas::etiquetaTipo($this->tipo);
    }

    public function afectaResultado(): bool
    {
        return CatalogoFinanzas::afectaResultado($this->tipo);
    }
}
