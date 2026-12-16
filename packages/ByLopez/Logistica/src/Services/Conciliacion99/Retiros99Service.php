<?php

namespace ByLopez\Logistica\Services\Conciliacion99;

use ByLopez\Logistica\Enums\ConceptoMovimientoCuenta as Concepto;
use ByLopez\Logistica\Enums\EstadoMovimientoCuenta;
use ByLopez\Logistica\Models\ConciliacionMovimiento;
use ByLopez\Logistica\Models\MovimientoCuenta;
use ByLopez\Logistica\Models\Transportadora;
use ByLopez\Logistica\Services\Cuentas\ConciliacionCuenta;
use ByLopez\Logistica\Services\Cuentas\LiquidarCuentaService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Webkul\User\Contracts\Admin;

/**
 * Retiros de 99 Envíos (doc 21 §6 y §10). El aplicativo NUNCA solicita ni ejecuta retiros: registra los existentes (Cargue 4), su RECEPCIÓN en el
 * banco (con comprobante obligatorio; nunca por coincidencia de fechas) y su DISTRIBUCIÓN interna entre partidas en custodia.
 *
 * Dos conciliaciones separadas:
 *  1. Retiro ↔ banco: valor recibido, fecha, referencia y comprobante. Corregible con REVERSO (motivo) cuando no tiene distribuciones vivas.
 *  2. Distribución: una liquidación C6 de la cuenta de 99 con efectivo = importe distribuido (selección manual, todas, parcial o sugerencia
 *     FIFO). Nunca más de lo recibido − lo ya distribuido, ni más de lo pendiente de las partidas elegidas. Lo no distribuido queda en el
 *     retiro (dinero histórico, guías sin pedido u otros conceptos). La sugerencia FIFO es interna: 99 no informa qué guías incluye un retiro.
 *
 * Partidas distribuibles: recaudos abiertos, aperturas vivas (resto de una distribución parcial o una distribución reversada) y ajustes
 * (diferencias justificadas, comisión del retiro). Las diferencias justificadas de las guías elegidas entran SIEMPRE con su recaudo.
 *
 * Reverso de una distribución confirmada (la liquidación es inmutable): filas de conciliación NEGATIVAS que deshacen exactamente las de esa
 * liquidación + una APERTURA de reverso por el efectivo, que vuelve a dejar ese dinero pendiente del intermediario ligado a sus guías. El
 * retiro recupera el importe como «sin distribuir». Comisiones y cajas se reevalúan solas (suman efectivo + compensado).
 */
class Retiros99Service
{
    public function __construct(
        protected Acceso99 $acceso,
        protected Fuentes99 $fuentes,
        protected LiquidarCuentaService $liquidar,
        protected ConciliacionCuenta $conciliacion,
    ) {}

