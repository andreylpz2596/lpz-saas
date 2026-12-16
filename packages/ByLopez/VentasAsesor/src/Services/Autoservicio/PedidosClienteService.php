<?php

namespace ByLopez\VentasAsesor\Services\Autoservicio;

use ByLopez\VentasAsesor\DataObjects\ConfirmacionVenta;
use ByLopez\VentasAsesor\Services\Cartera\CarteraConsultaService;
use ByLopez\VentasAsesor\Services\Pedidos\ConsultaPedidosAsesorService;
use ByLopez\VentasAsesor\Support\Cotizaciones\AjustesCotizacion;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Webkul\Customer\Models\Customer;

/**
 * Doc. 33 P5 — «Mis pedidos» del cliente de autoservicio: SOLO los pedidos de su cliente vinculado (orders.customer_id), con
 * la informacion comercial que le corresponde. Reutiliza la lectura del modulo (estado de pago por recaudos CONFIRMADOS,
 * despacho, guias) pero nunca expone propietario/asesor, comisiones, costos, custodia ni archivos.
 *
 * 2026-12-08: el cliente ve SU estado de cuenta (lo mismo que ya recibe por WhatsApp): saldo por pedido, abonado, lo que se
 * esta verificando y el total que debe. Fuente: Cartera (CarteraConsultaService::saldosDePedidos). Un pedido fuera de Cartera
 * o con revision pendiente no muestra cifras (saldo null) ni suma al total. `estado_pago` sigue saliendo de recaudos
 * confirmados (un abono sin confirmar no lo cambia); el saldo ya lo descuenta y lo informa como «por verificar».
 */
class PedidosClienteService
{
    public const POR_PAGINA = 15;

    public const FILTROS = ['todos', 'con_saldo', 'pagados', 'por_despachar', 'despachados'];

    protected const ESTADOS = [
        'pending' => 'Recibido', 'pending_payment' => 'Recibido', 'processing' => 'En preparación', 'completed' => 'Completado',
        'canceled' => 'Cancelado', 'closed' => 'Cerrado', 'fraud' => 'En revisión',
    ];

    protected const SIN_COMPRA = ['canceled', 'closed', 'fraud'];

    public function __construct(
        protected ConsultaPedidosAsesorService $consulta,
        protected CarteraConsultaService $cartera,
        protected AjustesCotizacion $cotizacion,
        protected PagosClienteService $pagos,
    ) {}

    /**
     * @return array{data: list<array<string, mixed>>, pagina: int, total: int, por_pagina: int, filtro: string, conteos: array<string, int>, cuenta: array<string, mixed>}
     */
    public function listar(Customer $cliente, int $pagina = 1, ?string $buscar = null, ?string $filtro = null): array
    {
        $filtro = in_array($filtro, self::FILTROS, true) ? $filtro : 'todos';
        $pedidos = DB::table('orders')->where('customer_id', $cliente->id)->orderByDesc('id')
            ->get(['id', 'increment_id', 'status', 'grand_total', 'created_at']);

        $cuentas = $this->cuentas($pedidos->pluck('id')->all());
        $despachos = $this->consulta->estadosDespacho($pedidos->pluck('status', 'id')->all());

        $cumple = [
            'todos' => fn ($p) => true,
            'con_saldo' => fn ($p) => ($cuentas[$p->id]['saldo'] ?? 0) > 0,
            'pagados' => fn ($p) => isset($cuentas[$p->id]) && $cuentas[$p->id]['saldo'] <= 0,
            'por_despachar' => fn ($p) => in_array($despachos[$p->id] ?? null, ['pendiente', 'parcial'], true),
            'despachados' => fn ($p) => ($despachos[$p->id] ?? null) === 'despachado',
        ];

        $conteos = array_map(fn ($regla) => $pedidos->filter($regla)->count(), $cumple);

        // Solo por numero de pedido (el cliente ve unos pocos; nada de busquedas por otros campos).
        $termino = $buscar !== null ? str_replace(['%', '_'], '', trim($buscar)) : '';
        $visibles = $pedidos->filter($cumple[$filtro])
            ->filter(fn ($p) => $termino === '' || mb_stripos((string) $p->increment_id, $termino) !== false)
            ->values();

        $pagina = max(1, $pagina);
        $ids = $visibles->forPage($pagina, self::POR_PAGINA)->pluck('id')->all();
        // Con qué pago(s) se cubrió cada pedido de la página (2026-12-16).
        $origen = $this->pagos->porPedido($cliente, array_map('intval', $ids));

        return [
            'data' => array_values(array_filter(array_map(fn ($id) => $this->conPagos($this->resumen((int) $id, false, $cuentas[(int) $id] ?? null), $origen[(int) $id] ?? []), $ids))),
            'pagina' => $pagina,
            'total' => $visibles->count(),
            'por_pagina' => self::POR_PAGINA,
            'filtro' => $filtro,
            'conteos' => $conteos,
            'cuenta' => $this->resumenCuenta($pedidos, $cuentas, $conteos['por_despachar']) + [
                'ultimo_pago' => $this->pagos->ultimo($cliente),
                'pagos' => $this->pagos->contar($cliente),
            ],
        ];
    }

