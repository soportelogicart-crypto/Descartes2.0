<?php

declare(strict_types=1);

namespace Descartes\Api\Controllers;

use Descartes\Api\Http\ErrorResponse;
use Descartes\Api\Services\PermissionService;
use Descartes\Api\Services\Tpv\TpvArticuloService;
use Descartes\Api\Services\Tpv\TpvClienteService;
use Descartes\Api\Services\Tpv\TpvContextoService;
use Descartes\Api\Services\Tpv\TpvTecladoService;
use Descartes\Api\Services\Tpv\TpvTicketEsperaService;
use Descartes\Api\Services\Ventas\ArqueoService;
use Descartes\Api\Services\Ventas\VentaConsultaService;
use Descartes\Api\Services\Ventas\VentaEmailService;
use Descartes\Api\Services\Ventas\ValesTipoLegacy;
use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;

/** TPV venta táctil (006). */
final class TpvController
{
  private TpvContextoService $contexto;
  private TpvTecladoService $teclado;
  private TpvArticuloService $articulos;
  private TpvClienteService $clientes;
  private TpvTicketEsperaService $ticketsEspera;
  private VentaEmailService $ventaEmail;
  private VentaConsultaService $ventas;
  private ArqueoService $arqueos;
  private PermissionService $permisos;

  public function __construct(
    TpvContextoService $contexto,
    TpvTecladoService $teclado,
    TpvArticuloService $articulos,
    TpvClienteService $clientes,
    TpvTicketEsperaService $ticketsEspera,
    VentaEmailService $ventaEmail,
    VentaConsultaService $ventas,
    ArqueoService $arqueos,
    PermissionService $permisos
  ) {
    $this->permisos = $permisos;
    $this->contexto = $contexto;
    $this->teclado = $teclado;
    $this->articulos = $articulos;
    $this->clientes = $clientes;
    $this->ticketsEspera = $ticketsEspera;
    $this->ventaEmail = $ventaEmail;
    $this->ventas = $ventas;
    $this->arqueos = $arqueos;
  }

  public function listVentas(Request $request, Response $response): Response
  {
    return $this->json($response, 200, $this->ventas->listar($request->getQueryParams()));
  }

  public function getVenta(Request $request, Response $response, array $args): Response
  {
    $item = $this->ventas->obtener(
      (string) ($args['empresa'] ?? ''),
      (string) ($args['tipo'] ?? ''),
      (int) ($args['albaran'] ?? 0)
    );
    if ($item === null) {
      return ErrorResponse::json($response, 404, 'Venta no encontrada', 'NO_ENCONTRADO');
    }
    return $this->json($response, 200, $item);
  }

  public function ping(Request $request, Response $response): Response
  {
    return $this->json($response, 200, [
      'ok' => true,
      'modulo' => 'tpv',
      'message' => 'API TPV montada',
    ]);
  }

  public function emailVenta(Request $request, Response $response, array $args): Response
  {
    $body = (array) json_decode((string) $request->getBody(), true);
    try {
      return $this->json($response, 200, $this->ventaEmail->enviar(
        (string) ($args['empresa'] ?? ''),
        (string) ($args['tipo'] ?? ''),
        (int) ($args['albaran'] ?? 0),
        (string) ($body['email'] ?? ''),
        isset($body['pdf']) ? (string) $body['pdf'] : null
      ));
    } catch (\InvalidArgumentException $e) {
      return ErrorResponse::json($response, 400, $e->getMessage(), 'VALIDACION');
    } catch (\Throwable $e) {
      return ErrorResponse::json($response, 500, $e->getMessage(), 'ERROR');
    }
  }

  public function getContexto(Request $request, Response $response): Response
  {
    $q = $request->getQueryParams();
    $empresa = trim((string) ($q['empresa'] ?? ''));
    $puesto = trim((string) ($q['puesto'] ?? ''));
    if ($empresa === '' || $puesto === '') {
      return ErrorResponse::json($response, 400, 'Query empresa y puesto son obligatorios', 'VALIDACION');
    }

    try {
      return $this->json($response, 200, $this->contexto->resolver($empresa, $puesto));
    } catch (\InvalidArgumentException $e) {
      return ErrorResponse::json($response, 400, $e->getMessage(), 'VALIDACION');
    } catch (\Throwable $e) {
      return ErrorResponse::json($response, 500, $e->getMessage(), 'ERROR');
    }
  }