    /** @param  array{valor: mixed, fecha: mixed, referencia_banco?: mixed, motivo?: mixed}  $datos */
    public function registrarRecepcion(Admin $actor, int $retiroId, array $datos, ?UploadedFile $comprobante): object
    {
        $this->acceso->exigirAdministrador($actor);
        $valor = Formato99::centavos($datos['valor'] ?? null);
        $fecha = Formato99::fecha($datos['fecha'] ?? null);

        if ($valor === null || $valor <= 0 || $fecha === null) {
            throw new Conciliacion99Exception('RECEPCION_INVALIDA', 'Indique el valor recibido en el banco y la fecha del abono.');
        }

        if ($comprobante === null || ! $comprobante->isValid() || ! in_array(strtolower($comprobante->getClientOriginalExtension()), ['pdf', 'jpg', 'jpeg', 'png', 'webp'], true)) {
            throw new Conciliacion99Exception('COMPROBANTE_REQUERIDO', 'Adjunte el comprobante bancario (PDF o imagen). Sin comprobante no se registra la recepción.');
        }

        return DB::transaction(function () use ($actor, $retiroId, $datos, $valor, $fecha, $comprobante) {
            $r = DB::table('bylopez_lg_99_retiros')->where('id', $retiroId)->lockForUpdate()->first();

            if ($r === null) {
                throw new Conciliacion99Exception('RETIRO_INEXISTENTE', 'El retiro no existe.');
            }

            if (! in_array($r->estado_norm, ['pagado', 'parcial'], true)) {
                throw new Conciliacion99Exception('RETIRO_NO_PAGADO', '99 Envíos no reporta este retiro como pagado («'.($r->estado_externo ?? '—').'»). No se registra recepción.');
            }

            if (in_array($r->estado_conciliacion, ['recibido', 'recibido_con_diferencia'], true)) {
                throw new Conciliacion99Exception('RECEPCION_YA_REGISTRADA', 'La recepción de este retiro ya está registrada. Para corregirla, revérsela con motivo.');
            }

            $sha = hash_file('sha256', $comprobante->getRealPath());
            $duplicado = DB::table('bylopez_lg_99_retiros')->where('comprobante_sha', $sha)->where('id', '<>', $r->id)->whereIn('estado_conciliacion', ['recibido', 'recibido_con_diferencia'])->value('id');

            if ($duplicado !== null) {
                throw new Conciliacion99Exception('COMPROBANTE_YA_USADO', 'Ese comprobante ya respalda la recepción del retiro #'.$duplicado.'. Un movimiento bancario no se asigna dos veces.');
            }

            $ruta = $comprobante->storeAs('conciliacion99/retiros/'.$r->id, $sha.'.'.strtolower($comprobante->getClientOriginalExtension()), ['disk' => $this->disco()]);
            $neto = (int) Formato99::centavos($r->neto);
            $estado = $valor === $neto ? 'recibido' : 'recibido_con_diferencia';
            $nuevo = ['recibido_banco' => Formato99::decimal($valor), 'fecha_recepcion' => $fecha->format('Y-m-d'),
                'referencia_banco' => Formato99::texto($datos['referencia_banco'] ?? null, 120), 'comprobante_ruta' => $ruta, 'comprobante_sha' => $sha,
                'estado_conciliacion' => $estado, 'recepcion_por_admin_id' => (int) $actor->id, 'recepcion_en' => now()];

            DB::table('bylopez_lg_99_retiros')->where('id', $r->id)->update($nuevo + ['updated_at' => now()]);
            $this->fuentes->evento((int) $r->id, 'recepcion_registrada', ['estado_conciliacion' => $r->estado_conciliacion], $nuevo, (int) $actor->id,
                $estado === 'recibido' ? null : 'Recibido '.Formato99::decimal($valor).' frente a neto '.$r->neto.'. '.Formato99::texto($datos['motivo'] ?? null, 300));

            return DB::table('bylopez_lg_99_retiros')->where('id', $r->id)->first();
        });
    }

    public function reversarRecepcion(Admin $actor, int $retiroId, ?string $motivo): object
    {
        $this->acceso->exigirAdministrador($actor);
        $motivo = Formato99::texto($motivo, 500) ?? throw new Conciliacion99Exception('MOTIVO_REQUERIDO', 'Escriba el motivo del reverso.');

        return DB::transaction(function () use ($actor, $retiroId, $motivo) {
            $r = DB::table('bylopez_lg_99_retiros')->where('id', $retiroId)->lockForUpdate()->first();

            if ($r === null || ! in_array($r->estado_conciliacion, ['recibido', 'recibido_con_diferencia'], true)) {
                throw new Conciliacion99Exception('SIN_RECEPCION', 'El retiro no tiene una recepción registrada que reversar.');
            }

            if ((int) Formato99::centavos($r->distribuido) > 0) {
                throw new Conciliacion99Exception('RETIRO_YA_DISTRIBUIDO', 'El retiro tiene distribuciones vivas. Reverse primero cada distribución (con motivo) y después la recepción.');
            }

            $antes = ['recibido_banco' => $r->recibido_banco, 'fecha_recepcion' => $r->fecha_recepcion, 'referencia_banco' => $r->referencia_banco,
                'comprobante_ruta' => $r->comprobante_ruta, 'comprobante_sha' => $r->comprobante_sha, 'estado_conciliacion' => $r->estado_conciliacion];

            // El comprobante se CONSERVA (trazabilidad); solo deja de respaldar esta recepción.
            DB::table('bylopez_lg_99_retiros')->where('id', $r->id)->update(['recibido_banco' => null, 'fecha_recepcion' => null, 'referencia_banco' => null,
                'comprobante_sha' => null, 'estado_conciliacion' => 'sin_recepcion', 'recepcion_por_admin_id' => null, 'recepcion_en' => null, 'updated_at' => now()]);
            $this->fuentes->evento((int) $r->id, 'recepcion_reversada', $antes, ['estado_conciliacion' => 'sin_recepcion'], (int) $actor->id, $motivo);

            return DB::table('bylopez_lg_99_retiros')->where('id', $r->id)->first();
        });
    }

