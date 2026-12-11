<?php

namespace ByLopez\Logistica\Services\Posventa;

use ByLopez\Logistica\Enums\EstadoEventoLogistico as Estado;
use ByLopez\Logistica\Enums\EstadoPosventa;
use ByLopez\Logistica\Models\Posventa;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * POSVENTA · CONSULTA (solo lectura). Encuentra al cliente y, sobre todo, las unidades que REALMENTE puede devolver:
 *
 *   devolvible = entregado (entregas confirmadas, nunca un despacho) − comprometido en otra posventa viva − reembolsado (Bagisto)
 *
 * «Entregado» es la fuente que ya usa COM-04 (`bylopez_lg_entrega_items` de entregas confirmadas): lo que esta en transito o sin
 * entrega confirmada NO se puede devolver (aun no esta en manos del cliente). Las unidades de un Retorno de transportadora (C5) son
 * por definicion NO entregadas, asi que nunca coinciden con las de aqui: devolverlas dos veces es imposible por construccion.
 *
 * No toca inventario, Cartera ni pedidos. Quien VALIDA dinero o stock dentro de una transaccion pasa `$lecturaActual = true`
 * (lecturas bloqueantes que ven lo ultimo confirmado, como Cartera).
 */
class ConsultaPosventaService
{
    /** Pedidos que no tienen mercancia en manos del cliente que se pueda devolver. */
    private const ESTADOS_SIN_DEVOLUCION = ['canceled', 'closed', 'fraud'];

    public static function disponible(): bool
    {
        return Schema::hasTable('bylopez_lg_posventas');
    }

    /** Plazo (dias) para devoluciones y cambios comerciales voluntarios. */
    public static function plazoDias(): int
    {
        return max(0, (int) config('logistica.posventa.plazo_dias', 30));
    }

    /**
     * Clientes que coinciden con lo escrito: nombre, celular, correo, documento (direccion), numero de pedido o SKU. No exige factura.
     *
     * @return list<array{id: int, nombre: string, telefono: ?string, email: ?string, ultimo_pedido: ?string}>
     */
    public function buscarClientes(string $q, int $limite = 12): array
    {
        $q = trim($q);

        if (mb_strlen($q) < 2) {
            return [];
        }

        $like = '%'.str_replace(['%', '_'], ['\\%', '\\_'], $q).'%';
        $ids = collect();

        $ids = $ids->merge(DB::table('customers')->where(fn ($w) => $w
            ->whereRaw("CONCAT_WS(' ', first_name, last_name) LIKE ?", [$like])
            ->orWhere('phone', 'like', $like)->orWhere('email', 'like', $like)
            ->orWhere('id', ctype_digit($q) ? (int) $q : 0))
            ->limit(40)->pluck('id'));

        $ids = $ids->merge(DB::table('addresses')->where('address_type', 'customer')->whereNotNull('customer_id')
            ->where(fn ($w) => $w->where('vat_id', 'like', $like)->orWhere('phone', 'like', $like))->limit(40)->pluck('customer_id'));

        $ids = $ids->merge(DB::table('orders')->whereNotNull('customer_id')->where('increment_id', 'like', $like)->limit(40)->pluck('customer_id'));

        $ids = $ids->merge(DB::table('order_items as oi')->join('orders as o', 'o.id', '=', 'oi.order_id')
            ->whereNotNull('o.customer_id')->where('oi.sku', 'like', $like)->distinct()->limit(40)->pluck('o.customer_id'));

        $ids = $ids->map(fn ($i) => (int) $i)->unique()->values();

        if ($ids->isEmpty()) {
            return [];
        }

        $ultimo = DB::table('orders')->whereIn('customer_id', $ids)->groupBy('customer_id')->selectRaw('customer_id, MAX(created_at) AS ultimo')->pluck('ultimo', 'customer_id');

        return DB::table('customers')->whereIn('id', $ids)->get(['id', 'first_name', 'last_name', 'phone', 'email'])
            ->map(fn ($c) => [
                'id' => (int) $c->id,
                'nombre' => trim($c->first_name.' '.$c->last_name),
                'telefono' => $c->phone,
                'email' => $c->email,
                'ultimo_pedido' => $ultimo[$c->id] ?? null,
            ])
            ->sortByDesc(fn ($c) => (string) $c['ultimo_pedido'])->take($limite)->values()->all();
    }