  public function listTeclados(Request $request, Response $response): Response
  {
    try {
      return $this->json($response, 200, ['items' => $this->teclado->listarPlantillas()]);
    } catch (\Throwable $e) {
      return ErrorResponse::json($response, 500, $e->getMessage(), 'ERROR');
    }
  }

  public function crearTeclado(Request $request, Response $response): Response
  {
    $body = (array) json_decode((string) $request->getBody(), true);
    try {
      $creado = $this->teclado->crearPlantilla(
        isset($body['codigo']) ? (string) $body['codigo'] : null,
        isset($body['nombre']) ? (string) $body['nombre'] : null
      );
      return $this->json($response, 201, $creado);
    } catch (\InvalidArgumentException $e) {
      return ErrorResponse::json($response, 400, $e->getMessage(), 'VALIDACION');
    } catch (\RuntimeException $e) {
      if ((int) $e->getCode() === 409) {
        return ErrorResponse::json($response, 409, $e->getMessage(), 'CONFLICTO');
      }
      return ErrorResponse::json($response, 500, $e->getMessage(), 'ERROR');
    } catch (\Throwable $e) {
      return ErrorResponse::json($response, 500, $e->getMessage(), 'ERROR');
    }
  }

  public function imagenBoton(Request $request, Response $response): Response
  {
    $ruta = (string) ($request->getQueryParams()['ruta'] ?? '');
    try {
      return $this->json($response, 200, $this->teclado->imagenBoton($ruta));
    } catch (\Throwable $e) {
      return ErrorResponse::json($response, 500, $e->getMessage(), 'ERROR');
    }
  }

  public function getNivelTeclado(Request $request, Response $response, array $args): Response
  {
    $general = trim((string) ($args['general'] ?? ''));
    $nivel = trim((string) ($args['nivel'] ?? ''));
    if ($general === '' || $nivel === '') {
      return ErrorResponse::json($response, 400, 'Teclado y nivel son obligatorios', 'VALIDACION');
    }

    try {
      $data = $this->teclado->obtenerNivel($general, $nivel);
      if ($data === null) {
        return ErrorResponse::json($response, 404, 'Teclado no encontrado', 'NO_ENCONTRADO');
      }
      return $this->json($response, 200, $data);
    } catch (\InvalidArgumentException $e) {
      return ErrorResponse::json($response, 400, $e->getMessage(), 'VALIDACION');
    } catch (\Throwable $e) {
      return ErrorResponse::json($response, 500, $e->getMessage(), 'ERROR');
    }
  }

  public function guardarBotonTeclado(
    Request $request,
    Response $response,
    array $args
  ): Response {
    $general = trim((string) ($args['general'] ?? ''));
    $nivel = trim((string) ($args['nivel'] ?? ''));
    $posicion = (int) ($args['posicion'] ?? -1);
    $body = (array) json_decode((string) $request->getBody(), true);

    try {
      if ($nivel !== '000' && ($body['tipo'] ?? '') === 'articulo') {
        $articulo = trim((string) ($body['articulo'] ?? ''));
        if ($this->articulos->obtenerPrecio($articulo, 1) === null) {
          return ErrorResponse::json($response, 404, 'Artículo no encontrado', 'NO_ENCONTRADO');
        }
      }
      $nivelDestino = $this->teclado->guardarBoton($general, $nivel, $posicion, $body);
      return $this->json($response, 200, ['nivelDestino' => $nivelDestino]);
    } catch (\InvalidArgumentException $e) {
      return ErrorResponse::json($response, 400, $e->getMessage(), 'VALIDACION');
    } catch (\Throwable $e) {
      return ErrorResponse::json($response, 500, $e->getMessage(), 'ERROR');
    }
  }

