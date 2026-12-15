<?php

declare(strict_types=1);

namespace Descartes\Api\Controllers;

use Descartes\Api\Http\ErrorResponse;
use Descartes\Api\Services\Stocks\MovimientoStockService;
use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;

final class StocksController
{
  private MovimientoStockService $stocks;

  public function __construct(MovimientoStockService $stocks)
  {
    $this->stocks = $stocks;
  }

  public function listar(Request $request, Response $response): Response
  {
    try {
      return $this->json($response, 200, $this->stocks->listar($request->getQueryParams()));
    } catch (\InvalidArgumentException $e) {
      return ErrorResponse::json($response, 400, $e->getMessage(), 'VALIDACION');
    } catch (\Throwable $e) {
      return ErrorResponse::json($response, 500, $e->getMessage(), 'ERROR');
    }
  }

  /** @param array<string, string> $args */
  public function obtener(Request $request, Response $response, array $args): Response
  {
    try {
      $empresa = (string) ($args['empresa'] ?? '');
      $albaran = (int) ($args['albaran'] ?? 0);

      return $this->json($response, 200, $this->stocks->obtener($empresa, $albaran));
    } catch (\RuntimeException $e) {
      $code = $e->getCode() === 404 ? 404 : 400;

      return ErrorResponse::json($response, $code, $e->getMessage(), $code === 404 ? 'NO_ENCONTRADO' : 'ERROR');
    } catch (\Throwable $e) {
      return ErrorResponse::json($response, 500, $e->getMessage(), 'ERROR');
    }
  }

  public function crear(Request $request, Response $response): Response
  {
    return $this->conCuerpo($request, $response, fn (array $body) => $this->stocks->guardar($body));
  }

  /** @param array<string, string> $args */
  public function editar(Request $request, Response $response, array $args): Response
  {
    $empresa = (string) ($args['empresa'] ?? '');
    $albaran = (int) ($args['albaran'] ?? 0);

    return $this->conCuerpo($request, $response, fn (array $body) => $this->stocks->guardar($body, $empresa, $albaran));
  }

  /** @param array<string, string> $args */
  public function eliminar(Request $request, Response $response, array $args): Response
  {
    try {
      $empresa = (string) ($args['empresa'] ?? '');
      $albaran = (int) ($args['albaran'] ?? 0);

      return $this->json($response, 200, $this->stocks->eliminar($empresa, $albaran));
    } catch (\InvalidArgumentException $e) {
      return ErrorResponse::json($response, 400, $e->getMessage(), 'VALIDACION');
    } catch (\RuntimeException $e) {
      $code = $e->getCode() === 404 ? 404 : 400;

      return ErrorResponse::json($response, $code, $e->getMessage(), 'ERROR');
    } catch (\Throwable $e) {
      return ErrorResponse::json($response, 500, $e->getMessage(), 'ERROR');
    }
  }

  /** @param array<string, string> $args */
  public function actualizar(Request $request, Response $response, array $args): Response
  {
    try {
      $empresa = (string) ($args['empresa'] ?? '');
      $albaran = (int) ($args['albaran'] ?? 0);

      return $this->json($response, 200, $this->stocks->actualizar($empresa, $albaran));
    } catch (\InvalidArgumentException $e) {
      return ErrorResponse::json($response, 400, $e->getMessage(), 'VALIDACION');
    } catch (\RuntimeException $e) {
      $code = $e->getCode() === 404 ? 404 : 400;

      return ErrorResponse::json($response, $code, $e->getMessage(), 'ERROR');
    } catch (\Throwable $e) {
      return ErrorResponse::json($response, 500, $e->getMessage(), 'ERROR');
    }
  }

  public function generarRecarga(Request $request, Response $response): Response
  {
    return $this->conCuerpo($request, $response, fn (array $body) => $this->stocks->generarRecarga($body));
  }

  public function listarMinimos(Request $request, Response $response): Response
  {
    try {
      return $this->json($response, 200, $this->stocks->listarMinimos($request->getQueryParams()));
    } catch (\InvalidArgumentException $e) {
      return ErrorResponse::json($response, 400, $e->getMessage(), 'VALIDACION');
    } catch (\Throwable $e) {
      return ErrorResponse::json($response, 500, $e->getMessage(), 'ERROR');
    }
  }

  public function guardarMinimo(Request $request, Response $response): Response
  {
    return $this->conCuerpo($request, $response, fn (array $body) => $this->stocks->guardarMinimo($body));
  }

  public function alertasMinimos(Request $request, Response $response): Response
  {
    try {
      return $this->json($response, 200, $this->stocks->alertasMinimos($request->getQueryParams()));
    } catch (\Throwable $e) {
      return ErrorResponse::json($response, 500, $e->getMessage(), 'ERROR');
    }
  }

  /** @param callable(array<string, mixed>): array<string, mixed> $fn */
  private function conCuerpo(Request $request, Response $response, callable $fn): Response
  {
    $body = $request->getParsedBody();
    if (!is_array($body)) {
      $decoded = json_decode((string) $request->getBody(), true);
      $body = is_array($decoded) ? $decoded : [];
    }
    try {
      return $this->json($response, 200, $fn($body));
    } catch (\InvalidArgumentException $e) {
      return ErrorResponse::json($response, 400, $e->getMessage(), 'VALIDACION');
    } catch (\RuntimeException $e) {
      $code = $e->getCode() === 404 ? 404 : 400;

      return ErrorResponse::json($response, $code, $e->getMessage(), 'ERROR');
    } catch (\Throwable $e) {
      return ErrorResponse::json($response, 500, $e->getMessage(), 'ERROR');
    }
  }

  /** @param array<string, mixed> $data */
  private function json(Response $response, int $status, array $data): Response
  {
    $response->getBody()->write((string) json_encode($data, JSON_UNESCAPED_UNICODE));

    return $response
      ->withStatus($status)
      ->withHeader('Content-Type', 'application/json; charset=utf-8');
  }
}
