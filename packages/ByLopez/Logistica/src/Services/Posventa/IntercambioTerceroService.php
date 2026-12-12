<?php

namespace ByLopez\Logistica\Services\Posventa;

use ByLopez\Logistica\Contracts\MueveInventarioTercero;
use ByLopez\Logistica\Exceptions\OperacionLogisticaInvalidaException as Invalida;
use ByLopez\Logistica\Models\Intercambio;
use ByLopez\Logistica\Models\IntercambioLinea;
use ByLopez\Logistica\Support\AutorizacionLogistica;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Webkul\User\Contracts\Admin;

/**
 * Intercambio de prendas con un tercero (otro negocio): «le doy XL blanca, me da L blanca». Sin cliente, pedido ni dinero.
 *
 * - REGISTRAR aplica de una vez: cada linea que SALE descuenta stock (nunca deja negativo) y cada linea que ENTRA lo suma, todo en el
 *   libro de inventario con origen `intercambio_tercero` + id. Todo o nada (una transaccion). Idempotente por clave.
 * - ANULAR revierte cada linea con el movimiento contrario. Si lo que entro ya se vendio y no alcanza el stock, no se anula.
 * - SALDO con un tercero = unidades que salieron − unidades que entraron (solo intercambios aplicados). Positivo: el tercero nos debe
 *   prendas; negativo: le debemos. Un intercambio puede ser de una sola via (presto hoy, me devuelve otro dia).
 */
class IntercambioTerceroService
{
    public const POR_PAGINA = 20;

    public function __construct(
        protected MueveInventarioTercero $inventario,
        protected AutorizacionLogistica $autorizacion,
    ) {}

    public static function disponible(): bool
    {
        return Schema::hasTable('bylopez_lg_intercambios') && Schema::hasTable('bylopez_lg_intercambio_lineas');
    }

    /**
     * @param  array{tercero: string, contacto?: ?string, bodega?: ?int, nota?: ?string, sale: list<array{product_id: int, cantidad: int}>, entra: list<array{product_id: int, cantidad: int}>, clave: string}  $datos
     */
    public function registrar(array $datos, Admin $actor): Intercambio
    {
        $this->exigir($actor, AutorizacionLogistica::PERMISO_POSVENTA_INTERCAMBIAR);

        $tercero = trim(preg_replace('/\s+/u', ' ', (string) ($datos['tercero'] ?? '')) ?? '');
        $clave = trim((string) ($datos['clave'] ?? ''));

        if (mb_strlen($tercero) < 2 || mb_strlen($tercero) > 120) {
            throw new Invalida(Invalida::INTERCAMBIO_TERCERO_REQUERIDO);
        }

        if (strlen($clave) < 16 || strlen($clave) > 100) {
            throw new Invalida(Invalida::IDEMPOTENCIA_INVALIDA);
        }

        $sale = $this->consolidar($datos['sale'] ?? []);
        $entra = $this->consolidar($datos['entra'] ?? []);

        if ($sale === [] && $entra === []) {
            throw new Invalida(Invalida::INTERCAMBIO_SIN_LINEAS);
        }

        $this->exigirVariantesFisicas(array_merge(array_keys($sale), array_keys($entra)));
        $bodega = $this->bodega($datos['bodega'] ?? null);

        return DB::transaction(function () use ($datos, $actor, $tercero, $clave, $sale, $entra, $bodega) {
            if ($existente = Intercambio::query()->where('idempotency_key', $clave)->lockForUpdate()->first()) {
                return $existente->load('lineas');
            }

            $intercambio = Intercambio::query()->create([
                'tercero_nombre' => $tercero,
                'tercero_clave' => Intercambio::clave($tercero),
                'tercero_contacto' => ($c = trim((string) ($datos['contacto'] ?? ''))) !== '' ? mb_substr($c, 0, 120) : null,
                'inventory_source_id' => $bodega,
                'estado' => Intercambio::APLICADO,
                'nota' => ($n = trim((string) ($datos['nota'] ?? ''))) !== '' ? mb_substr($n, 0, 500) : null,
                'fecha' => now()->toDateString(),
                'actor_admin_id' => (int) $actor->id,
                'actor_name_snapshot' => (string) $actor->name,
                'idempotency_key' => $clave,
            ]);

            $motivo = 'Intercambio #'.$intercambio->id.' con '.$tercero;

            // Primero lo que SALE: si falta stock, nada queda a medias (la transaccion revierte todo).
            foreach ([IntercambioLinea::SALE => $sale, IntercambioLinea::ENTRA => $entra] as $direccion => $lineas) {
                foreach ($lineas as $productId => $cantidad) {
                    $linea = IntercambioLinea::query()->create([
                        'intercambio_id' => $intercambio->id, 'direccion' => $direccion, 'product_id' => $productId, 'cantidad' => $cantidad,
                    ]);
                    $metodo = $direccion === IntercambioLinea::SALE ? 'sacar' : 'entrar';
                    $mov = $this->inventario->{$metodo}($actor, $productId, $bodega, $cantidad, $motivo, (int) $intercambio->id, 'intercambio:'.$intercambio->id.':'.$linea->id);
                    $linea->update(['movimiento_inventario_id' => $mov['movimiento_id']]);
                }
            }

            return $intercambio->load('lineas');
        });
    }