    /**
     * Partidas abiertas en custodia de la cuenta de 99 (lo distribuible), en orden FIFO (fecha operativa, id). Las diferencias justificadas
     * se muestran con su guía: al elegir la guía entran solas en la distribución.
     *
     * @return list<array<string, mixed>>
     */
    public function recaudosAbiertos(): array
    {
        $t = $this->cuenta();
        $filas = DB::table('bylopez_lg_cuenta_movimientos as m')->leftJoin('orders as o', 'o.id', '=', 'm.order_id')->leftJoin('bylopez_lg_guias as g', 'g.id', '=', 'm.guia_id')
            ->where('m.transportadora_id', $t->id)->where('m.estado', 'abierto')
            ->whereIn('m.concepto', [Concepto::RECAUDO->value, Concepto::AJUSTE->value, Concepto::DIFERENCIA_LIQUIDACION->value])
            ->orderBy('m.fecha_operativa')->orderBy('m.id')
            ->get(['m.id', 'm.concepto', 'm.order_id', 'm.guia_id', 'm.idempotency_key', 'm.origen_tipo', 'o.increment_id', 'g.numero_guia', 'm.importe', 'm.fecha_operativa']);

        $out = [];

        foreach ($filas as $m) {
            if ($m->concepto === Concepto::DIFERENCIA_LIQUIDACION->value && ! preg_match(ConciliacionCuenta::PATRON_APERTURA, (string) $m->idempotency_key)) {
                continue;
            }

            $tipo = match (true) {
                $m->concepto === Concepto::RECAUDO->value => 'recaudo',
                $m->concepto === Concepto::DIFERENCIA_LIQUIDACION->value => str_contains((string) $m->idempotency_key, ':reverso:') ? 'reverso' : 'resto',
                str_starts_with((string) $m->idempotency_key, 'c99dif:') => 'diferencia',
                str_starts_with((string) $m->idempotency_key, 'c99-retiro-comision:') => 'comision_retiro',
                default => 'ajuste',
            };
            $detalle = null;

            if (in_array($tipo, ['reverso', 'resto'], true)) {
                $hojas = $this->conciliacion->hojas(collect([MovimientoCuenta::query()->find($m->id)]));
                $detalle = collect($hojas)->pluck('pedido')->filter()->unique()->implode(', ') ?: null;
            }

            $out[] = ['movimiento_id' => (int) $m->id, 'tipo' => $tipo, 'order_id' => $m->order_id === null ? null : (int) $m->order_id, 'guia_id' => $m->guia_id === null ? null : (int) $m->guia_id,
                'pedido' => $m->increment_id ?? $detalle, 'numero_guia' => $m->numero_guia,
                'importe' => Formato99::decimal((int) Formato99::centavos($m->importe)), 'fecha' => (string) $m->fecha_operativa];
        }

        return $out;
    }

