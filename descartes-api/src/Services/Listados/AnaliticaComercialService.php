<?php

declare(strict_types=1);

namespace Descartes\Api\Services\Listados;

use PDO;

/**
 * Analítica comercial y de inventario (Fase 2):
 *  - B1/B2: Segmentación RFM de clientes y detección de clientes inactivos.
 *  - C2/C3/C4: Artículos sin ventas, exceso de stock y anomalías de inventario.
 *  - D1/D2: Comparativa de ventas multiperiodo (Periodo A vs Periodo B).
 */
final class AnaliticaComercialService
{
  private PDO $pdo;

  public function __construct(PDO $pdo)
  {
    $this->pdo = $pdo;
  }

  /**
   * B1 + B2: Segmentación de clientes e inactivos.
   *
   * @param array<string, mixed> $query
   * @return array<string, mixed>
   */
  public function segmentacionClientes(array $query): array
  {
    $diasInactivo = isset($query['diasInactivo']) && $query['diasInactivo'] !== ''
      ? max(1, (int) $query['diasInactivo'])
      : null;
    $minCompras = isset($query['minCompras']) && $query['minCompras'] !== ''
      ? max(0, (int) $query['minCompras'])
      : null;
    $minImporte = isset($query['minImporte']) && $query['minImporte'] !== ''
      ? (float) $query['minImporte']
      : null;
    $fechaDesde = $this->fechaValida($query['fechaDesde'] ?? null);
    $fechaHasta = $this->fechaValida($query['fechaHasta'] ?? null);
    $familia = trim((string) ($query['familia'] ?? ''));
    $empresa = trim((string) ($query['empresa'] ?? ''));
    $soloInactivos = filter_var($query['soloInactivos'] ?? false, FILTER_VALIDATE_BOOL);

    $whereVentas = ['ISNULL(v.Anulado, 0) = 0'];
    $params = [];
    if ($empresa !== '') {
      $whereVentas[] = 'RTRIM(v.Empresa) = :empresa';
      $params['empresa'] = $empresa;
    }
    if ($fechaDesde !== null) {
      $whereVentas[] = 'v.Fecha >= CONVERT(datetime, :fechaDesde, 120)';
      $params['fechaDesde'] = $fechaDesde . ' 00:00:00';
    }
    if ($fechaHasta !== null) {
      $whereVentas[] = 'v.Fecha <= CONVERT(datetime, :fechaHasta, 120)';
      $params['fechaHasta'] = $fechaHasta . ' 23:59:59';
    }

    $joinFamilia = '';
    if ($familia !== '') {
      $joinFamilia = " INNER JOIN (
        SELECT DISTINCT l.Empresa, l.Tipo, l.Albaran
        FROM AlbaranesVentasLin l
        INNER JOIN Articulos a ON a.Codigo = l.Articulo
        WHERE RTRIM(a.Familia) = :familia
      ) lf ON lf.Empresa = v.Empresa AND lf.Tipo = v.Tipo AND lf.Albaran = v.Albaran ";
      $params['familia'] = $familia;
    }

    $sql = "SELECT TOP 1000
              RTRIM(c.Codigo) AS codigo,
              RTRIM(ISNULL(c.RazonSocial, '')) AS nombre,
              RTRIM(ISNULL(c.NIF, '')) AS nif,
              RTRIM(ISNULL(c.Telefono1, '')) AS telefono,
              RTRIM(ISNULL(c.Email, '')) AS email,
              ISNULL(agg.numCompras, 0) AS numCompras,
              ISNULL(agg.importeTotal, 0) AS importeTotal,
              agg.ultimaCompra AS ultimaCompra
            FROM Clientes c
            LEFT JOIN (
              SELECT v.Cliente,
                     COUNT(*) AS numCompras,
                     ISNULL(SUM(v.Importe), 0) AS importeTotal,
                     MAX(v.Fecha) AS ultimaCompra
              FROM AlbaranesVentasCab v
              {$joinFamilia}
              WHERE " . implode(' AND ', $whereVentas) . "
              GROUP BY v.Cliente
            ) agg ON agg.Cliente = c.Codigo
            WHERE ISNULL(c.Baja, 0) = 0
            ORDER BY importeTotal DESC, numCompras DESC";

