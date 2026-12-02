<?php

declare(strict_types=1);

namespace Descartes\Api\Controllers;

use Descartes\Api\Http\ErrorResponse;
use Descartes\Api\Services\Ventas\ColaImpresionService;
use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;

/** Cola de impresión de tickets por puesto (móvil / nube → Electron del puesto). */
final class ColaImpresionController
{
  private ColaImpresionService $servicio;

  public function __construct(ColaImpresionService $servicio)
  {
    $this->servicio = $servicio;
  }

  public function encolar(Request $request, Response $response, array $args): Response
  {
    $datos = $this->cuerpo($request);
    $puesto = (string) ($args['puesto'] ?? '');
    return $this->ejecutar($response, fn () => $this->servicio->encolar($puesto, $datos), 201);
  }

  public function pendientes(Request $request, Response $response, array $args): Response
  {
    $puesto = (string) ($args['puesto'] ?? '');
    return $this->ejecutar($response, fn () => ['items' => $this->servicio->pendientes($puesto)]);
  }

  public function estado(Request $request, Response $response, array $args): Response
  {
    $puesto = (string) ($args['puesto'] ?? '');
    $id = (int) ($args['id'] ?? 0);
    return $this->ejecutar($response, fn () => $this->servicio->estado($puesto, $id));
  }

  public function resultado(Request $request, Response $response, array $args): Response
  {
    $datos = $this->cuerpo($request);
    $puesto = (string) ($args['puesto'] ?? '');
    $id = (int) ($args['id'] ?? 0);
    $ok = filter_var($datos['ok'] ?? false, FILTER_VALIDATE_BOOLEAN);
    $error = (string) ($datos['error'] ?? '');
    return $this->ejecutar($response, fn () => $this->servicio->resultado($puesto, $id, $ok, $error));
  }

  /** @return array<string, mixed> */
  private function cuerpo(Request $request): array
  {
    $parsed = $request->getParsedBody();
    if (is_array($parsed) && $parsed !== []) {
      return $parsed;
    }
    $decoded = json_decode((string) $request->getBody(), true);
    return is_array($decoded) ? $decoded : [];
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
      $c = $e->getCode();
      $code = is_int($c) && $c >= 400 && $c < 600 ? $c : 500;
      return ErrorResponse::json($response, $code, $e->getMessage(), $code === 404 ? 'NO_ENCONTRADO' : 'ERROR');
    } catch (\Throwable $e) {
      return ErrorResponse::json($response, 500, $e->getMessage(), 'ERROR');
    }
  }
}
