<?php

use ByLopez\VentasAsesor\Enums\TipoEventoPago;
use ByLopez\VentasAsesor\Exceptions\RegistroPagoInvalidoException as Rechazo;
use ByLopez\VentasAsesor\Models\Pago;
use ByLopez\VentasAsesor\Services\Cartera\CarteraConsultaService;
use ByLopez\VentasAsesor\Services\Cartera\RegistrarAbonoClienteService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

require_once __DIR__.'/../helpersPagB.php';

uses(TestCase::class);

/*
| Abono a varios pedidos con comprobante (como «Registrar pago») y abono COMBINADO: varias transferencias, cada una con su
| plataforma, referencia y comprobante, que juntas pagan la distribucion entre pedidos. Cada transferencia es un Pago con
| el mismo grupo; todo o nada. Pedidos de fabrica dentro de la transaccion de la prueba.
*/

const ABC_PERMISOS = ['ventas_asesor', 'ventas_asesor.cartera', 'ventas_asesor.cartera.abono_general', 'ventas_asesor.cartera.view_all'];

beforeEach(function () {
    pag_linea_base();
    pagb_corte('2000-01-01');
    Storage::fake('private');

    $this->cliente = pagb_cliente();
    $this->a = pagb_pedido($this->cliente, 50000, ['created_at' => now()->subDays(3)]);
    $this->b = pagb_pedido($this->cliente, 100000, ['created_at' => now()->subDays(2)]);
    $this->c = pagb_pedido($this->cliente, 80000, ['created_at' => now()->subDays(1)]);
    $this->actor = pagb_asesor(ABC_PERMISOS);
    $this->url = route('admin.ventas_asesor.cartera.abonos.store', ['cliente' => $this->cliente->id]);
    // Contenido distinto por nombre (fake()->image genera el MISMO archivo para el mismo tamano, y eso ahora es un duplicado).
    $this->foto = fn (string $nombre = 'comprobante.jpg') => UploadedFile::fake()->image($nombre, 400 + crc32($nombre) % 200, 600);
    $this->codigo = function (callable $accion): ?string {
        try {
            $accion();
        } catch (Rechazo $e) {
            return $e->codigo;
        }

        return null;
    };
});

test('ABC-01 abono por transferencia SIN referencia pero CON comprobante: se registra y el comprobante queda como evidencia', function () {
    $respuesta = $this->actingAs($this->actor, 'admin')->post($this->url, [
        'monto' => '120000', 'medio_cobro' => 'transferencia', 'hora_pago' => '00:01', 'plataforma' => 'nequi', 'fecha_pago' => now()->toDateString(),
        'idempotency_key' => 'abono-comprobante-0001', 'comprobante' => ($this->foto)(),
        'distribucion' => [['pedido_id' => $this->a->id, 'monto' => '50000'], ['pedido_id' => $this->b->id, 'monto' => '70000']],
    ])->assertCreated();

    $pago = Pago::query()->findOrFail($respuesta->json('pago_id'));
    $evidencia = $pago->eventos()->where('tipo', TipoEventoPago::EVIDENCIA_AGREGADA->value)->firstOrFail();

    expect((float) $pago->monto)->toBe(120000.0)
        ->and($pago->referencia)->toBeNull()
        ->and($pago->aplicaciones()->count())->toBe(2)
        ->and($evidencia->datos['nombre'])->toBe('comprobante.jpg');
    Storage::disk('private')->assertExists($evidencia->datos['ruta']);
});

test('ABC-02 sin referencia ni comprobante la transferencia sigue rechazada (misma regla que el pago de un pedido)', function () {
    $this->actingAs($this->actor, 'admin')->postJson($this->url, [
        'monto' => '50000', 'medio_cobro' => 'transferencia', 'hora_pago' => '00:01', 'plataforma' => 'nequi', 'fecha_pago' => now()->toDateString(),
        'idempotency_key' => 'abono-comprobante-0002', 'distribucion' => [['pedido_id' => $this->a->id, 'monto' => '50000']],
    ])->assertStatus(422)->assertJson(['codigo' => Rechazo::REFERENCIA_REQUERIDA]);

    expect(Pago::query()->where('customer_id', $this->cliente->id)->count())->toBe(0)
        ->and(Storage::disk('private')->allFiles())->toBe([]);
});

