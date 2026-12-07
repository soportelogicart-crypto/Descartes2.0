<?php

declare(strict_types=1);

namespace Descartes\Api\Services\Listados;

use PDO;

/**
 * Informe de comisiones por albarán.
 *
 * Cada albarán lleva su copia de las comisiones del pedido (proveedor = importe fijo ya repartido entre
 * los albaranes del pedido; trabajadores 1 y 2 = % sobre la base del propio albarán). El informe saca
 * una fila por albarán y comisión, así que un pedido servido con varios albaranes nunca cuenta dos veces.
 * Cada fila lleva una clave estable (`clave`) para poder liquidarla más adelante.
 */
final class ComisionesAlbaranListadoService
{
  private const LIMITE = 10000;

  public const TIPO_PROVEEDOR = 'proveedor';
  public const TIPO_TRABAJADOR1 = 'trabajador1';
  public const TIPO_TRABAJADOR2 = 'trabajador2';

  private PDO $pdo;

  public function __construct(PDO $pdo)
  {
    $this->pdo = $pdo;
  }

  /**
   * Filtros (todos opcionales): fechaDesde/fechaHasta, tienda (empresa emisora del albarán),
   * clienteDesde/clienteHasta, proveedorDesde/proveedorHasta, trabajadorDesde/trabajadorHasta,
   * tipo (proveedor | trabajador | vacío = ambos).
   *
   * Los filtros de proveedor y de trabajador son independientes: si solo se indica uno, solo salen las
   * comisiones de ese tipo; si no se indica ninguno (o los dos), salen las dos.
   *
   * @param array<string, mixed> $query
   * @return array{items: list<array<string, mixed>>, totales: array<string, mixed>, truncado: bool, limite: int}
   */
  public function generar(array $query): array
  {
    $tipo = strtolower(trim((string) ($query['tipo'] ?? '')));
    $hayProv = $this->hayRango($query, 'proveedorDesde', 'proveedorHasta');
    $hayTrab = $this->hayRango($query, 'trabajadorDesde', 'trabajadorHasta');
    $verProveedor = $tipo === 'proveedor' || ($tipo !== 'trabajador' && (!$hayTrab || $hayProv));
    $verTrabajador = $tipo === 'trabajador' || ($tipo !== 'proveedor' && (!$hayProv || $hayTrab));

    $items = [];
    if ($verProveedor) {
      $items = array_merge($items, $this->filasProveedor($query));
    }
    if ($verTrabajador) {
      $items = array_merge($items, $this->filasTrabajador($query, 1), $this->filasTrabajador($query, 2));
    }
    usort($items, static function (array $a, array $b): int {
      return [$a['fecha'], $a['empresa'], $a['albaran'], $a['tipoComision']]
        <=> [$b['fecha'], $b['empresa'], $b['albaran'], $b['tipoComision']];
    });

    $truncado = count($items) > self::LIMITE;
    if ($truncado) {
      $items = array_slice($items, 0, self::LIMITE);
    }

    return [
      'items' => $items,
      'totales' => $this->totales($items),
      'truncado' => $truncado,
      'limite' => self::LIMITE,
    ];
  }

  /**
   * @param list<array<string, mixed>> $items
   * @return array<string, mixed>
   */
  private function totales(array $items): array
  {
    $albaranes = [];
    $importe = 0.0;
    $prov = 0.0;
    $t1 = 0.0;
    $t2 = 0.0;
    foreach ($items as $f) {
      $clave = $f['empresa'] . '|' . $f['tipoAlbaran'] . '|' . $f['albaran'];
      if (!isset($albaranes[$clave])) {
        // El importe del albarán se suma una sola vez aunque tenga varias comisiones.
        $albaranes[$clave] = true;
        $importe += (float) $f['importeAlbaran'];
      }
      match ($f['tipoComision']) {
        self::TIPO_PROVEEDOR => $prov += (float) $f['comision'],
        self::TIPO_TRABAJADOR1 => $t1 += (float) $f['comision'],
        default => $t2 += (float) $f['comision'],
      };
    }

    return [
      'albaranes' => count($albaranes),
      'importeAlbaranes' => round($importe, 2),
      'comisionProveedor' => round($prov, 2),
      'comisionTrabajador1' => round($t1, 2),
      'comisionTrabajador2' => round($t2, 2),
      'comisionTotal' => round($prov + $t1 + $t2, 2),
      'lineas' => count($items),
    ];
  }

  /** @param array<string, mixed> $query @return list<array<string, mixed>> */
  private function filasProveedor(array $query): array
  {
    $where = [
      "RTRIM(ISNULL(c.[ProveedorComision], '')) <> ''",
      'ISNULL(c.[ImporteComisionProveedor], 0) > 0',
    ];
    $params = [];
    $this->filtrosComunes($where, $params, $query);
    ListadosFiltrosSql::filtroRangoTexto($where, $params, 'c.[ProveedorComision]', $query, 'proveedorDesde', 'proveedorHasta', null, 'prov');

    $sql = $this->selectBase(
      "RTRIM(c.[ProveedorComision]) AS codigo, RTRIM(ISNULL(pr.[RazonSocial], '')) AS nombre,
       ISNULL(c.[ImporteComisionProveedor], 0) AS comision, 0 AS pje",
      'LEFT JOIN [Proveedores] pr ON RTRIM(pr.[Codigo]) = RTRIM(c.[ProveedorComision])',
      $where
    );

    return $this->leer($sql, $params, self::TIPO_PROVEEDOR);
  }

