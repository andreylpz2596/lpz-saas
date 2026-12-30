<?php

namespace ByLopez\VentasAsesor\Services\CuentasRecaudo;

use ByLopez\CorteConfeccion\Comprobantes\DestinoComprobante;
use ByLopez\VentasAsesor\Exceptions\RegistroPagoInvalidoException as Rechazo;
use ByLopez\VentasAsesor\Models\CuentaRecaudo;
use ByLopez\VentasAsesor\Models\Pago;
use ByLopez\VentasAsesor\Support\AutorizacionVentasAsesor as Autorizacion;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Webkul\User\Contracts\Admin;

/**
 * Doc. 38: catalogo de cuentas de recaudo. Reglas que no dependen de la pantalla:
 *  - «Mostrar a clientes» SOLO en cuentas de ByLopez y activas (la base lo exige tambien con un CHECK).
 *  - El numero (o llave) es unico por tipo; una cuenta con pagos nunca se borra: se inactiva.
 *  - Solo el administrador autorizado con la clave `cuentas_recaudo.gestionar` crea, edita o asigna.
 */
class CuentasRecaudoService
{
    public function __construct(protected Autorizacion $autorizacion, protected AsignadorCuentaRecaudo $asignador) {}

    public function puedeVer(?Admin $actor): bool
    {
        return $this->autorizacion->esAdministradorAutorizado($actor)
            && $this->autorizacion->tienePermiso($actor, Autorizacion::PERMISO_CUENTAS_RECAUDO_VER);
    }

    public function puedeGestionar(?Admin $actor): bool
    {
        return $this->puedeVer($actor)
            && $this->autorizacion->tienePermiso($actor, Autorizacion::PERMISO_CUENTAS_RECAUDO_GESTIONAR);
    }

    /** @param  array<string, mixed>  $datos */
    public function guardar(Admin $actor, array $datos, ?CuentaRecaudo $cuenta = null): CuentaRecaudo
    {
        $this->exigirGestion($actor);

        $v = $this->validar($datos, $cuenta);

        return DB::transaction(function () use ($actor, $v, $cuenta) {
            $cuenta ??= new CuentaRecaudo(['creado_por_admin_id' => (int) $actor->id]);
            $cuenta->fill($v + ['actualizado_por_admin_id' => (int) $actor->id]);
            $cuenta->save();

            return $cuenta;
        });
    }

    public function cambiarEstado(Admin $actor, CuentaRecaudo $cuenta, bool $activa): CuentaRecaudo
    {
        $this->exigirGestion($actor);

        $cuenta->activa = $activa;
        // Una cuenta inactiva no se muestra a clientes.
        $cuenta->mostrar_a_clientes = $activa && $cuenta->mostrar_a_clientes;
        $cuenta->actualizado_por_admin_id = (int) $actor->id;
        $cuenta->save();

        return $cuenta;
    }

    public function asignarManual(Admin $actor, int $pagoId, int $cuentaId): void
    {
        $this->exigirGestion($actor);

        $pago = Pago::query()->findOrFail($pagoId);
        $cuenta = CuentaRecaudo::query()->where('activa', true)->findOrFail($cuentaId);

        $this->asignador->asignarManual((int) $actor->id, $pago, $cuenta);
    }

    /**
     * Cuentas que ve el cliente (cotizacion, estado de cuenta por WhatsApp, factura, «Mis pedidos»), ya con la forma de
     * AjustesCotizacion::mediosDePago(). Vacio si no hay ninguna marcada: entonces manda lo escrito en Configuracion.
     *
     * @return list<array{medio: string, lineas: list<array{0: string, 1: string}>}>
     */
    public function mediosParaClientes(): array
    {
        return CuentaRecaudo::query()
            ->where('mostrar_a_clientes', true)->where('activa', true)->where('dueno_tipo', CuentaRecaudo::BYLOPEZ)
            ->orderBy('orden')->orderBy('id')->get()
            ->map(function (CuentaRecaudo $c) {
                $lineas = [];

                if ($c->tipo === 'banco' && $c->tipo_cuenta) {
                    $lineas[] = ['Tipo', ucfirst($c->tipo_cuenta)];
                }

                $lineas[] = [$c->tipo === 'llave' ? 'Llave' : 'Número', (string) $c->numero];

                if ($c->titular) {
                    $lineas[] = ['Titular', (string) $c->titular];
                }

                return ['medio' => self::nombreMedio($c), 'lineas' => $lineas];
            })->all();
    }

