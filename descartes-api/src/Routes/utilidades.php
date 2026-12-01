<?php

declare(strict_types=1);

use Descartes\Api\Controllers\UtilidadesController;
use Descartes\Api\Middleware\AuthMiddleware;
use Descartes\Api\Middleware\PermissionMiddleware;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Slim\App;
use Slim\Routing\RouteCollectorProxy;

/**
 * Utilidades de la gestión: exportar / importar el catálogo (macrofamilias, familias, subfamilias y artículos) en Excel.
 * Exportar pide ver artículos; importar pide editar artículos y, dentro, el permiso de cada hoja según lo que cambie.
 */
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

  $app->group('/api/utilidades', function (RouteCollectorProxy $group) use ($setPermiso) {
    $group->get('/catalogo-excel', [UtilidadesController::class, 'exportarCatalogo'])
      ->add($setPermiso('articulos', 'ver'));
    $group->post('/catalogo-excel/importar', [UtilidadesController::class, 'importarCatalogo'])
      ->add($setPermiso('articulos', 'editar'));
    $group->get('/teclado-excel', [UtilidadesController::class, 'exportarTeclado'])
      ->add($setPermiso('tpv', 'ver'));
    $group->post('/teclado-excel/importar', [UtilidadesController::class, 'importarTeclado'])
      ->add($setPermiso('tpv', 'editar'));
    // Ventas para Factusol: exportar (nuevas por defecto, todas o un lote), resumen y historial de lotes.
    $group->get('/factusol-ventas', [UtilidadesController::class, 'exportarFactusol'])
      ->add($setPermiso('ventas', 'ver'));
    $group->get('/factusol-ventas/resumen', [UtilidadesController::class, 'resumenFactusol'])
      ->add($setPermiso('ventas', 'ver'));
    $group->get('/factusol-ventas/lotes', [UtilidadesController::class, 'lotesFactusol'])
      ->add($setPermiso('ventas', 'ver'));
  })
  ->add(PermissionMiddleware::class)
  ->add(AuthMiddleware::class);
};
