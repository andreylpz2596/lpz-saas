<?php

namespace ByLopez\VentasAsesor\Services\Comprobantes;

use ByLopez\VentasAsesor\Enums\TipoEventoPago;
use ByLopez\VentasAsesor\Exceptions\ComprobanteFinancieroException as Falla;
use ByLopez\VentasAsesor\Support\AutorizacionVentasAsesor;
use ByLopez\VentasAsesor\Support\Cartera\AlcanceDePagos;
use ByLopez\VentasAsesor\Support\Cartera\CerrojoComprobantes;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Webkul\User\Contracts\Admin as AdminContract;

/**
 * REGISTRO GLOBAL de comprobantes financieros. Unico lugar que decide si un archivo (sha256 de su contenido) ya respalda un
 * movimiento de dinero, en CUALQUIER modulo: pagos de clientes (pedido, combinado, abono, abono combinado, C6), reembolsos de
 * credito (D10), abonos a asesoras, cartera de cortadores/talleres (pagos, prestamos, devoluciones) y Finanzas del negocio
 * (Doc. 38: gastos y pagos a asesoras por sueldo, anticipo o bono).
 *
 * Politica:
 *  - Un archivo respalda UN movimiento a la vez en todo el sistema (indice unico `activa_sha`). Da igual el nombre, la
 *    referencia escrita, el pedido, el cliente o el modulo.
 *  - Reuso legitimo = el MISMO movimiento: varias aplicaciones de un pago (no pasa por aqui: el pago se registra una vez) o la
 *    misma operacion que paga varias liquidaciones (el modulo pasa la misma clave de `movimiento`, o confirma explicitamente
 *    que es el mismo pago dentro del MISMO ambito). Entre ambitos distintos nunca hay reuso.
 *  - Rechazado / reversado: la huella NO se libera sola. Solo una liberacion administrativa (permiso propio, administrador
 *    designado, motivo, operacion original inactiva) la deja libre para UN uso nuevo. Nada se borra.
 *  - La deteccion es global y no filtra por permisos; lo que se MUESTRA si (presentar()).
 *  - Sin backfill: lo anterior a este registro se lee de sus tablas de origen (evidencia de pagos, abonos a asesoras,
 *    soportes de cartera de prestadores), sin modificarlas.
 *  - Solo comprobantes financieros: las guias, cargues y demas archivos operativos no pasan por aqui.
 */
class ComprobanteFinancieroService
{
    public const INGRESO_CLIENTE = 'ingreso_cliente';

    public const RECAUDO_TRANSPORTADORA = 'recaudo_transportadora';

    public const REEMBOLSO_CLIENTE = 'reembolso_cliente';

    public const ABONO_ASESORA = 'abono_asesora';

    public const PAGO_TALLER = 'pago_taller';

    public const PAGO_CORTADOR = 'pago_cortador';

    public const PRESTAMO = 'prestamo';

    public const DEVOLUCION_PRESTADOR = 'devolucion_prestador';

    /** Doc. 38: gasto del negocio (arriendo, servicios, nómina, pérdidas, compras...) registrado en Finanzas. */
    public const FIN_GASTO = 'fin_gasto';

    /** Doc. 38: pago a una asesora registrado en Finanzas (sueldo, anticipo, bono...). Distinto del abono de comisiones. */
    public const FIN_PAGO_ASESORA = 'fin_pago_asesora';

    public const PERMISO_LIBERAR = 'ventas_asesor.cartera.comprobantes_liberar';

    public function __construct(protected AutorizacionVentasAsesor $autorizacion) {}

    public static function huella(UploadedFile|string $archivo): string
    {
        return hash_file('sha256', $archivo instanceof UploadedFile ? $archivo->getRealPath() : $archivo);
    }

    /** Toma el cerrojo de esos comprobantes (el MISMO nombre en todos los modulos) mientras corre $accion. */
    public function conCerrojo(array $huellas, callable $accion, array $referencias = []): mixed
    {
        return app(CerrojoComprobantes::class)->con($huellas, $referencias, $accion);
    }