    /** Sugerencia FIFO (interna, revisable): partidas más antiguas (neto por guía) hasta cubrir el importe. */
    public function sugerirFifo(int $retiroId, ?string $importe = null): array
    {
        $r = DB::table('bylopez_lg_99_retiros')->where('id', $retiroId)->first() ?? throw new Conciliacion99Exception('RETIRO_INEXISTENTE', 'El retiro no existe.');
        $disponible = $this->disponibleParaDistribuir($r);
        $objetivo = $importe === null ? $disponible : min($disponible, (int) Formato99::centavos($importe));
        $elegidos = [];
        $acumulado = 0;
        $partidas = $this->recaudosAbiertos();

        foreach ($partidas as $m) {
            // Las diferencias justificadas viajan con su guía; la comisión del retiro se decide aparte.
            if (in_array($m['tipo'], ['diferencia', 'comision_retiro', 'ajuste'], true) || $acumulado >= $objetivo) {
                continue;
            }

            $neto = (int) Formato99::centavos($m['importe']);

            if ($m['guia_id'] !== null) {
                foreach ($partidas as $a) {
                    if ($a['tipo'] === 'diferencia' && $a['guia_id'] === $m['guia_id']) {
                        $neto += (int) Formato99::centavos($a['importe']);
                    }
                }
            }

            $elegidos[] = $m['movimiento_id'];
            $acumulado += $neto;
        }

        return ['movimientos' => $elegidos, 'importe' => Formato99::decimal(min($objetivo, $acumulado)), 'disponible' => Formato99::decimal($disponible),
            'aviso' => 'Sugerencia FIFO interna: 99 Envíos no informa qué guías incluye cada retiro. Revise antes de confirmar.'];
    }

    /**
     * @param  list<int>  $movimientos
     * @param  array{importe: mixed, motivo?: mixed, atribucion?: mixed, motivo_atribucion?: mixed, incluir_comision?: mixed}  $datos
     */
    public function distribuir(Admin $actor, int $retiroId, array $movimientos, array $datos): array
    {
        $this->acceso->exigirAdministrador($actor);
        $importe = Formato99::centavos($datos['importe'] ?? null);
        $movimientos = array_values(array_unique(array_map('intval', $movimientos)));

        if ($importe === null || $importe <= 0 || $movimientos === []) {
            throw new Conciliacion99Exception('DISTRIBUCION_INVALIDA', 'Elija al menos una partida e indique el importe a distribuir.');
        }

        return DB::transaction(function () use ($actor, $retiroId, $movimientos, $datos, $importe) {
            $r = DB::table('bylopez_lg_99_retiros')->where('id', $retiroId)->lockForUpdate()->first() ?? throw new Conciliacion99Exception('RETIRO_INEXISTENTE', 'El retiro no existe.');

            if (! in_array($r->estado_conciliacion, ['recibido', 'recibido_con_diferencia'], true)) {
                throw new Conciliacion99Exception('RETIRO_SIN_RECEPCION', 'Primero registre la recepción bancaria del retiro con su comprobante.');
            }

            if (! in_array($r->estado_norm, ['pagado', 'parcial'], true)) {
                throw new Conciliacion99Exception('RETIRO_NO_PAGADO', '99 Envíos ya no reporta este retiro como pagado («'.($r->estado_externo ?? '—').'»). Revise la recepción antes de distribuir.');
            }

            $disponible = $this->disponibleParaDistribuir($r);

            if ($importe > $disponible) {
                throw new Conciliacion99Exception('EXCEDE_RECIBIDO', 'No se puede distribuir más de lo recibido en el banco y aún no distribuido ('.Formato99::decimal($disponible).').');
            }

            $t = $this->cuenta();
            $elegidos = DB::table('bylopez_lg_cuenta_movimientos')->whereIn('id', $movimientos)->where('transportadora_id', $t->id)->where('estado', 'abierto')->get(['id', 'guia_id']);

            if ($elegidos->count() !== count($movimientos)) {
                throw new Conciliacion99Exception('PARTIDAS_NO_DISPONIBLES', 'Alguna partida elegida ya no está abierta en la cuenta de 99 (otro administrador la distribuyó). Actualice la pantalla.');
            }

            // Las diferencias justificadas abiertas de las guías elegidas entran con su recaudo (si no, quedaría dinero ficticio en custodia).
            $guias = $elegidos->pluck('guia_id')->filter()->map(fn ($g) => (int) $g)->unique()->all();
            $extra = $guias === [] ? [] : DB::table('bylopez_lg_cuenta_movimientos')->where('transportadora_id', $t->id)->where('estado', 'abierto')
                ->where('concepto', Concepto::AJUSTE->value)->whereIn('guia_id', $guias)->pluck('id')->map(fn ($i) => (int) $i)->all();

            if (filter_var($datos['incluir_comision'] ?? false, FILTER_VALIDATE_BOOLEAN) && ($com = $this->comisionDelRetiro($actor, $r, (int) $t->id)) !== null) {
                $extra[] = $com;
            }

            $ids = array_values(array_unique([...$movimientos, ...$extra]));
            sort($ids);
            $pendiente = (int) Formato99::centavos(DB::table('bylopez_lg_cuenta_movimientos')->whereIn('id', $ids)->sum('importe'));

            if ($importe > $pendiente) {
                throw new Conciliacion99Exception('EXCEDE_PENDIENTE', 'El importe supera lo pendiente de las partidas elegidas ('.Formato99::decimal($pendiente).'). El excedente no se asigna: déjelo sin distribuir o elija más partidas.');
            }

            $parcial = $importe < $pendiente;
            $intento = DB::table('bylopez_lg_99_retiro_liquidaciones')->where('retiro_id', $r->id)->count();
            $liq = $this->liquidar->liquidar($actor, (int) $t->id, [
                'idempotency_key' => 'r99-'.$r->id.'-'.substr(hash('sha256', json_encode([$ids, $importe, $intento])), 0, 24),
                'movimientos' => $ids,
                'valor' => Formato99::decimal($importe),
                'referencia' => 'Retiro 99 Envíos #'.$r->id.($r->id_externo ? ' ('.$r->id_externo.')' : ''),
                'observacion' => Formato99::texto($datos['motivo'] ?? null, 400) ?? ($parcial ? 'Distribución parcial del retiro 99 Envíos #'.$r->id.': el resto queda pendiente del intermediario.' : null),
                'atribucion' => $datos['atribucion'] ?? null,
                'motivo_atribucion' => $datos['motivo_atribucion'] ?? null,
            ]);

            DB::table('bylopez_lg_99_retiro_liquidaciones')->insertOrIgnore(['retiro_id' => $r->id, 'liquidacion_id' => $liq->id, 'importe' => Formato99::decimal($importe),
                'actor_admin_id' => (int) $actor->id, 'created_at' => now()]);
            $total = $this->recalcularDistribuido((int) $r->id);
            $this->fuentes->evento((int) $r->id, 'distribucion', ['distribuido' => $r->distribuido], ['distribuido' => Formato99::decimal($total), 'liquidacion_id' => (int) $liq->id,
                'movimientos' => $ids], (int) $actor->id, Formato99::texto($datos['motivo'] ?? null, 400));

            return ['liquidacion_id' => (int) $liq->id, 'consecutivo' => (int) $liq->consecutivo, 'distribuido' => Formato99::decimal($total),
                'sin_distribuir' => Formato99::decimal((int) Formato99::centavos($r->recibido_banco) - $total)];
        });
    }