    /**
     * Lineas del cliente con unidades todavia devolvibles, la mas reciente primero (se sugiere la primera).
     *
     * @param  list<int>|null  $lineaIds  limita a esas lineas (validacion al registrar)
     * @return Collection<int, array<string, mixed>>
     */
    public function devolvibles(int $customerId, ?string $q = null, ?array $lineaIds = null, bool $lecturaActual = false): Collection
    {
        $leer = fn ($consulta) => $lecturaActual ? $consulta->sharedLock() : $consulta;
        $q = $q === null ? null : trim($q);

        $base = DB::table('order_items as oi')
            ->join('orders as o', 'o.id', '=', 'oi.order_id')
            ->leftJoin('order_items as ch', 'ch.parent_id', '=', 'oi.id')
            ->leftJoin('products as pr', 'pr.id', '=', DB::raw('COALESCE(ch.product_id, oi.product_id)'))
            ->where('o.customer_id', $customerId)->whereNull('oi.parent_id')
            ->whereNotIn('o.status', self::ESTADOS_SIN_DEVOLUCION);

        if ($lineaIds !== null) {
            $base->whereIn('oi.id', $lineaIds ?: [0]);
        }

        if ($q !== null && $q !== '') {
            $like = '%'.str_replace(['%', '_'], ['\\%', '\\_'], $q).'%';
            $base->where(fn ($w) => $w->where('o.increment_id', 'like', $like)->orWhere('oi.sku', 'like', $like)->orWhere('ch.sku', 'like', $like)
                ->orWhere('oi.name', 'like', $like)->orWhere('ch.name', 'like', $like));
        }

        $lineas = $leer($base)->get([
            'oi.id as order_item_id', 'oi.order_id', 'o.increment_id', 'o.created_at as pedido_creado', 'o.status as estado_pedido',
            DB::raw('COALESCE(ch.product_id, oi.product_id) AS product_id'), DB::raw('COALESCE(pr.parent_id, pr.id) AS padre_id'),
            DB::raw('COALESCE(ch.sku, oi.sku) AS sku'), DB::raw('COALESCE(ch.name, oi.name) AS nombre'),
            'oi.qty_ordered', 'oi.qty_refunded', 'oi.base_total', 'oi.base_discount_amount', 'oi.base_tax_amount',
        ]);

        if ($lineas->isEmpty()) {
            return collect();
        }

        $ids = $lineas->pluck('order_item_id')->map(fn ($i) => (int) $i)->all();

        $entregadas = $leer(DB::table('bylopez_lg_entrega_items as ei')->join('bylopez_lg_entregas as e', 'e.id', '=', 'ei.entrega_id')
            ->where('e.estado', Estado::CONFIRMADO->value)->whereIn('ei.order_item_id', $ids))
            ->groupBy('ei.order_item_id')->selectRaw('ei.order_item_id AS id, SUM(ei.cantidad) AS q, MAX(e.fecha_entrega) AS fecha')->get()->keyBy('id');

        $comprometidas = $this->comprometidas($ids, $lecturaActual);
        $hoy = CarbonImmutable::today();
        $plazo = self::plazoDias();

        return $lineas->map(function ($l) use ($entregadas, $comprometidas, $hoy, $plazo) {
            $entrega = $entregadas->get($l->order_item_id);
            $entregadas_q = (int) ($entrega->q ?? 0);
            $ya = (int) ($comprometidas[(int) $l->order_item_id] ?? 0);
            $devolvible = max(0, $entregadas_q - $ya - (int) $l->qty_refunded);
            $fecha = $entrega?->fecha;
            $dias = $fecha === null ? null : (int) CarbonImmutable::parse($fecha)->startOfDay()->diffInDays($hoy, false);
            $vendidas = (float) $l->qty_ordered;

            return [
                'order_item_id' => (int) $l->order_item_id,
                'order_id' => (int) $l->order_id,
                'pedido' => (string) $l->increment_id,
                'estado_pedido' => (string) $l->estado_pedido,
                'product_id' => (int) $l->product_id,
                'padre_id' => (int) $l->padre_id,
                'sku' => (string) $l->sku,
                'nombre' => (string) $l->nombre,
                'vendidas' => (int) $vendidas,
                'entregadas' => $entregadas_q,
                'comprometidas' => $ya,
                'devolvible' => $devolvible,
                'fecha_entrega' => $fecha === null ? null : CarbonImmutable::parse($fecha)->toDateString(),
                'dias_desde_entrega' => $dias,
                'dentro_de_plazo' => $dias !== null && $dias <= $plazo,
                // Valor HISTORICO de UNA unidad (el que pago ESE cliente en ESE pedido), misma formula que ValorDevolucionesEnvio.
                'valor_unitario' => $vendidas > 0 ? round(((float) $l->base_total - (float) $l->base_discount_amount + (float) $l->base_tax_amount) / $vendidas, 4) : 0.0,
            ];
        })->filter(fn ($l) => $l['devolvible'] > 0 || $l['entregadas'] > 0)
            ->sortByDesc(fn ($l) => ($l['fecha_entrega'] ?? '').sprintf('%012d', $l['order_item_id']))->values();
    }

