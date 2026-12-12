<?php

use ByLopez\Logistica\Services\Posventa\ConsultaPosventaService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

require_once __DIR__.'/../../../VentasAsesor/tests/helpersFase03b.php';

uses(TestCase::class);

/*
| POSVENTA · paso 3 del cambio: colores disponibles en la MISMA linea («tipo + color + genero», un configurable por color).
*/

/** Configurable cuyo nombre es «$tipo $color $genero» y cuyas variantes tienen ese color. */
function pvc_producto(string $tipo, string $color, string $genero): array
{
    $conf = f03b_configurable();
    $variantes = $conf->variants()->get()->all();
    $atributo = (int) DB::table('attributes')->where('code', 'color')->value('id');
    $opcion = (int) DB::table('attribute_options')->where('attribute_id', $atributo)->where('admin_name', $color)->value('id')
        ?: DB::table('attribute_options')->insertGetId(['attribute_id' => $atributo, 'admin_name' => $color, 'sort_order' => 99]);
    DB::table('attribute_option_translations')->where('attribute_option_id', $opcion)->where('locale', 'es')->delete();

    $canal = core()->getCurrentChannelCode();
    $nombrar = function (int $productId, string $nombre) use ($canal): void {
        DB::table('product_flat')->updateOrInsert(['product_id' => $productId, 'locale' => 'es', 'channel' => $canal], ['name' => $nombre, 'status' => 1]);
    };
    $nombrar((int) $conf->id, "{$tipo} {$color} {$genero}");

    foreach ($variantes as $i => $v) {
        DB::table('product_attribute_values')->where('product_id', $v->id)->where('attribute_id', $atributo)->update(['integer_value' => $opcion]);
        $nombrar((int) $v->id, "{$tipo} {$color} {$genero} T{$i}");
    }

    return ['padre' => $conf, 'variantes' => $variantes];
}

test('PV-38 ofrece los colores de la misma linea (el mismo primero) y la talla de la prenda; no mezcla genero ni otro tipo', function () {
    $tipo = 'Camiseta Prueba '.Str::random(6);
    $rojo = pvc_producto($tipo, 'Rojo', 'Hombre');
    $verde = pvc_producto($tipo, 'Verde Cali', 'Hombre');
    $mujer = pvc_producto($tipo, 'Negro', 'Mujer');

    $r = app(ConsultaPosventaService::class)->coloresDeLaLinea((int) $rojo['variantes'][1]->id);

    expect($r['talla'])->toBe('T1')
        ->and(array_column($r['colores'], 'color'))->toBe(['Rojo', 'Verde Cali'])
        ->and(array_column($r['colores'], 'padre_id'))->toBe([(int) $rojo['padre']->id, (int) $verde['padre']->id])
        ->and($r['colores'][0]['actual'])->toBeTrue()
        ->and($r['colores'][1]['actual'])->toBeFalse()
        ->and(array_column($r['colores'], 'padre_id'))->not->toContain((int) $mujer['padre']->id);
});

test('PV-39 si el nombre no contiene el color, no inventa colores (queda la busqueda)', function () {
    $conf = f03b_configurable();

    expect(app(ConsultaPosventaService::class)->coloresDeLaLinea((int) $conf->variants()->first()->id)['colores'])->toBe([])
        ->and(app(ConsultaPosventaService::class)->coloresDeLaLinea((int) $conf->id)['colores'])->toBe([]);
});