    /**
     * Reverso CONTROLADO de una distribución confirmada (doc 21 §10). No borra ni edita la liquidación: deshace su conciliación con filas
     * negativas y reabre el efectivo como apertura de reverso ligada a las mismas guías. Exige que ninguna distribución POSTERIOR haya
     * usado lo que esta dejó pendiente (se reversan en orden inverso).
     */
    public function reversarDistribucion(Admin $actor, int $retiroLiquidacionId, ?string $motivo): array
    {
        $this->acceso->exigirAdministrador($actor);
        $motivo = Formato99::texto($motivo, 500) ?? throw new Conciliacion99Exception('MOTIVO_REQUERIDO', 'Escriba por qué se reversa la distribución.');

        return DB::transaction(function () use ($actor, $retiroLiquidacionId, $motivo) {
            $rl = DB::table('bylopez_lg_99_retiro_liquidaciones')->where('id', $retiroLiquidacionId)->first() ?? throw new Conciliacion99Exception('DISTRIBUCION_INEXISTENTE', 'La distribución no existe.');
            $r = DB::table('bylopez_lg_99_retiros')->where('id', $rl->retiro_id)->lockForUpdate()->first();
            $rl = DB::table('bylopez_lg_99_retiro_liquidaciones')->where('id', $retiroLiquidacionId)->lockForUpdate()->first();
            $t = Transportadora::query()->lockForUpdate()->find($this->cuenta()->id);

            if ($rl->reversada_en !== null) {
                throw new Conciliacion99Exception('DISTRIBUCION_YA_REVERSADA', 'Esta distribución ya fue reversada.');
            }

            $liqId = (int) $rl->liquidacion_id;
            $consumidas = DB::table('bylopez_lg_cuenta_movimientos')->where('transportadora_id', $t->id)->where('concepto', Concepto::DIFERENCIA_LIQUIDACION->value)
                ->where('idempotency_key', 'like', 'liquidacion:'.$liqId.':%:apertura')->where('estado', 'liquidado')->pluck('liquidacion_id')->all();

            if ($consumidas !== []) {
                throw new Conciliacion99Exception('DISTRIBUCION_CON_POSTERIORES', 'Lo que esta distribución dejó pendiente ya se usó en LIQ-'.implode(', LIQ-', array_map(fn ($i) => str_pad((string) DB::table('bylopez_lg_liquidaciones_transportadora')->where('id', $i)->value('consecutivo'), 6, '0', STR_PAD_LEFT), $consumidas)).'. Reverse primero esa distribución posterior.');
            }

            $pago = DB::table('bylopez_lg_cuenta_movimientos')->where('idempotency_key', 'liquidacion:'.$liqId.':pago')->first(['id', 'importe']);

            if ($pago === null) {
                throw new Conciliacion99Exception('DISTRIBUCION_SIN_EFECTIVO', 'La liquidación no tiene efectivo que reversar.');
            }

            $filas = DB::table('bylopez_lg_conciliaciones_movimiento')->where('liquidacion_id', $liqId)->whereIn('origen', ['propuesta', 'manual'])->lockForUpdate()->get();

            foreach ($filas as $f) {
                ConciliacionMovimiento::query()->create(['liquidacion_id' => $liqId, 'movimiento_id' => (int) $f->movimiento_id, 'efectivo' => -(float) $f->efectivo,
                    'compensado' => -(float) $f->compensado, 'origen' => ConciliacionMovimiento::ORIGEN_REVERSO, 'motivo' => $motivo, 'actor_admin_id' => (int) $actor->id]);
            }

            $n = DB::table('bylopez_lg_cuenta_movimientos')->where('idempotency_key', 'like', 'liquidacion:'.$liqId.':reverso:%:apertura')->count() + 1;
            $consecutivo = str_pad((string) DB::table('bylopez_lg_liquidaciones_transportadora')->where('id', $liqId)->value('consecutivo'), 6, '0', STR_PAD_LEFT);
            $apertura = MovimientoCuenta::query()->create([
                'transportadora_id' => (int) $t->id, 'concepto' => Concepto::DIFERENCIA_LIQUIDACION, 'importe' => Formato99::decimal(-(int) Formato99::centavos($pago->importe)),
                'origen_tipo' => MovimientoCuenta::ORIGEN_REVERSO, 'origen_id' => (int) $rl->id, 'revierte_id' => (int) $pago->id, 'fecha_operativa' => now()->toDateString(),
                'estado' => EstadoMovimientoCuenta::ABIERTO, 'idempotency_key' => 'liquidacion:'.$liqId.':reverso:'.$n.':apertura',
                'descripcion' => 'Reverso de la distribución LIQ-'.$consecutivo.' del retiro 99 Envíos #'.$r->id.': vuelve a custodia de 99', 'motivo' => $motivo,
                'referencia' => 'Retiro 99 Envíos #'.$r->id, 'actor_admin_id' => (int) $actor->id, 'actor_name_snapshot' => mb_substr((string) $actor->name, 0, 191),
            ]);

            DB::table('bylopez_lg_99_retiro_liquidaciones')->where('id', $rl->id)->update(['reversada_en' => now(), 'reversada_por_admin_id' => (int) $actor->id,
                'motivo_reverso' => $motivo, 'reverso_movimiento_id' => $apertura->id]);
            $total = $this->recalcularDistribuido((int) $r->id);
            $this->fuentes->evento((int) $r->id, 'distribucion_reversada', ['distribuido' => $r->distribuido, 'liquidacion_id' => $liqId],
                ['distribuido' => Formato99::decimal($total), 'apertura_id' => (int) $apertura->id], (int) $actor->id, $motivo);

            return ['apertura_id' => (int) $apertura->id, 'distribuido' => Formato99::decimal($total),
                'sin_distribuir' => Formato99::decimal((int) Formato99::centavos($r->recibido_banco) - $total)];
        });
    }