  /** Familias o subfamilias para asignar a una tecla: ?tipo=familia|subfamilia&q=texto. */
  public function buscarClasificacionTeclado(Request $request, Response $response): Response
  {
    $q = $request->getQueryParams();
    try {
      $items = $this->teclado->buscarClasificacion(
        (string) ($q['tipo'] ?? ''),
        (string) ($q['q'] ?? ''),
        (int) ($q['limite'] ?? 30)
      );
      return $this->json($response, 200, ['items' => $items]);
    } catch (\InvalidArgumentException $e) {
      return ErrorResponse::json($response, 400, $e->getMessage(), 'VALIDACION');
    } catch (\Throwable $e) {
      return ErrorResponse::json($response, 500, $e->getMessage(), 'ERROR');
    }
  }

  public function contarSubnivelesTeclado(
    Request $request,
    Response $response,
    array $args
  ): Response {
    try {
      $total = $this->teclado->contarSubniveles(
        trim((string) ($args['general'] ?? '')),
        trim((string) ($args['nivel'] ?? '')),
        (int) ($args['posicion'] ?? -1)
      );
      return $this->json($response, 200, ['botones' => $total]);
    } catch (\InvalidArgumentException $e) {
      return ErrorResponse::json($response, 400, $e->getMessage(), 'VALIDACION');
    } catch (\Throwable $e) {
      return ErrorResponse::json($response, 500, $e->getMessage(), 'ERROR');
    }
  }

  public function borrarBotonTeclado(
    Request $request,
    Response $response,
    array $args
  ): Response {
    try {
      $this->teclado->borrarBoton(
        trim((string) ($args['general'] ?? '')),
        trim((string) ($args['nivel'] ?? '')),
        (int) ($args['posicion'] ?? -1)
      );
      return $response->withStatus(204);
    } catch (\InvalidArgumentException $e) {
      return ErrorResponse::json($response, 400, $e->getMessage(), 'VALIDACION');
    } catch (\Throwable $e) {
      return ErrorResponse::json($response, 500, $e->getMessage(), 'ERROR');
    }
  }

  public function intercambiarBotonesTeclado(
    Request $request,
    Response $response,
    array $args
  ): Response {
    $body = (array) json_decode((string) $request->getBody(), true);
    try {
      $this->teclado->intercambiar(
        trim((string) ($args['general'] ?? '')),
        trim((string) ($args['nivel'] ?? '')),
        (int) ($body['origen'] ?? -1),
        (int) ($body['destino'] ?? -1)
      );
      return $response->withStatus(204);
    } catch (\InvalidArgumentException $e) {
      return ErrorResponse::json($response, 400, $e->getMessage(), 'VALIDACION');
    } catch (\Throwable $e) {
      return ErrorResponse::json($response, 500, $e->getMessage(), 'ERROR');
    }
  }

  /** Búsqueda de clientes desde la caja (código, NIF, nombre o teléfono). */
  public function buscarClientes(Request $request, Response $response): Response
  {
    $q = $request->getQueryParams();
    $query = trim((string) ($q['q'] ?? ''));
    $limite = isset($q['limite']) ? (int) $q['limite'] : 30;

    try {
      return $this->json($response, 200, ['items' => $this->clientes->buscar($query, $limite)]);
    } catch (\InvalidArgumentException $e) {
      return ErrorResponse::json($response, 400, $e->getMessage(), 'VALIDACION');
    } catch (\Throwable $e) {
      return ErrorResponse::json($response, 500, $e->getMessage(), 'ERROR');
    }
  }

  public function listarTicketsEspera(Request $request, Response $response): Response
  {
    $q = $request->getQueryParams();
    try {
      return $this->json($response, 200, [
        'items' => $this->ticketsEspera->listar(
          trim((string) ($q['empresa'] ?? '')),
          trim((string) ($q['puesto'] ?? ''))
        ),
      ]);
    } catch (\InvalidArgumentException $e) {
      return ErrorResponse::json($response, 400, $e->getMessage(), 'VALIDACION');
    } catch (\Throwable $e) {
      return ErrorResponse::json($response, 500, $e->getMessage(), 'ERROR');
    }
  }