    /**
     * @param  list<?string>  $huellas
     * @param  ?string  $movimiento  clave del movimiento que se registra (misma clave = mismo movimiento = reuso legitimo)
     * @param  bool  $mismoMovimientoConfirmado  la persona confirmo que es otra parte del MISMO pago (solo vale dentro del mismo ambito)
     * @return array{bloquea: bool, mismo_movimiento: bool, coincidencias: list<array<string, mixed>>}
     */
    public function verificar(array $huellas, string $ambito, ?string $movimiento = null, bool $mismoMovimientoConfirmado = false): array
    {
        $bloquea = false;
        $mismo = false;
        $coincidencias = [];

        foreach ($this->limpias($huellas) as $sha) {
            foreach ($this->enUso($sha) as $c) {
                $esMismo = ($movimiento !== null && $c['movimiento'] === $movimiento) || ($mismoMovimientoConfirmado && $c['ambito'] === $ambito);
                $mismo = $mismo || $esMismo;
                $bloquea = $bloquea || ! $esMismo;
                $coincidencias[] = $c + ['sha256' => $sha, 'mismo_movimiento' => $esMismo];
            }
        }

        return ['bloquea' => $bloquea, 'mismo_movimiento' => $mismo, 'coincidencias' => $coincidencias];
    }

    /**
     * Rechaza si algun comprobante ya respalda otro movimiento, y deja la auditoria del intento bloqueado.
     *
     * @param  array<string, mixed>  $contexto  destino del intento (pedido, cliente, liquidacion, prestador...)
     *
     * @throws Falla
     */
    public function exigirLibre(array $huellas, string $ambito, ?AdminContract $actor, array $contexto = [], ?string $movimiento = null, bool $mismoMovimientoConfirmado = false): void
    {
        $r = $this->verificar($huellas, $ambito, $movimiento, $mismoMovimientoConfirmado);

        if (! $r['bloquea']) {
            return;
        }

        $primera = collect($r['coincidencias'])->firstWhere('mismo_movimiento', false);

        Log::warning('ventas_asesor.comprobante_duplicado_bloqueado', [
            'regla' => 'mismo_comprobante', 'ambito_intento' => $ambito, 'actor_admin_id' => $actor?->id,
            'coincidencias' => collect($r['coincidencias'])->where('mismo_movimiento', false)->map(fn ($c) => $c['ambito'].'#'.$c['registro_id'])->values()->all(),
            'sha256' => $primera['sha256'] ?? null,
        ] + $contexto);

        throw new Falla(Falla::DUPLICADO, $this->mensajePara($actor, $primera), ['coincidencias' => array_values(array_filter($r['coincidencias'], fn ($c) => ! $c['mismo_movimiento']))]);
    }

    /** Mensaje para ESTE usuario: nombra la operacion original solo si puede verla. */
    public function mensajePara(?AdminContract $actor, ?array $c): string
    {
        return $c !== null && $this->puedeVer($actor, $c) ? $this->mensaje($c) : $this->mensaje(null);
    }

    /**
     * Deja la huella activa para este movimiento (despues de crearlo, dentro de su transaccion y con el cerrojo tomado). Si ya
     * estaba activa para el MISMO movimiento no hace nada. El indice unico detiene la carrera entre modulos.
     *
     * @throws Falla
     */
    public function registrar(?string $sha, string $ambito, int $registroId, string $movimiento, ?int $adminId): void
    {
        if ($sha === null) {
            return;
        }

        $sha = strtolower($sha);

        if (DB::table('bylopez_va_comprobantes_huellas')->where('activa_sha', $sha)->exists()) {
            return; // ya activo (el modulo verifico antes que es el mismo movimiento)
        }

        try {
            DB::table('bylopez_va_comprobantes_huellas')->insert([
                'sha256' => $sha, 'ambito' => $ambito, 'registro_id' => $registroId, 'movimiento' => mb_substr($movimiento, 0, 120),
                'activa_sha' => $sha, 'registrado_por_admin_id' => $adminId, 'created_at' => now(),
            ]);
        } catch (QueryException $e) {
            if (self::esHuellaActivaRepetida($e)) {
                $c = $this->enUso($sha);
                Log::warning('ventas_asesor.comprobante_duplicado_bloqueado', ['regla' => 'indice_unico', 'ambito_intento' => $ambito, 'sha256' => $sha, 'actor_admin_id' => $adminId]);

                throw new Falla(Falla::DUPLICADO, $this->mensaje(null), ['coincidencias' => $c, 'barrera' => 'indice_unico']);
            }

            throw $e;
        }
    }

