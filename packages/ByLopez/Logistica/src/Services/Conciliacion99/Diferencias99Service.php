<?php

namespace ByLopez\Logistica\Services\Conciliacion99;

use ByLopez\Logistica\Enums\ConceptoMovimientoCuenta as Concepto;
use ByLopez\Logistica\Enums\EstadoMovimientoCuenta;
use ByLopez\Logistica\Models\MovimientoCuenta;
use ByLopez\Logistica\Services\Cuentas\LiquidarCuentaService;
use ByLopez\Logistica\Services\Cuentas\RecaudoDesdeCobro;
use ByLopez\Logistica\Support\Moneda;
use Illuminate\Support\Facades\DB;
use Webkul\User\Contracts\Admin;

/**
 * DIFERENCIA JUSTIFICADA de una guía 99 aprobada (doc 21 §10). Separa lo que el cliente pagó (cobro aprobado, intacto) de lo que 99
 * acreditó: diferencia = acreditado − aplicado al pedido.
 *
 *  - Negativa (99 acreditó menos, p. ej. BYL-387: 90.000 cobrados, 89.834,22 acreditados): el administrador la JUSTIFICA con categoría,
 *    motivo y evidencia → un movimiento `ajuste` NEGATIVO de la guía en la cuenta de 99 (crédito del intermediario). Al distribuir, la
 *    conciliación C6 lo COMPENSA contra el recaudo de la misma guía: el recaudo queda conciliado completo (efectivo 89.834,22 + compensado
 *    165,78), no queda dinero ficticio en custodia y el banco registra solo lo recibido.
 *  - Positiva (99 acreditó más de lo aplicado: excedente, flete a favor, pago doble): un `ajuste` POSITIVO (99 debe ese valor) que se
 *    distribuye con el retiro; su destino (devolver al cliente, ingreso por flete…) queda en la categoría y el motivo.
 *  - Nunca se clasifica sola: sin justificación la diferencia sigue abierta (custodia/pendiente del intermediario) e identificada.
 *  - Reverso: otro movimiento opuesto (`reverso`, con `revierte_id`); nada se borra ni se edita.
 */
class Diferencias99Service
{
    /** Categorías permitidas; el signo indica a qué diferencias aplica (-1 acreditó menos, +1 acreditó más, 0 ambas). */
    public const CATEGORIAS = [
        'costo_recaudo_99' => -1,
        'flete_descontado_99' => -1,
        'retencion_impuesto' => -1,
        'redondeo' => 0,
        'excedente_cliente' => 1,
        'flete_a_favor' => 1,
        'otro' => 0,
    ];

    public function __construct(
        protected Acceso99 $acceso,
        protected Retiros99Service $retiros,
        protected LiquidarCuentaService $liquidar,
    ) {}

    /** Diferencia pendiente de justificar de una fila aprobada, en centavos (acreditado − aplicado − justificado activo). */
    public function pendiente(object $c): int
    {
        if ($c->propuesta_estado !== 'aprobada' || $c->acreditado === null || $c->propuesta_importe === null) {
            return 0;
        }

        $dif = (int) Formato99::centavos($c->acreditado) - (int) Formato99::centavos($c->propuesta_importe);
        $justificado = (int) Formato99::centavos(DB::table('bylopez_lg_99_diferencias')->where('cartera_id', $c->id)->where('estado', 'activa')->sum('importe'));

        return $dif - $justificado;
    }