  public function ponerTicketEnEspera(Request $request, Response $response, array $args): Response
  {
    $body = (array) json_decode((string) $request->getBody(), true);
    try {
      return $this->json($response, 200, $this->ticketsEspera->ponerEnEspera(
        trim((string) ($args['empresa'] ?? '')),
        trim((string) ($args['tipo'] ?? '')),
        (int) ($args['albaran'] ?? 0),
        trim((string) ($body['puesto'] ?? ''))
      ));
    } catch (\InvalidArgumentException $e) {
      return ErrorResponse::json($response, 400, $e->getMessage(), 'VALIDACION');
    } catch (\RuntimeException $e) {
      $status = in_array($e->getCode(), [404, 409], true) ? $e->getCode() : 500;
      return ErrorResponse::json($response, $status, $e->getMessage(), $status === 409 ? 'CONFLICTO' : 'ERROR');
    } catch (\Throwable $e) {
      return ErrorResponse::json($response, 500, $e->getMessage(), 'ERROR');
    }
  }

  public function recuperarTicketEspera(Request $request, Response $response, array $args): Response
  {
    $body = (array) json_decode((string) $request->getBody(), true);
    try {
      return $this->json($response, 200, $this->ticketsEspera->recuperar(
        trim((string) ($args['empresa'] ?? '')),
        trim((string) ($args['tipo'] ?? '')),
        (int) ($args['albaran'] ?? 0),
        trim((string) ($body['puesto'] ?? ''))
      ));
    } catch (\InvalidArgumentException $e) {
      return ErrorResponse::json($response, 400, $e->getMessage(), 'VALIDACION');
    } catch (\RuntimeException $e) {
      $status = in_array($e->getCode(), [404, 409], true) ? $e->getCode() : 500;
      return ErrorResponse::json($response, $status, $e->getMessage(), $status === 409 ? 'CONFLICTO' : 'ERROR');
    } catch (\Throwable $e) {
      return ErrorResponse::json($response, 500, $e->getMessage(), 'ERROR');
    }
  }

  /** Entrada manual o por pistola: resuelve código, Alternativo o EAN y devuelve precio. */
  public function resolverArticulo(Request $request, Response $response): Response
  {
    $q = $request->getQueryParams();
    $query = trim((string) ($q['q'] ?? ''));
    if ($query === '') {
      return ErrorResponse::json($response, 400, 'Parámetro q obligatorio', 'VALIDACION');
    }

    $tarifa = isset($q['tarifa']) ? (int) $q['tarifa'] : 1;

    try {
      $data = $this->articulos->resolver($query, $tarifa);
      if ($data === null) {
        return ErrorResponse::json(
          $response,
          404,
          'No existe ningún artículo con código o EAN "' . $query . '"',
          'NO_ENCONTRADO'
        );
      }
      return $this->json($response, 200, $data);
    } catch (\InvalidArgumentException $e) {
      return ErrorResponse::json($response, 400, $e->getMessage(), 'VALIDACION');
    } catch (\Throwable $e) {
      return ErrorResponse::json($response, 500, $e->getMessage(), 'ERROR');
    }
  }

  /** Listas ligeras de filtros (proveedores, macrofamilias, familias, subfamilias) para el buscador TPV. */
  public function filtrosArticulos(Request $request, Response $response): Response
  {
    try {
      return $this->json($response, 200, $this->articulos->listarFiltros());
    } catch (\Throwable $e) {
      return ErrorResponse::json($response, 500, $e->getMessage(), 'ERROR');
    }
  }

