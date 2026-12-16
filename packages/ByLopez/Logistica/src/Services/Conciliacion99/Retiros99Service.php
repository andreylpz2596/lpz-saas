<?php

namespace ByLopez\Logistica\Services\Conciliacion99;

use ByLopez\Logistica\Models\Transportadora;
use ByLopez\Logistica\Services\Cuentas\LiquidarCuentaService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Webkul\User\Contracts\Admin;

/**
 * Retiros de 99 Envíos (doc 21 §6). El aplicativo NUNCA solicita ni ejecuta retiros: registra los existentes (Cargue 4), su RECEPCIÓN en el
 * banco (con comprobante obligatorio; nunca por coincidencia de fechas) y su DISTRIBUCIÓN interna entre recaudos en custodia.
 *
 * Dos conciliaciones separadas:
 *  1. Retiro ↔ banco: valor recibido, fecha, referencia y comprobante. Corregible con REVERSO (motivo) mientras no se haya distribuido.
 *  2. Distribución: una liquidación C6 de la cuenta de 99 con efectivo = importe distribuido (selección manual, todas, parcial o sugerencia
 *     FIFO). Nunca más de lo recibido − lo ya distribuido, ni más de lo pendiente de los recaudos elegidos. Lo no distribuido queda en el
 *     retiro (dinero histórico, guías sin pedido u otros conceptos). La sugerencia FIFO es interna: 99 no informa qué guías incluye un retiro.
 */