    /** @param  array{categoria?: mixed, motivo?: mixed, evidencia?: mixed}  $datos */
    public function justificar(Admin $actor, int $carteraId, array $datos): object
    {
        $this->acceso->exigirAdministrador($actor);
        $categoria = (string) ($datos['categoria'] ?? '');
        $motivo = Formato99::texto($datos['motivo'] ?? null, 500) ?? throw new Conciliacion99Exception('MOTIVO_REQUERIDO', 'Escriba el motivo de la justificación.');
        $evidencia = Formato99::texto($datos['evidencia'] ?? null, 255);

        if (! array_key_exists($categoria, self::CATEGORIAS)) {
            throw new Conciliacion99Exception('CATEGORIA_INVALIDA', 'Elija la categoría de la diferencia.');
        }

        return DB::transaction(function () use ($actor, $carteraId, $categoria, $motivo, $evidencia) {
            $c = DB::table('bylopez_lg_99_cartera')->where('id', $carteraId)->lockForUpdate()->first() ?? throw new Conciliacion99Exception('PROPUESTA_INEXISTENTE', 'La guía no existe en la cartera de 99.');

            if ($c->propuesta_estado !== 'aprobada' || ! $c->pago_id) {
                throw new Conciliacion99Exception('SIN_APROBACION', 'Primero apruebe el cobro de la guía: la diferencia se justifica sobre un cobro registrado.');
            }

            $dif = $this->pendiente($c);

            if ($dif === 0) {
                throw new Conciliacion99Exception('SIN_DIFERENCIA', 'La guía no tiene diferencia pendiente de justificar.');
            }

            $signo = self::CATEGORIAS[$categoria];

            if ($signo !== 0 && $signo !== ($dif < 0 ? -1 : 1)) {
                throw new Conciliacion99Exception('CATEGORIA_NO_APLICA', 'La categoría elegida no corresponde a una diferencia '.($dif < 0 ? 'negativa (99 acreditó menos)' : 'positiva (99 acreditó más)').'.');
            }

            $cuenta = $this->retiros->cuenta();
            $recaudo = DB::table('bylopez_lg_cuenta_movimientos')->where('idempotency_key', RecaudoDesdeCobro::clave((int) $c->pago_id))->first(['id', 'estado', 'liquidacion_id', 'transportadora_id']);

            if ($recaudo === null || (int) $recaudo->transportadora_id !== (int) $cuenta->id) {
                throw new Conciliacion99Exception('COBRO_SIN_CUSTODIA', 'El cobro aprobado aún no está en custodia de 99 (pago sin confirmar). Confírmelo en Cartera y vuelva a intentar.');
            }

            $guia = DB::table('bylopez_lg_guias')->where('id', $c->guia_id)->first(['id', 'order_id', 'shipment_id', 'numero_guia']);
            $id = DB::table('bylopez_lg_99_diferencias')->insertGetId([
                'cartera_id' => $c->id, 'guia_id' => $guia->id, 'order_id' => $guia->order_id, 'importe' => Formato99::decimal($dif), 'categoria' => $categoria,
                'motivo' => $motivo, 'evidencia' => $evidencia, 'estado' => 'activa', 'actor_admin_id' => (int) $actor->id, 'created_at' => now(), 'updated_at' => now(),
            ]);

            $mov = MovimientoCuenta::query()->create([
                'transportadora_id' => (int) $cuenta->id, 'order_id' => (int) $guia->order_id, 'shipment_id' => (int) $guia->shipment_id, 'guia_id' => (int) $guia->id,
                'concepto' => Concepto::AJUSTE, 'importe' => Formato99::decimal($dif), 'origen_tipo' => MovimientoCuenta::ORIGEN_AJUSTE, 'origen_id' => $id,
                'fecha_operativa' => now()->toDateString(), 'estado' => EstadoMovimientoCuenta::ABIERTO, 'idempotency_key' => 'c99dif:'.$id,
                'descripcion' => mb_substr('Diferencia justificada 99 Envíos · guía '.$guia->numero_guia.' · '.trans('logistica::conciliacion99.dif_categoria.'.$categoria), 0, 255),
                'motivo' => $motivo, 'referencia' => $evidencia === null ? null : mb_substr($evidencia, 0, 120),
                'actor_admin_id' => (int) $actor->id, 'actor_name_snapshot' => mb_substr((string) $actor->name, 0, 191),
            ]);

            DB::table('bylopez_lg_99_diferencias')->where('id', $id)->update(['movimiento_id' => $mov->id]);

            // Si el recaudo YA se distribuyó y su faltante quedó como apertura de esa distribución, la justificación la cierra ahora
            // (liquidación sin efectivo: apertura + ajuste = 0). Así no queda dinero ficticio pendiente del intermediario.
            if ($recaudo->estado === 'liquidado' && $recaudo->liquidacion_id) {
                $this->compensar($actor, (int) $cuenta->id, (int) $recaudo->liquidacion_id, (int) $mov->id, $guia->numero_guia);
            }

            return DB::table('bylopez_lg_99_diferencias')->where('id', $id)->first();
        });
    }

