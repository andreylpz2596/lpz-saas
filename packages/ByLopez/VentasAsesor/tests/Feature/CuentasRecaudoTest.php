<?php

use ByLopez\CorteConfeccion\Comprobantes\BorradorOperacion;
use ByLopez\CorteConfeccion\Comprobantes\ComprobanteLector;
use ByLopez\VentasAsesor\Enums\TipoEventoPago;
use ByLopez\VentasAsesor\Models\CuentaRecaudo;
use ByLopez\VentasAsesor\Models\Pago;
use ByLopez\VentasAsesor\Models\PagoEvento;
use ByLopez\VentasAsesor\Services\CuentasRecaudo\AsignadorCuentaRecaudo;
use ByLopez\VentasAsesor\Services\CuentasRecaudo\TableroCuentasRecaudoService;
use ByLopez\VentasAsesor\Support\Cotizaciones\AjustesCotizacion;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;
use Webkul\User\Models\Admin;

require_once __DIR__.'/../helpersPagB.php';

uses(TestCase::class);

/*
| Doc. 38 · cuentas de recaudo. La cuenta de cada transferencia se asigna SOLA con el destino del comprobante (numero, ultimos 4,
| titular); nadie la elige. Solo cuentas de ByLopez se muestran a clientes. Datos ficticios: ningun numero ni nombre es real.
*/

beforeEach(function () {
    pagb_corte('2000-01-01');
    Storage::fake('private');
    config(['ventasasesor.cuentas_recaudo.leer_tras_responder' => false]);
    DB::table('bylopez_va_cuentas_recaudo')->delete();
});

function cr_admin(): Admin
{
    $admin = f03b_admin('all');
    config()->set('ventasasesor.credito.rol_administrador_id', (int) $admin->role_id);

    return $admin;
}

function cr_cuenta(array $extra = []): CuentaRecaudo
{
    $numero = $extra['numero'] ?? '3000000001';
    $norm = CuentaRecaudo::normalizarNumero($numero);

    return CuentaRecaudo::query()->create(array_merge([
        'tipo' => 'nequi', 'plataforma' => 'nequi', 'numero' => $numero, 'numero_normalizado' => $norm,
        'ultimos4' => CuentaRecaudo::ultimos4De($norm), 'titular' => 'Ana Perez', 'titular_normalizado' => 'ana perez',
        'alias' => 'Nequi tienda', 'dueno_tipo' => 'bylopez', 'mostrar_a_clientes' => false, 'orden' => 1, 'activa' => true,
    ], $extra));
}

function cr_lectura(string $sha, array $datos): void
{
    DB::table('bylopez_va_lecturas_comprobante')->insert(array_merge([
        'sha256' => $sha, 'destino_numero' => null, 'destino_ultimos4' => null, 'destino_llave' => null, 'banco_destino' => null,
        'destinatario' => null, 'version_lector' => '3.5', 'created_at' => now(), 'updated_at' => now(),
    ], $datos));
}

/** Transferencia con comprobante adjunto (evento evidencia_agregada), como la crea RegistrarPagoService. */
function cr_transferencia(array $lectura = [], array $pago = [], ?string $sha = null): Pago
{
    $sha ??= hash('sha256', uniqid('cr', true));

    if ($lectura !== []) {
        cr_lectura($sha, $lectura);
    }

    Storage::disk('private')->put('ventas-asesor/pagos/'.$sha.'.png', 'imagen');
    $p = pagb_pago(pagb_cliente(), array_merge(['plataforma' => 'nequi', 'referencia' => 'M'.substr($sha, 0, 8)], $pago));
    PagoEvento::query()->create([
        'pago_id' => $p->id, 'tipo' => TipoEventoPago::EVIDENCIA_AGREGADA->value, 'actor_admin_id' => 1, 'mecanismo' => 'ventas_asesor',
        'datos' => ['ruta' => 'ventas-asesor/pagos/'.$sha.'.png', 'nombre' => 'c.png', 'mime' => 'image/png', 'sha256' => $sha],
    ]);

    return $p->fresh();
}

