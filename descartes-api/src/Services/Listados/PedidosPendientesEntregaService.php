<?php

declare(strict_types=1);

namespace Descartes\Api\Services\Listados;

use PDO;

/**
 * Pedidos de cliente pendientes de entrega.
 *
 * Regla de entrega del sistema: cada línea del pedido acumula en CantidadServida todo lo servido por
 * todos los albaranes que salen de él; lo pendiente es lo pedido menos lo servido. Un pedido está
 * pendiente si alguna línea de artículo (los comentarios «NO» no cuentan) tiene algo por servir y no
 * está cerrado (cerrado = totalmente servido). Entran los parcialmente entregados y los que aún no
 * tienen albarán.
 */
final class PedidosPendientesEntregaService
{
  private const LIMITE = 5000;
  private const TOLERANCIA = 0.0001;

  private PDO $pdo;

  public function __construct(PDO $pdo)
  {
    $this->pdo = $pdo;
  }

  /**
   * Filtros (todos opcionales): tienda (empresa creadora), fechaDesde/fechaHasta (fecha del pedido),
   * previstaDesde/previstaHasta (fecha prevista de entrega), clienteDesde/clienteHasta, referencia
   * (referencia del cliente, parcial), pedidoDesde/pedidoHasta, situacion (todos | parcial | sinAlbaran).
   *
   * @param array<string, mixed> $query
   * @return array{items: list<array<string, mixed>>, totales: array<string, mixed>, truncado: bool, limite: int}
   */
  public function listar(array $query): array
  {
    $where = ['ISNULL(p.[Actualizado], 0) = 0', 'agg.[pendiente] > ' . self::TOLERANCIA];
    $params = [];
    ListadosFiltrosSql::filtroEmpresaTienda($where, $params, (string) ($query['tienda'] ?? ''), 'p');
    ListadosFiltrosSql::filtroRangoFecha($where, $params, 'p.[Fecha]', $query, 'fechaDesde', 'fechaHasta', 'fec');
    ListadosFiltrosSql::filtroRangoFecha($where, $params, 'p.[FechaPrevista]', $query, 'previstaDesde', 'previstaHasta', 'prev');
    ListadosFiltrosSql::filtroRangoTexto($where, $params, 'p.[Cliente]', $query, 'clienteDesde', 'clienteHasta', null, 'cli');
    ListadosFiltrosSql::filtroRangoEntero($where, $params, 'p.[Pedido]', $query, 'pedidoDesde', 'pedidoHasta');

    $referencia = trim((string) ($query['referencia'] ?? ''));
    if ($referencia !== '') {
      $where[] = 'p.[SuPedido] LIKE :referencia';
      $params['referencia'] = '%' . $referencia . '%';
    }

    $situacion = strtolower(trim((string) ($query['situacion'] ?? '')));
    if ($situacion === 'parcial') {
      $where[] = 'agg.[servida] > ' . self::TOLERANCIA;
    } elseif ($situacion === 'sinalbaran') {
      $where[] = 'agg.[servida] <= ' . self::TOLERANCIA;
    }

    $sql = 'SELECT TOP ' . (self::LIMITE + 1) . "
              RTRIM(p.[Empresa]) AS empresa, p.[Pedido] AS pedido,
              CONVERT(varchar(10), p.[Fecha], 23) AS fecha,
              RTRIM(ISNULL(p.[Cliente], '')) AS cliente,
              RTRIM(ISNULL(p.[RazonSocial], '')) AS clienteNombre,
              RTRIM(ISNULL(p.[SuPedido], '')) AS referencia,
              RTRIM(ISNULL(e.[Nombre], '')) AS empresaNombre,
              CONVERT(varchar(10), p.[FechaPrevista], 23) AS fechaPrevista,
              ISNULL(p.[Importe], 0) AS importe,
              agg.[pedida] AS cantidadPedida, agg.[servida] AS cantidadEntregada,
              agg.[pendiente] AS cantidadPendiente, agg.[importePendiente] AS importePendiente,
              (SELECT COUNT(*) FROM [AlbaranesVentasCab] a
                WHERE a.[Pedido] = p.[Pedido] AND ISNULL(a.[Anulado], 0) = 0
                  AND (RTRIM(ISNULL(a.[EmpresaPedido], '')) = RTRIM(p.[Empresa])
                       OR (RTRIM(ISNULL(a.[EmpresaPedido], '')) = '' AND RTRIM(a.[Empresa]) = RTRIM(p.[Empresa])))
              ) AS albaranes
            FROM [PedidosClientes] p
            INNER JOIN (
              SELECT l.[Empresa], l.[Pedido],
                     SUM(ISNULL(l.[CantidadPedida], 0)) AS pedida,
                     SUM(ISNULL(l.[CantidadServida], 0)) AS servida,
                     SUM(CASE WHEN ISNULL(l.[CantidadPedida], 0) - ISNULL(l.[CantidadServida], 0) > " . self::TOLERANCIA . '
                              THEN ISNULL(l.[CantidadPedida], 0) - ISNULL(l.[CantidadServida], 0) ELSE 0 END) AS pendiente,
                     SUM(CASE WHEN ISNULL(l.[CantidadPedida], 0) - ISNULL(l.[CantidadServida], 0) > ' . self::TOLERANCIA . '
                              THEN (ISNULL(l.[CantidadPedida], 0) - ISNULL(l.[CantidadServida], 0))
                                   * ISNULL(l.[Precio], 0) * (1 - ISNULL(l.[PjeDto], 0) / 100.0) ELSE 0 END) AS importePendiente
              FROM [PedidosClientesLin] l
              WHERE UPPER(RTRIM(l.[Articulo])) <> \'NO\'
              GROUP BY l.[Empresa], l.[Pedido]
            ) agg ON agg.[Empresa] = p.[Empresa] AND agg.[Pedido] = p.[Pedido]
            LEFT JOIN [Empresas_Ges] e ON RTRIM(e.[Codigo]) = RTRIM(p.[Empresa])
            WHERE ' . implode(' AND ', $where) . '
            ORDER BY p.[Fecha], p.[Pedido]';

    $stmt = $this->pdo->prepare($sql);
    $stmt->execute($params);

    $items = [];
    $truncado = false;
    $importe = 0.0;
    $importePend = 0.0;
    $cantPend = 0.0;
    while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
      if (count($items) >= self::LIMITE) {
        $truncado = true;
        break;
      }
      $fila = [
        'empresa' => trim((string) ($row['empresa'] ?? '')),
        'empresaNombre' => trim((string) ($row['empresaNombre'] ?? '')),
        'pedido' => (int) ($row['pedido'] ?? 0),
        'fecha' => (string) ($row['fecha'] ?? ''),
        'cliente' => trim((string) ($row['cliente'] ?? '')),
        'clienteNombre' => trim((string) ($row['clienteNombre'] ?? '')),
        'referencia' => trim((string) ($row['referencia'] ?? '')),
        'fechaPrevista' => $this->fechaValida($row['fechaPrevista'] ?? null),
        'importe' => round((float) ($row['importe'] ?? 0), 2),
        'cantidadPedida' => round((float) ($row['cantidadPedida'] ?? 0), 4),
        'cantidadEntregada' => round((float) ($row['cantidadEntregada'] ?? 0), 4),
        'cantidadPendiente' => round((float) ($row['cantidadPendiente'] ?? 0), 4),
        'importePendiente' => round((float) ($row['importePendiente'] ?? 0), 2),
        'albaranes' => (int) ($row['albaranes'] ?? 0),
      ];
      $fila['situacion'] = $fila['cantidadEntregada'] > self::TOLERANCIA ? 'parcial' : 'sinAlbaran';
      $items[] = $fila;
      $importe += $fila['importe'];
      $importePend += $fila['importePendiente'];
      $cantPend += $fila['cantidadPendiente'];
    }

