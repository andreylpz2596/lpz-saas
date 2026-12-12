<?php

namespace ByLopez\Logistica\Services\Posventa;

use ByLopez\Logistica\Contracts\PedidoDeCambio;
use ByLopez\Logistica\DataObjects\ResultadoPosventa;
use ByLopez\Logistica\DataObjects\SolicitudPosventa;
use ByLopez\Logistica\Enums\CategoriaPosventa;
use ByLopez\Logistica\Enums\EstadoPosventa;
use ByLopez\Logistica\Exceptions\OperacionLogisticaInvalidaException as Invalida;
use ByLopez\Logistica\Models\Posventa;
use ByLopez\Logistica\Models\PosventaEvento;
use ByLopez\Logistica\Models\PosventaLinea;
use ByLopez\Logistica\Models\PosventaSalida;
use ByLopez\Logistica\Services\Entregas\RegistrarEventoEnvio;
use ByLopez\Logistica\Support\AutorizacionLogistica;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Webkul\User\Contracts\Admin;

/**
 * POSVENTA · REGISTRO de una devolucion o cambio de mercancia YA entregada.
 *
 * Registrar NO mueve inventario ni Cartera ni genera credito: deja la solicitud con su estado explicito.
 *
 *   - Con aprobacion necesaria (fuera de plazo comercial, garantia, retracto o error de despacho) → `pendiente_aprobacion`.
 *   - Si no → `pendiente_recepcion` (la mercancia viene en camino o aun no se inspecciona).
 *   - Mostrador (`recibirAhora`): el cliente esta presente y Bodega la inspecciona: registrar + recibir en UNA transaccion (todo o nada).
 *
 * Validacion DURA y bajo bloqueo: solo se puede devolver lo que el cliente REALMENTE recibio (entregas confirmadas), de lineas de SUS
 * pedidos, sin superar lo que aun es devolvible. Dos usuarios sobre las mismas prendas se serializan por el bloqueo de las lineas.
 *
 * Idempotencia: `idempotency_key` + `huella`; el UNIQUE de la tabla es la ultima barrera (doble clic = la misma posventa).
 */
class RegistrarPosventaService
{
    public function __construct(
        protected AutorizacionLogistica $autorizacion,
        protected ConsultaPosventaService $consulta,
        protected RecibirPosventaService $recepcion,
        protected PedidoDeCambio $pedidos,
    ) {}

