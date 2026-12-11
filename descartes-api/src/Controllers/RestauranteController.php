<?php

declare(strict_types=1);

namespace Descartes\Api\Controllers;

use Descartes\Api\Http\ErrorResponse;
use Descartes\Api\Services\PermissionService;
use Descartes\Api\Services\Restaurante\RestauranteDivisionService;
use Descartes\Api\Services\Restaurante\RestauranteService;
use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;

/** Restaurante: salas, mesas y cuentas abiertas por mesa. */
final class RestauranteController
{
  private RestauranteService $servicio;
  private RestauranteDivisionService $division;
  private PermissionService $permisos;

  public function __construct(
    RestauranteService $servicio,
    RestauranteDivisionService $division,
    PermissionService $permisos
  ) {
    $this->servicio = $servicio;
    $this->division = $division;
    $this->permisos = $permisos;
  }

  public function mapa(Request $request, Response $response): Response
  {
    $consulta = $request->getQueryParams();
    $empresa = (string) ($consulta['empresa'] ?? '');
    $sesion = (string) ($consulta['sesion'] ?? '');
    return $this->ejecutar($response, fn () => $this->servicio->mapa($empresa, $sesion));
  }

  public function crearSala(Request $request, Response $response): Response
  {
    $datos = $this->cuerpo($request);
    $empresa = (string) ($datos['empresa'] ?? '');
    return $this->ejecutar($response, fn () => $this->servicio->guardarSala($empresa, null, $datos), 201);
  }

  public function actualizarSala(Request $request, Response $response, array $args): Response
  {
    $datos = $this->cuerpo($request);
    $empresa = (string) ($args['empresa'] ?? '');
    $sala = (int) ($args['sala'] ?? 0);
    return $this->ejecutar($response, fn () => $this->servicio->guardarSala($empresa, $sala, $datos));
  }

  public function eliminarSala(Request $request, Response $response, array $args): Response
  {
    $empresa = (string) ($args['empresa'] ?? '');
    $sala = (int) ($args['sala'] ?? 0);
    return $this->ejecutar($response, function () use ($empresa, $sala) {
      $this->servicio->eliminarSala($empresa, $sala);
      return ['ok' => true];
    });
  }

  public function listarCocinas(Request $request, Response $response): Response
  {
    $empresa = (string) ($request->getQueryParams()['empresa'] ?? '');
    return $this->ejecutar($response, fn () => ['items' => $this->servicio->listarCocinas($empresa)]);
  }

  public function crearCocina(Request $request, Response $response): Response
  {
    $datos = $this->cuerpo($request);
    $empresa = (string) ($datos['empresa'] ?? '');
    return $this->ejecutar($response, fn () => $this->servicio->guardarCocina($empresa, null, $datos), 201);
  }

  public function actualizarCocina(Request $request, Response $response, array $args): Response
  {
    $datos = $this->cuerpo($request);
    $empresa = (string) ($datos['empresa'] ?? '');
    $codigo = (int) ($args['codigo'] ?? 0);
    return $this->ejecutar($response, fn () => $this->servicio->guardarCocina($empresa, $codigo, $datos));
  }

  public function eliminarCocina(Request $request, Response $response, array $args): Response
  {
    $empresa = (string) ($request->getQueryParams()['empresa'] ?? '');
    $codigo = (int) ($args['codigo'] ?? 0);
    return $this->ejecutar($response, function () use ($empresa, $codigo) {
      $this->servicio->eliminarCocina($empresa, $codigo);
      return ['ok' => true];
    });
  }

  public function guardarMesa(Request $request, Response $response, array $args): Response
  {
    $datos = $this->cuerpo($request);
    $empresa = (string) ($args['empresa'] ?? '');
    $mesa = (int) ($args['mesa'] ?? 0);
    return $this->ejecutar($response, fn () => $this->servicio->guardarMesa($empresa, $mesa, $datos));
  }

