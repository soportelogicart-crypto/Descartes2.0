<?php

declare(strict_types=1);

namespace Descartes\Api\Controllers;

use Descartes\Api\Http\ErrorResponse;
use Descartes\Api\Services\Facturacion\SiiXmlService;
use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;
use Psr\Log\LoggerInterface;

/**
 * SII: preparación (generación y validación) del XML de facturas emitidas. No envía nada a la AEAT.
 */
final class SiiController
{
  private SiiXmlService $sii;
  private LoggerInterface $logger;

  public function __construct(SiiXmlService $sii, LoggerInterface $logger)
  {
    $this->sii = $sii;
    $this->logger = $logger;
  }

  public function listar(Request $request, Response $response): Response
  {
    try {
      return $this->json($response, 200, $this->sii->listar($request->getQueryParams()));
    } catch (\Throwable $e) {
      return $this->error($response, $e);
    }
  }

  public function generar(Request $request, Response $response): Response
  {
    $body = (array) json_decode((string) $request->getBody(), true);
    try {
      $result = $this->sii->generar($body);
      $this->logger->info('SII: XML generado', [
        'source' => 'api',
        'action' => 'facturacion.sii.generar',
        'empresa' => $result['empresa'] ?? null,
        'generados' => $result['generados'] ?? null,
        'errores' => $result['conErrores'] ?? null,
      ]);
      return $this->json($response, 200, $result);
    } catch (\Throwable $e) {
      return $this->error($response, $e);
    }
  }

  public function descargarLote(Request $request, Response $response): Response
  {
    try {
      $r = $this->sii->xmlLote($request->getQueryParams());
      return $this->xml($response, $r['xml'], $r['filename'], $r['registros']);
    } catch (\Throwable $e) {
      return $this->error($response, $e);
    }
  }

  /** @param array<string, string> $args */
  public function descargarRegistro(Request $request, Response $response, array $args): Response
  {
    try {
      $r = $this->sii->xmlRegistro(
        (string) ($args['empresa'] ?? ''),
        (string) ($args['facturaTipo'] ?? ''),
        (int) ($args['factura'] ?? 0)
      );
      return $this->xml($response, $r['xml'], $r['filename'], 1);
    } catch (\Throwable $e) {
      return $this->error($response, $e);
    }
  }

  private function xml(Response $response, string $xml, string $nombre, int $registros): Response
  {
    $response->getBody()->write($xml);

    return $response
      ->withHeader('Content-Type', 'application/xml; charset=utf-8')
      ->withHeader('Content-Disposition', 'attachment; filename="' . $nombre . '"')
      ->withHeader('X-Sii-Registros', (string) $registros)
      ->withHeader('Content-Length', (string) strlen($xml))
      ->withStatus(200);
  }

  private function error(Response $response, \Throwable $e): Response
  {
    if ($e instanceof \InvalidArgumentException) {
      return ErrorResponse::json($response, 400, $e->getMessage(), 'VALIDACION');
    }
    if ($e instanceof \RuntimeException) {
      $code = (int) $e->getCode();
      if ($code === 404) {
        return ErrorResponse::json($response, 404, $e->getMessage(), 'NO_ENCONTRADO');
      }
      if ($code === 409) {
        return ErrorResponse::json($response, 409, $e->getMessage(), 'CONFLICTO');
      }
    }

    return ErrorResponse::json($response, 500, $e->getMessage(), 'ERROR');
  }

  /** @param mixed $data */
  private function json(Response $response, int $status, $data): Response
  {
    $response->getBody()->write((string) json_encode($data, JSON_UNESCAPED_UNICODE));

    return $response->withHeader('Content-Type', 'application/json')->withStatus($status);
  }
}
