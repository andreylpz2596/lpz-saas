<?php

namespace ByLopez\Logistica\Http\Controllers\Admin;

use ByLopez\Logistica\Contracts\GestionaCobroPedido;
use ByLopez\Logistica\Contracts\PedidoDeCambio;
use ByLopez\Logistica\DataObjects\SolicitudPosventa;
use ByLopez\Logistica\DataObjects\SolicitudRecepcionPosventa;
use ByLopez\Logistica\Exceptions\OperacionLogisticaInvalidaException as Invalida;
use ByLopez\Logistica\Http\Controllers\Concerns\ResponderOperacionesLogisticas;
use ByLopez\Logistica\Models\CatalogoDefecto;
use ByLopez\Logistica\Models\Posventa;
use ByLopez\Logistica\Services\Posventa\CompletarCambioPosventaService;
use ByLopez\Logistica\Services\Posventa\ConsultaPosventaService;
use ByLopez\Logistica\Services\Posventa\DecidirPosventaService;
use ByLopez\Logistica\Services\Posventa\PrevisualizarPosventaService;
use ByLopez\Logistica\Services\Posventa\RecibirPosventaService;
use ByLopez\Logistica\Services\Posventa\RegistrarPosventaService;
use ByLopez\Logistica\Support\AutorizacionLogistica;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Webkul\User\Contracts\Admin;

/**
 * Logistica › Posventa: devoluciones y cambios DESPUES de la entrega. Delgado a proposito: cada accion llama al servicio de dominio, que
 * valida permisos, cantidades, plazo, idempotencia y transaccion. Ocultar un boton no autoriza nada.
 */
class PosventaController extends Controller
{
    use ResponderOperacionesLogisticas;

    public function __construct(
        protected ConsultaPosventaService $consulta,
        protected AutorizacionLogistica $autorizacion,
    ) {}

    public function index(Request $request)
    {
        $filtros = [
            'q' => trim((string) $request->query('q')), 'estado' => (string) $request->query('estado'),
            'tipo' => (string) $request->query('tipo'), 'fiscal' => (string) $request->query('fiscal'),
        ];
        $actor = $this->actor();
        $disponible = ConsultaPosventaService::disponible();

        return view('logistica::admin.posventa.index', [
            'disponible' => $disponible,
            'filtros' => $filtros,
            'posventas' => $disponible ? $this->consulta->listar($filtros, max(1, (int) $request->query('page', 1)))->withQueryString()->through(fn ($p) => $p) : collect(),
            'indicadores' => $disponible ? $this->indicadores() : [],
            'permisos' => [
                'registrar' => $this->autorizacion->tienePermiso($actor, AutorizacionLogistica::PERMISO_POSVENTA_REGISTRAR),
                'aprobar' => $this->autorizacion->tienePermiso($actor, AutorizacionLogistica::PERMISO_POSVENTA_APROBAR),
                'anular' => $this->autorizacion->tienePermiso($actor, AutorizacionLogistica::PERMISO_POSVENTA_ANULAR),
            ],
            'plazo' => ConsultaPosventaService::plazoDias(),
            'motivosDefecto' => $disponible ? CatalogoDefecto::query()->where('tipo', CatalogoDefecto::MOTIVO)->where('activo', true)->orderBy('orden')->get(['codigo', 'nombre', 'requiere_detalle']) : collect(),
            'medios' => $this->medios(),
        ]);
    }

    public function clientes(Request $request): JsonResponse
    {
        return $this->envolver(fn () => ['clientes' => $this->consulta->buscarClientes((string) $request->query('q'))]);
    }

    public function devolvibles(int $cliente, Request $request): JsonResponse
    {
        return $this->envolver(fn () => [
            'plazo_dias' => ConsultaPosventaService::plazoDias(),
            'lineas' => $this->consulta->devolvibles($cliente, $request->query('q'))->filter(fn ($l) => $l['devolvible'] > 0)->values()->all(),
        ]);
    }

