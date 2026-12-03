<?php

namespace ByLopez\Logistica\Services\Entregas;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Database\QueryException;

/**
 * Pendientes de seguimiento en Entregas (SOLO LECTURA: no crea, cambia ni bloquea nada).
 *
 * 1. Guias de 99 Envios SIN REGISTRAR: guias que el cargue «Envios completos» rechazo por GUIA_NO_REGISTRADA, con fecha de envio
 *    DESDE el arranque del aplicativo y que siguen sin existir en Logistica (con ninguna transportadora). Las anteriores al arranque
 *    son historicas: se cuentan aparte y no se listan, para que no tapen las pocas que importan. Se toma el ULTIMO reporte de cada
 *    guia (la fila mas reciente de cualquier carga). Desaparecen solas cuando alguien registra la guia en el despacho.
 * 2. Pedidos de ENVIO NACIONAL sin guia: con unidades por despachar, sin ninguna guia y creados hace mas de N horas.
 */
class SeguimientoPendientesService
{
    public const TABLA_99 = 'bylopez_cgi_envios_completos';

    public const LIMITE = 50;

    public function arranque(): string
    {
        return (string) config('logistica.seguimiento.arranque_operacion', '2026-11-16');
    }

    public function horas(): int
    {
        return max(1, (int) config('logistica.seguimiento.horas_pedido_sin_guia', 24));
    }

    /**
     * @return array{guias: Collection, total: int, historicas: int}
     */
    public function guias99SinRegistrar(): array
    {
        // Sin el tipo de cargue activado la tabla no existe: no hay nada que mostrar (no se consulta information_schema).
        try {
            return $this->leerGuias99();
        } catch (QueryException $e) {
            if ((int) ($e->errorInfo[1] ?? 0) === 1146) {
                return ['guias' => collect(), 'total' => 0, 'historicas' => 0];
            }

            throw $e;
        }
    }

    /** @return array{guias: Collection, total: int, historicas: int} */
    protected function leerGuias99(): array
    {
        // Ultima fila rechazada por guia (de cualquier carga).
        $ultimas = DB::table(self::TABLA_99)->where('cg_codigo', 'GUIA_NO_REGISTRADA')
            ->whereNotNull('numero_de_guia')->where('numero_de_guia', '<>', '')
            ->groupBy('numero_de_guia')->selectRaw('MAX(cg_id) AS cg_id');

        $base = DB::table(self::TABLA_99.' as i')
            ->joinSub($ultimas, 'u', 'u.cg_id', '=', 'i.cg_id')
            // Sigue sin existir en Logistica con NINGUNA transportadora (si ya se registro, sale sola de la bandeja).
            ->whereNotExists(fn ($q) => $q->select(DB::raw(1))->from('bylopez_lg_guias as g')
                ->whereRaw('g.numero_guia = i.numero_de_guia COLLATE utf8mb4_unicode_ci'));

        $arranque = $this->arranque();
        $historicas = (clone $base)->where('i.fecha_envio', '<', $arranque)->count();
        $vigentes = (clone $base)->where('i.fecha_envio', '>=', $arranque);

        return [
            'guias' => (clone $vigentes)->orderByDesc('i.fecha_envio')->limit(self::LIMITE)
                ->get(['i.numero_de_guia as guia', 'i.transportadora', 'i.fecha_envio', 'i.estado_del_envio as estado',
                    'i.valor_comercial as valor', 'i.cg_carga_id as carga_id']),
            'total' => (clone $vigentes)->count(),
            'historicas' => $historicas,
        ];
    }

    /**
     * @return array{pedidos: Collection, total: int, horas: int}
     */
    public function pedidosSinGuia(): array
    {
        $limite = now()->subHours($this->horas());

        $pendientes = DB::table('order_items')->whereNull('parent_id')
            ->groupBy('order_id')
            ->selectRaw('order_id, SUM(GREATEST(qty_ordered - qty_shipped - qty_canceled - qty_refunded, 0)) AS unidades')
            ->havingRaw('unidades > 0');

        $base = DB::table('orders as o')
            ->joinSub($pendientes, 'p', 'p.order_id', '=', 'o.id')
            ->where('o.shipping_method', 'like', 'envio_nacional%')
            ->whereIn('o.status', ['pending', 'pending_payment', 'processing'])
            ->where('o.created_at', '<=', $limite)
            ->whereNotExists(fn ($q) => $q->select(DB::raw(1))->from('bylopez_lg_guias as g')->whereColumn('g.order_id', 'o.id'));

        return [
            'pedidos' => (clone $base)->orderBy('o.created_at')->limit(self::LIMITE)
                ->get(['o.id', 'o.increment_id', 'o.created_at', 'o.grand_total', 'p.unidades',
                    DB::raw("TRIM(CONCAT(COALESCE(o.customer_first_name, ''), ' ', COALESCE(o.customer_last_name, ''))) AS cliente")]),
            'total' => (clone $base)->count(),
            'horas' => $this->horas(),
        ];
    }
}
