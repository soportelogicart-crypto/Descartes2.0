<?php

declare(strict_types=1);

use Descartes\Api\Controllers\RestauranteController;
use Descartes\Api\Middleware\AuthMiddleware;
use Descartes\Api\Middleware\PermissionMiddleware;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Slim\App;
use Slim\Routing\RouteCollectorProxy;

/**
 * Rutas de restaurante (salas, mesas y cuentas abiertas). Solo MySQL.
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

  $app->group('/api/restaurante', function (RouteCollectorProxy $group) use ($setPermiso) {
    $group->get('/mapa', [RestauranteController::class, 'mapa'])
      ->add($setPermiso('restaurante', 'ver'));
    $group->get('/cocinas', [RestauranteController::class, 'listarCocinas'])
      ->add($setPermiso('restaurante', 'ver'));
    $group->post('/cocinas', [RestauranteController::class, 'crearCocina'])
      ->add($setPermiso('restaurante', 'editar'));
    $group->put('/cocinas/{codigo}', [RestauranteController::class, 'actualizarCocina'])
      ->add($setPermiso('restaurante', 'editar'));
    $group->delete('/cocinas/{codigo}', [RestauranteController::class, 'eliminarCocina'])
      ->add($setPermiso('restaurante', 'eliminar'));
    // Asignación de cocinas a artículos e impresoras de cocina por puesto.
    $group->get('/articulos/cocina', [RestauranteController::class, 'buscarArticulosCocina'])
      ->add($setPermiso('restaurante', 'ver'));
    $group->put('/articulos/{codigo}/cocinas', [RestauranteController::class, 'guardarCocinasArticulo'])
      ->add($setPermiso('restaurante', 'editar'));
    $group->get('/puestos/{puesto}/impresoras-cocina', [RestauranteController::class, 'impresorasCocinaPuesto'])
      ->add($setPermiso('restaurante', 'ver'));
    $group->put('/puestos/{puesto}/impresoras-cocina/{cocina}', [RestauranteController::class, 'guardarImpresorasCocinaPuesto'])
      ->add($setPermiso('restaurante', 'editar'));

    // Mensajes predefinidos para cocina.
    $group->get('/mensajes', [RestauranteController::class, 'listarMensajes'])
      ->add($setPermiso('restaurante', 'ver'));
    $group->post('/mensajes', [RestauranteController::class, 'crearMensaje'])
      ->add($setPermiso('restaurante', 'editar'));
    $group->delete('/mensajes/{id}', [RestauranteController::class, 'eliminarMensaje'])
      ->add($setPermiso('restaurante', 'eliminar'));

    // Comandas: envío desde la cuenta, pantalla de cocina y cola de impresión.
    $group->post('/cuentas/{empresa}/{tipo}/{albaran}/comanda', [RestauranteController::class, 'enviarComanda'])
      ->add($setPermiso('restaurante', 'editar'));
    $group->post('/cuentas/{empresa}/{tipo}/{albaran}/mensaje', [RestauranteController::class, 'enviarMensaje'])
      ->add($setPermiso('restaurante', 'editar'));
    $group->post('/cuentas/{empresa}/{tipo}/{albaran}/anular-linea', [RestauranteController::class, 'anularEnCocina'])
      ->add($setPermiso('restaurante', 'editar'));
    $group->post('/cuentas/{empresa}/{tipo}/{albaran}/anular-lineas', [RestauranteController::class, 'anularLineasEnCocina'])
      ->add($setPermiso('restaurante', 'editar'));
    // Cobro de un comensal: sus líneas pasan a un ticket propio y la cuenta sigue abierta con el resto.
    $group->post('/cuentas/{empresa}/{tipo}/{albaran}/cobrar-comensal', [RestauranteController::class, 'cobrarComensal'])
      ->add($setPermiso('restaurante', 'editar'));
    // Uso exclusivo de una cuenta: un solo terminal a la vez (concesión con caducidad).
    $group->post('/cuentas/{empresa}/{tipo}/{albaran}/bloqueo', [RestauranteController::class, 'bloquearCuenta'])
      ->add($setPermiso('restaurante', 'editar'));
    $group->delete('/cuentas/{empresa}/{tipo}/{albaran}/bloqueo', [RestauranteController::class, 'liberarCuenta'])
      ->add($setPermiso('restaurante', 'ver'));
    $group->get('/cocina/{empresa}/{cocina}/comandas', [RestauranteController::class, 'comandasCocina'])
      ->add($setPermiso('restaurante', 'ver'));
    // Cocina y puestos con impresora solo necesitan «ver»: cambiar el estado de una comanda
    // y confirmar una impresión no modifican cuentas ni catálogo.
    $group->put('/comandas/{empresa}/{id}/estado', [RestauranteController::class, 'cambiarEstadoComanda'])
      ->add($setPermiso('restaurante', 'ver'));
    $group->get('/cola-impresion/{empresa}/{puesto}', [RestauranteController::class, 'colaImpresion'])
      ->add($setPermiso('restaurante', 'ver'));
    $group->post('/cola-impresion/{empresa}/{id}/resultado', [RestauranteController::class, 'resultadoCola'])
      ->add($setPermiso('restaurante', 'ver'));

    $group->post('/salas', [RestauranteController::class, 'crearSala'])
      ->add($setPermiso('restaurante', 'editar'));
    $group->put('/salas/{empresa}/{sala}', [RestauranteController::class, 'actualizarSala'])
      ->add($setPermiso('restaurante', 'editar'));
    $group->delete('/salas/{empresa}/{sala}', [RestauranteController::class, 'eliminarSala'])
      ->add($setPermiso('restaurante', 'eliminar'));
    $group->put('/mesas/{empresa}/{mesa}', [RestauranteController::class, 'guardarMesa'])
      ->add($setPermiso('restaurante', 'editar'));
    $group->delete('/mesas/{empresa}/{mesa}', [RestauranteController::class, 'eliminarMesa'])
      ->add($setPermiso('restaurante', 'eliminar'));
    // Decoración del plano: plantas, muros, barra, puertas, ventanas y columnas.
    $group->post('/adornos', [RestauranteController::class, 'crearAdorno'])
      ->add($setPermiso('restaurante', 'editar'));
    $group->put('/adornos/{empresa}/{id}', [RestauranteController::class, 'guardarAdorno'])
      ->add($setPermiso('restaurante', 'editar'));
    $group->delete('/adornos/{empresa}/{id}', [RestauranteController::class, 'eliminarAdorno'])
      ->add($setPermiso('restaurante', 'eliminar'));
    $group->post('/mesas/{empresa}/{mesa}/ticket', [RestauranteController::class, 'vincularTicket'])
      ->add($setPermiso('restaurante', 'editar'));
    $group->post('/mesas/{empresa}/liberar-ticket', [RestauranteController::class, 'liberarTicket'])
      ->add($setPermiso('restaurante', 'editar'));
  })
    ->add(PermissionMiddleware::class)
    ->add(AuthMiddleware::class);
};