    /**
     * Unidades de cada linea comprometidas en posventas vivas: lo ya recibido cuenta por lo RECIBIDO (los faltantes se liberan); lo que
     * aun espera cuenta por lo solicitado.
     *
     * @param  list<int>  $itemIds
     * @return array<int, int>
     */
    public function comprometidas(array $itemIds, bool $lecturaActual = false): array
    {
        if ($itemIds === [] || ! self::disponible()) {
            return [];
        }

        $consulta = DB::table('bylopez_lg_posventa_lineas as l')->join('bylopez_lg_posventas as p', 'p.id', '=', 'l.posventa_id')
            ->whereIn('l.order_item_id', $itemIds)->whereIn('p.estado', EstadoPosventa::vivos())
            ->groupBy('l.order_item_id')
            ->selectRaw("l.order_item_id AS id, SUM(CASE WHEN p.estado IN ('recibida', 'completada') THEN COALESCE(l.recibidas, l.cantidad) ELSE l.cantidad END) AS q");

        $salida = [];

        foreach (($lecturaActual ? $consulta->sharedLock() : $consulta)->get() as $f) {
            $salida[(int) $f->id] = (int) $f->q;
        }

        return $salida;
    }

    /**
     * Historial (bandeja principal).
     *
     * @param  array{q?: ?string, estado?: ?string, tipo?: ?string, fiscal?: ?string}  $filtros
     */
    public function listar(array $filtros, int $pagina = 1, int $porPagina = 20): LengthAwarePaginator
    {
        $q = trim((string) ($filtros['q'] ?? ''));

        $consulta = DB::table('bylopez_lg_posventas as p')
            ->join('customers as c', 'c.id', '=', 'p.customer_id')
            ->when($q !== '', function ($w) use ($q) {
                $like = '%'.str_replace(['%', '_'], ['\\%', '\\_'], $q).'%';
                $w->where(fn ($x) => $x->whereRaw("CONCAT_WS(' ', c.first_name, c.last_name) LIKE ?", [$like])->orWhere('c.phone', 'like', $like)
                    ->orWhereExists(fn ($e) => $e->select(DB::raw(1))->from('bylopez_lg_posventa_lineas as l')->join('orders as o', 'o.id', '=', 'l.order_id')
                        ->whereColumn('l.posventa_id', 'p.id')->where('o.increment_id', 'like', $like)));
            })
            ->when(! empty($filtros['estado']), fn ($w) => $w->where('p.estado', $filtros['estado']))
            ->when(! empty($filtros['tipo']), fn ($w) => $w->where('p.tipo', $filtros['tipo']))
            ->when(! empty($filtros['fiscal']), fn ($w) => $w->where('p.revision_fiscal', $filtros['fiscal']))
            ->orderByDesc('p.id');

        $pagina = $consulta->selectRaw("p.*, TRIM(CONCAT_WS(' ', c.first_name, c.last_name)) AS cliente_nombre")->paginate($porPagina, ['*'], 'page', $pagina);
        $ids = $pagina->getCollection()->pluck('id')->all();

        $pedidos = DB::table('bylopez_lg_posventa_lineas as l')->join('orders as o', 'o.id', '=', 'l.order_id')->whereIn('l.posventa_id', $ids)
            ->get(['l.posventa_id', 'o.increment_id'])->groupBy('posventa_id')->map(fn ($g) => $g->pluck('increment_id')->unique()->values()->all());
        $valores = DB::table('bylopez_lg_posventa_lineas')->whereIn('posventa_id', $ids)->groupBy('posventa_id')
            ->selectRaw('posventa_id, SUM(cantidad) AS unidades, SUM(COALESCE(valor_devuelto, cantidad * valor_unitario)) AS valor')->get()->keyBy('posventa_id');

        $pagina->setCollection($pagina->getCollection()->map(function ($p) use ($pedidos, $valores) {
            $p->financiero = $p->financiero ? json_decode($p->financiero, true) : null;
            $p->pedidos = $pedidos[$p->id] ?? [];
            $p->unidades = (int) ($valores[$p->id]->unidades ?? 0);
            $p->valor = round((float) ($valores[$p->id]->valor ?? 0), 2);

            return $p;
        }));

        return $pagina;
    }