    /** Distribuciones del retiro (vivas y reversadas) con su liquidación. */
    public function distribuciones(int $retiroId): array
    {
        return DB::table('bylopez_lg_99_retiro_liquidaciones as rl')->join('bylopez_lg_liquidaciones_transportadora as l', 'l.id', '=', 'rl.liquidacion_id')
            ->where('rl.retiro_id', $retiroId)->orderBy('rl.id')
            ->get(['rl.*', 'l.consecutivo', 'l.movimientos_count', 'l.diferencia'])->all();
    }

    public function disponibleParaDistribuir(object $r): int
    {
        return max(0, (int) Formato99::centavos($r->recibido_banco) - (int) Formato99::centavos($r->distribuido));
    }

    public function cuenta(): Transportadora
    {
        $codigo = (string) (config('logistica.cuentas.intermediarios.'.Formato99::PROVEEDOR) ?? '99ENVIOS');

        return Transportadora::query()->where('codigo', $codigo)->first() ?? throw new Conciliacion99Exception('CUENTA_INEXISTENTE', 'No existe la transportadora '.$codigo.'.');
    }

    public function disco(): string
    {
        $d = (string) config('logistica.conciliacion_99.disco', 'local');

        return $d === 'public' ? 'local' : $d;
    }

    public function contenidoComprobante(object $r): ?string
    {
        return $r->comprobante_ruta && Storage::disk($this->disco())->exists($r->comprobante_ruta) ? Storage::disk($this->disco())->path($r->comprobante_ruta) : null;
    }

