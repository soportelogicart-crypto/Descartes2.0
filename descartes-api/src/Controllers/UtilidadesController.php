<?php

declare(strict_types=1);

namespace Descartes\Api\Controllers;

use Descartes\Api\Http\ErrorResponse;
use Descartes\Api\Services\PermissionService;
use Descartes\Api\Services\Utilidades\CatalogoExcelService;
use Descartes\Api\Services\Utilidades\FactusolVentasExportService;
use Descartes\Api\Services\Utilidades\TecladoExcelService;
use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;
use Slim\Psr7\Response as SlimResponse;

/** Utilidades de la gestión: exportación / importación del catálogo en Excel. */
final class UtilidadesController
{
  private CatalogoExcelService $catalogo;
  private PermissionService $permisos;

  private TecladoExcelService $teclado;
  private FactusolVentasExportService $factusol;

  public function __construct(
    CatalogoExcelService $catalogo,
    TecladoExcelService $teclado,
    PermissionService $permisos,
    FactusolVentasExportService $factusol
  ) {
    $this->catalogo = $catalogo;
    $this->teclado = $teclado;
    $this->factusol = $factusol;
    $this->permisos = $permisos;
  }

  /** Query `general`: un solo teclado; sin ella, todos. */
  public function exportarTeclado(Request $request, Response $response): Response
  {
    $general = trim((string) ($request->getQueryParams()['general'] ?? ''));
    $ruta = tempnam(sys_get_temp_dir(), 'tec');
    if ($ruta === false) {
      return ErrorResponse::json($response, 500, 'No se pudo preparar el fichero', 'ERROR');
    }
    try {
      $this->teclado->exportar($ruta, $general !== '' ? $general : null);
      $binario = (string) file_get_contents($ruta);
    } catch (\InvalidArgumentException $e) {
      return ErrorResponse::json($response, 400, $e->getMessage(), 'VALIDACION');
    } catch (\Throwable $e) {
      return ErrorResponse::json($response, 500, 'No se pudo generar el Excel: ' . $e->getMessage(), 'ERROR');
    } finally {
      @unlink($ruta);
    }

    $out = new SlimResponse(200);
    $out->getBody()->write($binario);

    return $out
      ->withHeader('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet')
      ->withHeader('Content-Disposition', 'attachment; filename="teclado' . ($general !== '' ? '-' . preg_replace('/[^A-Za-z0-9_-]/', '', $general) : '') . '.xlsx"')
      ->withHeader('Content-Length', (string) strlen($binario));
  }

  /** Multipart: `archivo` (.xlsx) y `simular` (1 = solo comprobar, no guardar). */
  public function importarTeclado(Request $request, Response $response): Response
  {
    return $this->importar($request, $response, fn (string $ruta, bool $simular, callable $puede): array => $this->teclado->importar($ruta, $simular, $puede));
  }

  public function exportarCatalogo(Request $request, Response $response): Response
  {
    $ruta = tempnam(sys_get_temp_dir(), 'cat');
    if ($ruta === false) {
      return ErrorResponse::json($response, 500, 'No se pudo preparar el fichero', 'ERROR');
    }
    try {
      $this->catalogo->exportar($ruta);
      $binario = (string) file_get_contents($ruta);
    } catch (\Throwable $e) {
      return ErrorResponse::json($response, 500, 'No se pudo generar el Excel: ' . $e->getMessage(), 'ERROR');
    } finally {
      @unlink($ruta);
    }

    $out = new SlimResponse(200);
    $out->getBody()->write($binario);

    return $out
      ->withHeader('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet')
      ->withHeader('Content-Disposition', 'attachment; filename="catalogo-articulos.xlsx"')
      ->withHeader('Content-Length', (string) strlen($binario));
  }

  /** Multipart: `archivo` (.xlsx) y `simular` (1 = solo comprobar, no guardar). */
  public function importarCatalogo(Request $request, Response $response): Response
  {
    return $this->importar($request, $response, fn (string $ruta, bool $simular, callable $puede): array => $this->catalogo->importar($ruta, $simular, $puede));
  }