    public function reversar(Admin $actor, int $diferenciaId, ?string $motivo): object
    {
        $this->acceso->exigirAdministrador($actor);
        $motivo = Formato99::texto($motivo, 500) ?? throw new Conciliacion99Exception('MOTIVO_REQUERIDO', 'Escriba el motivo del reverso.');

        return DB::transaction(function () use ($actor, $diferenciaId, $motivo) {
            $d = DB::table('bylopez_lg_99_diferencias')->where('id', $diferenciaId)->lockForUpdate()->first();

            if ($d === null || $d->estado !== 'activa') {
                throw new Conciliacion99Exception('DIFERENCIA_NO_ACTIVA', 'La justificación no existe o ya fue reversada.');
            }

            $orig = DB::table('bylopez_lg_cuenta_movimientos')->where('id', $d->movimiento_id)->first();
            $rev = MovimientoCuenta::query()->create([
                'transportadora_id' => (int) $orig->transportadora_id, 'order_id' => $orig->order_id, 'shipment_id' => $orig->shipment_id, 'guia_id' => $orig->guia_id,
                'concepto' => Concepto::AJUSTE, 'importe' => Formato99::decimal(-(int) Formato99::centavos($orig->importe)), 'origen_tipo' => MovimientoCuenta::ORIGEN_REVERSO,
                'origen_id' => $d->id, 'revierte_id' => (int) $orig->id, 'fecha_operativa' => now()->toDateString(), 'estado' => EstadoMovimientoCuenta::ABIERTO,
                'idempotency_key' => 'c99dif:'.$d->id.':reverso', 'descripcion' => 'Reverso de diferencia justificada 99 Envíos #'.$d->id, 'motivo' => $motivo,
                'actor_admin_id' => (int) $actor->id, 'actor_name_snapshot' => mb_substr((string) $actor->name, 0, 191),
            ]);

            DB::table('bylopez_lg_99_diferencias')->where('id', $d->id)->update(['estado' => 'reversada', 'reverso_movimiento_id' => $rev->id, 'motivo_reverso' => $motivo,
                'reversada_por_admin_id' => (int) $actor->id, 'reversada_en' => now(), 'updated_at' => now()]);

            return DB::table('bylopez_lg_99_diferencias')->where('id', $d->id)->first();
        });
    }

    /** Liquidación sin efectivo de {ajuste justificado + aperturas vivas de la distribución del recaudo} cuando suman exactamente 0. */
    protected function compensar(Admin $actor, int $cuentaId, int $liquidacionId, int $ajusteId, ?string $guia): void
    {
        $aperturas = DB::table('bylopez_lg_cuenta_movimientos')->where('transportadora_id', $cuentaId)->where('estado', 'abierto')
            ->where('concepto', Concepto::DIFERENCIA_LIQUIDACION->value)->where('idempotency_key', 'like', 'liquidacion:'.$liquidacionId.':%:apertura')->get(['id', 'importe']);
        $ajuste = (int) Formato99::centavos(DB::table('bylopez_lg_cuenta_movimientos')->where('id', $ajusteId)->value('importe'));
        $suma = $ajuste + array_sum($aperturas->map(fn ($a) => (int) Formato99::centavos($a->importe))->all());

        if ($aperturas->isEmpty() || $suma !== 0) {
            return;
        }

        $this->liquidar->liquidar($actor, $cuentaId, [
            'idempotency_key' => 'c99-comp-'.$ajusteId,
            'movimientos' => [$ajusteId, ...$aperturas->pluck('id')->map(fn ($i) => (int) $i)->all()],
            'valor' => '0',
            'referencia' => 'Diferencia justificada 99 · guía '.$guia,
            'observacion' => 'Compensación sin efectivo: el faltante de la distribución queda justificado ('.Moneda::formatear(Formato99::decimal(abs($ajuste))).').',
        ]);
    }
}
