<?php

namespace ByLopez\Logistica\Support\Posventa;

use ByLopez\Logistica\Contracts\PedidoDeCambio;
use ByLopez\Logistica\Exceptions\OperacionLogisticaInvalidaException as Invalida;
use ByLopez\Logistica\Support\PuntosRecogida;
use ByLopez\VentasAsesor\DataObjects\DireccionComercial;
use ByLopez\VentasAsesor\DataObjects\OrigenDireccion;
use ByLopez\VentasAsesor\DataObjects\SeleccionPropiedadComercial;
use ByLopez\VentasAsesor\Enums\CanalVenta;
use ByLopez\VentasAsesor\Enums\EstadoBorradorVenta;
use ByLopez\VentasAsesor\Enums\MecanismoCreacion;
use ByLopez\VentasAsesor\Enums\TipoOperacionPedido;
use ByLopez\VentasAsesor\Models\BorradorVenta;
use ByLopez\VentasAsesor\Services\Venta\BorradorVentaService;
use ByLopez\VentasAsesor\Services\Venta\CatalogoVentaService;
use ByLopez\VentasAsesor\Services\Venta\ConfirmarVentaService;
use ByLopez\VentasAsesor\Services\Venta\EntregaBorradorService;
use ByLopez\VentasAsesor\Services\Venta\LineasBorradorService;
use ByLopez\VentasAsesor\Services\Venta\PagoBorradorService;
use ByLopez\VentasAsesor\Services\Venta\SolicitudBorradorService;
use Illuminate\Support\Facades\DB;
use Webkul\Checkout\Models\CartProxy;
use Webkul\User\Contracts\Admin;

/**
 * Adaptador de `PedidoDeCambio` al modulo de ventas (VentasAsesor). Junto a los demas adaptadores es el UNICO archivo de Logistica que
 * conoce la cadena de Nueva venta para el cambio. No reimplementa nada: usa el catalogo para precio y stock, y los servicios del
 * borrador para crear el pedido (la venta es de empresa, canal tienda fisica, entrega por recogida).
 *
 * Es el actor real quien debe tener los permisos de ventas (`ventas_asesor.pedidos.create` y `...tipo_operacion`): no se eleva
 * ningun privilegio. Quien solo tiene Bodega registra y recibe la devolucion; un usuario con esos permisos completa el cambio.
 */
class PedidoDeCambioViaVentas implements PedidoDeCambio
{
    public function __construct(
        protected CatalogoVentaService $catalogo,
        protected BorradorVentaService $borradores,
        protected SolicitudBorradorService $solicitudes,
        protected LineasBorradorService $lineas,
        protected EntregaBorradorService $entregas,
        protected PagoBorradorService $pagos,
        protected ConfirmarVentaService $confirmar,
    ) {}

    public function variante(int $customerId, int $productId, int $cantidad = 1): array
    {
        $padreId = $this->padreDe($productId);
        $v = $this->catalogo->variante($padreId, $productId, $customerId, $cantidad);

        return [
            'product_id' => (int) $v->productId, 'padre_id' => (int) $v->padreId, 'sku' => $v->sku, 'nombre' => $v->nombre, 'activa' => $v->activa,
            'gestiona_stock' => $v->gestionaStock, 'stock_vendible' => (int) $v->stockVendible, 'precio_unitario' => $v->precioUnitario,
            // Etiquetas de las opciones reales (color, talla...) para mostrarlas y para el atajo «mismo color».
            'opciones' => collect($v->opciones)->map(fn ($o) => (string) ($o['etiqueta'] ?? ''))->all(),
            'grupo_id' => DB::table('customers')->where('id', $customerId)->value('customer_group_id'),
        ];
    }

