<?php

namespace ByLopez\Cargues\Support\Prueba99;

use ByLopez\Cargues\Extensiones\ProductosCamisetas\CatalogoCamisetas;
use ByLopez\Cargues\Extensiones\ProductosCamisetas\CreadorCamisetas;
use ByLopez\CorteConfeccion\Services\InventarioMovimientoService;
use ByLopez\Logistica\DataObjects\SolicitudDespacho;
use ByLopez\Logistica\Services\Despachos\DespachoService;
use ByLopez\VentasAsesor\DataObjects\DatosClienteComercial;
use ByLopez\VentasAsesor\DataObjects\DireccionComercial;
use ByLopez\VentasAsesor\DataObjects\OrigenDireccion;
use ByLopez\VentasAsesor\Enums\CanalVenta;
use ByLopez\VentasAsesor\Services\Venta\NuevaVentaService;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Webkul\User\Models\Admin;

/**
 * Prepara en PRUEBAS los pedidos SINTÉTICOS de los escenarios 99 Envíos (Cargues doc 21 §13) SOLO con los servicios oficiales de la aplicación:
 *   producto   → CreadorCamisetas (repositorios y eventos de Bagisto, como el cargue de Productos camisetas), SKU «C99P-<corrida>», sin categorías;
 *   stock      → ajuste manual del libro de inventario de CorteConfeccion (movimiento trazable, idempotente);
 *   cliente    → alta comercial de Nueva venta (nombre «C99P Escenario X <corrida>», teléfono sintético);
 *   pedido     → Nueva venta: tallas, envío nacional, contra entrega, confirmar con el total que vería el asesor;
 *   despacho   → DespachoService con guía de 99 Envíos (transportadora efectiva Inter Rapidísimo, flete al recibir), como las guías reales.
 * No registra entregas, pagos, cobros, retiros ni movimientos de cuenta: eso nace de los 4 archivos que Camilo carga a mano.
 * Nunca se ejecuta en producción (lo impide el comando).
 */
class PreparadorEscenarios99
{
    public const PREFIJO = 'C99P';

    /** Prendas por escenario (talla => unidades): totales distintos para reconocer cada caso. La E no tiene pedido. */
    public const PRENDAS = [
        'A' => ['S' => 2], 'B' => ['M' => 1], 'C' => ['L' => 1], 'D' => ['M' => 2], 'F' => ['S' => 1],
        'G' => ['L' => 1, 'S' => 1], 'H' => ['M' => 3], 'I' => ['L' => 2], 'J' => ['S' => 1, 'M' => 1],
    ];

    /** Precio por talla (pesos). */
    public const PRECIOS = ['S' => 50000, 'M' => 60000, 'L' => 70000];

    public function __construct(
        protected CreadorCamisetas $creador,
        protected CatalogoCamisetas $catalogo,
        protected InventarioMovimientoService $inventario,
        protected NuevaVentaService $ventas,
        protected DespachoService $despachos,
    ) {}

    /**
     * @return array{producto: array{padre_id: int, sku: string, variantes: array<string, int>}, guias: array<string, array{pedido: string, order_id: int, numero: string, recaudo: string, enviada: string}>, sin_pedido: string}
     */
    public function preparar(Admin $admin, string $corrida, ?callable $avance = null): array
    {
        $avance ??= fn (string $m) => null;
        auth()->guard('admin')->setUser($admin);   // el libro de inventario registra al actor autenticado

        $producto = $this->producto($corrida);
        $avance('Producto sintético '.$producto['sku'].' (variantes '.implode(', ', array_keys($producto['variantes'])).').');

        foreach ($producto['variantes'] as $talla => $varianteId) {
            $this->inventario->registrarAjusteManual([
                'product_id' => $varianteId, 'cantidad' => 40, 'tipo' => 'entrada',
                'motivo' => 'Stock SINTÉTICO de los escenarios de conciliación 99 ('.self::PREFIJO.' '.$corrida.'); no es mercancía real.',
                'idempotency_key' => 'c99p-'.$corrida.'-stock-'.$varianteId,
            ]);
        }

        $avance('Stock sintético: 40 unidades por talla (ajuste manual trazable).');
        $guias = [];

        foreach (self::PRENDAS as $letra => $prendas) {
            $guias[$letra] = $this->pedidoDespachado($admin, $corrida, $letra, $producto, $prendas);
            $avance("Escenario {$letra}: pedido {$guias[$letra]['pedido']} · guía {$guias[$letra]['numero']} · R $ ".number_format((float) $guias[$letra]['recaudo'], 0, ',', '.'));
        }

        return ['producto' => $producto, 'guias' => $guias, 'sin_pedido' => $this->numeroGuiaLibre()];
    }

