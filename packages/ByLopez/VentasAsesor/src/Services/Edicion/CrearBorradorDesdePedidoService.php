<?php

namespace ByLopez\VentasAsesor\Services\Edicion;

use ByLopez\VentasAsesor\DataObjects\DireccionComercial;
use ByLopez\VentasAsesor\DataObjects\OrigenDireccion;
use ByLopez\VentasAsesor\Enums\CanalVenta;
use ByLopez\VentasAsesor\Enums\MecanismoCreacion;
use ByLopez\VentasAsesor\Models\BorradorVenta;
use ByLopez\VentasAsesor\Models\PedidoEdicion;
use ByLopez\VentasAsesor\Services\Venta\BorradorVentaService;
use ByLopez\VentasAsesor\Services\Venta\EntregaBorradorService;
use ByLopez\VentasAsesor\Services\Venta\NuevaVentaService;
use ByLopez\VentasAsesor\Services\Venta\PagoBorradorService;
use ByLopez\VentasAsesor\Support\Logistica\MunicipioDesdeCatalogo;
use Illuminate\Support\Facades\DB;
use Throwable;
use Webkul\User\Contracts\Admin;

/**
 * Arma el BORRADOR de una edicion a partir del pedido original (doc 36): el mismo borrador de Nueva venta (cliente, prendas, entrega,
 * envio, domiciliario, forma de pago, canal), para que quien edita use la pantalla que ya conoce. Solo orquesta los servicios
 * existentes; no escribe tablas propias de la venta. La referencia `edicion:<id>` hace que repetir la operacion devuelva el mismo
 * borrador (idempotente).
 *
 * El pedido original NO se modifica. Los precios son los VIGENTES de hoy (como en cualquier venta nueva); la comparacion
 * (CompararEdicionService) le muestra a quien edita si alguno cambio.
 */
class CrearBorradorDesdePedidoService
{
    public function __construct(
        protected BorradorVentaService $borradores,
        protected NuevaVentaService $nuevaVenta,
        protected EntregaBorradorService $entregas,
        protected PagoBorradorService $pagos,
        protected MunicipioDesdeCatalogo $municipios,
    ) {}

    public function crear(Admin $actor, int $orderId, PedidoEdicion $edicion): BorradorVenta
    {
        $pedido = DB::table('orders')->where('id', $orderId)->first(['id', 'customer_id', 'shipping_method']);
        $atribucion = DB::table('bylopez_va_order_attributions')->where('order_id', $orderId)->first(['sales_channel']);
        $canal = CanalVenta::tryFrom((string) ($atribucion->sales_channel ?? '')) ?? CanalVenta::OTRO;

        if ($canal === CanalVenta::DESCONOCIDO) {
            $canal = CanalVenta::OTRO;
        }

        $borrador = $this->borradores->crear((int) $pedido->customer_id, $actor, $canal, MecanismoCreacion::VENTAS_ASESOR, 'edicion:'.$edicion->id);

        // Idempotente: si ya tiene prendas, el borrador ya se armo (reintento o doble clic).
        if (DB::table('bylopez_va_borrador_solicitudes')->where('borrador_id', $borrador->id)->exists()) {
            return $borrador->fresh();
        }

        foreach ($this->prendasDelPedido($orderId) as $productoId => $cantidadesPorVariante) {
            $this->nuevaVenta->aplicarTallas((int) $borrador->id, (int) $productoId, $cantidadesPorVariante, $actor);
        }

        $this->copiarEntrega((int) $borrador->id, $orderId, (string) $pedido->shipping_method, $actor);
        $this->copiarPago((int) $borrador->id, $orderId, $actor);

        return $borrador->fresh();
    }