  /** Búsqueda por código, descripción o filtros para venta rápida y caja. */
  public function buscarArticulos(Request $request, Response $response): Response
  {
    $q = $request->getQueryParams();
    $query = trim((string) ($q['q'] ?? ''));
    $tarifa = isset($q['tarifa']) ? (int) $q['tarifa'] : 1;
    $limite = isset($q['limite']) ? (int) $q['limite'] : 30;
    $ambito = trim((string) ($q['ambito'] ?? 'todos'));
    $filtros = [
      'proveedor' => trim((string) ($q['proveedor'] ?? '')),
      'macrofamilia' => trim((string) ($q['macrofamilia'] ?? '')),
      'familia' => trim((string) ($q['familia'] ?? '')),
      'subfamilia' => trim((string) ($q['subfamilia'] ?? '')),
      'soloConStock' => filter_var($q['soloConStock'] ?? false, FILTER_VALIDATE_BOOL),
    ];

    $conPrecios = filter_var($q['precios'] ?? false, FILTER_VALIDATE_BOOL);

    try {
      // Compra y margen solo para quien puede ver compras: la caja puede quedar a la vista del cliente.
      $usuario = $request->getAttribute('usuario') ?? $_SESSION['usuario'] ?? [];
      $verCompras = $conPrecios && $this->permisos->puede((array) $usuario, 'compras', 'ver');
      return $this->json($response, 200, [
        'items' => $this->articulos->buscar($query, $tarifa, $limite, $ambito, $filtros, $conPrecios, $verCompras),
      ]);
    } catch (\InvalidArgumentException $e) {
      return ErrorResponse::json($response, 400, $e->getMessage(), 'VALIDACION');
    } catch (\Throwable $e) {
      return ErrorResponse::json($response, 500, $e->getMessage(), 'ERROR');
    }
  }

  /** Emisión de vale regalo (entrada de caja subtipo R) desde TPV. */
  public function emitirValeRegalo(Request $request, Response $response, array $args): Response
  {
    $body = (array) ($request->getParsedBody() ?? []);
    if ($body === []) {
      $body = (array) json_decode((string) $request->getBody(), true);
    }
    $body['subtipo'] = ValesTipoLegacy::VALE_REGALO;

    try {
      $item = $this->arqueos->movimientoCaja(
        trim((string) ($args['empresa'] ?? '')),
        trim((string) ($args['puesto'] ?? '')),
        (int) ($args['sesion'] ?? 0),
        'entrada',
        $body
      );

      return $this->json($response, 200, $item);
    } catch (\InvalidArgumentException $e) {
      return ErrorResponse::json($response, 400, $e->getMessage(), 'VALIDACION');
    } catch (\Throwable $e) {
      return ErrorResponse::json($response, 500, $e->getMessage(), 'ERROR');
    }
  }

  public function getArticuloPrecio(Request $request, Response $response, array $args): Response
  {
    $codigo = trim((string) ($args['codigo'] ?? ''));
    if ($codigo === '') {
      return ErrorResponse::json($response, 400, 'Código de artículo obligatorio', 'VALIDACION');
    }

    $q = $request->getQueryParams();
    $tarifa = isset($q['tarifa']) ? (int) $q['tarifa'] : 1;

    try {
      $data = $this->articulos->obtenerPrecio($codigo, $tarifa);
      if ($data === null) {
        return ErrorResponse::json($response, 404, 'Artículo no encontrado', 'NO_ENCONTRADO');
      }
      return $this->json($response, 200, $data);
    } catch (\InvalidArgumentException $e) {
      return ErrorResponse::json($response, 400, $e->getMessage(), 'VALIDACION');
    } catch (\Throwable $e) {
      return ErrorResponse::json($response, 500, $e->getMessage(), 'ERROR');
    }
  }

  /** Guarda en el artículo el precio de venta de una tarifa (1 a 9) tecleado en caja o en sala. */
  public function guardarPrecioTarifaArticulo(Request $request, Response $response, array $args): Response
  {
    $codigo = trim((string) ($args['codigo'] ?? ''));
    $body = (array) ($request->getParsedBody() ?? []);
    if ($body === []) {
      $body = (array) json_decode((string) $request->getBody(), true);
    }
    $tarifa = (int) ($body['tarifa'] ?? 0);
    $precio = (float) str_replace(',', '.', (string) ($body['precio'] ?? 0));

    try {
      return $this->json($response, 200, $this->articulos->guardarPrecioTarifa($codigo, $tarifa, $precio));
    } catch (\InvalidArgumentException $e) {
      return ErrorResponse::json($response, 400, $e->getMessage(), 'VALIDACION');
    } catch (\Throwable $e) {
      return ErrorResponse::json($response, 500, $e->getMessage(), 'ERROR');
    }
  }

  /**
   * @param array<string, mixed> $data
   */
  private function json(Response $response, int $status, array $data): Response
  {
    $response->getBody()->write(json_encode($data, JSON_UNESCAPED_UNICODE));
    return $response->withHeader('Content-Type', 'application/json')->withStatus($status);
  }
}
