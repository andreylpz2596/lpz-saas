<?php

namespace ByLopez\VentasAsesor\Models;

use ByLopez\CorteConfeccion\Comprobantes\DestinoComprobante;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Doc. 38: cuenta donde entra el dinero de las transferencias. `numero` es un dato privado: nunca va a logs ni al repositorio; en
 * pantalla se muestra enmascarado salvo en el formulario del administrador y en lo que ve el cliente (solo cuentas de ByLopez).
 */
class CuentaRecaudo extends Model
{
    public const TIPOS = ['nequi', 'daviplata', 'llave', 'banco', 'otro'];

    public const DUENOS = ['bylopez', 'taller', 'cortador', 'tercero'];

    public const BYLOPEZ = 'bylopez';

    protected $table = 'bylopez_va_cuentas_recaudo';

    protected $fillable = [
        'tipo', 'plataforma', 'banco', 'tipo_cuenta', 'numero', 'numero_normalizado', 'ultimos4', 'titular', 'titular_normalizado',
        'alias', 'dueno_tipo', 'taller_id', 'cortador_id', 'dueno_nombre', 'mostrar_a_clientes', 'orden', 'activa',
        'creado_por_admin_id', 'actualizado_por_admin_id',
    ];

    protected $casts = [
        'mostrar_a_clientes' => 'boolean',
        'activa' => 'boolean',
        'orden' => 'integer',
        'taller_id' => 'integer',
        'cortador_id' => 'integer',
    ];

    public function pagos(): HasMany
    {
        return $this->hasMany(Pago::class, 'cuenta_recaudo_id');
    }

    public function esDeByLopez(): bool
    {
        return $this->dueno_tipo === self::BYLOPEZ;
    }

    /** «300 •••• 4521», «•••• 7790» o la llave de texto tal cual (una llave publica no es secreta). */
    public function numeroEnmascarado(): string
    {
        $n = (string) $this->numero;

        if (! preg_match('/^\+?[\d \-]+$/', $n)) {
            return $n;
        }

        $d = preg_replace('/\D/', '', $n) ?? '';

        if (strlen($d) <= 4) {
            return $d;
        }

        return strlen($d) === 10 && str_starts_with($d, '3') ? substr($d, 0, 3).' •••• '.substr($d, -4) : '•••• '.substr($d, -4);
    }

    /** Numero o llave para COINCIDIR con un comprobante: solo digitos (celular sin 57) o la llave en minusculas. */
    public static function normalizarNumero(string $numero): string
    {
        $t = trim($numero);

        if (preg_match('/^\+?[\d ()\-.]+$/', $t)) {
            return DestinoComprobante::normalizarNumero($t);
        }

        return mb_strtolower($t);
    }

    /** Nombre del titular sin tildes, signos ni mayusculas, con espacios simples. */
    public static function normalizarTitular(?string $titular): ?string
    {
        if ($titular === null || trim($titular) === '') {
            return null;
        }

        $p = DestinoComprobante::plano($titular);

        return $p === '' ? null : $p;
    }

    public static function ultimos4De(string $normalizado): ?string
    {
        return preg_match('/^\d{4,}$/', $normalizado) ? substr($normalizado, -4) : null;
    }
}