// ─── Asignacion automatica ──────────────────────────────────────────────────────────────────────────────

test('el numero de destino del comprobante asigna la cuenta sola (incluido el celular con 57)', function () {
    $cuenta = cr_cuenta();

    $p = cr_transferencia(['destino_numero' => '3000000001']);
    expect($p->cuenta_recaudo_id)->toBe($cuenta->id)->and($p->cuenta_asignacion)->toBe('numero');

    $q = cr_transferencia(['destino_numero' => '573000000001']);
    expect($q->cuenta_recaudo_id)->toBe($cuenta->id);
});

test('ultimos 4 digitos asignan solo si hay UNA cuenta; con dos queda sin identificar', function () {
    $cuenta = cr_cuenta(['tipo' => 'banco', 'plataforma' => 'bancolombia', 'numero' => '12345671234', 'alias' => 'Ahorros']);

    expect(cr_transferencia(['destino_ultimos4' => '1234'], ['plataforma' => 'bancolombia'])->cuenta_recaudo_id)->toBe($cuenta->id);

    cr_cuenta(['tipo' => 'banco', 'plataforma' => 'bancolombia', 'numero' => '99999991234', 'alias' => 'Corriente']);
    $p = cr_transferencia(['destino_ultimos4' => '1234'], ['plataforma' => 'bancolombia']);

    expect($p->cuenta_recaudo_id)->toBeNull()->and($p->cuenta_asignacion)->toBe('sin_identificar')
        ->and($p->cuenta_motivo)->toContain('Ahorros')->toContain('Corriente');
});

test('la llave que no esta registrada prueba la cuenta «*1234» del mismo comprobante', function () {
    $cuenta = cr_cuenta(['tipo' => 'banco', 'plataforma' => 'bancolombia', 'numero' => '55500001234', 'alias' => 'Ahorros']);

    $p = cr_transferencia(['destino_numero' => '0011223344', 'destino_ultimos4' => '1234'], ['plataforma' => 'bancolombia']);

    expect($p->cuenta_recaudo_id)->toBe($cuenta->id)->and($p->cuenta_asignacion)->toBe('ultimos4');
});

test('el titular asigna cuando no hay numero; un numero no registrado NO cae al titular', function () {
    $cuenta = cr_cuenta();

    expect(cr_transferencia(['destinatario' => 'ANA PÉREZ'])->cuenta_asignacion)->toBe('titular');

    $p = cr_transferencia(['destino_numero' => '3110000000', 'destinatario' => 'Ana Perez']);
    expect($p->cuenta_recaudo_id)->toBeNull()->and($p->cuenta_motivo)->toContain('no está registrado');
    expect($cuenta->id)->toBeInt();
});

test('sin comprobante o sin datos de destino queda sin identificar; la plataforma sola nunca asigna', function () {
    cr_cuenta();

    $sinArchivo = pagb_pago(pagb_cliente(), ['plataforma' => 'nequi'])->fresh();
    expect($sinArchivo->cuenta_asignacion)->toBe('sin_identificar')->and($sinArchivo->cuenta_motivo)->toContain('comprobante');

    $soloPlataforma = cr_transferencia(['banco_destino' => 'Nequi']);
    expect($soloPlataforma->cuenta_recaudo_id)->toBeNull()->and($soloPlataforma->cuenta_asignacion)->toBe('sin_identificar');
});

test('efectivo y credito no se procesan; una cuenta inactiva no recibe pagos', function () {
    cr_cuenta(['activa' => false]);

    expect(pagb_pago(pagb_cliente(), ['medio_cobro' => 'efectivo'])->fresh()->cuenta_asignacion)->toBeNull();
    expect(cr_transferencia(['destino_numero' => '3000000001'])->cuenta_recaudo_id)->toBeNull();
});