    public function registrar(?Admin $actor, SolicitudPosventa $s): ResultadoPosventa
    {
        if (! $this->autorizacion->tienePermiso($actor, AutorizacionLogistica::PERMISO_POSVENTA_REGISTRAR)) {
            throw new Invalida(Invalida::SIN_PERMISO);
        }

        if (! ConsultaPosventaService::disponible()) {
            throw new Invalida(Invalida::POSVENTA_NO_DISPONIBLE);
        }

        $clave = trim($s->idempotencyKey);

        if (! preg_match(RegistrarEventoEnvio::PATRON_IDEMPOTENCIA, $clave)) {
            throw new Invalida(Invalida::IDEMPOTENCIA_INVALIDA);
        }

        [$tipo, $categoria] = $this->tipoYCategoria($s);
        $canal = in_array($s->canal, [Posventa::CANAL_MOSTRADOR, Posventa::CANAL_ENVIO], true) ? $s->canal : throw new Invalida(Invalida::POSVENTA_TIPO_INVALIDO, ['canal' => $s->canal]);
        $lineas = $this->lineas($s->lineas);
        $motivo = $this->texto($s->motivo, 500) ?? throw new Invalida(Invalida::MOTIVO_REQUERIDO);
        $fecha = $this->fecha($s->fecha);
        $salidas = $this->salidasNormalizadas($tipo, $s->salidas);
        $huella = hash('sha256', json_encode(['posventa', $s->customerId, $tipo, $categoria->value, $canal, $lineas, $salidas, $motivo, $this->texto($s->observacion, 500), $s->pagadorFlete, $s->recibirAhora, $s->recepcion]));

        if ($previo = $this->previo($clave, $huella)) {
            return $previo;
        }

        try {
            return DB::transaction(function () use ($actor, $s, $clave, $huella, $tipo, $categoria, $canal, $lineas, $salidas, $motivo, $fecha) {
                // PRIMERA lectura de la transaccion = bloqueo de las lineas (orden estable): lo que sigue ve lo ultimo confirmado.
                DB::table('order_items')->whereIn('id', array_keys($lineas))->orderBy('id')->lockForUpdate()->get(['id']);

                if ($previo = $this->previo($clave, $huella)) {
                    return $previo;
                }

                $devolvibles = $this->consulta->devolvibles($s->customerId, null, array_keys($lineas), true)->keyBy('order_item_id');
                $fuera = false;

                foreach ($lineas as $itemId => $cantidad) {
                    $d = $devolvibles->get($itemId) ?? throw new Invalida(Invalida::POSVENTA_LINEA_AJENA, ['order_item_id' => $itemId]);

                    if ($cantidad > $d['devolvible']) {
                        throw new Invalida(Invalida::POSVENTA_CANTIDAD_EXCEDE_DEVOLVIBLE, [
                            'order_item_id' => $itemId, 'sku' => $d['sku'], 'devolvible' => $d['devolvible'], 'solicitadas' => $cantidad,
                        ]);
                    }

                    $fuera = $fuera || ! $d['dentro_de_plazo'];
                }

                // El plazo comercial solo aplica a lo comercial voluntario; garantia, retracto y error de despacho NUNCA se rechazan por plazo.
                $fueraDePlazo = $fuera && $categoria->sujetaAPlazoComercial();
                $requiere = $fueraDePlazo || $categoria->esDerechoOError();
                $estado = $requiere ? EstadoPosventa::PENDIENTE_APROBACION : EstadoPosventa::PENDIENTE_RECEPCION;
                $nombre = mb_substr((string) $actor->name, 0, 191);

                $p = Posventa::query()->create([
                    'customer_id' => $s->customerId, 'tipo' => $tipo, 'categoria' => $categoria, 'estado' => $estado, 'canal' => $canal,
                    'motivo' => $motivo, 'observacion' => $this->texto($s->observacion, 500),
                    'fuera_de_plazo' => $fueraDePlazo, 'plazo_dias' => ConsultaPosventaService::plazoDias(),
                    'requiere_aprobacion' => $requiere,
                    'motivo_aprobacion' => $requiere ? ($fueraDePlazo ? 'fuera_de_plazo' : 'categoria_'.$categoria->value) : null,
                    'pagador_flete' => $this->texto($s->pagadorFlete, 12), 'revision_fiscal' => 'no_aplica',
                    'actor_admin_id' => (int) $actor->id, 'actor_name_snapshot' => $nombre,
                    'fecha_solicitud' => $fecha, 'idempotency_key' => $clave, 'huella' => $huella,
                ]);

                foreach ($lineas as $itemId => $cantidad) {
                    $d = $devolvibles->get($itemId);

                    PosventaLinea::query()->create([
                        'posventa_id' => $p->id, 'order_id' => $d['order_id'], 'order_item_id' => $itemId, 'product_id' => $d['product_id'],
                        'cantidad' => $cantidad, 'valor_unitario' => $d['valor_unitario'],
                    ]);
                }

                $this->guardarSalidas($p, $salidas);

                PosventaEvento::query()->create([
                    'posventa_id' => $p->id, 'tipo' => 'registrada',
                    'detalle' => ['estado' => $estado->value, 'fuera_de_plazo' => $fueraDePlazo, 'canal' => $canal, 'unidades' => array_sum($lineas)],
                    'actor_admin_id' => (int) $actor->id, 'actor_name_snapshot' => $nombre,
                ]);

                // Mostrador: el cliente esta presente y Bodega inspecciona. Si necesita aprobacion NO se recibe: queda pendiente.
                if ($s->recibirAhora && ! $requiere && $canal === Posventa::CANAL_MOSTRADOR) {
                    $this->recepcion->aplicar(
                        $actor, $p, $this->recepcion->recepcionDeMostrador($p, $s->recepcion), $fecha, $s->confirmarConteoPosterior,
                        'mostrador:'.$clave, hash('sha256', 'mostrador:'.$huella), null,
                    );
                    $p->refresh();
                }

                return new ResultadoPosventa($p, false);
            });
        } catch (UniqueConstraintViolationException $e) {
            // Otra peticion con la misma clave gano la carrera fuera del bloqueo de las lineas.
            return $this->previo($clave, $huella) ?? throw $e;
        }
    }

    /**
     * CAMBIO: valida la prenda nueva contra el catalogo de venta (activa, con stock VENDIBLE suficiente = stock real menos reservas) y
     * congela el precio vigente del grupo del cliente. Sin stock no hay cambio inmediato (D-PV-14): no se registra nada.
     *
     * @param  array<int, int>  $salidas  product_id (variante) => unidades
     */
    protected function guardarSalidas(Posventa $p, array $salidas): void
    {
        if ($p->tipo === Posventa::TIPO_CAMBIO && $salidas === []) {
            throw new Invalida(Invalida::POSVENTA_SALIDA_INVALIDA, ['motivo' => 'cambio_sin_prenda_nueva']);
        }

        foreach ($salidas as $productId => $cantidad) {
            $v = $this->pedidos->variante((int) $p->customer_id, (int) $productId, (int) $cantidad);

            if (! $v['activa']) {
                throw new Invalida(Invalida::POSVENTA_SALIDA_INVALIDA, ['product_id' => $productId, 'motivo' => 'variante_inactiva']);
            }

            if ($v['precio_unitario'] === null || $v['precio_unitario'] <= 0) {
                throw new Invalida(Invalida::POSVENTA_SALIDA_INVALIDA, ['product_id' => $productId, 'motivo' => 'sin_precio_para_el_cliente']);
            }

            if ($v['gestiona_stock'] && $v['stock_vendible'] < $cantidad) {
                throw new Invalida(Invalida::POSVENTA_SIN_STOCK, ['product_id' => $productId, 'sku' => $v['sku'], 'disponible' => $v['stock_vendible'], 'solicitadas' => $cantidad]);
            }

            PosventaSalida::query()->create([
                'posventa_id' => $p->id, 'product_id' => (int) $productId, 'cantidad' => (int) $cantidad,
                'precio_unitario' => $v['precio_unitario'], 'customer_group_id' => $v['grupo_id'],
            ]);
        }
    }

