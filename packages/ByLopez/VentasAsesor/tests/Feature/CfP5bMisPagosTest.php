<?php

use ByLopez\VentasAsesor\Models\PagoEvento;
use ByLopez\VentasAsesor\Services\Cartera\CarteraConsultaService;
use ByLopez\VentasAsesor\Services\Clientes\ClienteAccesoService;
use ByLopez\VentasAsesor\Support\Autoservicio\RolClienteFrecuente;
use ByLopez\VentasAsesor\Support\Cartera\FechaCorteCartera;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;
use Webkul\Customer\Models\CustomerAddress;
use Webkul\User\Models\Admin;
use Webkul\User\Models\Role;

require_once __DIR__.'/../helpersFase03f.php';
require_once __DIR__.'/../helpersPagB.php';

uses(TestCase::class);

/*
 * «Mis pagos» del cliente frecuente (2026-12-16): cada pago con su reparto entre pedidos, el estado de hoy de cada pedido,
 * los comprobantes SOLO de sus pagos y la línea «con qué se pagó» en el listado y el detalle. Base exclusiva.
 */

beforeEach(function () {
    Mail::fake();
    f03f_configurarBase();
    Role::query()->where('name', RolClienteFrecuente::NOMBRE)->delete();
    pagb_corte(now()->subDays(10)->toDateString());
    app()->forgetInstance(FechaCorteCartera::class);
    app()->forgetInstance(CarteraConsultaService::class);

    $gestor = f03b_admin('custom', [ClienteAccesoService::PERMISO]);
    $nuevo = function (string $n) use ($gestor) {
        $c = f03b_cliente(f03b_grupo('G'), ['first_name' => $n, 'last_name' => 'Pagos', 'email' => strtolower($n).'.'.uniqid().'@example.test']);
        CustomerAddress::factory()->create(['customer_id' => $c->id, 'address_type' => 'customer', 'default_address' => 1, 'first_name' => $n, 'last_name' => 'Pagos', 'phone' => '3001234567', 'address' => 'Calle 1']);

        return [$c, Admin::query()->find(app(ClienteAccesoService::class)->crearUsuario($c->id, $gestor)['usuario']['id'])];
    };
    [$this->clienteA, $this->userA] = $nuevo('Ana');
    [$this->clienteB, $this->userB] = $nuevo('Beto');
});