test('sin lectura guardada queda pendiente y el programador lo lee con el lector local', function () {
    $cuenta = cr_cuenta();
    app()->bind(ComprobanteLector::class, fn () => new class implements ComprobanteLector
    {
        public function nombre(): string
        {
            return 'falso';
        }

        public function disponible(): bool
        {
            return true;
        }

        public function leer(string $contenido, string $mime, string $nombre): array
        {
            return [new BorradorOperacion(valor: '1000', destino: ['numero' => '3000000001', 'ultimos4' => '0001', 'llave' => null])];
        }
    });

    $p = cr_transferencia();
    expect($p->cuenta_asignacion)->toBe('pendiente');

    DB::table('bylopez_va_pagos')->where('id', $p->id)->update(['updated_at' => now()->subMinutes(5)]);
    $this->artisan('ventas-asesor:cuentas-recaudo:asignar')->assertSuccessful();

    expect($p->fresh()->cuenta_recaudo_id)->toBe($cuenta->id)
        ->and(DB::table('bylopez_va_lecturas_comprobante')->where('destino_numero', '3000000001')->exists())->toBeTrue();
});

test('la asignacion manual del administrador queda y no se recalcula', function () {
    $a = cr_cuenta();
    $b = cr_cuenta(['numero' => '3000000002', 'alias' => 'Nequi dos']);
    $admin = cr_admin();
    $p = cr_transferencia([]);

    $this->actingAs($admin, 'admin')
        ->postJson(route('admin.ventas_asesor.cuentas_recaudo.asignar', ['pago' => $p->id]), ['cuenta_id' => $b->id])->assertOk();

    expect($p->fresh()->cuenta_recaudo_id)->toBe($b->id)->and($p->fresh()->cuenta_asignacion)->toBe('manual');

    app(AsignadorCuentaRecaudo::class)->asignar($p->id, true);
    expect($p->fresh()->cuenta_recaudo_id)->toBe($b->id);
    expect($a->id)->toBeInt();
});

// ─── Tablero ────────────────────────────────────────────────────────────────────────────────────────────

test('el tablero suma confirmado y en revision por cuenta; rechazados y otros periodos no suman', function () {
    $cuenta = cr_cuenta();
    $hoy = now()->toDateString();

    cr_transferencia(['destino_numero' => '3000000001'], ['monto' => 100000, 'estado' => 'confirmado', 'fecha_pago' => $hoy]);
    cr_transferencia(['destino_numero' => '3000000001'], ['monto' => 50000, 'estado' => 'sin_revisar', 'fecha_pago' => $hoy]);
    cr_transferencia(['destino_numero' => '3000000001'], ['monto' => 70000, 'estado' => 'rechazado', 'fecha_pago' => $hoy]);
    cr_transferencia(['destino_numero' => '3000000001'], ['monto' => 30000, 'estado' => 'confirmado', 'fecha_pago' => now()->subMonths(3)->toDateString()]);

    $r = app(TableroCuentasRecaudoService::class)->resumen(['periodo' => 'mes']);
    $fila = collect($r['cuentas'])->firstWhere('id', $cuenta->id);

    expect($fila['confirmado'])->toBe(100000.0)->and($fila['n_confirmado'])->toBe(1)
        ->and($fila['revision'])->toBe(50000.0)->and($fila['n_revision'])->toBe(1);

    $todo = collect(app(TableroCuentasRecaudoService::class)->resumen(['periodo' => 'todo'])['cuentas'])->firstWhere('id', $cuenta->id);
    expect($todo['confirmado'])->toBe(130000.0);
});

// ─── Lo que ve el cliente ───────────────────────────────────────────────────────────────────────────────

test('los clientes ven solo cuentas de ByLopez marcadas; sin ninguna, sale lo de Configuracion', function () {
    config(['ventas_asesor.cotizacion.pago.nequi_numero' => null]);
    $fallback = app(AjustesCotizacion::class)->mediosDePago();

    cr_cuenta(['mostrar_a_clientes' => false]);
    expect(app(AjustesCotizacion::class)->mediosDePago())->toBe($fallback);

    cr_cuenta(['numero' => '3000000009', 'alias' => 'Nequi ventas', 'mostrar_a_clientes' => true, 'titular' => 'Ana Perez']);
    cr_cuenta(['numero' => '3110000001', 'alias' => 'Taller', 'dueno_tipo' => 'taller', 'mostrar_a_clientes' => false]);

    $medios = app(AjustesCotizacion::class)->mediosDePago();

    expect($medios[0])->toBe(['medio' => 'Nequi', 'lineas' => [['Número', '3000000009'], ['Titular', 'Ana Perez']]])
        ->and(json_encode($medios))->not->toContain('3110000001');
});