    /**
     * Posventa completa con sus lineas, salidas, eventos y el pedido de cambio.
     *
     * @return array<string, mixed>|null
     */
    public function detalle(int $id): ?array
    {
        $p = Posventa::query()->with(['lineas', 'salidas', 'eventos'])->find($id);

        if ($p === null) {
            return null;
        }

        $cliente = DB::table('customers')->where('id', $p->customer_id)->first(['first_name', 'last_name', 'phone', 'email']);
        $etiquetas = DB::table('products')->whereIn('id', $p->lineas->pluck('product_id')->merge($p->salidas->pluck('product_id'))->all())->pluck('sku', 'id');
        $pedidos = DB::table('orders')->whereIn('id', $p->lineas->pluck('order_id')->push($p->order_cambio_id)->filter()->all())->pluck('increment_id', 'id');

        return [
            'id' => (int) $p->id,
            'tipo' => $p->tipo,
            'categoria' => $p->categoria->value,
            'estado' => $p->estado->value,
            'canal' => $p->canal,
            'cliente' => ['id' => (int) $p->customer_id, 'nombre' => trim(($cliente->first_name ?? '').' '.($cliente->last_name ?? '')), 'telefono' => $cliente->phone ?? null],
            'motivo' => $p->motivo,
            'observacion' => $p->observacion,
            'fuera_de_plazo' => (bool) $p->fuera_de_plazo,
            'requiere_aprobacion' => (bool) $p->requiere_aprobacion,
            'revision_fiscal' => $p->revision_fiscal,
            'nota_fiscal' => $p->nota_fiscal,
            'pagador_flete' => $p->pagador_flete,
            'order_cambio_id' => $p->order_cambio_id,
            'pedido_cambio' => $p->order_cambio_id ? ($pedidos[$p->order_cambio_id] ?? null) : null,
            'actor' => $p->actor_name_snapshot,
            'fecha_solicitud' => $p->fecha_solicitud?->toDateString(),
            'fecha_recepcion' => $p->fecha_recepcion?->toDateString(),
            'recibida_por' => $p->recibida_por_name_snapshot,
            'financiero' => $p->financiero,
            'lineas' => $p->lineas->map(fn ($l) => [
                'id' => (int) $l->id, 'order_item_id' => (int) $l->order_item_id, 'pedido' => $pedidos[$l->order_id] ?? null, 'sku' => $etiquetas[$l->product_id] ?? null,
                'cantidad' => (int) $l->cantidad, 'recibidas' => $l->recibidas, 'aptas' => $l->aptas, 'novedad' => $l->novedad,
                'valor_unitario' => (float) $l->valor_unitario, 'valor_devuelto' => $l->valor_devuelto === null ? null : (float) $l->valor_devuelto,
                'reingreso_estado' => $l->reingreso_estado, 'motivo_codigo' => $l->motivo_codigo,
            ])->values()->all(),
            'salidas' => $p->salidas->map(fn ($s) => [
                'product_id' => (int) $s->product_id, 'sku' => $etiquetas[$s->product_id] ?? null, 'cantidad' => (int) $s->cantidad, 'precio_unitario' => (float) $s->precio_unitario,
            ])->values()->all(),
            'eventos' => $p->eventos->map(fn ($e) => ['tipo' => $e->tipo, 'detalle' => $e->detalle, 'actor' => $e->actor_name_snapshot, 'en' => $e->created_at?->toDateTimeString()])->values()->all(),
        ];
    }