  public function eliminarMesa(Request $request, Response $response, array $args): Response
  {
    $empresa = (string) ($args['empresa'] ?? '');
    $mesa = (int) ($args['mesa'] ?? 0);
    return $this->ejecutar($response, function () use ($empresa, $mesa) {
      $this->servicio->eliminarMesa($empresa, $mesa);
      return ['ok' => true];
    });
  }

  public function crearAdorno(Request $request, Response $response): Response
  {
    $datos = $this->cuerpo($request);
    $empresa = (string) ($datos['empresa'] ?? '');
    return $this->ejecutar($response, fn () => $this->servicio->crearAdorno($empresa, $datos), 201);
  }

  public function guardarAdorno(Request $request, Response $response, array $args): Response
  {
    $datos = $this->cuerpo($request);
    $empresa = (string) ($args['empresa'] ?? '');
    $id = (int) ($args['id'] ?? 0);
    return $this->ejecutar($response, fn () => $this->servicio->guardarAdorno($empresa, $id, $datos));
  }

  public function eliminarAdorno(Request $request, Response $response, array $args): Response
  {
    $empresa = (string) ($args['empresa'] ?? '');
    $id = (int) ($args['id'] ?? 0);
    return $this->ejecutar($response, function () use ($empresa, $id) {
      $this->servicio->eliminarAdorno($empresa, $id);
      return ['ok' => true];
    });
  }

  /** Asigna la mesa a un ticket abierto (creado antes con el flujo de ventas normal). */
  public function vincularTicket(Request $request, Response $response, array $args): Response
  {
    $datos = $this->cuerpo($request);
    $empresa = (string) ($args['empresa'] ?? '');
    $mesa = (int) ($args['mesa'] ?? 0);
    return $this->ejecutar($response, fn () => $this->servicio->vincularTicket(
      $empresa,
      (string) ($datos['tipo'] ?? 'A'),
      (int) ($datos['albaran'] ?? 0),
      (string) ($datos['puesto'] ?? ''),
      $mesa,
      (int) ($datos['comensales'] ?? 0)
    ));
  }

  public function liberarTicket(Request $request, Response $response, array $args): Response
  {
    $datos = $this->cuerpo($request);
    $empresa = (string) ($args['empresa'] ?? '');
    return $this->ejecutar($response, function () use ($empresa, $datos) {
      $this->servicio->liberarTicket(
        $empresa,
        (string) ($datos['tipo'] ?? 'A'),
        (int) ($datos['albaran'] ?? 0),
        (string) ($datos['puesto'] ?? '')
      );
      return ['ok' => true];
    });
  }

  /** @return array<string, mixed> */
  public function buscarArticulosCocina(Request $request, Response $response): Response
  {
    $params = $request->getQueryParams();
    $empresa = (string) ($params['empresa'] ?? '');
    $q = (string) ($params['q'] ?? '');
    return $this->ejecutar($response, fn () => ['items' => $this->servicio->buscarArticulosCocina($empresa, $q)]);
  }

  public function guardarCocinasArticulo(Request $request, Response $response, array $args): Response
  {
    $datos = $this->cuerpo($request);
    $empresa = (string) ($datos['empresa'] ?? '');
    $codigo = (string) ($args['codigo'] ?? '');
    $cocina = (int) ($datos['cocina'] ?? 0);
    $cocina2 = (int) ($datos['cocina2'] ?? 0);
    return $this->ejecutar($response, fn () => $this->servicio->guardarCocinasArticulo($empresa, $codigo, $cocina, $cocina2));
  }

  public function impresorasCocinaPuesto(Request $request, Response $response, array $args): Response
  {
    $empresa = (string) ($request->getQueryParams()['empresa'] ?? '');
    $puesto = (string) ($args['puesto'] ?? '');
    return $this->ejecutar($response, fn () => ['items' => $this->servicio->impresorasCocinaPuesto($empresa, $puesto)]);
  }