    public static function esHuellaActivaRepetida(\Throwable $e): bool
    {
        return str_contains($e->getMessage(), 'bvacomph_activa_unique');
    }

    /**
     * Liberacion administrativa: el comprobante de una operacion que YA NO esta activa (rechazada, reversada) queda libre para
     * UN uso nuevo. Exige el permiso propio, ser el administrador designado y un motivo. No borra nada.
     *
     * @return array{liberadas: int, coincidencias: list<array<string, mixed>>}
     *
     * @throws Falla
     */
    public function liberar(?AdminContract $actor, string $sha, string $motivo): array
    {
        if (! $this->puedeLiberar($actor)) {
            throw new Falla(Falla::LIBERACION_INVALIDA, 'No tienes permiso para liberar comprobantes.');
        }

        $motivo = trim($motivo);
        $sha = strtolower(trim($sha));

        if (mb_strlen($motivo) < 10) {
            throw new Falla(Falla::LIBERACION_INVALIDA, 'Escribe el motivo de la liberación (mínimo 10 caracteres).');
        }

        if (! preg_match('/^[a-f0-9]{64}$/', $sha)) {
            throw new Falla(Falla::LIBERACION_INVALIDA, 'Comprobante no válido.');
        }

        return $this->conCerrojo([$sha], fn () => DB::transaction(function () use ($actor, $sha, $motivo) {
            $enUso = $this->enUso($sha);

            if ($enUso === []) {
                throw new Falla(Falla::LIBERACION_INVALIDA, 'Este comprobante no está respaldando ninguna operación.');
            }

            if ($activa = collect($enUso)->firstWhere('activa', true)) {
                throw new Falla(Falla::LIBERACION_INVALIDA, 'La operación original ('.$this->etiqueta($activa).') sigue activa. Recházala o revérsala primero; un comprobante de una operación vigente no se libera.', ['coincidencias' => $enUso]);
            }

            $marca = ['activa_sha' => null, 'liberada_en' => now(), 'liberada_por_admin_id' => (int) $actor->id, 'motivo_liberacion' => mb_substr($motivo, 0, 500)];
            $liberadas = DB::table('bylopez_va_comprobantes_huellas')->where('activa_sha', $sha)->update($marca);

            // Comprobantes anteriores al registro: se deja constancia de su liberacion (el registro pasa a mandar sobre lo historico).
            foreach (collect($enUso)->where('fuente', 'historico') as $c) {
                DB::table('bylopez_va_comprobantes_huellas')->insert([
                    'sha256' => $sha, 'ambito' => $c['ambito'], 'registro_id' => $c['registro_id'], 'movimiento' => $c['movimiento'],
                    'registrado_por_admin_id' => null, 'created_at' => now(),
                ] + $marca);
                $liberadas++;
            }

            Log::notice('ventas_asesor.comprobante_liberado', [
                'sha256' => $sha, 'actor_admin_id' => (int) $actor->id, 'motivo' => $motivo,
                'operaciones' => collect($enUso)->map(fn ($c) => $c['ambito'].'#'.$c['registro_id'])->all(),
            ]);

            return ['liberadas' => $liberadas, 'coincidencias' => $enUso];
        }));
    }

    public function puedeLiberar(?AdminContract $actor): bool
    {
        return $actor !== null && $this->autorizacion->tienePermiso($actor, self::PERMISO_LIBERAR) && $this->autorizacion->esAdministradorAutorizado($actor);
    }