    public static function nombreMedio(CuentaRecaudo $c): string
    {
        return match ($c->tipo) {
            'nequi' => 'Nequi',
            'daviplata' => 'DaviPlata',
            'llave' => 'Llave'.($c->banco ? ' '.$c->banco : ''),
            'banco' => $c->banco ?: 'Cuenta bancaria',
            default => $c->alias,
        };
    }

    /**
     * Crea cuentas de ByLopez desde lo escrito hoy en Configuracion › Cotizaciones (numero de Nequi, cuenta bancaria y llaves). No
     * duplica: si el numero ya existe, lo deja. Las cuentas creadas quedan marcadas para clientes, en el orden de hoy.
     *
     * @return list<string> alias creados
     */
    public function importarDeConfiguracion(?int $adminId = null): array
    {
        $cfg = fn (string $k) => trim((string) (core()->getConfigData('ventas_asesor.cotizacion.pago.'.$k) ?? ''));
        $candidatas = [];

        if ($cfg('banco_numero') !== '') {
            $candidatas[] = ['tipo' => 'banco', 'banco' => $cfg('banco_nombre') ?: null, 'tipo_cuenta' => self::tipoCuenta($cfg('banco_tipo_cuenta')),
                'numero' => $cfg('banco_numero'), 'titular' => $cfg('banco_titular') ?: null, 'alias' => trim(($cfg('banco_nombre') ?: 'Banco').' ByLopez')];
        }

        if ($cfg('nequi_numero') !== '') {
            $candidatas[] = ['tipo' => 'nequi', 'numero' => $cfg('nequi_numero'), 'titular' => $cfg('nequi_titular') ?: null, 'alias' => 'Nequi ByLopez'];
        }

        foreach (preg_split('/[\r\n,;]+/', $cfg('llaves')) ?: [] as $llave) {
            $llave = trim(preg_replace('/^llave\s*:?\s*/i', '', trim($llave)) ?? '');

            if ($llave !== '' && preg_match('/^@?[\w.\-@+]{4,}$/u', $llave)) {
                $candidatas[] = ['tipo' => 'llave', 'numero' => $llave, 'alias' => 'Llave '.$llave];
            }
        }

        $creadas = [];
        $orden = (int) CuentaRecaudo::query()->max('orden');

        foreach ($candidatas as $c) {
            $norm = CuentaRecaudo::normalizarNumero($c['numero']);

            if (CuentaRecaudo::query()->where('numero_normalizado', $norm)->exists()) {
                continue;
            }

            CuentaRecaudo::query()->create($c + [
                'plataforma' => self::plataforma($c['tipo'], $c['banco'] ?? null),
                'numero_normalizado' => $norm,
                'ultimos4' => CuentaRecaudo::ultimos4De($norm),
                'titular_normalizado' => CuentaRecaudo::normalizarTitular($c['titular'] ?? null),
                'dueno_tipo' => CuentaRecaudo::BYLOPEZ,
                'mostrar_a_clientes' => true,
                'activa' => true,
                'orden' => ++$orden,
                'creado_por_admin_id' => $adminId,
            ]);
            $creadas[] = $c['alias'];
        }

        return $creadas;
    }