    /**
     * «Mis pagos»: todos los pagos del cliente con su reparto y comprobantes, y los totales de arriba.
     *
     * @return array{data: list<array<string, mixed>>, resumen: array{confirmado: float, verificacion: float, deuda: float, con_cartera: bool}}
     */
    public function pagos(Customer $cliente): array
    {
        $cuentas = $this->cuentas(DB::table('orders')->where('customer_id', $cliente->id)->pluck('id')->map(fn ($id) => (int) $id)->all());
        $pagos = $this->pagos->listar($cliente, $cuentas);
        $suma = fn (string $estado) => round(array_sum(array_column(array_filter($pagos, fn ($p) => $p['estado'] === $estado), 'monto')), 2);

        return [
            'data' => $pagos,
            'resumen' => [
                'confirmado' => $suma(PagosClienteService::CONFIRMADO),
                'verificacion' => $suma(PagosClienteService::VERIFICACION),
                'deuda' => round(array_sum(array_map(fn ($c) => max(0.0, $c['saldo']), $cuentas)), 2),
                'con_cartera' => $cuentas !== [],
            ],
        ];
    }

    protected function conPagos(?array $resumen, array $pagos): ?array
    {
        return $resumen === null ? null : $resumen + ['pagos' => $pagos];
    }

    /** Un pedido del cliente; uno ajeno o inexistente devuelve null (el mismo 404, sin distinguirlos). */
    public function detalle(Customer $cliente, int $orderId): ?array
    {
        $propio = DB::table('orders')->where('id', $orderId)->where('customer_id', $cliente->id)->exists();

        return $propio ? $this->conPagos(
            $this->resumen($orderId, true, $this->cuentas([$orderId])[$orderId] ?? null),
            $this->pagos->porPedido($cliente, [$orderId], true)[$orderId] ?? [],
        ) : null;
    }

    /**
     * Cifras de Cartera por pedido. Fuera de Cartera o con revision pendiente: sin entrada (no se muestran cifras).
     *
     * @param  list<int>  $ids
     * @return array<int, array{total: float, abonado: float, por_verificar: float, saldo: float}>
     */
    protected function cuentas(array $ids): array
    {
        $salida = [];

        foreach ($this->cartera->saldosDePedidos($ids) as $id => $s) {
            if (! $s->enCartera || $s->requiereRevision || $s->saldo === null) {
                continue;
            }

            $salida[(int) $id] = [
                'total' => round((float) ($s->totalOperativo ?? $s->total), 2),
                'abonado' => round((float) $s->aplicadoTotal, 2),
                'por_verificar' => round((float) $s->sinRevisar, 2),
                'saldo' => round(max(0.0, (float) $s->saldo), 2),
            ];
        }

        return $salida;
    }

    /** Tarjetas de arriba: cuanto debe, que se esta verificando, que falta despachar y lo comprado este mes. */
    protected function resumenCuenta(Collection $pedidos, array $cuentas, int $porDespachar): array
    {
        $conSaldo = array_filter($cuentas, fn ($c) => $c['saldo'] > 0);
        $deuda = round(array_sum(array_column($conSaldo, 'saldo')), 2);
        $inicioMes = CarbonImmutable::now(config('app.timezone'))->startOfMonth()->toDateTimeString();
        $delMes = $pedidos->filter(fn ($p) => (string) $p->created_at >= $inicioMes && ! in_array((string) $p->status, self::SIN_COMPRA, true));

        return [
            'con_cartera' => $cuentas !== [],
            'deuda' => $deuda,
            'pedidos_con_saldo' => count($conSaldo),
            'por_verificar' => round(array_sum(array_column($cuentas, 'por_verificar')), 2),
            'por_despachar' => $porDespachar,
            'mes' => CarbonImmutable::now(config('app.timezone'))->locale('es')->translatedFormat('F'),
            'compras_mes' => round((float) $delMes->sum('grand_total'), 2),
            'pedidos_mes' => $delMes->count(),
            'medios_pago' => $deuda > 0 ? $this->cotizacion->mediosDePago() : [],
        ];
    }