  /**
   * Ventas para Factusol. Sin `modo` (o modo=nuevas): solo las ventas que aún no se han exportado.
   * modo=todas: todas las del periodo (regenerar). modo=lote&lote=N: las mismas ventas de un lote anterior.
   */
  public function exportarFactusol(Request $request, Response $response): Response
  {
    $q = $request->getQueryParams();
    $ruta = tempnam(sys_get_temp_dir(), 'fac');
    if ($ruta === false) {
      return ErrorResponse::json($response, 500, 'No se pudo preparar el fichero', 'ERROR');
    }
    $usuario = (string) ($_SESSION['usuario']['codigo'] ?? '');
    try {
      $info = $this->factusol->exportar($ruta, [
        'modo' => $q['modo'] ?? null,
        'desde' => $q['desde'] ?? null,
        'hasta' => $q['hasta'] ?? null,
        'lote' => isset($q['lote']) && $q['lote'] !== '' ? (int) $q['lote'] : null,
      ], $usuario);
      $binario = (string) file_get_contents($ruta);
    } catch (\InvalidArgumentException $e) {
      return ErrorResponse::json($response, 400, $e->getMessage(), 'VALIDACION');
    } catch (\Throwable $e) {
      return ErrorResponse::json($response, 500, 'No se pudo generar el Excel: ' . $e->getMessage(), 'ERROR');
    } finally {
      @unlink($ruta);
    }

    $out = new SlimResponse(200);
    $out->getBody()->write($binario);

    return $out
      ->withHeader('Content-Type', 'application/zip')
      ->withHeader('Content-Disposition', 'attachment; filename="factusol-ventas-lote' . $info['lote'] . '-' . date('Ymd') . '.zip"')
      ->withHeader('Content-Length', (string) strlen($binario));
  }

  /** Cuántas ventas del periodo están exportadas y cuántas no. Query `desde` / `hasta` opcionales. */
  public function resumenFactusol(Request $request, Response $response): Response
  {
    $q = $request->getQueryParams();
    try {
      $datos = $this->factusol->resumen(
        isset($q['desde']) ? (string) $q['desde'] : null,
        isset($q['hasta']) ? (string) $q['hasta'] : null
      );
      return $this->json($response, 200, $datos);
    } catch (\InvalidArgumentException $e) {
      return ErrorResponse::json($response, 400, $e->getMessage(), 'VALIDACION');
    } catch (\Throwable $e) {
      return ErrorResponse::json($response, 500, $e->getMessage(), 'ERROR');
    }
  }

  /** Lotes de exportación a Factusol, del más reciente al más antiguo. */
  public function lotesFactusol(Request $request, Response $response): Response
  {
    try {
      return $this->json($response, 200, ['items' => $this->factusol->lotes()]);
    } catch (\Throwable $e) {
      return ErrorResponse::json($response, 500, $e->getMessage(), 'ERROR');
    }
  }

  /** @param array<string, mixed> $datos */
  private function json(Response $response, int $status, array $datos): Response
  {
    $response->getBody()->write((string) json_encode($datos, JSON_UNESCAPED_UNICODE));
    return $response->withStatus($status)->withHeader('Content-Type', 'application/json');
  }

  /** @param callable(string, bool, callable): array<string, mixed> $procesar */
  private function importar(Request $request, Response $response, callable $procesar): Response
  {
    $archivo = $request->getUploadedFiles()['archivo'] ?? null;
    if ($archivo === null || $archivo->getError() !== UPLOAD_ERR_OK) {
      return ErrorResponse::json($response, 400, 'Seleccione el fichero Excel (.xlsx)', 'VALIDACION');
    }
    $nombre = (string) ($archivo->getClientFilename() ?? '');
    if (!preg_match('/\.xlsx$/i', $nombre)) {
      return ErrorResponse::json($response, 400, 'El fichero debe ser un Excel .xlsx', 'VALIDACION');
    }
    $cuerpo = (array) $request->getParsedBody();
    $simular = filter_var($cuerpo['simular'] ?? true, FILTER_VALIDATE_BOOL, FILTER_NULL_ON_FAILURE) ?? true;

    $usuario = $request->getAttribute('usuario') ?? $_SESSION['usuario'] ?? [];
    $usuario = is_array($usuario) ? $usuario : [];
    $cache = [];
    $puede = function (string $modulo, string $accion) use ($usuario, &$cache): bool {
      $k = $modulo . '|' . $accion;
      return $cache[$k] ??= $this->permisos->puede($usuario, $modulo, $accion);
    };

    $ruta = tempnam(sys_get_temp_dir(), 'cat');
    if ($ruta === false) {
      return ErrorResponse::json($response, 500, 'No se pudo preparar el fichero', 'ERROR');
    }
    try {
      file_put_contents($ruta, (string) $archivo->getStream());
      $resultado = $procesar($ruta, $simular, $puede);
      $out = new SlimResponse(200);
      $out->getBody()->write((string) json_encode($resultado, JSON_UNESCAPED_UNICODE));

      return $out->withHeader('Content-Type', 'application/json');
    } catch (\InvalidArgumentException $e) {
      return ErrorResponse::json($response, 400, $e->getMessage(), 'VALIDACION');
    } catch (\Throwable $e) {
      return ErrorResponse::json($response, 500, 'No se pudo importar el Excel: ' . $e->getMessage(), 'ERROR');
    } finally {
      @unlink($ruta);
    }
  }
}