    /** Variantes para el cambio: hermanas del mismo producto (`padre`) o busqueda por SKU/nombre. Precio y stock vienen del catalogo de venta. */
    public function variantes(int $cliente, Request $request, PedidoDeCambio $pedidos): JsonResponse
    {
        return $this->envolver(function () use ($cliente, $request, $pedidos) {
            $this->exigir(AutorizacionLogistica::PERMISO_POSVENTA_REGISTRAR);

            // Paso 3: los colores de la MISMA linea (tipo + genero) de la prenda devuelta, y su talla.
            if ((int) $request->query('colores_de') > 0) {
                return app(ConsultaPosventaService::class)->coloresDeLaLinea((int) $request->query('colores_de'));
            }

            $padre = (int) $request->query('padre');
            $q = trim((string) $request->query('q'));

            // Atajo «mismo color, otra linea»: el color REAL (opcion del catalogo) de la prenda devuelta, buscado en las demas.
            if ($q === '' && $padre === 0 && (int) $request->query('color_de') > 0) {
                $origen = $pedidos->variante($cliente, (int) $request->query('color_de'), 1);
                $q = trim((string) ($origen['opciones']['color'] ?? ''));
            }

            $ids = DB::table('products')->where('type', 'simple')->whereNotNull('parent_id');

            if ($padre > 0) {
                $ids->where('parent_id', $padre);
            } elseif (mb_strlen($q) >= 2) {
                $like = '%'.str_replace(['%', '_'], ['\\%', '\\_'], $q).'%';
                $ids->where(fn ($w) => $w->where('sku', 'like', $like)->orWhereExists(fn ($e) => $e->select(DB::raw(1))->from('product_flat as f')
                    ->whereColumn('f.product_id', 'products.id')->where('f.locale', 'es')->where('f.name', 'like', $like)));
            } else {
                return ['variantes' => []];
            }

            $variantes = [];

            foreach ($ids->orderBy('sku')->limit(40)->pluck('id') as $id) {
                try {
                    $v = $pedidos->variante($cliente, (int) $id, 1);
                } catch (\Throwable) {
                    continue;   // variante no vendible o cliente sin grupo apto: no se ofrece
                }

                if ($v['activa'] && ($v['precio_unitario'] ?? 0) > 0) {
                    $variantes[] = $v;
                }
            }

            return ['variantes' => $variantes];
        });
    }

    public function previsualizar(Request $request, PrevisualizarPosventaService $servicio): JsonResponse
    {
        return $this->envolver(fn () => ['vista' => $servicio->previsualizar(
            $this->actor(), (int) $request->input('customer_id'), $this->enteros($request->input('lineas')), $this->enteros($request->input('salidas')),
            (string) $request->input('categoria', 'devolucion_comercial'),
        )]);
    }

    public function guardar(Request $request, RegistrarPosventaService $registrar, CompletarCambioPosventaService $completar): JsonResponse
    {
        return $this->envolver(function () use ($request, $registrar, $completar) {
            $r = $registrar->registrar($this->actor(), new SolicitudPosventa(
                customerId: (int) $request->input('customer_id'), tipo: (string) $request->input('tipo'), categoria: (string) $request->input('categoria'),
                canal: (string) $request->input('canal', Posventa::CANAL_MOSTRADOR), lineas: $this->enteros($request->input('lineas')),
                motivo: (string) $request->input('motivo'), idempotencyKey: (string) $request->input('idempotency_key'),
                observacion: $request->input('observacion'), salidas: $this->enteros($request->input('salidas')),
                pagadorFlete: $request->input('pagador_flete'), recibirAhora: $request->boolean('recibir_ahora'),
                recepcion: (array) $request->input('recepcion', []), confirmarConteoPosterior: $request->boolean('confirmar_conteo'),
            ));

            $p = $r->posventa;
            $extra = [];

            // Cambio ya recibido en el mostrador: el pedido de cambio, el credito y el cobro se completan en el mismo gesto si el actor puede.
            if ($request->boolean('completar_cambio') && $p->esCambio() && $p->estado->value === 'recibida') {
                $p = $completar->completar($this->actor(), (int) $p->id, $request->input('cobro'), $request->boolean('entregar_ahora'))->posventa;
                $extra['cambio'] = ($p->financiero ?? [])['cambio'] ?? null;
            }

            return ['posventa' => $this->consulta->detalle((int) $p->id), 'ya_existia' => $r->yaExistia, 'mensaje' => trans('logistica::posventa.flash.'.$p->estado->value)] + $extra;
        });
    }