  public function guardarImpresorasCocinaPuesto(Request $request, Response $response, array $args): Response
  {
    $datos = $this->cuerpo($request);
    $empresa = (string) ($datos['empresa'] ?? '');
    $puesto = (string) ($args['puesto'] ?? '');
    $cocina = (int) ($args['cocina'] ?? 0);
    return $this->ejecutar($response, fn () => $this->servicio->guardarImpresorasCocinaPuesto($empresa, $puesto, $cocina, $datos));
  }

  public function enviarComanda(Request $request, Response $response, array $args): Response
  {
    $datos = $this->cuerpo($request);
    $empresa = (string) ($args['empresa'] ?? '');
    $tipo = (string) ($args['tipo'] ?? '');
    $albaran = (int) ($args['albaran'] ?? 0);
    $puesto = (string) ($datos['puesto'] ?? '');
    $soloSiHay = filter_var($datos['soloSiHay'] ?? false, FILTER_VALIDATE_BOOLEAN);
    $sesion = (string) ($datos['sesion'] ?? '');
    return $this->ejecutar($response, function () use ($empresa, $tipo, $albaran, $puesto, $soloSiHay, $sesion) {
      $this->servicio->exigirBloqueo($empresa, $tipo, $albaran, $sesion);
      return $this->servicio->enviarComanda($empresa, $tipo, $albaran, $puesto, $soloSiHay);
    }, 201);
  }

  /**
   * Cobra las líneas de un comensal en un ticket propio (ticket o factura) y deja la cuenta de la
   * mesa abierta con el resto. Cerrar un ticket es una venta: además de `restaurante.editar` exige
   * el permiso `ventas.editar`, el mismo que la ruta de finalizar ventas.
   */
  public function cobrarComensal(Request $request, Response $response, array $args): Response
  {
    $datos = $this->cuerpo($request);
    $empresa = (string) ($args['empresa'] ?? '');
    $tipo = (string) ($args['tipo'] ?? '');
    $albaran = (int) ($args['albaran'] ?? 0);
    $sesion = (string) ($datos['sesion'] ?? '');
    $lineas = is_array($datos['lineas'] ?? null) ? array_values($datos['lineas']) : [];
    $cierre = $datos;
    unset($cierre['sesion'], $cierre['lineas']);

    $usuario = $request->getAttribute('usuario') ?? $_SESSION['usuario'] ?? null;
    if (!is_array($usuario) || !$this->permisos->puede($usuario, 'ventas', 'editar')) {
      return ErrorResponse::json($response, 403, 'No tiene permiso para esta accion', 'PERMISO_INSUFICIENTE');
    }

    return $this->ejecutar($response, function () use ($empresa, $tipo, $albaran, $sesion, $lineas, $cierre) {
      $this->servicio->exigirBloqueo($empresa, $tipo, $albaran, $sesion);
      return $this->division->cobrarComensal($empresa, $tipo, $albaran, $lineas, $cierre);
    }, 201);
  }

  /** Reserva (o renueva) la cuenta para el terminal que la está usando. */
  public function bloquearCuenta(Request $request, Response $response, array $args): Response
  {
    $datos = $this->cuerpo($request);
    $empresa = (string) ($args['empresa'] ?? '');
    $tipo = (string) ($args['tipo'] ?? '');
    $albaran = (int) ($args['albaran'] ?? 0);
    $forzar = filter_var($datos['forzar'] ?? false, FILTER_VALIDATE_BOOLEAN);
    return $this->ejecutar($response, fn () => $this->servicio->bloquearCuenta(
      $empresa,
      $tipo,
      $albaran,
      (string) ($datos['sesion'] ?? ''),
      (string) ($datos['puesto'] ?? ''),
      (string) ($datos['usuario'] ?? ''),
      $forzar
    ));
  }