    /**
     * Colores disponibles en la MISMA linea de una variante, para el cambio. Los productos son «tipo + color + genero»
     * (p. ej. «Camiseta Piel Durazno Rojo Hombre»), un configurable por color: la linea es el nombre sin el color. La talla
     * es lo que la variante agrega al nombre del producto. Si el nombre no sigue ese patron, no se ofrecen colores
     * (queda la busqueda por SKU o nombre).
     *
     * @return array{talla: string, colores: list<array{padre_id: int, color: string, stock: int, actual: bool}>}
     */
    public function coloresDeLaLinea(int $productId): array
    {
        $vacio = ['talla' => '', 'colores' => []];
        $padreId = (int) DB::table('products')->where('id', $productId)->value('parent_id');

        if ($padreId <= 0) {
            return $vacio;
        }

        $canal = core()->getCurrentChannelCode();
        $nombre = fn (int $id): string => (string) DB::table('product_flat')->where('product_id', $id)->where('locale', 'es')->where('channel', $canal)->value('name');
        $nombrePadre = $nombre($padreId);
        $color = $this->coloresDePadres([$padreId])[$padreId] ?? '';
        $pos = $color === '' ? false : mb_strrpos($nombrePadre, $color);

        if ($pos === false) {
            return $vacio;
        }

        $antes = mb_substr($nombrePadre, 0, $pos);
        $despues = mb_substr($nombrePadre, $pos + mb_strlen($color));

        $candidatos = DB::table('products as p')
            ->join('product_flat as f', fn ($j) => $j->on('f.product_id', '=', 'p.id')->where('f.locale', 'es')->where('f.channel', $canal))
            ->where('p.type', 'configurable')->where('f.status', 1)
            ->where('f.name', 'like', addcslashes($antes, '%_').'%'.addcslashes($despues, '%_'))
            ->pluck('f.name', 'p.id');

        $colores = $this->coloresDePadres($candidatos->keys()->all());
        $stock = DB::table('products as h')->join('product_inventory_indices as i', 'i.product_id', '=', 'h.id')
            ->where('i.channel_id', core()->getCurrentChannel()->id)->whereIn('h.parent_id', $candidatos->keys()->all())
            ->groupBy('h.parent_id')->selectRaw('h.parent_id as id, SUM(i.qty) as q')->pluck('q', 'id');

        $lista = [];

        foreach ($candidatos as $id => $n) {
            $c = $colores[$id] ?? '';

            if ($c !== '' && $n === $antes.$c.$despues) {
                $lista[] = ['padre_id' => (int) $id, 'color' => $c, 'stock' => (int) ($stock[$id] ?? 0), 'actual' => (int) $id === $padreId];
            }
        }

        // El mismo color primero (cambio de talla), luego alfabetico.
        usort($lista, fn (array $a, array $b) => [! $a['actual'], $a['color']] <=> [! $b['actual'], $b['color']]);

        return ['talla' => trim(mb_substr($nombre($productId), mb_strlen($nombrePadre))), 'colores' => $lista];
    }

    /** @return array<int, string> padre_id => etiqueta de color de sus variantes */
    private function coloresDePadres(array $padres): array
    {
        if ($padres === []) {
            return [];
        }

        return DB::table('products as h')
            ->join('product_attribute_values as v', 'v.product_id', '=', 'h.id')
            ->join('attributes as a', fn ($j) => $j->on('a.id', '=', 'v.attribute_id')->where('a.code', 'color'))
            ->join('attribute_options as o', 'o.id', '=', 'v.integer_value')
            ->leftJoin('attribute_option_translations as t', fn ($j) => $j->on('t.attribute_option_id', '=', 'o.id')->where('t.locale', 'es'))
            ->whereIn('h.parent_id', $padres)
            ->get(['h.parent_id', DB::raw('COALESCE(t.label, o.admin_name) as color')])
            ->mapWithKeys(fn ($r) => [(int) $r->parent_id => (string) $r->color])->all();
    }
}
