<?php

namespace ByLopez\Logistica\Services\Posventa;

use ByLopez\Logistica\Contracts\PosventaFinanciera;
use ByLopez\Logistica\Contracts\ReingresaInventario;
use ByLopez\Logistica\DataObjects\ResultadoPosventa;
use ByLopez\Logistica\DataObjects\SolicitudRecepcionPosventa;
use ByLopez\Logistica\Enums\EstadoEventoLogistico as EstadoEvento;
use ByLopez\Logistica\Enums\EstadoPosventa;
use ByLopez\Logistica\Exceptions\OperacionLogisticaInvalidaException as Invalida;
use ByLopez\Logistica\Models\CatalogoDefecto;
use ByLopez\Logistica\Models\Posventa;
use ByLopez\Logistica\Models\PosventaEvento;
use ByLopez\Logistica\Models\PosventaLinea;
use ByLopez\Logistica\Models\UnidadDefectuosa;
use ByLopez\Logistica\Services\Entregas\RegistrarEventoEnvio;
use ByLopez\Logistica\Support\AutorizacionLogistica;
use ByLopez\Logistica\Support\ProductoFisicoDeLinea;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Webkul\User\Contracts\Admin;

/**
 * POSVENTA · RECEPCION FISICA en bodega y APLICACION de su efecto (inventario + valor devuelto + comisiones).
 *
 *   solicitud registrada  ≠  mercancia RECIBIDA (esta operacion)  ≠  reingreso al stock vendible (consecuencia, solo de las aptas)
 *
 * Una sola transaccion, todo o nada: validar → reingresar las APTAS al stock de la bodega de ORIGEN de cada linea → fijar el valor
 * historico devuelto → estado → snapshot financiero → comisiones. Si falla cualquier paso se revierte todo: nunca queda una posventa a
 * medias. El stock NO sube hasta recibir: registrar una solicitud no genera credito ni inventario.
 *
 * REGLA FINANCIERA (la mas importante): este servicio NO escribe credito. Fija `valor_devuelto` por linea y Cartera lo deriva como
 * «devuelto» (`CarteraConsultaService`); el credito D10 se DERIVA de ahi: `min(devuelto, max(0, verificado − totalOperativo))`. Por eso
 * una devolucion sin pago NO genera credito, una con pago total genera exactamente lo pagado de mas y una con pago parcial solo el
 * exceso real. «Valor devuelto» y «credito disponible» son cosas distintas.
 *
 * Doble conteo: las unidades de un Retorno C5 son NO entregadas y las de posventa son YA entregadas: nunca coinciden. Y una prenda ya
 * reintegrada a mano (conteo fisico o ajuste manual posterior a la entrega) exige confirmacion explicita antes de reingresarla.
 */
class RecibirPosventaService
{
    public function __construct(
        protected AutorizacionLogistica $autorizacion,
        protected ReingresaInventario $inventario,
        protected ProductoFisicoDeLinea $fisico,
        protected PosventaFinanciera $financiera,
    ) {}

    public function recibir(?Admin $actor, SolicitudRecepcionPosventa $s): ResultadoPosventa
    {
        if (! $this->autorizacion->tienePermiso($actor, AutorizacionLogistica::PERMISO_POSVENTA_REGISTRAR)) {
            throw new Invalida(Invalida::SIN_PERMISO);
        }

        $clave = trim($s->idempotencyKey);

        if (! preg_match(RegistrarEventoEnvio::PATRON_IDEMPOTENCIA, $clave)) {
            throw new Invalida(Invalida::IDEMPOTENCIA_INVALIDA);
        }

        $fecha = $this->fecha($s->fecha);
        $lineas = $this->normalizar($s->lineas);
        $huella = hash('sha256', json_encode(['recepcion_posventa', $s->posventaId, $fecha, $lineas, $this->texto($s->observacion, 500)]));

        if ($previo = $this->previo($s->posventaId, $clave, $huella)) {
            return $previo;
        }

        return DB::transaction(function () use ($actor, $s, $clave, $huella, $fecha, $lineas) {
            $p = Posventa::query()->lockForUpdate()->find($s->posventaId) ?? throw new Invalida(Invalida::POSVENTA_INEXISTENTE);

            if ($previo = $this->previo($p->id, $clave, $huella)) {
                return $previo;
            }

            if ($p->estado !== EstadoPosventa::PENDIENTE_RECEPCION) {
                throw new Invalida(in_array($p->estado->value, EstadoPosventa::conEfecto(), true) ? Invalida::POSVENTA_YA_RECIBIDA : Invalida::POSVENTA_ESTADO_INVALIDO, ['estado' => $p->estado->value]);
            }

            $this->aplicar($actor, $p, $lineas, $fecha, $s->confirmarConteoPosterior, $clave, $huella, $s->observacion);

            return new ResultadoPosventa($p->refresh(), false);
        });
    }

