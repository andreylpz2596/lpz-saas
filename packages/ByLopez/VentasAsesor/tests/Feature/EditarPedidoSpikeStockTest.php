<?php

use ByLopez\Logistica\Services\Despachos\CancelarPendienteService;
use ByLopez\VentasAsesor\Services\Venta\ConfirmarVentaService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;
use Webkul\Sales\Models\Order;

require_once __DIR__.'/../helpersFase03f.php';

uses(TestCase::class);

/*
| SPIKE de Editar pedido (doc 36 §4): stock justo. Confirma DONDE falla hoy un pedido corregido cuando la ultima unidad de una
| prenda que NO cambia la tiene reservada el pedido que se quiere reemplazar. Solo lectura de comportamiento (no es la prueba final).
*/

beforeEach(function () {
    Mail::fake();
    f03f_configurarBase();
    $this->asesor = f03b_admin();
    $this->cliente = f03b_cliente(f03b_grupo('EP'));
    $this->configurable = f03b_configurable(10000.0);
    $this->variantes = $this->configurable->variants()->get()->values();
});

function ep_reservado(int $varianteId): int
{
    return (int) DB::table('product_ordered_inventories')->where('product_id', $varianteId)->sum('qty');
}

test('SPIKE-1 con la ultima unidad reservada por el original, el corregido que la conserva se rechaza; retirando primero, pasa', function () {
    [$a, $b, $c] = [$this->variantes[0], $this->variantes[1], $this->variantes[2]];
    f03b_stock($a, 1);  // la prenda que NO cambia: la unica unidad la tiene el pedido original
    f03b_stock($b, 5);  // la talla a la que se cambia
    f03b_stock($c, 5);  // la talla original que se cambia

    $original = f03f_borradorListo($this->cliente->id, $this->asesor, [[$this->configurable, $a, 1], [$this->configurable, $c, 1]]);
    $r = f03f_sinCommitPrematuro(fn () => app(ConfirmarVentaService::class)->confirmar($original->id, $this->asesor, f03f_total($original)));
    $pedido = Order::query()->findOrFail($r->orderId);

    expect(ep_reservado($a->id))->toBe(1)->and(ep_reservado($c->id))->toBe(1);

    // Intento A: crear el corregido (A x1 + B x1) SIN retirar el original.
    $error = null;
    $paso = 'ninguno';

    try {
        $nuevo = f03f_borradorListo($this->cliente->id, $this->asesor, [[$this->configurable, $a, 1], [$this->configurable, $b, 1]]);
        $paso = 'borrador-armado';
        f03f_sinCommitPrematuro(fn () => app(ConfirmarVentaService::class)->confirmar($nuevo->id, $this->asesor, f03f_total($nuevo)));
        $paso = 'confirmado';
    } catch (Throwable $e) {
        $error = get_class($e).': '.$e->getMessage();
    }

    fwrite(STDERR, "\n[SPIKE-1 intento sin retirar] paso={$paso} error=".($error ?? 'ninguno')."\n");

    // Intento B: retirar el original con el servicio que ya existe (con permiso) y reintentar.
    $admin = f03b_admin('custom', ['logistica', 'logistica.despachos', 'logistica.despachos.cancelar_pendiente']);
    app(CancelarPendienteService::class)->cancelar($admin, (int) $pedido->id, 'SPIKE: reemplazo');
    fwrite(STDERR, '[SPIKE-1] tras retirar: reservado A='.ep_reservado($a->id).' C='.ep_reservado($c->id)."\n");
    // El nativo avisa al indice de inventario (Job) al crear/cancelar un pedido; el servicio de cancelar pendiente no lo hace.
    \Webkul\Product\Jobs\UpdateCreateInventoryIndex::dispatch([$a->id, $c->id]);

    $nuevo2 = null;
    $error2 = null;
    $paso2 = 'ninguno';

    try {
        $nuevo2 = f03f_borradorListo($this->cliente->id, $this->asesor, [[$this->configurable, $a, 1], [$this->configurable, $b, 1]]);
        $paso2 = 'borrador-armado';
        f03f_sinCommitPrematuro(fn () => app(ConfirmarVentaService::class)->confirmar($nuevo2->id, $this->asesor, f03f_total($nuevo2)));
        $paso2 = 'confirmado';
    } catch (Throwable $e) {
        $error2 = get_class($e).': '.$e->getMessage();
    }

    fwrite(STDERR, "[SPIKE-1 tras retirar] paso={$paso2} error=".($error2 ?? 'ninguno')."\n");
    fwrite(STDERR, '[SPIKE-1] reservado final A='.ep_reservado($a->id).' B='.ep_reservado($b->id).' C='.ep_reservado($c->id)."\n");

    expect(true)->toBeTrue();
});