    $stmt = $this->pdo->prepare($sql);
    $stmt->execute($params);

    $hoy = new \DateTimeImmutable('today');
    $items = [];
    while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
      $numCompras = (int) ($row['numCompras'] ?? 0);
      $importeTotal = round((float) ($row['importeTotal'] ?? 0), 2);
      $ultimaRaw = $row['ultimaCompra'] ?? null;
      $ultimaStr = $ultimaRaw ? substr((string) $ultimaRaw, 0, 10) : null;
      $diasSinComprar = null;
      if ($ultimaStr && preg_match('/^\d{4}-\d{2}-\d{2}$/', $ultimaStr)) {
        $dt = \DateTimeImmutable::createFromFormat('Y-m-d', $ultimaStr);
        if ($dt) {
          $diasSinComprar = max(0, (int) $dt->diff($hoy)->days);
        }
      }

      if ($minCompras !== null && $numCompras < $minCompras) {
        continue;
      }
      if ($minImporte !== null && $importeTotal < $minImporte) {
        continue;
      }
      if ($soloInactivos) {
        $umbral = $diasInactivo ?? 90;
        if ($diasSinComprar !== null && $diasSinComprar < $umbral) {
          continue;
        }
      }

      $segmento = 'Sin compras';
      if ($numCompras > 0) {
        if ($diasSinComprar !== null && $diasSinComprar >= ($diasInactivo ?? 90)) {
          $segmento = 'Inactivo';
        } elseif ($importeTotal >= 1000 || $numCompras >= 10) {
          $segmento = 'VIP / Frecuente';
        } elseif ($numCompras >= 3) {
          $segmento = 'Habitual';
        } else {
          $segmento = 'Ocasional';
        }
      }

