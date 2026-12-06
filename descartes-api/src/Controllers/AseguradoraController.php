<?php

declare(strict_types=1);

namespace Descartes\Api\Controllers;

use Descartes\Api\Http\ErrorResponse;
use Descartes\Api\Services\AseguradoraService;
use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;

/** Aseguradora propuesta y crédito del cliente para pedidos y albaranes. */
final class AseguradoraController
{
  private AseguradoraService $servicio;

  public function __construct(AseguradoraService $servicio)
  {
    $this->servicio = $servicio;
  }

  public function contextoCliente(Request $request, Response $response): Response
  {
    $q = $request->getQueryParams();
    try {
      $datos = $this->servicio->contextoCliente(
        (string) ($q['cliente'] ?? ''),
        (string) ($q['empresa'] ?? '')
      );
      $response->getBody()->write((string) json_encode($datos, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));

      return $response->withHeader('Content-Type', 'application/json')->withStatus(200);
    } catch (\InvalidArgumentException $e) {
      return ErrorResponse::json($response, 400, $e->getMessage(), 'VALIDACION');
    } catch (\Throwable $e) {
      return ErrorResponse::json($response, 500, 'No se pudo consultar el cliente', 'ERROR');
    }
  }
}