class Retiros99Service
{
    public function __construct(
        protected Acceso99 $acceso,
        protected Fuentes99 $fuentes,
        protected LiquidarCuentaService $liquidar,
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
                throw new Conciliacion99Exception('RETIRO_YA_DISTRIBUIDO', 'El retiro ya se distribuyó en liquidaciones (inmutables). Corrija con un ajuste de cuenta trazable; la recepción no se puede reversar.');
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

    /** Recaudos abiertos en custodia de la cuenta de 99 (lo distribuible), en orden FIFO (fecha operativa, id). */
    public function recaudosAbiertos(): array
    {
        $t = $this->cuenta();

        return DB::table('bylopez_lg_cuenta_movimientos as m')->leftJoin('orders as o', 'o.id', '=', 'm.order_id')->leftJoin('bylopez_lg_guias as g', 'g.id', '=', 'm.guia_id')
            ->where('m.transportadora_id', $t->id)->where('m.estado', 'abierto')->where('m.concepto', 'recaudo')
            ->orderBy('m.fecha_operativa')->orderBy('m.id')
            ->get(['m.id', 'm.order_id', 'o.increment_id', 'g.numero_guia', 'm.importe', 'm.fecha_operativa'])
            ->map(fn ($m) => ['movimiento_id' => (int) $m->id, 'order_id' => (int) $m->order_id, 'pedido' => $m->increment_id, 'numero_guia' => $m->numero_guia,
                'importe' => Formato99::decimal((int) Formato99::centavos($m->importe)), 'fecha' => (string) $m->fecha_operativa])->all();
    }

    /** Sugerencia FIFO (interna, revisable): recaudos más antiguos hasta cubrir el importe. */
    public function sugerirFifo(int $retiroId, ?string $importe = null): array
    {
        $r = DB::table('bylopez_lg_99_retiros')->where('id', $retiroId)->first() ?? throw new Conciliacion99Exception('RETIRO_INEXISTENTE', 'El retiro no existe.');
        $disponible = $this->disponibleParaDistribuir($r);
        $objetivo = $importe === null ? $disponible : min($disponible, (int) Formato99::centavos($importe));
        $elegidos = [];
        $acumulado = 0;

        foreach ($this->recaudosAbiertos() as $m) {
            if ($acumulado >= $objetivo) {
                break;
            }

            $elegidos[] = $m['movimiento_id'];
            $acumulado += (int) Formato99::centavos($m['importe']);
        }

        return ['movimientos' => $elegidos, 'importe' => Formato99::decimal(min($objetivo, $acumulado)), 'disponible' => Formato99::decimal($disponible),
            'aviso' => 'Sugerencia FIFO interna: 99 Envíos no informa qué guías incluye cada retiro. Revise antes de confirmar.'];
    }

    /**
     * @param  list<int>  $movimientos
     * @param  array{importe: mixed, motivo?: mixed, atribucion?: mixed, motivo_atribucion?: mixed}  $datos
     */
    public function distribuir(Admin $actor, int $retiroId, array $movimientos, array $datos): array
    {
        $this->acceso->exigirAdministrador($actor);
        $importe = Formato99::centavos($datos['importe'] ?? null);
        $movimientos = array_values(array_unique(array_map('intval', $movimientos)));

        if ($importe === null || $importe <= 0 || $movimientos === []) {
            throw new Conciliacion99Exception('DISTRIBUCION_INVALIDA', 'Elija al menos un recaudo e indique el importe a distribuir.');
        }

        return DB::transaction(function () use ($actor, $retiroId, $movimientos, $datos, $importe) {
            $r = DB::table('bylopez_lg_99_retiros')->where('id', $retiroId)->lockForUpdate()->first() ?? throw new Conciliacion99Exception('RETIRO_INEXISTENTE', 'El retiro no existe.');

            if (! in_array($r->estado_conciliacion, ['recibido', 'recibido_con_diferencia'], true)) {
                throw new Conciliacion99Exception('RETIRO_SIN_RECEPCION', 'Primero registre la recepción bancaria del retiro con su comprobante.');
            }

            $disponible = $this->disponibleParaDistribuir($r);

            if ($importe > $disponible) {
                throw new Conciliacion99Exception('EXCEDE_RECIBIDO', 'No se puede distribuir más de lo recibido en el banco y aún no distribuido ('.Formato99::decimal($disponible).').');
            }

            $t = $this->cuenta();
            $pendiente = (int) Formato99::centavos(DB::table('bylopez_lg_cuenta_movimientos')->whereIn('id', $movimientos)->where('transportadora_id', $t->id)
                ->where('estado', 'abierto')->sum('importe'));

            if ($importe > $pendiente) {
                throw new Conciliacion99Exception('EXCEDE_PENDIENTE', 'El importe supera lo pendiente de los recaudos elegidos ('.Formato99::decimal($pendiente).'). El excedente no se asigna: déjelo sin distribuir o elija más recaudos.');
            }

            $parcial = $importe < $pendiente;
            $liq = $this->liquidar->liquidar($actor, (int) $t->id, [
                'idempotency_key' => 'r99-'.$r->id.'-'.substr(hash('sha256', json_encode([$movimientos, $importe, (int) Formato99::centavos($r->distribuido)])), 0, 24),
                'movimientos' => $movimientos,
                'valor' => Formato99::decimal($importe),
                'referencia' => 'Retiro 99 Envíos #'.$r->id.($r->id_externo ? ' ('.$r->id_externo.')' : ''),
                'observacion' => Formato99::texto($datos['motivo'] ?? null, 400) ?? ($parcial ? 'Distribución parcial del retiro 99 Envíos #'.$r->id.': el resto queda pendiente del intermediario.' : null),
                'atribucion' => $datos['atribucion'] ?? null,
                'motivo_atribucion' => $datos['motivo_atribucion'] ?? null,
            ]);

            DB::table('bylopez_lg_99_retiro_liquidaciones')->insertOrIgnore(['retiro_id' => $r->id, 'liquidacion_id' => $liq->id, 'importe' => Formato99::decimal($importe),
                'actor_admin_id' => (int) $actor->id, 'created_at' => now()]);
            $total = (int) Formato99::centavos(DB::table('bylopez_lg_99_retiro_liquidaciones')->where('retiro_id', $r->id)->sum('importe'));
            DB::table('bylopez_lg_99_retiros')->where('id', $r->id)->update(['distribuido' => Formato99::decimal($total), 'updated_at' => now()]);
            $this->fuentes->evento((int) $r->id, 'distribucion', ['distribuido' => $r->distribuido], ['distribuido' => Formato99::decimal($total), 'liquidacion_id' => (int) $liq->id,
                'movimientos' => $movimientos], (int) $actor->id, Formato99::texto($datos['motivo'] ?? null, 400));

            return ['liquidacion_id' => (int) $liq->id, 'consecutivo' => (int) $liq->consecutivo, 'distribuido' => Formato99::decimal($total),
                'sin_distribuir' => Formato99::decimal((int) Formato99::centavos($r->recibido_banco) - $total)];
        });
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
}