    return [
      'items' => $items,
      'totales' => [
        'pedidos' => count($items),
        'importe' => round($importe, 2),
        'importePendiente' => round($importePend, 2),
        'cantidadPendiente' => round($cantPend, 4),
      ],
      'truncado' => $truncado,
      'limite' => self::LIMITE,
    ];
  }

  /**
   * Detalle de un pedido: línea a línea lo pedido, lo entregado y lo pendiente.
   *
   * @return array<string, mixed>|null
   */
  public function detalle(string $empresa, int $pedido): ?array
  {
    $cab = $this->pdo->prepare(
      "SELECT RTRIM(p.[Empresa]) AS empresa, p.[Pedido] AS pedido, CONVERT(varchar(10), p.[Fecha], 23) AS fecha,
              RTRIM(ISNULL(p.[Cliente], '')) AS cliente, RTRIM(ISNULL(p.[RazonSocial], '')) AS clienteNombre,
              RTRIM(ISNULL(p.[SuPedido], '')) AS referencia, RTRIM(ISNULL(e.[Nombre], '')) AS empresaNombre,
              CONVERT(varchar(10), p.[FechaPrevista], 23) AS fechaPrevista, ISNULL(p.[Importe], 0) AS importe
       FROM [PedidosClientes] p
       LEFT JOIN [Empresas_Ges] e ON RTRIM(e.[Codigo]) = RTRIM(p.[Empresa])
       WHERE RTRIM(p.[Empresa]) = :e AND p.[Pedido] = :p"
    );
    $cab->execute(['e' => trim($empresa), 'p' => $pedido]);
    $c = $cab->fetch(PDO::FETCH_ASSOC);
    if (!is_array($c)) {
      return null;
    }

    $st = $this->pdo->prepare(
      "SELECT l.[NroLin] AS nroLin, RTRIM(l.[Articulo]) AS articulo, RTRIM(ISNULL(l.[Descripcion], '')) AS descripcion,
              ISNULL(l.[CantidadPedida], 0) AS pedida, ISNULL(l.[CantidadServida], 0) AS servida,
              ISNULL(l.[Precio], 0) AS precio, ISNULL(l.[PjeDto], 0) AS pjeDto,
              RTRIM(ISNULL(l.[Zona], '')) AS zona
       FROM [PedidosClientesLin] l
       WHERE RTRIM(l.[Empresa]) = :e AND l.[Pedido] = :p AND UPPER(RTRIM(l.[Articulo])) <> 'NO'
       ORDER BY l.[NroLin]"
    );
    $st->execute(['e' => trim($empresa), 'p' => $pedido]);
    $lineas = [];
    $tot = ['pedida' => 0.0, 'entregada' => 0.0, 'pendiente' => 0.0, 'importePendiente' => 0.0];
    while ($r = $st->fetch(PDO::FETCH_ASSOC)) {
      $pedida = (float) $r['pedida'];
      $servida = (float) $r['servida'];
      $pendiente = max(0.0, $pedida - $servida);
      if ($pendiente < self::TOLERANCIA) {
        $pendiente = 0.0;
      }
      $imp = round($pendiente * (float) $r['precio'] * (1 - (float) $r['pjeDto'] / 100), 2);
      $lineas[] = [
        'nroLin' => (int) $r['nroLin'],
        'articulo' => (string) $r['articulo'],
        'descripcion' => (string) $r['descripcion'],
        'zona' => (string) $r['zona'],
        'cantidadPedida' => round($pedida, 4),
        'cantidadEntregada' => round($servida, 4),
        'cantidadPendiente' => round($pendiente, 4),
        'importePendiente' => $imp,
      ];
      $tot['pedida'] += $pedida;
      $tot['entregada'] += $servida;
      $tot['pendiente'] += $pendiente;
      $tot['importePendiente'] += $imp;
    }

    return [
      'empresa' => trim((string) $c['empresa']),
      'empresaNombre' => trim((string) $c['empresaNombre']),
      'pedido' => (int) $c['pedido'],
      'fecha' => (string) $c['fecha'],
      'cliente' => trim((string) $c['cliente']),
      'clienteNombre' => trim((string) $c['clienteNombre']),
      'referencia' => trim((string) $c['referencia']),
      'fechaPrevista' => $this->fechaValida($c['fechaPrevista'] ?? null),
      'importe' => round((float) $c['importe'], 2),
      'lineas' => $lineas,
      'totales' => [
        'cantidadPedida' => round($tot['pedida'], 4),
        'cantidadEntregada' => round($tot['entregada'], 4),
        'cantidadPendiente' => round($tot['pendiente'], 4),
        'importePendiente' => round($tot['importePendiente'], 2),
      ],
    ];
  }

  /** Las fechas vacías de la BD (1900/1995) se muestran como vacías. */
  private function fechaValida(mixed $f): string
  {
    $t = trim((string) ($f ?? ''));
    if ($t === '' || strncmp($t, '1900', 4) === 0 || strncmp($t, '1995', 4) === 0 || strncmp($t, '0000', 4) === 0) {
      return '';
    }

    return $t;
  }
}
