<?php

declare(strict_types=1);

use Descartes\Api\Controllers\ListadosController;
use Descartes\Api\Middleware\AuthMiddleware;
use Descartes\Api\Middleware\PermissionMiddleware;
use Descartes\Api\Services\Listados\ListadosPermisosModulo;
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

  $permisoStockSubmenu = function (ServerRequestInterface $request, RequestHandlerInterface $handler) {
    $q = $request->getQueryParams();
    $modulo = ListadosPermisosModulo::stock($q['agruparPor'] ?? null);

    return $handler->handle(
      $request->withAttribute('permisoModulo', $modulo)->withAttribute('permisoAccion', 'ver')
    );
  };

  $app->group('/api/listados', function (RouteCollectorProxy $group) use ($setPermiso, $permisoStockSubmenu) {
    $group->get('/stock', [ListadosController::class, 'listStock'])
      ->add($permisoStockSubmenu);
    $group->get('/stock-minimos', [ListadosController::class, 'listStockMinimos'])
      ->add($setPermiso('listados-stock-minimos', 'ver'));
    $group->get('/informe-iva', [ListadosController::class, 'listInformeIva'])
      ->add($setPermiso('listados-informe-iva', 'ver'));
    $group->post('/informe-iva/pdf', [ListadosController::class, 'pdfInformeIva'])
      ->add($setPermiso('listados-informe-iva', 'ver'));
    $group->get('/informe-tickets', [ListadosController::class, 'listInformeTickets'])
      ->add($setPermiso('listados-informe-tickets', 'ver'));
    $group->get('/clientes', [ListadosController::class, 'listClientes'])
      ->add($setPermiso('listados-clientes', 'ver'));
    $group->get('/extracto-clientes', [ListadosController::class, 'listExtractoClientes'])
      ->add($setPermiso('listados-extracto-clientes', 'ver'));
    $group->get('/detalle-ventas', [ListadosController::class, 'listDetalleVentas'])
      ->add($setPermiso('listados-detalle-ventas', 'ver'));
    $group->get('/comisiones-proveedor', [ListadosController::class, 'listComisionesProveedor'])
      ->add($setPermiso('listados-comisiones-proveedor', 'ver'));
    $group->get('/comisiones-trabajadores', [ListadosController::class, 'listComisionesTrabajadores'])
      ->add($setPermiso('listados-comisiones-trabajadores', 'ver'));
    $group->get('/comisiones-albaranes', [ListadosController::class, 'listComisionesAlbaranes'])
      ->add($setPermiso('listados-comisiones-albaranes', 'ver'));
    $group->get('/pedidos-pendientes-entrega', [ListadosController::class, 'listPedidosPendientesEntrega'])
      ->add($setPermiso('listados-pendientes-entrega', 'ver'));
    $group->get('/pedidos-pendientes-entrega/{empresa}/{pedido}', [ListadosController::class, 'detallePedidoPendienteEntrega'])
      ->add($setPermiso('listados-pendientes-entrega', 'ver'));
    $group->get('/clientes-segmentacion', [ListadosController::class, 'listClientesSegmentacion'])
      ->add($setPermiso('listados-clientes', 'ver'));
    $group->get('/stock-analisis', [ListadosController::class, 'listStockAnalisis'])
      ->add($setPermiso('listados-stock', 'ver'));
    $group->get('/comparativa-ventas', [ListadosController::class, 'listComparativaVentas'])
      ->add($setPermiso('listados-detalle-ventas', 'ver'));
    $group->get('/cobros-pagos-forma-pago', [ListadosController::class, 'listCobrosPagosFormaPago'])
      ->add($setPermiso('listados-informe-iva', 'ver'));
    $group->get('/comparativa-contable', [ListadosController::class, 'listComparativaContable'])
      ->add($setPermiso('listados-informe-iva', 'ver'));
    $group->get('/cuadro-mando-financiero', [ListadosController::class, 'cuadroMandoFinanciero'])
      ->add($setPermiso('listados-informe-iva', 'ver'));
    $group->post('/conciliacion-norma43', [ListadosController::class, 'conciliarNorma43'])
      ->add($setPermiso('listados-informe-iva', 'ver'));
    $group->post('/amortizaciones-calcular', [ListadosController::class, 'calcularAmortizacion'])
      ->add($setPermiso('listados-informe-iva', 'ver'));
    $group->get('/control-horario/estado', [ListadosController::class, 'estadoControlHorario'])
      ->add($setPermiso('listados', 'ver'));
    $group->post('/control-horario/entrada', [ListadosController::class, 'entradaControlHorario'])
      ->add($setPermiso('listados', 'ver'));
    $group->post('/control-horario/salida', [ListadosController::class, 'salidaControlHorario'])
      ->add($setPermiso('listados', 'ver'));
    $group->get('/control-horario/listado', [ListadosController::class, 'listControlHorario'])
      ->add($setPermiso('listados', 'ver'));
  })
    ->add(PermissionMiddleware::class)
    ->add(AuthMiddleware::class);
};
