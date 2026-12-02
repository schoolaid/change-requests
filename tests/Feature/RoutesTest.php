<?php

use Illuminate\Routing\RouteCollection;
use Illuminate\Support\Facades\Route;

it('registra las seis rutas con el prefijo de la config', function () {
    $routes = collect(app('router')->getRoutes()->getRoutesByName())
        ->filter(fn ($route, $name) => str_starts_with($name, 'change-requests.'));

    expect($routes->keys()->sort()->values()->all())->toBe([
        'change-requests.catalogs',
        'change-requests.index',
        'change-requests.messages.store',
        'change-requests.show',
        'change-requests.status.update',
        'change-requests.store',
    ])->and($routes->every(fn ($route) => str_starts_with($route->uri(), 'web-api/change-requests')))
        ->toBeTrue();
});

it('registra las rutas del modo propio por defecto', function () {
    expect(Route::has('change-requests.index'))->toBeTrue();
});

it('no registra las rutas del modo propio con route.enabled en false', function () {
    // Las rutas se cargan al bootear el provider: se vacía el router y se vuelve a cargar el
    // archivo con la config ya cambiada, que es lo que vería una app que la fije antes.
    config()->set('change-requests.route.enabled', false);
    config()->set('change-requests.said_route', [
        'enabled' => true,
        'prefix' => 'web-api/said/change-requests',
        'middleware' => ['web', 'auth'],
    ]);

    Route::setRoutes(new RouteCollection);
    require __DIR__ . '/../../routes/api.php';
    Route::getRoutes()->refreshNameLookups();

    expect(Route::has('change-requests.index'))->toBeFalse()
        ->and(Route::has('change-requests.said.index'))->toBeTrue();
});