    /**
     * Aplica la recepcion. DEBE llamarse dentro de una transaccion con la posventa ya bloqueada (FOR UPDATE).
     *
     * @param  array<int, array{recibidas: int, aptas: int, novedad: int, motivo_codigo: ?string, origen_codigo: ?string, detalle: ?string}>  $recepcion  por id de LINEA de posventa
     */
    public function aplicar(Admin $actor, Posventa $p, array $recepcion, string $fecha, bool $confirmarConteo, string $clave, string $huella, ?string $observacion = null): void
    {
        $lineas = PosventaLinea::query()->where('posventa_id', $p->id)->orderBy('id')->lockForUpdate()->get()->keyBy('id');

        // La recepcion debe cubrir TODAS las lineas de la posventa, ni una mas ni una menos.
        if ($this->idsDistintos($recepcion, $lineas->keys()->all())) {
            throw new Invalida(Invalida::RECEPCION_LINEAS_INCOMPLETAS);
        }

        // Bloquea las lineas de pedido (orden estable) antes de leer nada mas: la lectura siguiente ve lo ultimo confirmado.
        DB::table('order_items')->whereIn('id', $lineas->pluck('order_item_id')->all())->orderBy('id')->lockForUpdate()->get(['id']);

        $orderIds = $lineas->pluck('order_id')->unique()->values()->all();
        $antes = $this->financiera->situaciones($orderIds, true);
        $catalogo = CatalogoDefecto::query()->where('activo', true)->get()->groupBy('tipo');
        $motivos = ($catalogo[CatalogoDefecto::MOTIVO] ?? collect())->keyBy('codigo');
        $origenes = ($catalogo[CatalogoDefecto::ORIGEN] ?? collect())->keyBy('codigo');
        $bodegas = [];
        $totalDevuelto = 0.0;

        foreach ($lineas as $id => $linea) {
            $r = $recepcion[$id] ?? throw new Invalida(Invalida::RECEPCION_LINEAS_INCOMPLETAS);
            $this->validarLinea($linea, $r, $motivos, $origenes);

            $fisico = $this->fisico->deLineaId((int) $linea->order_item_id);
            $origen = $this->origenDeLinea((int) $linea->order_item_id);
            $bodega = $origen['bodega'];
            $bodegas[$bodega] = true;
            $estado = PosventaLinea::SIN_APTAS;
            $movimiento = null;

            if ($r['aptas'] > 0) {
                if (! $fisico['gestiona_stock']) {
                    $estado = PosventaLinea::NO_APLICA;
                } else {
                    $this->exigirSinConteoPosterior((int) $fisico['id'], $bodega, $origen['entregada_en'], $confirmarConteo, (string) $fisico['sku']);

                    $movimiento = $this->inventario->reingresar(
                        $actor, (int) $fisico['id'], $bodega, $r['aptas'],
                        sprintf('Reingreso por posventa #%d · pedido #%s', $p->id, DB::table('orders')->where('id', $linea->order_id)->value('increment_id')),
                        'posventa_devolucion', (int) $p->id,
                        sprintf('reingreso:posventa:%d:linea:%d', $p->id, $linea->id),
                    );
                    $estado = PosventaLinea::REINGRESADO;
                }
            }

            $valor = round((float) $linea->valor_unitario * $r['recibidas'], 2);
            $totalDevuelto += $valor;

            $linea->update([
                'recibidas' => $r['recibidas'], 'aptas' => $r['aptas'], 'novedad' => $r['novedad'], 'valor_devuelto' => $valor,
                'inventory_source_id' => $bodega,
                'motivo_codigo' => $r['novedad'] > 0 ? $r['motivo_codigo'] : null,
                'origen_codigo' => $r['novedad'] > 0 ? ($r['origen_codigo'] ?: CatalogoDefecto::ORIGEN_PREDETERMINADO) : null,
                'detalle' => $r['detalle'],
                'reingreso_estado' => $estado,
                'movimiento_inventario_id' => $movimiento['movimiento_id'] ?? null,
                'reingresado_en' => $movimiento ? now() : null,
            ]);

            // Las prendas danadas NO suben al stock vendible: quedan en la bodega de defectuosas (inventario no vendible, con historial).
            if ($r['novedad'] > 0) {
                UnidadDefectuosa::query()->create([
                    'posventa_id' => (int) $p->id, 'posventa_linea_id' => (int) $linea->id, 'grupo' => 1,
                    'order_id' => (int) $linea->order_id, 'order_item_id' => (int) $linea->order_item_id, 'product_id' => (int) $fisico['id'],
                    'inventory_source_id' => $bodega, 'cantidad' => $r['novedad'],
                    'motivo_codigo' => $r['motivo_codigo'], 'origen_codigo' => $r['origen_codigo'] ?: CatalogoDefecto::ORIGEN_PREDETERMINADO,
                    'detalle' => $r['detalle'], 'observacion' => $this->texto($observacion, 500), 'estado' => UnidadDefectuosa::PENDIENTE_REVISION,
                    'actor_admin_id' => (int) $actor->id, 'actor_name_snapshot' => mb_substr((string) $actor->name, 0, 191),
                ]);
            }
        }

        // Efecto en Cartera/credito: ya existe porque `valor_devuelto` se escribio arriba y el estado se fija ahora.
        $p->forceFill([
            'estado' => $p->esCambio() ? EstadoPosventa::RECIBIDA : EstadoPosventa::COMPLETADA,
            'fecha_recepcion' => $fecha,
            'recibida_por_admin_id' => (int) $actor->id,
            'recibida_por_name_snapshot' => mb_substr((string) $actor->name, 0, 191),
            'recibida_en' => now(),
            'inventory_source_id' => count($bodegas) === 1 ? (int) array_key_first($bodegas) : null,
        ])->save();

        $despues = $this->financiera->situaciones($orderIds, true);
        $this->fiscal($p, $orderIds, $totalDevuelto);

        $p->forceFill(['financiero' => $this->snapshot($antes, $despues, $totalDevuelto)])->save();

        PosventaEvento::query()->create([
            'posventa_id' => $p->id, 'tipo' => 'recibida',
            'detalle' => ['clave' => $clave, 'huella' => $huella, 'valor_devuelto' => round($totalDevuelto, 2), 'observacion' => $this->texto($observacion, 500)],
            'actor_admin_id' => (int) $actor->id, 'actor_name_snapshot' => mb_substr((string) $actor->name, 0, 191),
        ]);

        // Las unidades devueltas salen del libro del umbral (D5/D6): reevaluacion durable, tras el commit.
        $this->financiera->reevaluarComisiones($orderIds, 'posventa');
    }