    /**
     * Lo que se puede MOSTRAR de cada coincidencia a este usuario: el detalle y el enlace solo si puede ver la operacion
     * original; si no, solo que el comprobante ya esta en otra operacion financiera (sin cliente, pedido ni monto).
     *
     * @param  list<array<string, mixed>>  $coincidencias
     * @return list<array<string, mixed>>
     */
    public function presentar(?AdminContract $actor, array $coincidencias): array
    {
        return array_map(function (array $c) use ($actor) {
            $visible = $this->puedeVer($actor, $c);
            $base = ['ambito' => $c['ambito'], 'tipo' => $this->tipo($c['ambito']), 'activa' => $c['activa'], 'visible' => $visible, 'sha256' => $c['sha256'] ?? null];

            if (! $visible) {
                return $base + ['mensaje' => 'Este comprobante ya está registrado en otra operación financiera.'];
            }

            return $base + [
                'registro_id' => $c['registro_id'], 'etiqueta' => $this->etiqueta($c), 'fecha' => $c['fecha'], 'monto' => $c['monto'],
                'estado' => $c['estado'], 'referencia' => $c['referencia'], 'url' => $this->url($c),
            ];
        }, $coincidencias);
    }

    /**
     * Movimientos que HOY usan este comprobante. Si el registro tiene filas para el sha, manda el registro (activas = en uso;
     * solo liberadas = libre). Si no tiene ninguna, se mira lo anterior al registro en sus tablas de origen.
     *
     * @return list<array<string, mixed>>
     */
    public function enUso(string $sha): array
    {
        $filas = DB::table('bylopez_va_comprobantes_huellas')->where('sha256', $sha)->get();

        if ($filas->isNotEmpty()) {
            return $filas->whereNotNull('activa_sha')->map(fn ($f) => $this->describir($f->ambito, (int) $f->registro_id, $f->movimiento, 'registro'))->values()->all();
        }

        return $this->historicos($sha);
    }

    /** @return list<array<string, mixed>> */
    protected function historicos(string $sha): array
    {
        $salida = [];

        // Pagos de clientes con evidencia (cada pago guarda el sha256 de su comprobante desde que existen los adjuntos).
        $pagos = DB::table('bylopez_va_pagos_eventos as e')->join('bylopez_va_pagos as p', 'p.id', '=', 'e.pago_id')
            ->where('e.tipo', TipoEventoPago::EVIDENCIA_AGREGADA->value)
            ->whereRaw("JSON_UNQUOTE(JSON_EXTRACT(e.datos, '$.sha256')) = ?", [$sha])
            ->get(['p.id', 'p.guia_id']);

        foreach ($pagos as $p) {
            $salida[] = $this->describir($p->guia_id ? self::RECAUDO_TRANSPORTADORA : self::INGRESO_CLIENTE, (int) $p->id, 'pago:'.$p->id, 'historico');
        }

        // Abonos a asesoras (comprobante guardado en el abono).
        foreach (DB::table('bylopez_va_comision_abonos')->where('tipo', 'abono')->where('comprobante_sha256', $sha)->get(['id', 'operacion_huella']) as $a) {
            $salida[] = $this->describir(self::ABONO_ASESORA, (int) $a->id, $a->operacion_huella ? 'comision_op:'.$a->operacion_huella : 'comision_abono:'.$a->id, 'historico');
        }

        // Cartera de cortadores / talleres: soportes ya vinculados a un movimiento.
        foreach (DB::table('bylopez_cc_cartera_soportes as s')->join('bylopez_cc_cartera_movimientos as m', 'm.id', '=', 's.movimiento_id')
            ->where('s.sha256', $sha)->get(['m.id', 'm.tipo', 'm.taller_id']) as $m) {
            $salida[] = $this->describir(self::ambitoPrestador((string) $m->tipo, $m->taller_id !== null), (int) $m->id, 'cc_mov:'.$m->id, 'historico');
        }

        return $salida;
    }

    public static function ambitoPrestador(string $tipo, bool $esTaller): string
    {
        return match (true) {
            str_contains($tipo, 'prestamo') => self::PRESTAMO,
            $tipo === 'devolucion' => self::DEVOLUCION_PRESTADOR,
            default => $esTaller ? self::PAGO_TALLER : self::PAGO_CORTADOR,
        };
    }

