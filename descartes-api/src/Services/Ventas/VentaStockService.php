<?php

declare(strict_types=1);

namespace Descartes\Api\Services\Ventas;

use PDO;

/**
 * Actualiza la tabla Stock (columnas Ventas y ValorVentas) al crear, editar, eliminar o abonar
 * albaranes de venta.
 *
 * El stock disponible en ArticuloStockRepository y StockListadoService se calcula como:
 * Entradas - Salidas - Ventas + TraspasosEntradas - TraspasosSalidas.
 */
final class VentaStockService
{
  private PDO $pdo;

  public function __construct(PDO $pdo)
  {
    $this->pdo = $pdo;
  }

  /**
   * Aplica ($signo = +1) o revierte ($signo = -1) en Stock las líneas de un albarán de venta.
   *
   * @param list<array<string, mixed>> $lineas
   */
  public function aplicarLineas(
    string $empresa,
    ?int $almacenCab,
    string $fecha,
    array $lineas,
    int $signo = 1
  ): void {
    $almacen = $this->resolverAlmacen($empresa, $almacenCab);
    if ($almacen === null || $almacen <= 0) {
      return;
    }

    [$year, $month] = $this->yearMonth($fecha);

    foreach ($lineas as $lin) {
      $articulo = trim((string) ($lin['articulo'] ?? $lin['Articulo'] ?? ''));
      if ($articulo === '' || strtoupper($articulo) === 'NO') {
        continue;
      }

      if (array_key_exists('rebajeStock', $lin) && (int) $lin['rebajeStock'] === 0) {
        continue;
      }
      if (array_key_exists('RebajeStock', $lin) && (int) $lin['RebajeStock'] === 0) {
        continue;
      }

      $cantidad = (float) ($lin['cantidad'] ?? $lin['Cantidad'] ?? 0) * $signo;
      $importe = (float) ($lin['importe'] ?? $lin['Importe'] ?? 0) * $signo;
      if (abs($cantidad) < 0.00001 && abs($importe) < 0.00001) {
        continue;
      }

      $this->upsertVentaStock($articulo, $almacen, $year, $month, $cantidad, $importe);
    }
  }

  private function resolverAlmacen(string $empresa, ?int $almacenCab): ?int
  {
    if ($almacenCab !== null && $almacenCab > 0) {
      return $almacenCab;
    }
    $empresa = trim($empresa);
    if ($empresa === '') {
      return null;
    }
    $stmt = $this->pdo->prepare('SELECT Almacen FROM Empresas_Ges WHERE Codigo = :e');
    $stmt->execute(['e' => $empresa]);
    $raw = $stmt->fetchColumn();
    if ($raw === false || $raw === null || $raw === '') {
      return null;
    }
    $val = (int) $raw;
    return $val > 0 ? $val : null;
  }

  /** @return array{0: int, 1: int} */
  private function yearMonth(string $fecha): array
  {
    $ts = strtotime($fecha);
    if ($ts === false) {
      $ts = time();
    }
    return [(int) date('Y', $ts), (int) date('n', $ts)];
  }

  private function upsertVentaStock(
    string $articulo,
    int $almacen,
    int $year,
    int $month,
    float $cantidad,
    float $importe
  ): void {
    $sel = $this->pdo->prepare(
      'SELECT Codigo FROM Stock WITH (UPDLOCK, ROWLOCK)
       WHERE Codigo = :c AND Almacen = :a AND [Año] = :y AND Mes = :m'
    );
    $sel->execute(['c' => $articulo, 'a' => $almacen, 'y' => $year, 'm' => $month]);
    if ($sel->fetch() === false) {
      $this->pdo->prepare(
        'INSERT INTO Stock (
           Codigo, Almacen, [Año], Mes,
           Entradas, ValorEntradas, Salidas, ValorSalidas,
           Ventas, ValorVentas, MargenEnvios,
           TraspasosEntradas, ValorTraspasosEntradas,
           TraspasosSalidas, ValorTraspasosSalidas
         ) VALUES (
           :c, :a, :y, :m,
           0, 0, 0, 0,
           0, 0, 0,
           0, 0,
           0, 0
         )'
      )->execute(['c' => $articulo, 'a' => $almacen, 'y' => $year, 'm' => $month]);
    }

    $this->pdo->prepare(
      'UPDATE Stock SET
         Ventas = ISNULL(Ventas, 0) + :q,
         ValorVentas = ISNULL(ValorVentas, 0) + :imp
       WHERE Codigo = :c AND Almacen = :a AND [Año] = :y AND Mes = :m'
    )->execute([
      'q' => $cantidad,
      'imp' => $importe,
      'c' => $articulo,
      'a' => $almacen,
      'y' => $year,
      'm' => $month,
    ]);
  }
}