    /**
     * Las prendas del pedido agrupadas por producto de venta: configurable → [variante => cantidad]; simple → [el mismo producto
     * => cantidad]. Mismas lineas que ve Mis ventas (solo lineas padre).
     *
     * @return array<int, array<int, int>>
     */
    public function prendasDelPedido(int $orderId): array
    {
        $prendas = [];

        foreach (DB::table('order_items')->where('order_id', $orderId)->whereNull('parent_id')->orderBy('id')->get(['id', 'product_id', 'type', 'qty_ordered']) as $linea) {
            $varianteId = (int) $linea->product_id;

            if ($linea->type === 'configurable') {
                $varianteId = (int) DB::table('order_items')->where('parent_id', $linea->id)->value('product_id');
            }

            if ($varianteId <= 0) {
                continue;
            }

            $prendas[(int) $linea->product_id][$varianteId] = ($prendas[(int) $linea->product_id][$varianteId] ?? 0) + (int) $linea->qty_ordered;
        }

        return $prendas;
    }

    /** Facturacion, envio y metodo del original. Recogida = la bodega; domicilio/nacional = la direccion del pedido (puntual). */
    protected function copiarEntrega(int $borradorId, int $orderId, string $metodo, Admin $actor): void
    {
        $facturacion = $this->direccionDe($orderId, 'order_billing');
        $envio = $this->direccionDe($orderId, 'order_shipping');

        if ($facturacion === null && $envio === null) {
            return;
        }

        $this->nuevaVenta->entregaRapida(
            $borradorId,
            $actor,
            str_contains($metodo, 'pickup') || $envio === null ? OrigenDireccion::puntoRecogida() : OrigenDireccion::puntual($envio),
            null,
            $facturacion ?? $envio ? OrigenDireccion::puntual($facturacion ?? $envio) : null,
        );

        // El domiciliario (domicilio local) ANTES del metodo: su tarifa depende de el.
        $transportadoraId = DB::table('bylopez_lg_preferencias_entrega')->where('order_id', $orderId)->value('transportadora_id');

        if ($transportadoraId !== null) {
            try {
                $this->nuevaVenta->elegirDomiciliario($borradorId, (int) $transportadoraId, $actor);
            } catch (Throwable) {
                // Ya no es seleccionable: el asesor lo vuelve a elegir en la pantalla (la venta lo exige para confirmar).
            }
        }

        if ($metodo !== '') {
            try {
                $this->entregas->seleccionarMetodo($borradorId, $metodo, $actor);
            } catch (Throwable) {
                // El metodo ya no esta disponible para ese destino: queda sin elegir y la pantalla lo pide.
            }
        }
    }

    protected function copiarPago(int $borradorId, int $orderId, Admin $actor): void
    {
        $metodo = (string) DB::table('order_payment')->where('order_id', $orderId)->value('method');

        if ($metodo === '') {
            return;
        }

        try {
            $this->pagos->seleccionar($borradorId, $metodo, $actor);
        } catch (Throwable) {
            // El metodo ya no se ofrece con esta entrega: queda sin elegir y la pantalla lo pide.
        }
    }

    protected function direccionDe(int $orderId, string $tipo): ?DireccionComercial
    {
        $a = DB::table('addresses')->where('order_id', $orderId)->where('address_type', $tipo)->first();

        if ($a === null) {
            return null;
        }

        $lineas = array_values(array_filter(array_map('trim', preg_split('/\R/', (string) $a->address) ?: []), fn ($l) => $l !== ''));

        return new DireccionComercial(
            nombre: (string) $a->first_name, apellido: (string) $a->last_name, lineas: $lineas === [] ? ['—'] : $lineas,
            ciudad: (string) $a->city, departamento: (string) $a->state, pais: (string) ($a->country ?: 'CO'),
            codigoPostal: $a->postcode !== null && $a->postcode !== '' ? (string) $a->postcode : null,
            telefono: (string) $a->phone, email: $a->email !== null && $a->email !== '' ? (string) $a->email : null,
            empresa: $a->company_name !== null && $a->company_name !== '' ? (string) $a->company_name : null,
            municipioCodigo: $this->municipios->municipioDeDireccion($a->city, $a->state, $a->country),
        );
    }
}