    /** Datos minimos de la operacion original y si sigue ACTIVA (no rechazada ni reversada). */
    protected function describir(string $ambito, int $id, string $movimiento, string $fuente): array
    {
        $d = ['ambito' => $ambito, 'registro_id' => $id, 'movimiento' => $movimiento, 'fuente' => $fuente, 'fecha' => null, 'monto' => null, 'estado' => null, 'referencia' => null, 'activa' => true, 'extra' => []];

        switch ($ambito) {
            case self::INGRESO_CLIENTE:
            case self::RECAUDO_TRANSPORTADORA:
                $p = DB::table('bylopez_va_pagos')->where('id', $id)->first(['fecha_pago', 'monto', 'estado', 'referencia']);
                if ($p) {
                    $d = array_merge($d, ['fecha' => $this->dia($p->fecha_pago), 'monto' => (float) $p->monto, 'estado' => (string) $p->estado, 'referencia' => $p->referencia,
                        'activa' => in_array($p->estado, ['sin_revisar', 'confirmado'], true)]);
                }
                break;

            case self::REEMBOLSO_CLIENTE:
                $m = DB::table('bylopez_va_creditos_cliente_movimientos')->where('id', $id)->first(['created_at', 'monto', 'referencia', 'order_origen_id']);
                if ($m) {
                    $reversado = DB::table('bylopez_va_creditos_cliente_movimientos')->where('revierte_id', $id)->exists();
                    $d = array_merge($d, ['fecha' => $this->dia($m->created_at), 'monto' => (float) $m->monto, 'estado' => $reversado ? 'reversado' : 'registrado',
                        'referencia' => $m->referencia ?? null, 'activa' => ! $reversado, 'extra' => ['pedido_id' => (int) $m->order_origen_id]]);
                }
                break;

            case self::ABONO_ASESORA:
                $a = DB::table('bylopez_va_comision_abonos')->where('id', $id)->first(['fecha_pago', 'monto', 'referencia', 'liquidacion_id']);
                if ($a) {
                    $reversado = DB::table('bylopez_va_comision_abonos')->where('tipo', 'reverso')->where('revierte_id', $id)->exists();
                    $d = array_merge($d, ['fecha' => $this->dia($a->fecha_pago), 'monto' => (float) $a->monto, 'estado' => $reversado ? 'reversado' : 'registrado',
                        'referencia' => $a->referencia, 'activa' => ! $reversado, 'extra' => ['liquidacion_id' => (int) $a->liquidacion_id]]);
                }
                break;

            case self::FIN_GASTO:
                $g = DB::table('bylopez_va_fin_gastos')->where('id', $id)->first(['periodo', 'descripcion', 'valor', 'estado', 'fecha_pago', 'referencia', 'created_at']);
                if ($g) {
                    $d = array_merge($d, ['fecha' => $this->dia($g->fecha_pago ?? $g->created_at), 'monto' => (float) $g->valor, 'estado' => (string) $g->estado,
                        'referencia' => $g->referencia, 'activa' => $g->estado !== 'anulado', 'extra' => ['periodo' => (string) $g->periodo, 'descripcion' => (string) $g->descripcion]]);
                }
                break;

            case self::FIN_PAGO_ASESORA:
                $a = DB::table('bylopez_va_asesor_abonos as a')->leftJoin('bylopez_va_asesores as f', 'f.admin_id', '=', 'a.asesor_admin_id')
                    ->where('a.id', $id)->first(['a.periodo', 'a.valor', 'a.estado', 'a.fecha_pago', 'a.referencia', 'f.id as ficha_id', 'f.nombre']);
                if ($a) {
                    $d = array_merge($d, ['fecha' => $this->dia($a->fecha_pago), 'monto' => (float) $a->valor, 'estado' => (string) $a->estado,
                        'referencia' => $a->referencia, 'activa' => $a->estado !== 'anulado',
                        'extra' => ['periodo' => (string) $a->periodo, 'ficha_id' => $a->ficha_id === null ? null : (int) $a->ficha_id, 'asesora' => $a->nombre]]);
                }
                break;

            default: // cartera de prestadores
                $m = DB::table('bylopez_cc_cartera_movimientos')->where('id', $id)->first(['codigo', 'fecha_efectiva', 'valor', 'estado', 'referencia', 'taller_id', 'cortador_id']);
                if ($m) {
                    $d = array_merge($d, ['fecha' => $this->dia($m->fecha_efectiva), 'monto' => (float) $m->valor, 'estado' => (string) $m->estado, 'referencia' => $m->referencia,
                        'activa' => $m->estado !== 'reversado', 'extra' => ['codigo' => $m->codigo, 'prestador' => $m->taller_id ? ['taller', (int) $m->taller_id] : ['cortador', (int) $m->cortador_id]]]);
                }
        }

        return $d;
    }