  public function liberarCuenta(Request $request, Response $response, array $args): Response
  {
    $datos = $this->cuerpo($request);
    $empresa = (string) ($args['empresa'] ?? '');
    $tipo = (string) ($args['tipo'] ?? '');
    $albaran = (int) ($args['albaran'] ?? 0);
    $sesion = (string) ($datos['sesion'] ?? $request->getQueryParams()['sesion'] ?? '');
    return $this->ejecutar($response, function () use ($empresa, $tipo, $albaran, $sesion) {
      $this->servicio->liberarCuenta($empresa, $tipo, $albaran, $sesion);
      return ['ok' => true];
    });
  }

  /** Anula en cocina unidades de una línea ya enviada (comanda «ANULACION»). */
  public function anularEnCocina(Request $request, Response $response, array $args): Response
  {
    $datos = $this->cuerpo($request);
    $empresa = (string) ($args['empresa'] ?? '');
    $tipo = (string) ($args['tipo'] ?? '');
    $albaran = (int) ($args['albaran'] ?? 0);
    $puesto = (string) ($datos['puesto'] ?? '');
    $nroLin = (int) ($datos['nroLin'] ?? 0);
    $cantidad = (float) ($datos['cantidad'] ?? 0);    $sesion = (string) ($datos['sesion'] ?? '');
    return $this->ejecutar($response, function () use ($empresa, $tipo, $albaran, $puesto, $nroLin, $cantidad, $sesion) {
      $this->servicio->exigirBloqueo($empresa, $tipo, $albaran, $sesion);
      return $this->servicio->anularEnCocina($empresa, $tipo, $albaran, $puesto, $nroLin, $cantidad);
    }, 201);
  }

  /** Anula en cocina varias líneas a la vez («Anular todo»): un solo ticket de anulación por cocina. */
  public function anularLineasEnCocina(Request $request, Response $response, array $args): Response
  {
    $datos = $this->cuerpo($request);
    $empresa = (string) ($args['empresa'] ?? '');
    $tipo = (string) ($args['tipo'] ?? '');
    $albaran = (int) ($args['albaran'] ?? 0);
    $puesto = (string) ($datos['puesto'] ?? '');
    $lineas = is_array($datos['lineas'] ?? null) ? array_values($datos['lineas']) : [];    $sesion = (string) ($datos['sesion'] ?? '');
    return $this->ejecutar($response, function () use ($empresa, $tipo, $albaran, $puesto, $lineas, $sesion) {
      $this->servicio->exigirBloqueo($empresa, $tipo, $albaran, $sesion);
      return $this->servicio->anularLineasEnCocina($empresa, $tipo, $albaran, $puesto, $lineas);
    }, 201);
  }

  public function enviarMensaje(Request $request, Response $response, array $args): Response
  {
    $datos = $this->cuerpo($request);
    $empresa = (string) ($args['empresa'] ?? '');
    $tipo = (string) ($args['tipo'] ?? '');
    $albaran = (int) ($args['albaran'] ?? 0);
    $puesto = (string) ($datos['puesto'] ?? '');
    // `cocinas`: lista de cocinas elegidas (vacía = todas). `cocina` sigue admitido por compatibilidad.
    $cocina = is_array($datos['cocinas'] ?? null) ? array_values($datos['cocinas']) : (int) ($datos['cocina'] ?? 0);
    $texto = (string) ($datos['texto'] ?? '');
    $sesion = (string) ($datos['sesion'] ?? '');
    return $this->ejecutar($response, function () use ($empresa, $tipo, $albaran, $puesto, $cocina, $texto, $sesion) {
      $this->servicio->exigirBloqueo($empresa, $tipo, $albaran, $sesion);
      return $this->servicio->enviarMensaje($empresa, $tipo, $albaran, $puesto, $cocina, $texto);
    }, 201);
  }