    /**
     * Estado fisico por defecto: todo lo solicitado llega APTO. Lo usa el flujo de mostrador cuando Bodega no declara novedades.
     *
     * @param  array<int, array<string, mixed>>  $declaradas  order_item_id => detalle fisico
     * @return array<int, array{recibidas: int, aptas: int, novedad: int, motivo_codigo: ?string, origen_codigo: ?string, detalle: ?string}>
     */
    public function recepcionDeMostrador(Posventa $p, array $declaradas): array
    {
        $salida = [];

        foreach (PosventaLinea::query()->where('posventa_id', $p->id)->orderBy('id')->get() as $linea) {
            $d = (array) ($declaradas[(int) $linea->order_item_id] ?? []);
            $novedad = max(0, (int) ($d['novedad'] ?? 0));
            $aptas = array_key_exists('aptas', $d) ? max(0, (int) $d['aptas']) : (int) $linea->cantidad - $novedad;

            $salida[(int) $linea->id] = [
                'recibidas' => $aptas + $novedad, 'aptas' => $aptas, 'novedad' => $novedad,
                'motivo_codigo' => $this->texto($d['motivo_codigo'] ?? null, 40), 'origen_codigo' => $this->texto($d['origen_codigo'] ?? null, 40),
                'detalle' => $this->texto($d['detalle'] ?? null, 500),
            ];
        }

        return $salida;
    }