    /** @param  array<int, int>  $salidas */
    protected function salidasNormalizadas(string $tipo, array $salidas): array
    {
        if ($tipo === Posventa::TIPO_DEVOLUCION && $salidas !== []) {
            throw new Invalida(Invalida::POSVENTA_SALIDA_INVALIDA, ['motivo' => 'devolucion_sin_salidas']);
        }

        $salida = [];

        foreach ($salidas as $productId => $cantidad) {
            $id = filter_var($productId, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            $n = filter_var($cantidad, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);

            if ($id === false || $n === false) {
                throw new Invalida(Invalida::POSVENTA_SALIDA_INVALIDA, ['product_id' => $productId]);
            }

            $salida[$id] = $n;
        }

        ksort($salida);

        return $salida;
    }

    /** @return array{0: string, 1: CategoriaPosventa} */
    private function tipoYCategoria(SolicitudPosventa $s): array
    {
        if (! in_array($s->tipo, [Posventa::TIPO_DEVOLUCION, Posventa::TIPO_CAMBIO], true)) {
            throw new Invalida(Invalida::POSVENTA_TIPO_INVALIDO, ['tipo' => $s->tipo]);
        }

        $categoria = CategoriaPosventa::tryFrom($s->categoria) ?? throw new Invalida(Invalida::POSVENTA_CATEGORIA_INVALIDA, ['categoria' => $s->categoria]);

        // Una devolucion no es un cambio comercial y un cambio no es una devolucion comercial: la categoria dice que derecho se invoca.
        $coherente = $s->tipo === Posventa::TIPO_DEVOLUCION
            ? $categoria !== CategoriaPosventa::CAMBIO_COMERCIAL
            : in_array($categoria, [CategoriaPosventa::CAMBIO_COMERCIAL, CategoriaPosventa::GARANTIA, CategoriaPosventa::ERROR_DESPACHO], true);

        if (! $coherente) {
            throw new Invalida(Invalida::POSVENTA_CATEGORIA_INVALIDA, ['tipo' => $s->tipo, 'categoria' => $s->categoria]);
        }

        return [$s->tipo, $categoria];
    }

    /** @return array<int, int> order_item_id => unidades, ordenado */
    private function lineas(array $lineas): array
    {
        $salida = [];

        foreach ($lineas as $itemId => $cantidad) {
            $id = filter_var($itemId, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            $n = filter_var($cantidad, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);

            if ($id === false || $n === false) {
                throw new Invalida(Invalida::CANTIDAD_INVALIDA, ['order_item_id' => $itemId]);
            }

            $salida[$id] = $n;
        }

        if ($salida === []) {
            throw new Invalida(Invalida::POSVENTA_SIN_LINEAS);
        }

        ksort($salida);

        return $salida;
    }

    private function previo(string $clave, string $huella): ?ResultadoPosventa
    {
        $previa = Posventa::query()->where('idempotency_key', $clave)->first();

        if ($previa === null) {
            return null;
        }

        if (! hash_equals($previa->huella, $huella)) {
            throw new Invalida(Invalida::IDEMPOTENCIA_CONFLICTO, ['id' => $previa->id]);
        }

        return new ResultadoPosventa($previa, true);
    }

    private function fecha(?string $fecha): string
    {
        if ($fecha === null || trim($fecha) === '') {
            return CarbonImmutable::today()->toDateString();
        }

        $f = CarbonImmutable::createFromFormat('!Y-m-d', trim($fecha));

        if (! $f || $f->format('Y-m-d') !== trim($fecha) || $f->greaterThan(CarbonImmutable::today())) {
            throw new Invalida(Invalida::FECHA_INVALIDA);
        }

        return $f->format('Y-m-d');
    }

    private function texto(?string $valor, int $max): ?string
    {
        $valor = trim((string) $valor);

        return $valor === '' ? null : mb_substr($valor, 0, $max);
    }
}