      $items[] = [
        'codigo' => (string) $row['codigo'],
        'nombre' => (string) $row['nombre'],
        'nif' => (string) $row['nif'],
        'telefono' => (string) $row['telefono'],
        'email' => (string) $row['email'],
        'numCompras' => $numCompras,
        'importeTotal' => $importeTotal,
        'ticketMedio' => $numCompras > 0 ? round($importeTotal / $numCompras, 2) : 0.0,
        'ultimaCompra' => $ultimaStr,
        'diasSinComprar' => $diasSinComprar,
        'segmento' => $segmento,
      ];
    }

    return [
      'items' => $items,
      'total' => count($items),
    ];
  }

  /**
   * C2 + C3 + C4: Análisis de stock (sin ventas, exceso de stock, anomalías).
   *
   * @param array<string, mixed> $query
   * @return array<string, mixed>
   */
  public function analisisStock(array $query): array
  {
    $modo = trim((string) ($query['modo'] ?? 'sin-ventas'));
    $dias = max(1, (int) ($query['dias'] ?? 90));
    $coberturaMax = max(1, (int) ($query['coberturaMax'] ?? 180));
    $familia = trim((string) ($query['familia'] ?? ''));

    $fechaCorte = (new \DateTimeImmutable("-{$dias} days"))->format('Y-m-d 00:00:00');
    $params = [
      'fechaCorteV' => $fechaCorte,
      'fechaCorteC' => $fechaCorte,
    ];
    $whereArt = ['ISNULL(a.Baja, 0) = 0'];
    if ($familia !== '') {
      $whereArt[] = 'RTRIM(a.Familia) = :familia';
      $params['familia'] = $familia;
    }

    $sql = "SELECT TOP 1000
              RTRIM(a.Codigo) AS codigo,
              RTRIM(ISNULL(a.Descripcion, '')) AS descripcion,
              RTRIM(ISNULL(a.Familia, '')) AS familia,
              ISNULL(s.StockTotal, 0) AS stockActual,
              ISNULL(v.UnidadesVendidas, 0) AS unidadesVendidas,
              v.UltimaVenta AS ultimaVenta,
              ISNULL(c.UnidadesCompradas, 0) AS unidadesCompradas
            FROM Articulos a
            LEFT JOIN (
              SELECT RTRIM(ISNULL([Codigo], '')) AS Articulo,
                     SUM(
                       ISNULL([Entradas], 0) - ISNULL([Salidas], 0) - ISNULL([Ventas], 0)
                       + ISNULL([TraspasosEntradas], 0) - ISNULL([TraspasosSalidas], 0)
                     ) AS StockTotal
              FROM [Stock]
              GROUP BY RTRIM(ISNULL([Codigo], ''))
            ) s ON s.Articulo = RTRIM(a.Codigo)
            LEFT JOIN (
              SELECT RTRIM(l.Articulo) AS Articulo,
                     SUM(ISNULL(l.Cantidad, 0)) AS UnidadesVendidas,
                     MAX(cab.Fecha) AS UltimaVenta
              FROM AlbaranesVentasLin l
              INNER JOIN AlbaranesVentasCab cab
                ON cab.Empresa = l.Empresa AND cab.Tipo = l.Tipo AND cab.Albaran = l.Albaran
              WHERE ISNULL(cab.Anulado, 0) = 0 AND cab.Fecha >= CONVERT(datetime, :fechaCorteV, 120)
              GROUP BY RTRIM(l.Articulo)
            ) v ON v.Articulo = RTRIM(a.Codigo)
            LEFT JOIN (
              SELECT RTRIM(l.Articulo) AS Articulo, SUM(ISNULL(l.Cantidad, 0)) AS UnidadesCompradas
              FROM AlbaranesComprasLin l
              INNER JOIN AlbaranesCompraCab cab
                ON cab.Empresa = l.Empresa AND cab.Albaran = l.Albaran
              WHERE cab.FechaAlbaran >= CONVERT(datetime, :fechaCorteC, 120)
              GROUP BY RTRIM(l.Articulo)
            ) c ON c.Articulo = RTRIM(a.Codigo)
            WHERE " . implode(' AND ', $whereArt) . "
            ORDER BY stockActual DESC";

    $stmt = $this->pdo->prepare($sql);
    $stmt->execute($params);

    $items = [];
    while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
      $stock = round((float) ($row['stockActual'] ?? 0), 2);
      $vendidas = round((float) ($row['unidadesVendidas'] ?? 0), 2);
      $compradas = round((float) ($row['unidadesCompradas'] ?? 0), 2);
      $velocidadDiaria = $vendidas > 0 ? $vendidas / $dias : 0.0;
      $diasCobertura = $velocidadDiaria > 0 ? round($stock / $velocidadDiaria, 0) : null;
      $ultimaVenta = !empty($row['ultimaVenta']) ? substr((string) $row['ultimaVenta'], 0, 10) : null;

      $motivo = '';
      if ($modo === 'sin-ventas') {
        if ($stock <= 0 || $vendidas > 0) {
          continue;
        }
        $motivo = "Sin ventas en los últimos {$dias} días";
      } elseif ($modo === 'exceso') {
        if ($stock <= 0) {
          continue;
        }
        if ($diasCobertura === null || $diasCobertura < $coberturaMax) {
          continue;
        }
        $motivo = "Cobertura estimada de {$diasCobertura} días (umbral {$coberturaMax})";
      } else {
        // anomalias: stock negativo o ventas > compras + stock sin justificación
        if ($stock < 0) {
          $motivo = 'Stock negativo';
        } elseif ($vendidas > 0 && $compradas == 0.0 && $stock == 0.0) {
          $motivo = 'Ventas registradas sin compras ni stock restante';
        } else {
          continue;
        }
      }

      $items[] = [
        'codigo' => (string) $row['codigo'],
        'descripcion' => (string) $row['descripcion'],
        'familia' => (string) $row['familia'],
        'stockActual' => $stock,
        'unidadesVendidas' => $vendidas,
        'unidadesCompradas' => $compradas,
        'velocidadDiaria' => round($velocidadDiaria, 3),
        'diasCobertura' => $diasCobertura,
        'ultimaVenta' => $ultimaVenta,
        'motivo' => $motivo,
      ];
    }

    return [
      'modo' => $modo,
      'dias' => $dias,
      'items' => $items,
      'total' => count($items),
    ];
  }

  /**
   * D1 + D2: Comparativa de ventas entre Periodo A y Periodo B.
   *
   * @param array<string, mixed> $query
   * @return array<string, mixed>
   */
  public function comparativaVentas(array $query): array
  {
    $desdeA = $this->fechaValida($query['desdeA'] ?? null) ?? (new \DateTimeImmutable('first day of this month'))->format('Y-m-d');
    $hastaA = $this->fechaValida($query['hastaA'] ?? null) ?? (new \DateTimeImmutable('today'))->format('Y-m-d');
    $desdeB = $this->fechaValida($query['desdeB'] ?? null) ?? (new \DateTimeImmutable($desdeA . ' -1 year'))->format('Y-m-d');
    $hastaB = $this->fechaValida($query['hastaB'] ?? null) ?? (new \DateTimeImmutable($hastaA . ' -1 year'))->format('Y-m-d');
    $dimension = trim((string) ($query['dimension'] ?? 'familia'));
    $empresa = trim((string) ($query['empresa'] ?? ''));

    $mapA = $this->ventasPorDimension($desdeA, $hastaA, $dimension, $empresa);
    $mapB = $this->ventasPorDimension($desdeB, $hastaB, $dimension, $empresa);

    $claves = array_unique(array_merge(array_keys($mapA), array_keys($mapB)));
    $items = [];
    $totalA = 0.0;
    $totalB = 0.0;
    $udsA = 0.0;
    $udsB = 0.0;

    foreach ($claves as $k) {
      $a = $mapA[$k] ?? ['codigo' => $k, 'nombre' => $mapB[$k]['nombre'] ?? $k, 'importe' => 0.0, 'unidades' => 0.0];
      $b = $mapB[$k] ?? ['codigo' => $k, 'nombre' => $a['nombre'], 'importe' => 0.0, 'unidades' => 0.0];
      $impA = round((float) $a['importe'], 2);
      $impB = round((float) $b['importe'], 2);
      $dif = round($impA - $impB, 2);
      $pct = abs($impB) > 0.005 ? round(($dif / $impB) * 100, 2) : ($impA > 0 ? 100.0 : 0.0);

      $totalA += $impA;
      $totalB += $impB;
      $udsA += (float) $a['unidades'];
      $udsB += (float) $b['unidades'];

      $items[] = [
        'codigo' => $a['codigo'],
        'nombre' => $a['nombre'] ?: $b['nombre'],
        'importeA' => $impA,
        'importeB' => $impB,
        'diferencia' => $dif,
        'porcentaje' => $pct,
        'unidadesA' => round((float) $a['unidades'], 2),
        'unidadesB' => round((float) $b['unidades'], 2),
      ];
    }

    usort($items, static fn (array $x, array $y): int => $y['importeA'] <=> $x['importeA']);

    $difTotal = round($totalA - $totalB, 2);
    $pctTotal = abs($totalB) > 0.005 ? round(($difTotal / $totalB) * 100, 2) : ($totalA > 0 ? 100.0 : 0.0);

    return [
      'periodoA' => ['desde' => $desdeA, 'hasta' => $hastaA],
      'periodoB' => ['desde' => $desdeB, 'hasta' => $hastaB],
      'dimension' => $dimension,
      'totales' => [
        'importeA' => round($totalA, 2),
        'importeB' => round($totalB, 2),
        'diferencia' => $difTotal,
        'porcentaje' => $pctTotal,
        'unidadesA' => round($udsA, 2),
        'unidadesB' => round($udsB, 2),
      ],
      'items' => array_slice($items, 0, 500),
    ];
  }

  /**
   * @return array<string, array{codigo: string, nombre: string, importe: float, unidades: float}>
   */
  private function ventasPorDimension(string $desde, string $hasta, string $dimension, string $empresa): array
  {
    $params = [
      'desde' => $desde . ' 00:00:00',
      'hasta' => $hasta . ' 23:59:59',
    ];
    $where = [
      'ISNULL(c.Anulado, 0) = 0',
      'c.Fecha >= CONVERT(datetime, :desde, 120)',
      'c.Fecha <= CONVERT(datetime, :hasta, 120)',
    ];
    if ($empresa !== '') {
      $where[] = 'RTRIM(c.Empresa) = :empresa';
      $params['empresa'] = $empresa;
    }

    if ($dimension === 'cliente') {
      $selCod = "RTRIM(ISNULL(c.Cliente, ''))";
      $selNom = "MAX(RTRIM(ISNULL(cl.RazonSocial, '')))";
      $joins = 'LEFT JOIN Clientes cl ON RTRIM(cl.Codigo) = RTRIM(c.Cliente)';
    } elseif ($dimension === 'articulo') {
      $selCod = "RTRIM(ISNULL(l.Articulo, ''))";
      $selNom = "MAX(RTRIM(ISNULL(a.Descripcion, '')))";
      $joins = 'LEFT JOIN Articulos a ON RTRIM(a.Codigo) = RTRIM(l.Articulo)';
    } elseif ($dimension === 'empleado') {
      $selCod = "RTRIM(ISNULL(c.Vendedor, ''))";
      $selNom = "MAX(RTRIM(ISNULL(t.Nombre, '')))";
      $joins = 'LEFT JOIN Trabajadores t ON RTRIM(t.Codigo) = RTRIM(c.Vendedor)';
    } else {
      $selCod = "RTRIM(ISNULL(a.Familia, ''))";
      $selNom = "MAX(RTRIM(ISNULL(f.Descripcion, '')))";
      $joins = 'LEFT JOIN Articulos a ON RTRIM(a.Codigo) = RTRIM(l.Articulo)
                LEFT JOIN Familias f ON RTRIM(f.Codigo) = RTRIM(a.Familia)';
    }

    $sql = "SELECT {$selCod} AS codigo,
                   {$selNom} AS nombre,
                   ISNULL(SUM(l.Importe), 0) AS importe,
                   ISNULL(SUM(l.Cantidad), 0) AS unidades
            FROM AlbaranesVentasCab c
            INNER JOIN AlbaranesVentasLin l
              ON c.Empresa = l.Empresa AND c.Tipo = l.Tipo AND c.Albaran = l.Albaran
            {$joins}
            WHERE " . implode(' AND ', $where) . "
            GROUP BY {$selCod}";

    $stmt = $this->pdo->prepare($sql);
    $stmt->execute($params);

    $out = [];
    while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
      $cod = (string) ($row['codigo'] ?? '');
      $out[$cod] = [
        'codigo' => $cod,
        'nombre' => (string) ($row['nombre'] ?? ''),
        'importe' => (float) ($row['importe'] ?? 0),
        'unidades' => (float) ($row['unidades'] ?? 0),
      ];
    }
    return $out;
  }

  private function fechaValida(mixed $raw): ?string
  {
    $s = trim((string) ($raw ?? ''));
    return preg_match('/^\d{4}-\d{2}-\d{2}$/', $s) ? $s : null;
  }
}