function cf5b_comprobante(int $pagoId, string $mime = 'image/png'): PagoEvento
{
    $ruta = 'ventas-asesor/pagos/'.$pagoId.'/'.uniqid().'.png';
    Storage::disk('private')->put($ruta, base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMB/axl5mUAAAAASUVORK5CYII='));

    return PagoEvento::query()->create(['pago_id' => $pagoId, 'tipo' => 'evidencia_agregada', 'mecanismo' => 'ventas_asesor', 'datos' => ['ruta' => $ruta, 'nombre' => 'nequi.png', 'mime' => $mime]]);
}

test('P5b un abono repartido muestra a qué pedidos fue, cuánto a cada uno y cómo está hoy cada pedido', function () {
    $viejo = pagb_pedido($this->clienteA, 50000.0);
    $medio = pagb_pedido($this->clienteA, 80000.0);
    $abono = pagb_pago($this->clienteA, ['monto' => 100000, 'estado' => 'confirmado', 'referencia' => 'NQ-77', 'plataforma' => 'nequi']);
    pagb_aplicar($abono, $viejo, 50000.0);
    pagb_aplicar($abono, $medio, 50000.0);
    $ev = cf5b_comprobante($abono->id);

    $r = $this->actingAs($this->userA, 'admin')->getJson(route('admin.autoservicio.pagos.data'))->assertOk()->json();
    $p = $r['data'][0];

    expect($r['data'])->toHaveCount(1)
        ->and($p['estado'])->toBe('confirmado')
        ->and((float) $p['monto'])->toBe(100000.0)
        ->and($p['referencia'])->toBe('NQ-77')
        ->and($p['comprobantes'])->toHaveCount(1)
        ->and(collect($p['pedidos'])->pluck('id')->sort()->values()->all())->toBe(collect([$viejo->id, $medio->id])->sort()->values()->all());

    $porId = collect($p['pedidos'])->keyBy('id');
    expect((float) $porId[$viejo->id]['saldo_hoy'])->toBe(0.0)
        ->and((float) $porId[$medio->id]['saldo_hoy'])->toBe(30000.0)
        ->and((float) $r['resumen']['confirmado'])->toBe(100000.0)
        ->and((float) $r['resumen']['deuda'])->toBe(30000.0);

    // Nada interno: quién registró, motivo, observación, rutas de archivo.
    foreach (['registrado_por', 'revisado', 'motivo', 'observacion', 'ventas-asesor/pagos', 'idempotency', 'huella'] as $interno) {
        expect($this->actingAs($this->userA, 'admin')->getJson(route('admin.autoservicio.pagos.data'))->getContent())->not->toContain($interno);
    }

    // Listado de pedidos: cada pedido dice con qué pago se cubrió; la tarjeta «último pago» cuenta los pedidos.
    $lista = $this->actingAs($this->userA, 'admin')->getJson(route('admin.autoservicio.pedidos.data'))->assertOk()->json();
    $fila = collect($lista['data'])->firstWhere('id', $medio->id);
    expect($fila['pagos'])->toHaveCount(1)
        ->and($fila['pagos'][0]['pago_id'])->toBe($abono->id)
        ->and((float) $fila['pagos'][0]['aplicado'])->toBe(50000.0)
        ->and($fila['pagos'][0]['pedidos_cubiertos'])->toBe(2)
        ->and($lista['cuenta']['ultimo_pago']['id'])->toBe($abono->id)
        ->and($lista['cuenta']['ultimo_pago']['pedidos'])->toBe(2)
        ->and($lista['cuenta']['pagos'])->toBe(1);

    // Detalle: «Pagos de este pedido» con su comprobante.
    $d = $this->actingAs($this->userA, 'admin')->getJson(route('admin.autoservicio.pedidos.show', ['pedido' => $viejo->id]))->assertOk()->json();
    expect($d['pagos'])->toHaveCount(1)->and($d['pagos'][0]['comprobantes'])->toHaveCount(1);

    // El comprobante propio se ve; el ajeno no existe para él.
    $this->actingAs($this->userA, 'admin')->get(route('admin.autoservicio.pagos.comprobante', ['pago' => $abono->id, 'evento' => $ev->id, 'ver' => 1]))
        ->assertOk()->assertHeader('Content-Type', 'image/png');
    $this->actingAs($this->userB, 'admin')->get(route('admin.autoservicio.pagos.comprobante', ['pago' => $abono->id, 'evento' => $ev->id, 'ver' => 1]))->assertNotFound();
});

test('P5b estados: en verificación cuenta, rechazado no cuenta y no da cifras de hoy; saldo a favor sin comprobante', function () {
    $pedido = pagb_pedido($this->clienteA, 90000.0);
    $verif = pagb_pago($this->clienteA, ['monto' => 20000, 'estado' => 'sin_revisar', 'fecha_pago' => now()->subDays(1)->toDateString()]);
    pagb_aplicar($verif, $pedido, 20000.0);
    $rech = pagb_pago($this->clienteA, ['monto' => 30000, 'estado' => 'rechazado', 'motivo_revision' => 'NO LLEGÓ LA PLATA', 'fecha_pago' => now()->subDays(3)->toDateString()]);
    pagb_aplicar($rech, $pedido, 30000.0, ['anulada_en' => now()]);
    $credito = pagb_pago($this->clienteA, ['monto' => 10000, 'estado' => 'confirmado', 'medio_cobro' => 'credito_cliente', 'referencia' => null, 'referencia_normalizada' => null, 'fecha_pago' => now()->subDays(2)->toDateString()]);
    pagb_aplicar($credito, $pedido, 10000.0);

    $r = $this->actingAs($this->userA, 'admin')->getJson(route('admin.autoservicio.pagos.data'))->assertOk();
    expect($r->getContent())->not->toContain('NO LLEG');
    $porId = collect($r->json('data'))->keyBy('id');

    expect($porId[$verif->id]['estado'])->toBe('verificacion')
        ->and((float) $porId[$verif->id]['pedidos'][0]['saldo_hoy'])->toBe(60000.0)
        ->and($porId[$rech->id]['estado'])->toBe('no_confirmado')
        ->and($porId[$rech->id]['pedidos'][0]['saldo_hoy'])->toBeNull()
        ->and($porId[$credito->id]['saldo_a_favor'])->toBeTrue()
        ->and($porId[$credito->id]['medio'])->toBe('Saldo a favor')
        ->and((float) $r->json('resumen.verificacion'))->toBe(20000.0)
        ->and((float) $r->json('resumen.confirmado'))->toBe(10000.0);

    // El pedido solo nombra los pagos que cuentan (el rechazado no), del más antiguo al más reciente.
    $fila = $this->actingAs($this->userA, 'admin')->getJson(route('admin.autoservicio.pedidos.data'))->json('data.0');
    expect(collect($fila['pagos'])->pluck('pago_id')->all())->toBe([$credito->id, $verif->id]);
});

test('P5b otro cliente no ve los pagos ajenos ni un pago aplicado a pedidos que no son suyos', function () {
    $deB = pagb_pedido($this->clienteB, 40000.0);
    $pagoB = pagb_pago($this->clienteB, ['monto' => 40000, 'estado' => 'confirmado']);
    pagb_aplicar($pagoB, $deB, 40000.0);
    $evB = cf5b_comprobante($pagoB->id);

    expect($this->actingAs($this->userA, 'admin')->getJson(route('admin.autoservicio.pagos.data'))->assertOk()->json('data'))->toBe([]);
    $this->actingAs($this->userA, 'admin')->get(route('admin.autoservicio.pagos.comprobante', ['pago' => $pagoB->id, 'evento' => $evB->id]))->assertNotFound();
    // Evento que no es de ese pago: 404 aunque el pago sea suyo.
    $pagoA = pagb_pago($this->clienteA, ['monto' => 1000, 'estado' => 'confirmado']);
    $this->actingAs($this->userA, 'admin')->get(route('admin.autoservicio.pagos.comprobante', ['pago' => $pagoA->id, 'evento' => $evB->id]))->assertNotFound();

    // Sin vínculo activo: 403.
    DB::table('bylopez_va_clientes_acceso')->where('admin_id', $this->userA->id)->update(['estado' => 'desvinculado']);
    $this->actingAs($this->userA, 'admin')->getJson(route('admin.autoservicio.pagos.data'))->assertStatus(403);
});
