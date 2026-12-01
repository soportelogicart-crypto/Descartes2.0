<?php

declare(strict_types=1);

namespace Descartes\Api\Controllers;

use Descartes\Api\Http\ErrorResponse;
use Descartes\Api\Services\Importacion\ImportacionFilaValidator;
use Descartes\Api\Services\Importacion\ImportacionService;
use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;
use Slim\Psr7\Response as SlimResponse;

final class ImportacionController
{
  private ImportacionService $service;

  public function __construct(ImportacionService $service)
  {
    $this->service = $service;
  }

  public function columnas(Request $request, Response $response): Response
  {
    return $this->json(200, $this->service->columnas());
  }

  public function importar(Request $request, Response $response, array $args): Response
  {
    $entidad = (string) ($args['entidad'] ?? '');
    // #region agent log
    $dbgT0 = microtime(true);
    $dbgRuta = dirname(__DIR__, 2) . '/var/debug-0d3608.ndjson';
    $dbg = static function (string $mensaje, array $datos, string $hip) use ($dbgT0, $dbgRuta, $entidad): void {
      @file_put_contents($dbgRuta, json_encode(['sessionId' => '0d3608', 'timestamp' => (int) (microtime(true) * 1000), 'location' => 'ImportacionController.php:importar', 'message' => $mensaje, 'hypothesisId' => $hip, 'data' => $datos + ['entidad' => $entidad, 'ms' => (int) ((microtime(true) - $dbgT0) * 1000), 'memMB' => round(memory_get_usage(true) / 1048576, 1), 'picoMB' => round(memory_get_peak_usage(true) / 1048576, 1)]], JSON_UNESCAPED_UNICODE) . "\n", FILE_APPEND | LOCK_EX);
    };
    $dbg('importar:inicio', ['php' => PHP_VERSION, 'memory_limit' => ini_get('memory_limit'), 'max_execution_time' => ini_get('max_execution_time'), 'post_max_size' => ini_get('post_max_size'), 'contentLength' => $request->getHeaderLine('Content-Length'), 'sapi' => PHP_SAPI], 'A,B,C,D');
    register_shutdown_function(static function () use ($dbg): void {
      $ultimo = error_get_last();
      $dbg('importar:fin', ['ultimoError' => $ultimo === null ? null : ['tipo' => $ultimo['type'], 'mensaje' => substr($ultimo['message'], 0, 300), 'linea' => $ultimo['line'], 'archivo' => basename($ultimo['file'])]], 'A,B,D');
    });
    // #endregion
    if (ImportacionFilaValidator::hoja($entidad) === null) {
      return ErrorResponse::json($response, 404, 'Entidad no importable', 'NO_ENCONTRADO');
    }

    $body = $this->requestData($request);
    $filas = $body['filas'] ?? null;
    if (!is_array($filas)) {
      return ErrorResponse::json($response, 400, 'Falta la lista de filas', 'VALIDACION');
    }
    // #region agent log
    $dbg('importar:cuerpo-leido', ['filas' => count($filas)], 'B,C');
    // #endregion
    $contexto = is_array($body['contexto'] ?? null) ? $body['contexto'] : [];

    try {
      $resultado = $this->service->importar(
        $entidad,
        array_values($filas),
        (bool) ($body['simulacro'] ?? false),
        $contexto,
        trim((string) ($body['empresaCodigo'] ?? '')),
        [
          // Hojas de tabla: columnas de la cabecera del Excel e indicador de primer lote de la hoja.
          'columnas' => is_array($body['columnas'] ?? null) ? array_values($body['columnas']) : [],
          'inicio' => (bool) ($body['inicio'] ?? false),
        ]
      );
      // #region agent log
      $dbg('importar:resultado', ['creadas' => $resultado['creadas'] ?? null, 'omitidas' => $resultado['omitidas'] ?? null, 'errores' => count($resultado['errores'] ?? [])], 'A,B');
      // #endregion
      return $this->json(200, $resultado);
    } catch (\InvalidArgumentException $e) {
      return ErrorResponse::json($response, 400, $e->getMessage(), 'VALIDACION');
    }
  }

  /** @return array<string, mixed> */
  private function requestData(Request $request): array
  {
    $parsed = $request->getParsedBody();
    if (is_array($parsed)) {
      return $parsed;
    }

    $decoded = json_decode((string) $request->getBody(), true);
    return is_array($decoded) ? $decoded : [];
  }

  /** @param array<string, mixed> $payload */
  private function json(int $status, array $payload): Response
  {
    $response = new SlimResponse($status);
    $response->getBody()->write((string) json_encode($payload, JSON_UNESCAPED_UNICODE));
    return $response->withHeader('Content-Type', 'application/json');
  }
}