    /** @param  array{recibidas: int, aptas: int, novedad: int, motivo_codigo: ?string, origen_codigo: ?string, detalle: ?string}  $r */
    private function validarLinea(PosventaLinea $linea, array $r, $motivos, $origenes): void
    {
        $cantidad = (int) $linea->cantidad;

        if ($r['recibidas'] > $cantidad || $r['recibidas'] !== $r['aptas'] + $r['novedad']) {
            throw new Invalida(Invalida::RECEPCION_CANTIDADES_INVALIDAS, ['linea' => $linea->id, 'esperadas' => $cantidad, 'recibidas' => $r['recibidas']]);
        }

        if ($r['recibidas'] < $cantidad && $r['detalle'] === null) {
            throw new Invalida(Invalida::RECEPCION_MOTIVO_REQUERIDO, ['linea' => $linea->id]);
        }

        if ($r['novedad'] > 0) {
            $motivo = $motivos->get((string) $r['motivo_codigo']) ?? throw new Invalida(Invalida::DEFECTO_MOTIVO_INVALIDO, ['linea' => $linea->id, 'motivo' => $r['motivo_codigo']]);

            if ($r['origen_codigo'] !== null && ! $origenes->has($r['origen_codigo'])) {
                throw new Invalida(Invalida::DEFECTO_ORIGEN_INVALIDO, ['linea' => $linea->id, 'origen' => $r['origen_codigo']]);
            }

            if ($motivo->requiere_detalle && $r['detalle'] === null) {
                throw new Invalida(Invalida::DEFECTO_DETALLE_REQUERIDO, ['linea' => $linea->id]);
            }
        }
    }

    /**
     * Bodega REAL de donde salio lo entregado (la del Shipment de la entrega mas reciente de esa linea) y la fecha de esa entrega.
     * Sin ella no se adivina nada: no se recibe.
     *
     * @return array{bodega: int, entregada_en: string}
     */
    public function origenDeLinea(int $orderItemId): array
    {
        $f = DB::table('bylopez_lg_entrega_items as ei')
            ->join('bylopez_lg_entregas as e', 'e.id', '=', 'ei.entrega_id')
            ->join('shipments as s', 's.id', '=', 'e.shipment_id')
            ->where('ei.order_item_id', $orderItemId)->where('e.estado', EstadoEvento::CONFIRMADO->value)
            ->orderByDesc('e.fecha_entrega')->orderByDesc('e.id')
            ->first(['s.inventory_source_id', 'e.fecha_entrega', 'e.created_at as entregada_en', 's.id as shipment_id']);

        $bodega = (int) ($f->inventory_source_id ?? 0);

        if ($f === null || $bodega <= 0 || ! DB::table('inventory_sources')->where('id', $bodega)->exists()) {
            throw new Invalida(Invalida::BODEGA_ORIGEN_INDETERMINADA, ['linea' => $orderItemId]);
        }

        return ['bodega' => $bodega, 'entregada_en' => (string) $f->entregada_en];
    }

    /**
     * Una variante contada o ajustada a mano DESPUES de la entrega puede YA incluir esas prendas. Reingresarlas sin mirar las contaria dos
     * veces: se exige confirmar de forma explicita (Bodega verifica que el conteo no las incluia).
     */
    private function exigirSinConteoPosterior(int $productId, int $bodega, string $entregadaEn, bool $confirmado, string $sku): void
    {
        if ($confirmado) {
            return;
        }

        $movimientos = $this->conteoPosterior($productId, $bodega, $entregadaEn);

        if ($movimientos->isNotEmpty()) {
            throw new Invalida(Invalida::POSVENTA_CONTEO_POSTERIOR, [
                'sku' => $sku, 'movimientos' => $movimientos->map(fn ($m) => ['id' => (int) $m->id, 'tipo' => $m->tipo_movimiento, 'en' => (string) $m->created_at])->all(),
            ], 'La variante '.$sku.' tuvo un conteo fisico o ajuste manual despues de la entrega. Verifica que esas prendas no estaban ya contadas y confirma para reingresarlas.');
        }
    }

    /** Conteos fisicos o ajustes manuales de esa variante en esa bodega POSTERIORES a la entrega (vista previa y recepcion). */
    public function conteoPosterior(int $productId, int $bodega, string $entregadaEn): \Illuminate\Support\Collection
    {
        if (! DB::getSchemaBuilder()->hasTable('bylopez_cc_inventario_movimientos')) {
            return collect();
        }

        return DB::table('bylopez_cc_inventario_movimientos')
            ->where('product_id', $productId)->where('inventory_source_id', $bodega)
            ->whereIn('tipo_movimiento', ['ajuste_manual', 'conteo_fisico'])
            ->where('created_at', '>', $entregadaEn)
            ->orderByDesc('id')->limit(3)->get(['id', 'tipo_movimiento', 'created_at']);
    }

