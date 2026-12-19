<?php

/*
 * A list where a page expects one value (`?q[]=1`, a hand-edited URL) is
 * ignored: the page opens with its defaults instead of failing with a 500.
 */

use App\Models\User;

test('a page with lists in its URL opens with its defaults', function (string $uri, string $params) {
    $admin = User::factory()->create();
    $admin->assignRole('administrador');

    $response = $this->actingAs($admin)->get("/{$uri}?{$params}");

    expect($response->baseResponse->getStatusCode())->toBeLessThan(500);
})->with([
    ['cirugia', 'semana[]=1'],
    ['cirugia/pacientes/buscar', 'q[]=1'],
    ['citas', 'date[]=1'],
    ['citas/pacientes/buscar', 'q[]=1'],
    ['cuadre-de-caja/dia', 'fecha[]=1'],
    ['cuentas-por-cobrar', 'factura[]=1'],
    ['emergencia/pacientes/buscar', 'q[]=1'],
    ['facturas', 'q[]=1'],
    ['facturas', 'periodo=rango&desde[]=1&hasta[]=1'],
    ['facturas/exportar', 'q[]=1&desde[]=1&hasta[]=1'],
    ['imagenes', 'estado[]=1&q[]=1&rango[]=1'],
    ['internamiento/pacientes/buscar', 'q[]=1'],
    ['laboratorio', 'q[]=1&rango[]=1&vista[]=1'],
    ['pacientes', 'filter[]=1&q[]=1&sort[]=1'],
    ['pacientes/buscar', 'q[]=1'],
    ['registro', 'documento[]=1&nombre[]=1'],
    ['registro/pacientes/buscar', 'q[]=1'],
    ['registro/pacientes/existe', 'documento[]=1&tipo[]=1'],
]);

test('the results portal with a list as its code opens the access page', function () {
    $this->get('/resultados?c[]=1')->assertOk();
});

test('a list is ignored but the other values of the URL are kept', function () {
    $admin = User::factory()->create();
    $admin->assignRole('administrador');

    $this->actingAs($admin)->get('/facturas?q[]=1&estado=anulada')
        ->assertOk()
        ->assertInertia(fn ($page) => $page->where('filters.estado', 'anulada')->where('filters.q', ''));
});