    public function detalle(int $posventa): JsonResponse
    {
        return $this->envolver(function () use ($posventa) {
            $this->exigir(AutorizacionLogistica::PERMISO_POSVENTA);

            return ['posventa' => $this->consulta->detalle($posventa) ?? throw new Invalida(Invalida::POSVENTA_INEXISTENTE)];
        });
    }

    public function recibir(int $posventa, Request $request, RecibirPosventaService $servicio): JsonResponse
    {
        return $this->envolver(function () use ($posventa, $request, $servicio) {
            $r = $servicio->recibir($this->actor(), new SolicitudRecepcionPosventa(
                posventaId: $posventa, fecha: (string) $request->input('fecha', now()->toDateString()), lineas: (array) $request->input('lineas', []),
                idempotencyKey: (string) $request->input('idempotency_key'), confirmarConteoPosterior: $request->boolean('confirmar_conteo'), observacion: $request->input('observacion'),
            ));

            return ['posventa' => $this->consulta->detalle((int) $r->posventa->id), 'ya_existia' => $r->yaExistia];
        });
    }

    public function completar(int $posventa, Request $request, CompletarCambioPosventaService $servicio): JsonResponse
    {
        return $this->envolver(function () use ($posventa, $request, $servicio) {
            $r = $servicio->completar($this->actor(), $posventa, $request->input('cobro'), $request->boolean('entregar_ahora'));

            return ['posventa' => $this->consulta->detalle((int) $r->posventa->id)];
        });
    }

    public function aprobar(int $posventa, Request $request, DecidirPosventaService $servicio): JsonResponse
    {
        return $this->envolver(fn () => ['posventa' => $this->consulta->detalle((int) $servicio->aprobar($this->actor(), $posventa, $request->input('motivo'))->id)]);
    }

    public function rechazar(int $posventa, Request $request, DecidirPosventaService $servicio): JsonResponse
    {
        return $this->envolver(fn () => ['posventa' => $this->consulta->detalle((int) $servicio->rechazar($this->actor(), $posventa, $request->input('motivo'))->id)]);
    }

    public function anular(int $posventa, Request $request, DecidirPosventaService $servicio): JsonResponse
    {
        return $this->envolver(fn () => ['posventa' => $this->consulta->detalle((int) $servicio->anular($this->actor(), $posventa, $request->input('motivo'))->id)]);
    }

    public function fiscal(int $posventa, Request $request, DecidirPosventaService $servicio): JsonResponse
    {
        return $this->envolver(fn () => ['posventa' => $this->consulta->detalle((int) $servicio->regularizarFiscal($this->actor(), $posventa, $request->input('nota'))->id)]);
    }

    /** @return array<string, int> */
    private function indicadores(): array
    {
        $base = DB::table('bylopez_lg_posventas');

        return [
            'por_aprobar' => (clone $base)->where('estado', 'pendiente_aprobacion')->count(),
            'por_recibir' => (clone $base)->where('estado', 'pendiente_recepcion')->count(),
            'cambios_por_completar' => (clone $base)->where('estado', 'recibida')->count(),
            'fiscal_pendiente' => (clone $base)->where('revision_fiscal', 'pendiente_revision')->count(),
        ];
    }

    /** @return list<array{codigo: string, etiqueta: string}> */
    private function medios(): array
    {
        try {
            return array_map(fn ($m) => ['codigo' => $m['codigo'], 'etiqueta' => $m['etiqueta']], app(GestionaCobroPedido::class)->medios());
        } catch (\Throwable) {
            return [];
        }
    }

    /** @return array<int, int> */
    private function enteros(mixed $valor): array
    {
        $salida = [];

        foreach ((array) $valor as $id => $cantidad) {
            if ((int) $cantidad > 0) {
                $salida[(int) $id] = (int) $cantidad;
            }
        }

        return $salida;
    }

    private function exigir(string $permiso): void
    {
        if (! $this->autorizacion->tienePermiso($this->actor(), $permiso)) {
            throw new Invalida(Invalida::SIN_PERMISO);
        }
    }

    private function actor(): ?Admin
    {
        return auth()->guard('admin')->user();
    }
}