test('ABC-03 abono combinado: dos transferencias con su comprobante pagan 3 pedidos; un pago por transferencia, mismo grupo, reparto en orden', function () {
    $respuesta = $this->actingAs($this->actor, 'admin')->post($this->url, [
        'fecha_pago' => now()->toDateString(), 'idempotency_key' => 'abono-combinado-0003',
        'partes' => [
            ['monto' => '90000', 'hora_pago' => '00:01', 'plataforma' => 'nequi', 'comprobante' => ($this->foto)('nequi.jpg')],
            ['monto' => '140000', 'hora_pago' => '00:01', 'plataforma' => 'bancolombia', 'referencia' => 'BCO-9', 'comprobante' => ($this->foto)('bco.jpg')],
        ],
        'distribucion' => [['pedido_id' => $this->a->id, 'monto' => '50000'], ['pedido_id' => $this->b->id, 'monto' => '100000'], ['pedido_id' => $this->c->id, 'monto' => '80000']],
    ])->assertCreated()->assertJson(['combinado' => true]);

    $pagos = Pago::query()->where('customer_id', $this->cliente->id)->orderBy('id')->get();

    // Parte 1 (90k): A 50k + B 40k. Parte 2 (140k): B 60k + C 80k.
    expect($pagos)->toHaveCount(2)
        ->and($pagos->pluck('grupo_pago')->unique()->count())->toBe(1)
        ->and($pagos[0]->grupo_pago)->toStartWith('cmb-')
        ->and($pagos->pluck('plataforma')->all())->toBe(['nequi', 'bancolombia'])
        ->and($pagos[0]->aplicaciones()->orderBy('order_id')->pluck('monto', 'order_id')->map(fn ($m) => (float) $m)->all())->toBe([$this->a->id => 50000.0, $this->b->id => 40000.0])
        ->and($pagos[1]->aplicaciones()->orderBy('order_id')->pluck('monto', 'order_id')->map(fn ($m) => (float) $m)->all())->toBe([$this->b->id => 60000.0, $this->c->id => 80000.0])
        ->and($pagos->every(fn ($p) => $p->eventos()->where('tipo', TipoEventoPago::EVIDENCIA_AGREGADA->value)->exists()))->toBeTrue()
        ->and(Storage::disk('private')->allFiles())->toHaveCount(2)
        ->and($respuesta->json('pagos'))->toHaveCount(2);

    expect(app(CarteraConsultaService::class)->carteraDelCliente($this->cliente->id, $this->actor)->carteraTotal)->toBe(0.0);
});

test('ABC-04 abono combinado: todo o nada (suma distinta de la distribucion, una linea mayor que el saldo); sin pagos ni archivos', function () {
    $servicio = app(RegistrarAbonoClienteService::class);
    $partes = fn () => [
        ['monto' => '50000', 'hora_pago' => '00:01', 'plataforma' => 'nequi', 'comprobante' => ($this->foto)('parte-a.jpg')],
        ['monto' => '50000', 'hora_pago' => '00:01', 'plataforma' => 'bancolombia', 'comprobante' => ($this->foto)('parte-b.jpg')],
    ];

    expect(($this->codigo)(fn () => $servicio->registrarAbonoCombinado($this->actor, $this->cliente->id, $partes(), ['fecha_pago' => now()->toDateString()],
        [['pedido_id' => $this->a->id, 'monto' => '50000']], 'abono-combinado-0004a')))->toBe(Rechazo::DISTRIBUCION_INVALIDA)
        // A solo debe 50k: la linea de 100k sobre A rompe la SEGUNDA parte despues de crear la primera → rollback total.
        ->and(($this->codigo)(fn () => $servicio->registrarAbonoCombinado($this->actor, $this->cliente->id, $partes(), ['fecha_pago' => now()->toDateString()],
            [['pedido_id' => $this->a->id, 'monto' => '100000']], 'abono-combinado-0004b')))->toBe(Rechazo::MONTO_EXCEDE_SALDO)
        ->and(Pago::query()->where('customer_id', $this->cliente->id)->count())->toBe(0)
        ->and(Storage::disk('private')->allFiles())->toBe([]);
});

test('ABC-05 abono combinado: reenviar el mismo intento (misma clave y archivos) no duplica', function () {
    $foto1 = ($this->foto)('uno.jpg');
    $foto2 = ($this->foto)('dos.jpg');
    $enviar = fn () => $this->actingAs($this->actor, 'admin')->post($this->url, [
        'fecha_pago' => now()->toDateString(), 'idempotency_key' => 'abono-combinado-0005',
        'partes' => [['monto' => '30000', 'hora_pago' => '00:01', 'plataforma' => 'nequi', 'comprobante' => $foto1], ['monto' => '20000', 'hora_pago' => '00:01', 'plataforma' => 'davivienda', 'comprobante' => $foto2]],
        'distribucion' => [['pedido_id' => $this->a->id, 'monto' => '50000']],
    ]);

    $enviar()->assertCreated()->assertJson(['duplicado' => false]);
    $enviar()->assertCreated()->assertJson(['duplicado' => true]);

    expect(Pago::query()->where('customer_id', $this->cliente->id)->count())->toBe(2)
        ->and(Storage::disk('private')->allFiles())->toHaveCount(2);
});