    protected function puedeVer(?AdminContract $actor, array $c): bool
    {
        if ($actor === null) {
            return false;
        }

        return match ($c['ambito']) {
            self::INGRESO_CLIENTE, self::RECAUDO_TRANSPORTADORA => app(AlcanceDePagos::class)->incluye($actor, (int) $c['registro_id']),
            self::REEMBOLSO_CLIENTE => $this->autorizacion->puedeCredito($actor, AutorizacionVentasAsesor::PERMISO_CREDITO_VER),
            self::ABONO_ASESORA => $this->autorizacion->tienePermiso($actor, AutorizacionVentasAsesor::PERMISO_COMISIONES_PAGAR),
            // Finanzas solo la ve el administrador autorizado (identidad, no solo permisos).
            self::FIN_GASTO, self::FIN_PAGO_ASESORA => $this->autorizacion->esAdministradorAutorizado($actor),
            default => $this->autorizacion->tienePermiso($actor, 'corte_confeccion.cartera'),
        };
    }

    protected function url(array $c): ?string
    {
        return match ($c['ambito']) {
            self::INGRESO_CLIENTE, self::RECAUDO_TRANSPORTADORA => route('admin.ventas_asesor.cartera.index', ['pago' => $c['registro_id']]),
            self::REEMBOLSO_CLIENTE => isset($c['extra']['pedido_id']) ? route('admin.ventas_asesor.pedidos.index', ['pedido' => $c['extra']['pedido_id']]) : null,
            self::ABONO_ASESORA => null,
            self::FIN_GASTO => isset($c['extra']['periodo']) ? route('admin.ventas_asesor.finanzas.gastos', ['mes' => $c['extra']['periodo']]) : null,
            self::FIN_PAGO_ASESORA => isset($c['extra']['ficha_id'])
                ? route('admin.ventas_asesor.asesores.index', ['asesor' => $c['extra']['ficha_id'], 'pago_mes' => $c['extra']['periodo'] ?? null]).'#pago'
                : null,
            default => isset($c['extra']['prestador']) ? route('admin.corte_confeccion.cartera.cuenta', ['tipo' => $c['extra']['prestador'][0], 'id' => $c['extra']['prestador'][1]]) : null,
        };
    }

    public function tipo(string $ambito): string
    {
        return trans('ventasasesor::app.comprobantes.ambitos.'.$ambito);
    }

    public function etiqueta(array $c): string
    {
        $numero = match ($c['ambito']) {
            self::INGRESO_CLIENTE, self::RECAUDO_TRANSPORTADORA => 'Pago #'.$c['registro_id'],
            self::REEMBOLSO_CLIENTE => 'Reembolso #'.$c['registro_id'],
            self::ABONO_ASESORA => 'Abono a asesora #'.$c['registro_id'],
            self::FIN_GASTO => 'Gasto #'.$c['registro_id'].(empty($c['extra']['descripcion']) ? '' : ' · '.$c['extra']['descripcion']),
            self::FIN_PAGO_ASESORA => 'Pago #'.$c['registro_id'].(empty($c['extra']['asesora']) ? '' : ' · '.$c['extra']['asesora']),
            default => (string) ($c['extra']['codigo'] ?? 'Movimiento #'.$c['registro_id']),
        };

        return $numero;
    }

    protected function mensaje(?array $c): string
    {
        return $c === null ? 'Este comprobante ya está registrado en otra operación financiera. No puedes usarlo nuevamente.'
            : 'Este comprobante ya fue registrado ('.$this->tipo($c['ambito']).': '.$this->etiqueta($c).'). No puedes usarlo nuevamente.';
    }

    /** @return list<string> */
    protected function limpias(array $huellas): array
    {
        return array_values(array_unique(array_filter(array_map(
            fn ($h) => is_string($h) && preg_match('/^[a-f0-9]{64}$/i', $h) ? strtolower($h) : null, $huellas))));
    }

    protected function dia(mixed $fecha): ?string
    {
        return $fecha ? CarbonImmutable::parse($fecha)->format('d/m/Y') : null;
    }
}
