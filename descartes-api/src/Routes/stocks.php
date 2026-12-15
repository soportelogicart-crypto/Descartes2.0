<?php

declare(strict_types=1);

use Descartes\Api\Controllers\StocksController;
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

  $app->group('/api/stocks', function (RouteCollectorProxy $group) use ($setPermiso) {
    $group->get('/movimientos', [StocksController::class, 'listar'])
      ->add($setPermiso('inventario', 'ver'));
    $group->get('/movimientos/{empresa}/{albaran}', [StocksController::class, 'obtener'])
      ->add($setPermiso('inventario', 'ver'));
    $group->post('/movimientos', [StocksController::class, 'crear'])
      ->add($setPermiso('inventario', 'crear'));
    $group->put('/movimientos/{empresa}/{albaran}', [StocksController::class, 'editar'])
      ->add($setPermiso('inventario', 'editar'));
    $group->delete('/movimientos/{empresa}/{albaran}', [StocksController::class, 'eliminar'])
      ->add($setPermiso('inventario', 'editar'));
    $group->post('/movimientos/{empresa}/{albaran}/actualizar', [StocksController::class, 'actualizar'])
      ->add($setPermiso('inventario', 'editar'));
    $group->post('/movimientos/generar-recarga', [StocksController::class, 'generarRecarga'])
      ->add($setPermiso('inventario', 'crear'));

    $group->get('/minimos', [StocksController::class, 'listarMinimos'])
      ->add($setPermiso('inventario', 'ver'));
    $group->put('/minimos', [StocksController::class, 'guardarMinimo'])
      ->add($setPermiso('inventario', 'editar'));
    $group->get('/alertas-minimos', [StocksController::class, 'alertasMinimos'])
      ->add($setPermiso('inventario', 'ver'));
  })
    ->add(PermissionMiddleware::class)
    ->add(AuthMiddleware::class);
};