    /** Revision fiscal: con dinero devuelto sobre un pedido con factura, la nota credito (si corresponde) se emite FUERA del aplicativo. */
    private function fiscal(Posventa $p, array $orderIds, float $valor): void
    {
        if (! config('logistica.posventa.revision_fiscal', true) || $valor <= 0 || ($p->revision_fiscal ?? 'no_aplica') !== 'no_aplica') {
            return;
        }

        if (DB::table('invoices')->whereIn('order_id', $orderIds)->exists()) {
            $p->forceFill([
                'revision_fiscal' => 'pendiente_revision',
                'nota_fiscal' => 'La devolucion reduce lo exigible de pedidos con factura. Si la venta tiene factura electronica, el ajuste fiscal (nota credito) se gestiona fuera del aplicativo y debe marcarse como regularizado.',
            ])->save();
        }
    }

    /**
     * @param  array<int, array<string, mixed>>  $antes
     * @param  array<int, array<string, mixed>>  $despues
     * @return array<string, mixed>
     */
    private function snapshot(array $antes, array $despues, float $valor): array
    {
        $porPedido = [];

        foreach ($despues as $id => $d) {
            $a = $antes[$id] ?? null;
            $porPedido[$id] = [
                'pedido' => $d['increment_id'], 'en_cartera' => $d['en_cartera'],
                'saldo_antes' => $a['saldo'] ?? null, 'saldo_despues' => $d['saldo'],
                'total_operativo_antes' => $a['total_operativo'] ?? null, 'total_operativo_despues' => $d['total_operativo'],
                'aplicado' => $d['aplicado'], 'verificado' => $d['verificado'],
                'credito_antes' => $a['credito']['disponible'] ?? 0.0, 'credito_generado' => $d['credito']['generado'], 'credito_disponible' => $d['credito']['disponible'],
                'saldo_a_favor' => $d['saldo_a_favor'],
            ];
        }

        $generado = round(array_sum(array_map(fn ($p) => max(0.0, $p['credito_disponible'] - $p['credito_antes']), $porPedido)), 2);

        return ['valor_devuelto' => round($valor, 2), 'credito_generado_por_esta_posventa' => $generado, 'pedidos' => $porPedido];
    }

    private function previo(int $posventaId, string $clave, string $huella): ?ResultadoPosventa
    {
        $evento = PosventaEvento::query()->where('posventa_id', $posventaId)->where('tipo', 'recibida')->where('detalle->clave', $clave)->first();

        if ($evento === null) {
            return null;
        }

        if (! hash_equals((string) ($evento->detalle['huella'] ?? ''), $huella)) {
            throw new Invalida(Invalida::IDEMPOTENCIA_CONFLICTO, ['id' => $posventaId]);
        }

        return new ResultadoPosventa(Posventa::query()->findOrFail($posventaId), true);
    }

    /** @return array<int, array{recibidas: int, aptas: int, novedad: int, motivo_codigo: ?string, origen_codigo: ?string, detalle: ?string}> */
    private function normalizar(array $lineas): array
    {
        $salida = [];

        foreach ($lineas as $id => $l) {
            $l = (array) $l;
            $n = fn (string $k) => filter_var($l[$k] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]);
            $idLinea = filter_var($id, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);

            if ($idLinea === false || ($recibidas = $n('recibidas')) === false || ($aptas = $n('aptas')) === false || ($novedad = $n('novedad')) === false) {
                throw new Invalida(Invalida::RECEPCION_CANTIDADES_INVALIDAS, ['linea' => $id]);
            }

            $salida[$idLinea] = [
                'recibidas' => $recibidas, 'aptas' => $aptas, 'novedad' => $novedad,
                'motivo_codigo' => $this->texto($l['motivo_codigo'] ?? null, 40), 'origen_codigo' => $this->texto($l['origen_codigo'] ?? null, 40),
                'detalle' => $this->texto($l['detalle'] ?? null, 500),
            ];
        }

        if ($salida === []) {
            throw new Invalida(Invalida::RECEPCION_LINEAS_INCOMPLETAS);
        }

        ksort($salida);

        return $salida;
    }

    private function idsDistintos(array $recepcion, array $ids): bool
    {
        $a = array_map('intval', array_keys($recepcion));
        $b = array_map('intval', $ids);
        sort($a);
        sort($b);

        return $a !== $b;
    }

    private function fecha(string $fecha): string
    {
        $f = CarbonImmutable::createFromFormat('!Y-m-d', trim($fecha));

        if (! $f || $f->format('Y-m-d') !== trim($fecha) || $f->greaterThan(CarbonImmutable::today())) {
            throw new Invalida(Invalida::FECHA_INVALIDA);
        }

        return $f->format('Y-m-d');
    }

    private function texto(mixed $valor, int $max): ?string
    {
        $valor = trim((string) $valor);

        return $valor === '' ? null : mb_substr($valor, 0, $max);
    }
}