    /** Σ de las distribuciones VIVAS del retiro (las reversadas devuelven su importe a «sin distribuir»). */
    protected function recalcularDistribuido(int $retiroId): int
    {
        $total = (int) Formato99::centavos(DB::table('bylopez_lg_99_retiro_liquidaciones')->where('retiro_id', $retiroId)->whereNull('reversada_en')->sum('importe'));
        DB::table('bylopez_lg_99_retiros')->where('id', $retiroId)->update(['distribuido' => Formato99::decimal($total), 'updated_at' => now()]);

        return $total;
    }

    /**
     * Comisión que 99 cobró por el retiro (solicitado − neto) como CRÉDITO trazable del intermediario: compensa recaudos por ese valor sin
     * inventar efectivo. Se crea una sola vez por retiro; si ya se liquidó, no se vuelve a incluir.
     */
    protected function comisionDelRetiro(Admin $actor, object $r, int $cuentaId): ?int
    {
        $comision = (int) Formato99::centavos($r->comision);

        if ($comision <= 0) {
            return null;
        }

        if ($r->comision_movimiento_id) {
            return DB::table('bylopez_lg_cuenta_movimientos')->where('id', $r->comision_movimiento_id)->where('estado', 'abierto')->exists() ? (int) $r->comision_movimiento_id : null;
        }

        $mov = MovimientoCuenta::query()->create([
            'transportadora_id' => $cuentaId, 'concepto' => Concepto::AJUSTE, 'importe' => Formato99::decimal(-$comision), 'origen_tipo' => MovimientoCuenta::ORIGEN_AJUSTE,
            'origen_id' => (int) $r->id, 'fecha_operativa' => substr((string) ($r->fecha_proceso ?? $r->fecha_solicitud), 0, 10), 'estado' => EstadoMovimientoCuenta::ABIERTO,
            'idempotency_key' => 'c99-retiro-comision:'.$r->id, 'descripcion' => 'Comisión del retiro 99 Envíos #'.$r->id.' (reportada por 99)',
            'motivo' => 'Comisión de retiro reportada en el historial de 99 Envíos ('.Formato99::decimal($comision).').', 'referencia' => 'Retiro 99 Envíos #'.$r->id,
            'actor_admin_id' => (int) $actor->id, 'actor_name_snapshot' => mb_substr((string) $actor->name, 0, 191),
        ]);
        DB::table('bylopez_lg_99_retiros')->where('id', $r->id)->update(['comision_movimiento_id' => $mov->id]);

        return (int) $mov->id;
    }
}