    protected function resumen(int $orderId, bool $conLineas, ?array $cuenta = null): ?array
    {
        $d = $this->consulta->detalle($orderId);

        if (! $d) {
            return null;
        }

        $p = $d['pedido'];

        $resumen = [
            'id' => (int) $p->id,
            'numero' => (string) $p->increment_id,
            'fecha' => (string) $p->created_at,
            'estado' => self::ESTADOS[(string) $p->status] ?? 'En proceso',
            'total' => (float) $p->grand_total,
            'moneda' => (string) $p->order_currency_code,
            'estado_despacho' => $this->etiquetaDespacho((string) $d['estado_despacho']),
            'estado_pago' => $this->etiquetaPago((string) $d['estado_pago']),
            // Estado de cuenta del pedido (null = sin cifras: fuera de Cartera o en revision).
            'saldo' => $cuenta['saldo'] ?? null,
            'abonado' => $cuenta['abonado'] ?? null,
            'por_verificar' => $cuenta['por_verificar'] ?? null,
            'total_a_pagar' => $cuenta['total'] ?? null,
            'unidades' => (int) collect($d['items'])->sum('qty_ordered'),
            'tipo_entrega' => str_contains((string) $p->shipping_method, 'pickup') ? 'Recogida en tienda' : 'Envío a domicilio',
            'guias' => collect($d['guias'])->map(fn ($g) => [
                'transportadora' => $g['transportadora'] ?? null,
                'numero_guia' => $g['numero_guia'] ?? null,
            ])->values()->all(),
        ];

        if ($conLineas) {
            $esRecogida = str_contains((string) $p->shipping_method, 'pickup');
            $resumen['entrega'] = $resumen['tipo_entrega'];
            $resumen['subtotal'] = (float) $p->sub_total;
            $resumen['envio'] = (float) $p->shipping_amount;
            $resumen['metodo_envio'] = $esRecogida ? null : $this->sinRepetidos((string) $p->shipping_title);

            // Solo SU direccion de entrega (la de la recogida es la tienda y no se muestra como destino).
            $destino = $esRecogida ? null : DB::table('addresses')->where('order_id', $orderId)->where('address_type', 'order_shipping')->first(['address', 'city', 'state']);
            $resumen['destino'] = $destino ? trim(implode(', ', array_filter([preg_replace('/\s*\R\s*/', ', ', (string) $destino->address), $destino->city]))) : null;
            $resumen['prendas'] = collect($d['items'])->map(function ($l) {
                $atributos = (array) (json_decode((string) $l->additional, true)['attributes'] ?? []);

                return [
                    'nombre' => (string) $l->name,
                    'color' => (string) ($atributos['color']['option_label'] ?? ''),
                    'talla' => (string) collect($atributos)->except('color')->pluck('option_label')->filter()->implode(' · '),
                    'cantidad' => (int) $l->qty_ordered,
                    'precio' => (float) $l->price,
                    'total' => (float) $l->total,
                ];
            })->values()->all();
        }

        return $resumen;
    }

    /** «Envio nacional - Envio nacional» → «Envio nacional». */
    protected function sinRepetidos(string $titulo): ?string
    {
        $partes = collect(preg_split('/\s+-\s+/', trim($titulo)) ?: [])->map(fn ($x) => trim($x))->filter()->unique(fn ($x) => mb_strtolower($x))->values();

        return $partes->isEmpty() ? null : $partes->implode(' - ');
    }

    protected function etiquetaPago(string $estado): string
    {
        return match ($estado) {
            ConfirmacionVenta::PAGO_PAGADO => 'Pagado',
            ConfirmacionVenta::PAGO_PARCIAL => 'Abonado',
            default => 'Pendiente',
        };
    }

    protected function etiquetaDespacho(string $estado): string
    {
        return match ($estado) {
            'despachado' => 'Despachado',
            'parcial' => 'Despacho parcial',
            'pendiente' => 'Pendiente de despacho',
            default => '—',
        };
    }
}