    /** @return array{padre_id: int, sku: string, variantes: array<string, int>} */
    protected function producto(string $corrida): array
    {
        $sku = self::PREFIJO.'-'.$corrida;

        if (DB::table('products')->where('sku', $sku)->exists()) {
            throw new RuntimeException("Ya existe un producto con SKU {$sku}: use otra corrida.");
        }

        $publico = (array) config('cargues.productos_camisetas.publicos.hombre');
        $attr = (array) config('cargues.productos_camisetas.atributos');
        $familiaId = (int) (DB::table('attribute_families')->where('code', $publico['familia'])->value('id') ?? throw new RuntimeException('No existe la familia '.$publico['familia'].'.'));
        $color = (int) (DB::table('attribute_options')->where('attribute_id', $this->catalogo->atributo($attr['color'])->id)->orderBy('id')->value('id') ?? throw new RuntimeException('El atributo color no tiene opciones.'));
        $tallaAttr = (int) $this->catalogo->atributo($attr['talla'])->id;
        $descripcion = 'Producto SINTÉTICO para validar la conciliación 99 Envíos en pruebas. No es mercancía real.';

        return DB::transaction(function () use ($sku, $familiaId, $color, $attr, $tallaAttr, $descripcion) {
            $padreId = $this->creador->crearPadre([
                'sku' => $sku, 'nombre' => 'C99P Prueba sintética '.$sku, 'familia_id' => $familiaId, 'activo' => true, 'categorias' => [],
                'atributos' => [], 'eje_talla' => $attr['talla'], 'descripcion_corta' => $descripcion, 'descripcion' => $descripcion,
            ]);
            $variantes = [];

            foreach (self::PRECIOS as $talla => $precio) {
                $opcion = (int) (DB::table('attribute_options')->where('attribute_id', $tallaAttr)->where('admin_name', $talla)->orderBy('id')->value('id')
                    ?? throw new RuntimeException("No existe la talla {$talla}."));
                $variantes[$talla] = $this->creador->crearVariante($padreId, $familiaId, [
                    'sku' => $sku.'-'.$talla, 'nombre' => 'C99P Prueba sintética '.$talla, 'precio' => (float) $precio, 'costo' => 1.0, 'peso' => '0.3',
                    'activo' => true, 'color' => $color, 'talla' => $opcion, 'eje_talla' => $attr['talla'], 'atributos' => [], 'categorias' => [],
                    'descripcion_corta' => $descripcion, 'descripcion' => $descripcion,
                ]);
            }

            $this->creador->reindexar($padreId);

            return ['padre_id' => $padreId, 'sku' => $sku, 'variantes' => $variantes];
        });
    }

    /** @return array{pedido: string, order_id: int, numero: string, recaudo: string, enviada: string} */
    protected function pedidoDespachado(Admin $admin, string $corrida, string $letra, array $producto, array $prendas): array
    {
        $telefono = '300'.substr(str_pad((string) crc32($corrida.$letra), 10, '0', STR_PAD_LEFT), -7);
        $grupo = (int) (DB::table('customer_groups')->where('code', 'general')->value('id') ?? DB::table('customer_groups')->orderBy('id')->value('id'));
        $estado = $this->ventas->iniciarConClienteNuevo(new DatosClienteComercial('C99P Escenario '.$letra, 'Prueba '.$corrida, $telefono, $grupo),
            $admin, CanalVenta::WHATSAPP, 'c99p-'.$corrida.'-'.$letra);
        $borradorId = (int) $estado->borrador->id;
        $cantidades = [];

        foreach ($prendas as $talla => $unidades) {
            $cantidades[$producto['variantes'][$talla]] = $unidades;
        }

        $this->ventas->aplicarTallas($borradorId, $producto['padre_id'], $cantidades, $admin);
        $direccion = OrigenDireccion::puntual(new DireccionComercial(nombre: 'C99P Escenario '.$letra, apellido: 'Prueba '.$corrida, lineas: ['Calle Sintética 99 # 9-9'],
            ciudad: 'Tunja', departamento: 'BOY', pais: 'CO', codigoPostal: null, telefono: $telefono, email: null));
        $this->ventas->entregaRapida($borradorId, $admin, $direccion, 'envio_nacional', $direccion);
        $estado = $this->ventas->seleccionarPago($borradorId, 'cashondelivery', $admin);

        if ($estado->totalEsperado === null) {
            throw new RuntimeException("Escenario {$letra}: la venta no quedó confirmable (".implode(', ', $estado->motivosNoConfirmable).').');
        }

        $venta = $this->ventas->confirmar($borradorId, $admin, $estado->totalEsperado);
        $numero = $this->numeroGuiaLibre();
        $this->despachos->despachar($admin, new SolicitudDespacho(
            orderId: $venta->orderId, idempotencyKey: 'c99p-'.$corrida.'-desp-'.$letra, transportadora: 'INTER_RAPIDISIMO', numeroGuia: $numero,
            origenGuia: '99envios', fletePagador: 'cliente_al_recibir', observacion: 'Despacho SINTÉTICO de escenarios C99P '.$corrida.' (escenario '.$letra.').',
        ));
        $guia = DB::table('bylopez_lg_guias')->where('order_id', $venta->orderId)->where('numero_guia', $numero)->first(['recaudo_esperado', 'created_at'])
            ?? throw new RuntimeException("Escenario {$letra}: el despacho no dejó la guía {$numero}.");

        if ((float) $guia->recaudo_esperado <= 0) {
            throw new RuntimeException("Escenario {$letra}: la guía {$numero} no tiene recaudo esperado (¿contra entrega?).");
        }

        return ['pedido' => $venta->incrementId, 'order_id' => $venta->orderId, 'numero' => $numero, 'recaudo' => (string) $guia->recaudo_esperado, 'enviada' => (string) $guia->created_at];
    }

    /** Número de guía de 12 dígitos con el prefijo «2499» que no existe en ByLopez (las reales de 99 empiezan por 2400). */
    protected function numeroGuiaLibre(): string
    {
        do {
            $n = '2499'.str_pad((string) random_int(0, 99999999), 8, '0', STR_PAD_LEFT);
        } while (DB::table('bylopez_lg_guias')->where('numero_guia', $n)->exists());

        return $n;
    }
}