  /** @param array<string, mixed> $query @return list<array<string, mixed>> */
  private function filasTrabajador(array $query, int $slot): array
  {
    $codigo = 'c.[TrabajadorComision' . $slot . ']';
    $pje = 'c.[PjeComision' . $slot . ']';
    $where = ["RTRIM(ISNULL({$codigo}, '')) <> ''", "ISNULL({$pje}, 0) > 0"];
    $params = [];
    $this->filtrosComunes($where, $params, $query);
    ListadosFiltrosSql::filtroRangoTexto($where, $params, $codigo, $query, 'trabajadorDesde', 'trabajadorHasta', null, 'trab' . $slot);

    $sql = $this->selectBase(
      "RTRIM({$codigo}) AS codigo, RTRIM(ISNULL(v.[Nombre], '')) AS nombre, 0 AS comision, ISNULL({$pje}, 0) AS pje",
      "LEFT JOIN [Vendedores] v ON RTRIM(v.[Codigo]) = RTRIM({$codigo})",
      $where
    );

    return $this->leer($sql, $params, $slot === 1 ? self::TIPO_TRABAJADOR1 : self::TIPO_TRABAJADOR2);
  }

  /**
   * Base del albarán = suma de bases imponibles (sin impuestos), que es sobre lo que se calcula el %.
   *
   * @param list<string> $where
   */
  private function selectBase(string $columnasComision, string $join, array $where): string
  {
    return 'SELECT TOP ' . (self::LIMITE + 1) . "
              RTRIM(c.[Empresa]) AS empresa, RTRIM(c.[Tipo]) AS tipoAlbaran, c.[Albaran] AS albaran,
              CONVERT(varchar(10), c.[Fecha], 23) AS fecha,
              RTRIM(ISNULL(c.[Cliente], '')) AS cliente,
              RTRIM(ISNULL(c.[RazonSocial], '')) AS clienteNombre,
              ISNULL(c.[Pedido], 0) AS pedido,
              RTRIM(ISNULL(c.[EmpresaPedido], '')) AS empresaPedido,
              (ISNULL(c.[ImporteBase1], 0) + ISNULL(c.[ImporteBase2], 0) + ISNULL(c.[ImporteBase3], 0)
               + ISNULL(c.[ImporteBase4], 0) + ISNULL(c.[ImporteBase5], 0) + ISNULL(c.[ImporteBase6], 0)) AS importeAlbaran,
              {$columnasComision}
            FROM [AlbaranesVentasCab] c
            {$join}
            WHERE " . implode(' AND ', $where) . '
            ORDER BY c.[Fecha], c.[Albaran]';
  }

  /**
   * @param array<string, mixed> $params
   * @return list<array<string, mixed>>
   */
  private function leer(string $sql, array $params, string $tipoComision): array
  {
    $stmt = $this->pdo->prepare($sql);
    $stmt->execute($params);
    $items = [];
    while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
      $base = round((float) ($row['importeAlbaran'] ?? 0), 2);
      $pje = round((float) ($row['pje'] ?? 0), 4);
      $esProveedor = $tipoComision === self::TIPO_PROVEEDOR;
      $empresa = trim((string) ($row['empresa'] ?? ''));
      $tipoAlbaran = trim((string) ($row['tipoAlbaran'] ?? ''));
      $albaran = (int) ($row['albaran'] ?? 0);
      $empresaPedido = trim((string) ($row['empresaPedido'] ?? ''));
      $pedido = (int) ($row['pedido'] ?? 0);
      $items[] = [
        // Identifica la comisión de forma única: base para marcarla como liquidada más adelante.
        'clave' => $empresa . '|' . $tipoAlbaran . '|' . $albaran . '|' . $tipoComision,
        'empresa' => $empresa,
        'tipoAlbaran' => $tipoAlbaran,
        'albaran' => $albaran,
        'fecha' => (string) ($row['fecha'] ?? ''),
        'cliente' => trim((string) ($row['cliente'] ?? '')),
        'clienteNombre' => trim((string) ($row['clienteNombre'] ?? '')),
        'pedido' => $pedido,
        'empresaPedido' => $pedido > 0 ? ($empresaPedido !== '' ? $empresaPedido : $empresa) : '',
        'importeAlbaran' => $base,
        'tipoComision' => $tipoComision,
        'beneficiario' => trim((string) ($row['codigo'] ?? '')),
        'beneficiarioNombre' => trim((string) ($row['nombre'] ?? '')),
        // Proveedor: importe fijo (pje 0). Trabajador: porcentaje sobre la base del albarán.
        'condicion' => $esProveedor ? 'fijo' : 'porcentaje',
        'pje' => $esProveedor ? 0.0 : $pje,
        'comision' => $esProveedor
          ? round((float) ($row['comision'] ?? 0), 2)
          : round($base * $pje / 100, 2),
      ];
      if (count($items) > self::LIMITE) {
        break;
      }
    }

    return $items;
  }

  /**
   * @param list<string> $where
   * @param array<string, mixed> $params
   * @param array<string, mixed> $query
   */
  private function filtrosComunes(array &$where, array &$params, array $query): void
  {
    // Un albarán anulado no genera comisión.
    $where[] = 'ISNULL(c.[Anulado], 0) = 0';
    ListadosFiltrosSql::filtroEmpresaTienda($where, $params, (string) ($query['tienda'] ?? ''), 'c');
    ListadosFiltrosSql::filtroRangoFecha($where, $params, 'c.[Fecha]', $query, 'fechaDesde', 'fechaHasta', 'fec');
    ListadosFiltrosSql::filtroRangoTexto($where, $params, 'c.[Cliente]', $query, 'clienteDesde', 'clienteHasta', null, 'cli');
  }

  /** @param array<string, mixed> $query */
  private function hayRango(array $query, string $desde, string $hasta): bool
  {
    return trim((string) ($query[$desde] ?? '')) !== '' || trim((string) ($query[$hasta] ?? '')) !== '';
  }
}