    public function anular(int $intercambioId, string $motivo, Admin $actor): Intercambio
    {
        $this->exigir($actor, AutorizacionLogistica::PERMISO_POSVENTA_ANULAR);
        $motivo = trim($motivo);

        if (mb_strlen($motivo) < 3) {
            throw new Invalida(Invalida::MOTIVO_REQUERIDO);
        }

        return DB::transaction(function () use ($intercambioId, $motivo, $actor) {
            $intercambio = Intercambio::query()->lockForUpdate()->find($intercambioId);

            if (! $intercambio) {
                throw new Invalida(Invalida::INTERCAMBIO_INEXISTENTE);
            }

            if ($intercambio->estado !== Intercambio::APLICADO) {
                throw new Invalida(Invalida::INTERCAMBIO_NO_ANULABLE);
            }

            $texto = 'Anulación del intercambio #'.$intercambio->id.' con '.$intercambio->tercero_nombre.': '.mb_substr($motivo, 0, 200);

            // Primero se saca lo que ENTRO (puede no alcanzar si ya se vendio): asi se falla antes de devolver nada.
            foreach ($intercambio->lineas()->orderByRaw("direccion = 'sale'")->orderBy('id')->get() as $linea) {
                $metodo = $linea->direccion === IntercambioLinea::ENTRA ? 'sacar' : 'entrar';
                $mov = $this->inventario->{$metodo}($actor, $linea->product_id, (int) $intercambio->inventory_source_id, $linea->cantidad, $texto, (int) $intercambio->id, 'intercambio:'.$intercambio->id.':rev:'.$linea->id);
                $linea->update(['movimiento_reverso_id' => $mov['movimiento_id']]);
            }

            $intercambio->update([
                'estado' => Intercambio::ANULADO,
                'motivo_anulacion' => mb_substr($motivo, 0, 500),
                'anulada_por_admin_id' => (int) $actor->id,
                'anulada_por_name_snapshot' => (string) $actor->name,
                'anulada_en' => now(),
            ]);

            return $intercambio->load('lineas');
        });
    }

    /** Listado con sus lineas (sku, nombre) para la bandeja. */
    public function listar(array $filtros, int $pagina = 1): LengthAwarePaginator
    {
        $consulta = Intercambio::query()->with('lineas')->orderByDesc('id');

        if (($q = trim((string) ($filtros['tercero'] ?? ''))) !== '') {
            $consulta->where('tercero_clave', 'like', '%'.str_replace(['%', '_'], '', Intercambio::clave($q)).'%');
        }

        if (in_array($filtros['estado'] ?? '', [Intercambio::APLICADO, Intercambio::ANULADO], true)) {
            $consulta->where('estado', $filtros['estado']);
        }

        $pagina = $consulta->paginate(self::POR_PAGINA, ['*'], 'page', max(1, $pagina));
        $productos = $this->productos($pagina->getCollection()->flatMap(fn ($i) => $i->lineas->pluck('product_id'))->unique()->all());

        $pagina->getCollection()->each(function (Intercambio $i) use ($productos) {
            $i->setAttribute('detalle', $i->lineas->map(fn ($l) => [
                'direccion' => $l->direccion, 'cantidad' => $l->cantidad,
                'sku' => $productos[$l->product_id]['sku'] ?? '#'.$l->product_id,
                'nombre' => $productos[$l->product_id]['nombre'] ?? '',
            ])->values()->all());
        });

        return $pagina;
    }