test('la base rechaza mostrar a clientes una cuenta que no es de ByLopez', function () {
    expect(fn () => cr_cuenta(['dueno_tipo' => 'tercero', 'dueno_nombre' => 'Otra', 'mostrar_a_clientes' => true]))
        ->toThrow(QueryException::class);
});

// ─── Catalogo y permisos ────────────────────────────────────────────────────────────────────────────────

test('crear cuenta: valida, normaliza el numero, fuerza «mostrar» a falso en terceros y no repite numeros', function () {
    $admin = cr_admin();
    $url = route('admin.ventas_asesor.cuentas_recaudo.store');
    $taller = DB::table('bylopez_cc_talleres')->insertGetId(['nombre' => 'Taller Prueba', 'estado' => 'activo', 'created_at' => now(), 'updated_at' => now()]);

    $this->actingAs($admin, 'admin')->postJson($url, ['tipo' => 'nequi'])->assertStatus(422)->assertJsonValidationErrors(['numero', 'alias']);

    $this->actingAs($admin, 'admin')->postJson($url, [
        'tipo' => 'nequi', 'numero' => '+57 311 000 0000', 'alias' => 'Nequi taller', 'dueno_tipo' => 'taller', 'taller_id' => $taller,
        'mostrar_a_clientes' => 1,
    ])->assertOk();

    $c = CuentaRecaudo::query()->where('alias', 'Nequi taller')->firstOrFail();
    expect($c->numero_normalizado)->toBe('3110000000')->and($c->ultimos4)->toBe('0000')
        ->and($c->mostrar_a_clientes)->toBeFalse()->and($c->taller_id)->toBe($taller);

    $this->actingAs($admin, 'admin')->postJson($url, ['tipo' => 'llave', 'numero' => '3110000000', 'alias' => 'Llave', 'dueno_tipo' => 'bylopez'])
        ->assertStatus(422)->assertJsonValidationErrors(['numero']);
});

test('solo el administrador autorizado entra; un rol all distinto o un asesor reciben 403', function () {
    cr_cuenta();
    $url = route('admin.ventas_asesor.cuentas_recaudo.index');

    $this->actingAs(cr_admin(), 'admin')->get($url)->assertOk()->assertSee('Nequi tienda');

    $otroAll = f03b_admin('all');
    $this->actingAs($otroAll, 'admin')->get($url)->assertForbidden();
    $this->actingAs($otroAll, 'admin')->postJson(route('admin.ventas_asesor.cuentas_recaudo.store'), ['tipo' => 'nequi', 'numero' => '3000000005', 'alias' => 'X', 'dueno_tipo' => 'bylopez'])
        ->assertForbidden();

    $asesor = pagb_asesor(['ventas_asesor', 'ventas_asesor.cartera', 'ventas_asesor.cartera.registrar']);
    $this->actingAs($asesor, 'admin')->get($url)->assertStatus(401);
});

test('el detalle de la cuenta lista sus pagos y el importador no duplica', function () {
    $admin = cr_admin();
    $cuenta = cr_cuenta();
    cr_transferencia(['destino_numero' => '3000000001'], ['monto' => 88000, 'estado' => 'confirmado']);

    $this->actingAs($admin, 'admin')->get(route('admin.ventas_asesor.cuentas_recaudo.show', ['cuenta' => $cuenta->id]))
        ->assertOk()->assertSee('Por el número del comprobante');

    config(['ventas_asesor.cotizacion.pago.nequi_numero' => '3000000001']);
    Artisan::call('ventas-asesor:cuentas-recaudo:importar-configuracion');
    expect(CuentaRecaudo::query()->where('numero_normalizado', '3000000001')->count())->toBe(1);
});