  public function listarMensajes(Request $request, Response $response): Response
  {
    $consulta = $request->getQueryParams();
    $empresa = (string) ($consulta['empresa'] ?? '');
    $tipo = (string) ($consulta['tipo'] ?? '');
    return $this->ejecutar($response, fn () => ['items' => $this->servicio->listarMensajes($empresa, $tipo)]);
  }

  public function crearMensaje(Request $request, Response $response): Response
  {
    $datos = $this->cuerpo($request);
    $empresa = (string) ($datos['empresa'] ?? '');
    $texto = (string) ($datos['texto'] ?? '');
    $tipo = (string) ($datos['tipo'] ?? 'mesa');
    return $this->ejecutar($response, fn () => $this->servicio->crearMensaje($empresa, $texto, $tipo), 201);
  }

  public function eliminarMensaje(Request $request, Response $response, array $args): Response
  {
    $empresa = (string) ($request->getQueryParams()['empresa'] ?? '');
    $id = (int) ($args['id'] ?? 0);
    return $this->ejecutar($response, function () use ($empresa, $id) {
      $this->servicio->eliminarMensaje($empresa, $id);
      return ['ok' => true];
    });
  }

  public function comandasCocina(Request $request, Response $response, array $args): Response
  {
    $empresa = (string) ($args['empresa'] ?? '');
    $cocina = (int) ($args['cocina'] ?? 0);
    return $this->ejecutar($response, fn () => ['items' => $this->servicio->comandasCocina($empresa, $cocina)]);
  }

  public function cambiarEstadoComanda(Request $request, Response $response, array $args): Response
  {
    $datos = $this->cuerpo($request);
    $empresa = (string) ($args['empresa'] ?? '');
    $id = (int) ($args['id'] ?? 0);
    $estado = (string) ($datos['estado'] ?? '');
    return $this->ejecutar($response, fn () => $this->servicio->cambiarEstadoComanda($empresa, $id, $estado));
  }

  public function colaImpresion(Request $request, Response $response, array $args): Response
  {
    $empresa = (string) ($args['empresa'] ?? '');
    $puesto = (string) ($args['puesto'] ?? '');
    return $this->ejecutar($response, fn () => ['items' => $this->servicio->colaPendiente($empresa, $puesto)]);
  }

  public function resultadoCola(Request $request, Response $response, array $args): Response
  {
    $datos = $this->cuerpo($request);
    $empresa = (string) ($args['empresa'] ?? '');
    $id = (int) ($args['id'] ?? 0);
    $ok = !empty($datos['ok']);
    $error = (string) ($datos['error'] ?? '');
    return $this->ejecutar($response, fn () => $this->servicio->resultadoCola($empresa, $id, $ok, $error));
  }

  private function cuerpo(Request $request): array
  {
    $parsed = $request->getParsedBody();
    return is_array($parsed) ? $parsed : [];
  }

  /** @param callable(): mixed $accion */
  private function ejecutar(Response $response, callable $accion, int $status = 200): Response
  {
    try {
      $resultado = $accion();
      $response->getBody()->write((string) json_encode($resultado, JSON_UNESCAPED_UNICODE));
      return $response->withHeader('Content-Type', 'application/json')->withStatus($status);
    } catch (\InvalidArgumentException $e) {
      return ErrorResponse::json($response, 400, $e->getMessage(), 'VALIDACION');
    } catch (\RuntimeException $e) {
      // PDOException (hereda de RuntimeException) usa SQLSTATE como codigo (ej. '42S22'): no es un estado HTTP.
      $c = $e->getCode();
      $code = is_int($c) && $c >= 400 && $c < 600 ? $c : 500;
      $codigo = match ($code) {
        404 => 'NO_ENCONTRADO',
        409 => 'CONFLICTO',
        default => 'ERROR',
      };
      return ErrorResponse::json($response, $code, $e->getMessage(), $codigo);
    } catch (\Throwable $e) {
      return ErrorResponse::json($response, 500, $e->getMessage(), 'ERROR');
    }
  }
}