    /** @return array<string, mixed> */
    protected function validar(array $datos, ?CuentaRecaudo $cuenta): array
    {
        $v = validator($datos, [
            'tipo' => ['required', Rule::in(CuentaRecaudo::TIPOS)],
            'banco' => ['nullable', 'string', 'max:60', Rule::requiredIf(($datos['tipo'] ?? null) === 'banco')],
            'tipo_cuenta' => ['nullable', Rule::in(['ahorros', 'corriente'])],
            'numero' => ['required', 'string', 'max:80'],
            'titular' => ['nullable', 'string', 'max:120'],
            'alias' => ['required', 'string', 'max:80'],
            'dueno_tipo' => ['required', Rule::in(CuentaRecaudo::DUENOS)],
            'taller_id' => ['nullable', 'integer', Rule::requiredIf(($datos['dueno_tipo'] ?? null) === 'taller'), Rule::exists('bylopez_cc_talleres', 'id')],
            'cortador_id' => ['nullable', 'integer', Rule::requiredIf(($datos['dueno_tipo'] ?? null) === 'cortador'), Rule::exists('bylopez_cc_cortadores', 'id')],
            'dueno_nombre' => ['nullable', 'string', 'max:120', Rule::requiredIf(($datos['dueno_tipo'] ?? null) === 'tercero')],
            'mostrar_a_clientes' => ['boolean'],
            'orden' => ['nullable', 'integer', 'min:0', 'max:999'],
            'activa' => ['boolean'],
        ], [], [
            'tipo' => 'tipo', 'numero' => 'número o llave', 'alias' => 'nombre corto', 'dueno_tipo' => 'dueño',
            'taller_id' => 'taller', 'cortador_id' => 'cortador', 'dueno_nombre' => 'nombre del dueño',
        ])->validate();

        $norm = CuentaRecaudo::normalizarNumero($v['numero']);

        if ($norm === '' || (preg_match('/^\d+$/', $norm) && strlen($norm) < 4)) {
            throw ValidationException::withMessages(['numero' => 'Escribe el número completo de la cuenta o la llave.']);
        }

        $repetida = CuentaRecaudo::query()->where('numero_normalizado', $norm)
            ->when($cuenta, fn ($q) => $q->where('id', '!=', $cuenta->id))->value('alias');

        if ($repetida !== null) {
            throw ValidationException::withMessages(['numero' => 'Ese número ya está registrado en la cuenta «'.$repetida.'».']);
        }

        $dueno = $v['dueno_tipo'];
        $activa = (bool) ($v['activa'] ?? $cuenta?->activa ?? true);

        return [
            'tipo' => $v['tipo'],
            'plataforma' => self::plataforma($v['tipo'], $v['banco'] ?? null),
            'banco' => $v['tipo'] === 'banco' || $v['tipo'] === 'llave' ? ($v['banco'] ?? null) : null,
            'tipo_cuenta' => $v['tipo'] === 'banco' ? ($v['tipo_cuenta'] ?? null) : null,
            'numero' => trim($v['numero']),
            'numero_normalizado' => $norm,
            'ultimos4' => CuentaRecaudo::ultimos4De($norm),
            'titular' => isset($v['titular']) && trim($v['titular']) !== '' ? trim($v['titular']) : null,
            'titular_normalizado' => CuentaRecaudo::normalizarTitular($v['titular'] ?? null),
            'alias' => trim($v['alias']),
            'dueno_tipo' => $dueno,
            'taller_id' => $dueno === 'taller' ? (int) $v['taller_id'] : null,
            'cortador_id' => $dueno === 'cortador' ? (int) $v['cortador_id'] : null,
            'dueno_nombre' => $dueno === 'tercero' ? trim((string) $v['dueno_nombre']) : null,
            // Regla de negocio (y CHECK en la base): solo ByLopez y activa.
            'mostrar_a_clientes' => $dueno === CuentaRecaudo::BYLOPEZ && $activa && (bool) ($v['mostrar_a_clientes'] ?? false),
            'orden' => (int) ($v['orden'] ?? $cuenta?->orden ?? 0),
            'activa' => $activa,
        ];
    }

    /** Plataforma de pago (la de `plataformas_transferencia`) que corresponde a la cuenta, para filtrar coincidencias. */
    public static function plataforma(string $tipo, ?string $banco): ?string
    {
        if (in_array($tipo, ['nequi', 'daviplata'], true)) {
            return $tipo;
        }

        $b = str_replace(' ', '', DestinoComprobante::plano((string) $banco));

        foreach (['bancolombia', 'davivienda', 'daviplata', 'nequi'] as $p) {
            if ($b !== '' && str_contains($b, $p)) {
                return $p;
            }
        }

        return null;
    }

    protected static function tipoCuenta(string $texto): ?string
    {
        $t = strtolower($texto);

        return str_contains($t, 'corr') ? 'corriente' : (str_contains($t, 'ahorr') ? 'ahorros' : null);
    }

    protected function exigirGestion(?Admin $actor): void
    {
        if (! $this->puedeGestionar($actor)) {
            throw new Rechazo(Rechazo::SIN_PERMISO, 'Solo el administrador puede gestionar las cuentas de recaudo.');
        }
    }
}