    public function crear(Admin $actor, int $customerId, array $lineas, string $clave): array
    {
        $referencia = mb_substr('posventa:'.$clave, 0, 191);
        $existente = BorradorVenta::query()->where('mecanismo_creacion', MecanismoCreacion::VENTAS_ASESOR->value)->where('external_reference', $referencia)->first();

        // Reintento tras un fallo posterior a la confirmacion: el pedido ya existe, no se crea otro.
        if ($existente !== null && $existente->estado === EstadoBorradorVenta::CONFIRMADO && $existente->order_id !== null) {
            return $this->resultado((int) $existente->order_id, true);
        }

        $borrador = $existente ?? $this->borradores->crear($customerId, $actor, CanalVenta::TIENDA_FISICA, MecanismoCreacion::VENTAS_ASESOR, $referencia);

        // Lineas (solo si el carrito aun esta vacio: un reintento sobre un borrador a medias no duplica unidades).
        if (! $this->tieneLineas($borrador)) {
            foreach ($lineas as $productId => $cantidad) {
                $padreId = $this->padreDe((int) $productId);
                $this->solicitudes->crear($borrador->id, $padreId, (int) $productId, (int) $cantidad, $actor);
                $this->lineas->agregar($borrador->id, $padreId, (int) $productId, (int) $cantidad, $actor);
            }
        }

        $this->entregas->establecerFacturacion($borrador->id, $this->direccionDe($customerId), $actor);
        $this->entregas->establecerEnvio($borrador->id, OrigenDireccion::puntoRecogida(), $actor);
        $this->entregas->seleccionarMetodo($borrador->id, PuntosRecogida::METODO, $actor);
        $this->pagos->seleccionar($borrador->id, 'moneytransfer', $actor);

        $total = round((float) CartProxy::modelClass()::query()->whereKey($borrador->fresh()->cart_id)->value('grand_total'), 2);
        $r = $this->confirmar->confirmar($borrador->id, $actor, $total, SeleccionPropiedadComercial::ventaDeEmpresa(), TipoOperacionPedido::CAMBIO);

        return $this->resultado((int) $r->orderId, $r->yaExistia ?? false);
    }

    private function tieneLineas(BorradorVenta $borrador): bool
    {
        return $borrador->cart_id !== null && DB::table('cart_items')->where('cart_id', $borrador->cart_id)->exists();
    }

    /** Un simple con padre pertenece a su configurable; un simple suelto es su propio «padre» (como en el catalogo de venta). */
    private function padreDe(int $productId): int
    {
        $p = DB::table('products')->where('id', $productId)->first(['id', 'parent_id']);

        if ($p === null) {
            throw new Invalida(Invalida::POSVENTA_SALIDA_INVALIDA, ['product_id' => $productId, 'motivo' => 'producto_inexistente']);
        }

        return (int) ($p->parent_id ?: $p->id);
    }

    /** Facturacion: la direccion guardada del cliente o, si no tiene, la de facturacion de su ultimo pedido. */
    private function direccionDe(int $customerId): OrigenDireccion
    {
        $guardada = DB::table('addresses')->where('customer_id', $customerId)->where('address_type', 'customer')->orderByDesc('default_address')->orderByDesc('id')->value('id');

        if ($guardada !== null) {
            return OrigenDireccion::guardada((int) $guardada);
        }

        $a = DB::table('addresses as a')->join('orders as o', 'o.id', '=', 'a.order_id')
            ->where('o.customer_id', $customerId)->where('a.address_type', 'order_billing')->orderByDesc('o.id')->first(['a.*']);

        if ($a === null) {
            throw new Invalida(Invalida::POSVENTA_PEDIDO_NO_APLICA, ['motivo' => 'cliente_sin_direccion']);
        }

        $telefono = (string) ($a->phone ?: DB::table('customers')->where('id', $customerId)->value('phone'));

        return OrigenDireccion::puntual(new DireccionComercial(
            nombre: (string) $a->first_name, apellido: (string) $a->last_name,
            lineas: array_values(array_filter(array_map('trim', preg_split('/\R/', (string) $a->address) ?: []))) ?: ['Sin direccion'],
            ciudad: (string) $a->city, departamento: (string) $a->state, pais: strtolower((string) ($a->country ?: 'CO')),
            codigoPostal: $a->postcode ?: null, telefono: $telefono, email: $a->email ?: null,
        ));
    }

    /** @return array{order_id: int, increment_id: string, total: float, existia: bool} */
    private function resultado(int $orderId, bool $existia): array
    {
        $o = DB::table('orders')->where('id', $orderId)->first(['increment_id', 'base_grand_total']);

        return ['order_id' => $orderId, 'increment_id' => (string) $o->increment_id, 'total' => round((float) $o->base_grand_total, 2), 'existia' => $existia];
    }
}