    /**
     * Saldo de prendas por tercero (solo aplicados): salieron − entraron. Positivo = nos debe; negativo = le debemos.
     *
     * @return list<array{tercero: string, clave: string, intercambios: int, salieron: int, entraron: int, saldo: int, ultimo: string}>
     */
    public function saldos(): array
    {
        return DB::table('bylopez_lg_intercambios as i')
            ->join('bylopez_lg_intercambio_lineas as l', 'l.intercambio_id', '=', 'i.id')
            ->where('i.estado', Intercambio::APLICADO)
            ->groupBy('i.tercero_clave')
            ->selectRaw("i.tercero_clave as clave, MAX(i.tercero_nombre) as tercero, COUNT(DISTINCT i.id) as intercambios,
                SUM(CASE WHEN l.direccion = 'sale' THEN l.cantidad ELSE 0 END) as salieron,
                SUM(CASE WHEN l.direccion = 'entra' THEN l.cantidad ELSE 0 END) as entraron, MAX(i.fecha) as ultimo")
            ->orderByDesc('ultimo')
            ->get()
            ->map(fn ($r) => [
                'tercero' => (string) $r->tercero, 'clave' => (string) $r->clave, 'intercambios' => (int) $r->intercambios,
                'salieron' => (int) $r->salieron, 'entraron' => (int) $r->entraron,
                'saldo' => (int) $r->salieron - (int) $r->entraron, 'ultimo' => (string) $r->ultimo,
            ])->all();
    }

    /** Nombres ya usados (para autocompletar y no escribir el mismo tercero de dos formas). @return list<string> */
    public function terceros(): array
    {
        return DB::table('bylopez_lg_intercambios')->groupBy('tercero_clave')->selectRaw('MAX(tercero_nombre) as n')->orderBy('n')->pluck('n')->all();
    }

    /**
     * Variantes fisicas por SKU o nombre, con su stock en la bodega.
     *
     * @return list<array{product_id: int, sku: string, nombre: string, stock: int}>
     */
    public function buscarVariantes(string $q, ?int $bodega = null): array
    {
        $q = trim($q);

        if (mb_strlen($q) < 2) {
            return [];
        }

        $bodega = $this->bodega($bodega);
        $termino = '%'.str_replace(['%', '_'], '', $q).'%';

        return DB::table('products as p')
            ->join('product_flat as f', fn ($j) => $j->on('f.product_id', '=', 'p.id')->where('f.locale', app()->getLocale())->where('f.channel', core()->getCurrentChannelCode()))
            ->leftJoin('product_inventories as pi', fn ($j) => $j->on('pi.product_id', '=', 'p.id')->where('pi.inventory_source_id', $bodega))
            ->where('p.type', 'simple')
            ->where(fn ($w) => $w->where('p.sku', 'like', $termino)->orWhere('f.name', 'like', $termino))
            ->orderBy('p.sku')->limit(30)
            ->get(['p.id', 'p.sku', 'f.name', 'pi.qty'])
            ->map(fn ($r) => ['product_id' => (int) $r->id, 'sku' => (string) $r->sku, 'nombre' => (string) $r->name, 'stock' => (int) ($r->qty ?? 0)])
            ->all();
    }

    /** @return list<array{id: int, nombre: string}> */
    public function bodegas(): array
    {
        return DB::table('inventory_sources')->where('status', 1)->orderBy('id')->get(['id', 'name'])
            ->map(fn ($b) => ['id' => (int) $b->id, 'nombre' => (string) $b->name])->all();
    }

    /** @return array<int, array{sku: string, nombre: string}> */
    public function productos(array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        return DB::table('products as p')
            ->leftJoin('product_flat as f', fn ($j) => $j->on('f.product_id', '=', 'p.id')->where('f.locale', app()->getLocale())->where('f.channel', core()->getCurrentChannelCode()))
            ->whereIn('p.id', $ids)->get(['p.id', 'p.sku', 'f.name'])
            ->mapWithKeys(fn ($r) => [(int) $r->id => ['sku' => (string) $r->sku, 'nombre' => (string) ($r->name ?? '')]])->all();
    }

    /** Suma lineas repetidas de la misma variante; descarta cantidades no positivas. @return array<int, int> product_id => cantidad */
    private function consolidar(array $lineas): array
    {
        $salida = [];

        foreach ($lineas as $l) {
            $id = (int) ($l['product_id'] ?? 0);
            $cantidad = (int) ($l['cantidad'] ?? 0);

            if ($id <= 0 || $cantidad <= 0 || $cantidad > 10000) {
                throw new Invalida(Invalida::CANTIDAD_INVALIDA, ['product_id' => $id]);
            }

            $salida[$id] = ($salida[$id] ?? 0) + $cantidad;
        }

        return $salida;
    }

    private function exigirVariantesFisicas(array $ids): void
    {
        $fisicas = DB::table('products')->whereIn('id', array_unique($ids))->where('type', 'simple')->count();

        if ($fisicas !== count(array_unique($ids))) {
            throw new Invalida(Invalida::INTERCAMBIO_VARIANTE_INVALIDA);
        }
    }

    /** La bodega indicada (activa) o, si hay una sola activa, esa. Con varias y ninguna indicada: se exige elegir. */
    private function bodega(?int $bodega): int
    {
        $activas = DB::table('inventory_sources')->where('status', 1)->pluck('id')->map(fn ($id) => (int) $id)->all();

        if ($bodega !== null && $bodega > 0) {
            if (! in_array($bodega, $activas, true)) {
                throw new Invalida(Invalida::FUENTE_INVALIDA);
            }

            return $bodega;
        }

        if (count($activas) !== 1) {
            throw new Invalida(Invalida::FUENTE_INVALIDA);
        }

        return $activas[0];
    }

    private function exigir(Admin $actor, string $permiso): void
    {
        if (! $this->autorizacion->tienePermiso($actor, $permiso)) {
            throw new Invalida(Invalida::SIN_PERMISO);
        }
    }
}
