<?php

declare(strict_types=1);

use Descartes\Api\Controllers\InventarioController;
use Descartes\Api\Middleware\AuthMiddleware;
use Descartes\Api\Middleware\PermissionMiddleware;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Slim\App;
use Slim\Routing\RouteCollectorProxy;

return function (App $app): void {
  $setPermiso = function (string $modulo, string $accion): callable {
    return function (ServerRequestInterface $request, RequestHandlerInterface $handler) use ($modulo, $accion) {
      return $handler->handle(
        $request
          ->withAttribute('permisoModulo', $modulo)
          ->withAttribute('permisoAccion', $accion)
      );
    };
  };

  $app->group('/api/inventario', function (RouteCollectorProxy $group) use ($setPermiso) {
    $group->get('/recuento', [InventarioController::class, 'estado'])
      ->add($setPermiso('inventario', 'ver'));
    $group->get('/recuento/previa', [InventarioController::class, 'previa'])
      ->add($setPermiso('inventario', 'ver'));
    $group->get('/recuento/hoja', [InventarioController::class, 'hoja'])
      ->add($setPermiso('inventario', 'ver'));
    $group->post('/recuento/congelar', [InventarioController::class, 'congelar'])
      ->add($setPermiso('inventario', 'crear'));
    $group->post('/recuento/linea', [InventarioController::class, 'anotar'])
      ->add($setPermiso('inventario', 'crear'));
    $group->post('/recuento/descartar', [InventarioController::class, 'descartar'])
      ->add($setPermiso('inventario', 'editar'));
    $group->post('/recuento/actualizar', [InventarioController::class, 'actualizar'])
      ->add($setPermiso('inventario', 'editar'));
    $group->post('/recuento/corregir', [InventarioController::class, 'corregir'])
      ->add($setPermiso('inventario', 'editar'));
    $group->post('/recuento/interpretar-hoja', [InventarioController::class, 'interpretarHoja'])
      ->add($setPermiso('inventario', 'crear'));
    $group->post('/recuento/aplicar-lote', [InventarioController::class, 'aplicarLote'])
      ->add($setPermiso('inventario', 'editar'));
  })
    ->add(PermissionMiddleware::class)
    ->add(AuthMiddleware::class);
};
