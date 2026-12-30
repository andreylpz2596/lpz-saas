<?php

use ByLopez\CorteConfeccion\Comprobantes\BorradorOperacion;
use ByLopez\CorteConfeccion\Comprobantes\ParserTextoComprobante;

/*
| Doc. 38 · lector 3.5: numero, ultimos 4 o llave de DESTINO (a donde entro el dinero), con los comprobantes sinteticos.
| El numero de ORIGEN («Desde», «Cuenta origen») nunca se toma como destino.
*/

$casos = require __DIR__.'/../Fixtures/ComprobantesSinteticos.php';

$esperados = [
    'nequi_envio' => ['numero' => '3000000001', 'ultimos4' => '0001'],
    'daviplata_a_daviplata' => ['numero' => '3000000002', 'ultimos4' => '0002'],
    'bold_llaves_bre_b' => ['numero' => '3000000004'],
    'nequi_corresponsal_puntored' => ['numero' => '3100000006'],
    'nequi_llave_a_bancolombia' => ['numero' => '0012345678'],
    'davivienda_transferir_a_llave_bre_b' => ['numero' => '3000000020'],
    'daviplata_recortado_sin_aprobacion' => ['numero' => '3000000022'],
    'wompi_corresponsal_bancolombia_recarga_nequi' => ['numero' => '3000000024'],
    'bancolombia_app_producto_destino' => ['numero' => '3000000025'],
    'bancolombia_correo_pago_recibido_llave' => ['numero' => '0011223344', 'ultimos4' => '1234'],
    'bancolombia_sms_transferencia_enviada' => ['numero' => null, 'ultimos4' => '9012'],
    'nu_bre_b_llave_con_4x1000' => ['numero' => '0011223344'],
    'davivienda_compra_qr_redeban' => ['numero' => null, 'ultimos4' => null, 'llave' => null],
    'para_seguido_del_nombre' => ['numero' => null, 'ultimos4' => null, 'llave' => null],
];

foreach ($esperados as $nombre => $esperado) {
    test("destino {$nombre}", function () use ($casos, $nombre, $esperado) {
        $b = (new ParserTextoComprobante)->parsear($casos[$nombre]['texto']);

        foreach ($esperado as $campo => $valor) {
            expect($b->destino[$campo])->toBe($valor, "{$nombre}.{$campo}");
        }
    });
}

test('el numero de origen («Desde») nunca se toma como destino', function () use ($casos) {
    $b = (new ParserTextoComprobante)->parsear($casos['daviplata_a_daviplata']['texto']);

    expect($b->destino['numero'])->toBe('3000000002')->not->toBe('3000000003');
});

test('una llave alias (@) se lee como llave en minusculas y el celular con 57 pierde el indicativo', function () {
    $b = (new ParserTextoComprobante)->parsear("Envío exitoso\nTransferiste a la llave @TiendaPrueba\nValor\n\$ 50.000\nFecha 20 de noviembre de 2026");
    expect($b->destino['llave'])->toBe('@tiendaprueba');

    $c = (new ParserTextoComprobante)->parsear("Envío Realizado\nNúmero Nequi\n57 300 000 0099\nValor \$ 10.000");
    expect($c->destino['numero'])->toBe('3000000099');
});

test('el destino viaja en el arreglo del borrador y es la version 3.5', function () use ($casos) {
    $b = (new ParserTextoComprobante)->parsear($casos['nequi_envio']['texto']);
    $copia = BorradorOperacion::desdeArray($b->aArray());

    expect($copia->destino)->toBe($b->destino)->and(ParserTextoComprobante::VERSION)->toBe('3.5');
});
