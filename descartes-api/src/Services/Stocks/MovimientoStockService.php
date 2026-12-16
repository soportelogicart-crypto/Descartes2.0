<?php

declare(strict_types=1);

namespace Descartes\Api\Services\Stocks;

use PDO;

/**
 * Movimientos de stock (AlbaranesTraspasoCab / AlbaranesTraspasoLin),
 * actualización de la tabla Stock, mínimos/óptimos (Minimo) y recarga al óptimo.
 */
final class MovimientoStockService
{
  private PDO $pdo;

  public function __construct(PDO $pdo)
  {
    $this->pdo = $pdo;
  }

  /** @return list<array{codigo: int, descripcion: string}> */
  public function listarAlmacenes(): array
  {
    $stmt = $this->pdo->query(
      "SELECT [Codigo] AS codigo, RTRIM(ISNULL([Descripcion], '')) AS descripcion
       FROM [Almacenes]
       ORDER BY [Codigo]"
    );
    $out = [];
    while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
      $out[] = [
        'codigo' => (int) ($row['codigo'] ?? 0),
        'descripcion' => (string) ($row['descripcion'] ?? ''),
      ];
    }

    return $out;
  }

  /** @param array<string, mixed> $query */
  public function listar(array $query): array
  {
    $empresa = trim((string) ($query['empresa'] ?? ''));
    $almacen = (int) ($query['almacen'] ?? 0);
    $actualizado = trim((string) ($query['actualizado'] ?? ''));
    $desde = trim((string) ($query['desde'] ?? ''));
    $hasta = trim((string) ($query['hasta'] ?? ''));
    $q = trim((string) ($query['q'] ?? ''));

    $where = ['1 = 1'];
    $params = [];
    if ($empresa !== '') {
      $where[] = 'RTRIM(c.[Empresa]) = :empresa';
      $params['empresa'] = $empresa;
    }
    if ($almacen > 0) {
      $where[] = '(c.[AlmacenOrigen] = :alm1 OR c.[AlmacenDestino] = :alm2)';
      $params['alm1'] = $almacen;
      $params['alm2'] = $almacen;
    }
    if ($actualizado === '0' || $actualizado === '1') {
      $where[] = 'ISNULL(c.[Actualizado], 0) = :act';
      $params['act'] = (int) $actualizado;
    }
    if ($desde !== '') {
      $where[] = 'c.[FechaAlbaran] >= :desde';
      $params['desde'] = $desde . ' 00:00:00';
    }
    if ($hasta !== '') {
      $where[] = 'c.[FechaAlbaran] <= :hasta';
      $params['hasta'] = $hasta . ' 23:59:59';
    }
    if ($q !== '') {
      $where[] = "(CAST(c.[Albaran] AS VARCHAR(20)) LIKE :q1 OR ISNULL(c.[SuAlbaran], '') LIKE :q2 OR ISNULL(c.[Observaciones], '') LIKE :q3)";
      $like = '%' . $q . '%';
      $params['q1'] = $like;
      $params['q2'] = $like;
      $params['q3'] = $like;
    }

    $sql = "SELECT TOP 300
              RTRIM(c.[Empresa]) AS empresa,
              c.[Albaran] AS albaran,
              RTRIM(ISNULL(c.[SuAlbaran], '')) AS suAlbaran,
              c.[FechaAlbaran] AS fechaAlbaran,
              ISNULL(c.[AlmacenOrigen], 0) AS almacenOrigen,
              RTRIM(ISNULL(ao.[Descripcion], '')) AS almacenOrigenNombre,
              ISNULL(c.[AlmacenDestino], 0) AS almacenDestino,
              RTRIM(ISNULL(ad.[Descripcion], '')) AS almacenDestinoNombre,
              ISNULL(c.[OrigenExterno], 0) AS origenExterno,
              ISNULL(c.[DestinoExterno], 0) AS destinoExterno,
              ISNULL(c.[ImporteAlb], 0) AS importeAlb,
              ISNULL(c.[Actualizado], 0) AS actualizado,
              ISNULL(c.[Observaciones], '') AS observaciones,
              (SELECT COUNT(*) FROM [AlbaranesTraspasoLin] l WHERE l.[Empresa] = c.[Empresa] AND l.[Albaran] = c.[Albaran]) AS numLineas
            FROM [AlbaranesTraspasoCab] c
            LEFT JOIN [Almacenes] ao ON ao.[Codigo] = c.[AlmacenOrigen]
            LEFT JOIN [Almacenes] ad ON ad.[Codigo] = c.[AlmacenDestino]
            WHERE " . implode(' AND ', $where) . '
            ORDER BY c.[FechaAlbaran] DESC, c.[Albaran] DESC';

    $stmt = $this->pdo->prepare($sql);
    $stmt->execute($params);

    $items = [];
    while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
      $items[] = $this->mapearCabecera($row);
    }

    return [
      'items' => $items,
      'almacenes' => $this->listarAlmacenes(),
    ];
  }

  public function obtener(string $empresa, int $albaran): array
  {
    $empresa = trim($empresa);
    $stmt = $this->pdo->prepare(
      "SELECT
         RTRIM(c.[Empresa]) AS empresa,
         c.[Albaran] AS albaran,
         RTRIM(ISNULL(c.[SuAlbaran], '')) AS suAlbaran,
         c.[FechaAlbaran] AS fechaAlbaran,
         ISNULL(c.[AlmacenOrigen], 0) AS almacenOrigen,
         RTRIM(ISNULL(ao.[Descripcion], '')) AS almacenOrigenNombre,
         ISNULL(c.[AlmacenDestino], 0) AS almacenDestino,
         RTRIM(ISNULL(ad.[Descripcion], '')) AS almacenDestinoNombre,
         ISNULL(c.[OrigenExterno], 0) AS origenExterno,
         ISNULL(c.[DestinoExterno], 0) AS destinoExterno,
         ISNULL(c.[ImporteAlb], 0) AS importeAlb,
         ISNULL(c.[Actualizado], 0) AS actualizado,
         ISNULL(c.[Observaciones], '') AS observaciones
       FROM [AlbaranesTraspasoCab] c
       LEFT JOIN [Almacenes] ao ON ao.[Codigo] = c.[AlmacenOrigen]
       LEFT JOIN [Almacenes] ad ON ad.[Codigo] = c.[AlmacenDestino]
       WHERE RTRIM(c.[Empresa]) = :empresa AND c.[Albaran] = :albaran"
    );
    $stmt->execute(['empresa' => $empresa, 'albaran' => $albaran]);
    $cab = $stmt->fetch(PDO::FETCH_ASSOC);
    if ($cab === false) {
      throw new \RuntimeException('Movimiento de stock no encontrado', 404);
    }

    $stmtLin = $this->pdo->prepare(
      "SELECT
         l.[NroLin] AS nroLin,
         RTRIM(ISNULL(l.[Articulo], '')) AS articulo,
         RTRIM(ISNULL(l.[Descripcion], ISNULL(a.[Descripcion], ''))) AS descripcion,
         ISNULL(l.[Cantidad], 0) AS cantidad,
         ISNULL(l.[Precio], 0) AS precio,
         RTRIM(ISNULL(l.[Lote], '')) AS lote
       FROM [AlbaranesTraspasoLin] l
       LEFT JOIN [Articulos] a ON RTRIM(a.[Codigo]) = RTRIM(l.[Articulo])
       WHERE RTRIM(l.[Empresa]) = :empresa AND l.[Albaran] = :albaran
       ORDER BY l.[NroLin]"
    );
    $stmtLin->execute(['empresa' => $empresa, 'albaran' => $albaran]);

    $lineas = [];
    while ($r = $stmtLin->fetch(PDO::FETCH_ASSOC)) {
      $cant = round((float) ($r['cantidad'] ?? 0), 4);
      $precio = round((float) ($r['precio'] ?? 0), 4);
      $lineas[] = [
        'nroLin' => (int) ($r['nroLin'] ?? 0),
        'articulo' => (string) ($r['articulo'] ?? ''),
        'descripcion' => (string) ($r['descripcion'] ?? ''),
        'cantidad' => $cant,
        'precio' => $precio,
        'importe' => round($cant * $precio, 4),
        'lote' => (string) ($r['lote'] ?? ''),
      ];
    }

    return [
      'cabecera' => $this->mapearCabecera($cab),
      'lineas' => $lineas,
      'almacenes' => $this->listarAlmacenes(),
    ];
  }

  /** @param array<string, mixed> $body */
  public function guardar(array $body, ?string $empresaParam = null, ?int $albaranParam = null): array
  {
    $empresa = trim((string) ($empresaParam ?? $body['empresa'] ?? '001'));
    if ($empresa === '') {
      $empresa = '001';
    }
    $origenExterno = !empty($body['origenExterno']) ? 1 : 0;
    $destinoExterno = !empty($body['destinoExterno']) ? 1 : 0;
    $almacenOrigen = $origenExterno ? 0 : (int) ($body['almacenOrigen'] ?? 0);
    $almacenDestino = $destinoExterno ? 0 : (int) ($body['almacenDestino'] ?? 0);

    if ($origenExterno === 1 && $destinoExterno === 1) {
      throw new \InvalidArgumentException('El origen y el destino no pueden ser ambos exteriores');
    }
    if ($origenExterno === 0 && $almacenOrigen <= 0) {
      throw new \InvalidArgumentException('Indique el almacén de origen o marque almacén exterior');
    }
    if ($destinoExterno === 0 && $almacenDestino <= 0) {
      throw new \InvalidArgumentException('Indique el almacén de destino o marque almacén exterior');
    }
    if ($origenExterno === 0 && $destinoExterno === 0 && $almacenOrigen === $almacenDestino) {
      throw new \InvalidArgumentException('El almacén de origen y destino no pueden ser el mismo');
    }

    $fechaStr = trim((string) ($body['fechaAlbaran'] ?? ''));
    $fecha = $fechaStr !== '' ? substr($fechaStr, 0, 10) . ' 00:00:00' : date('Y-m-d H:i:s');
    $suAlbaran = mb_substr(trim((string) ($body['suAlbaran'] ?? '')), 0, 20);
    $observaciones = trim((string) ($body['observaciones'] ?? ''));

    $lineasRaw = $body['lineas'] ?? [];
    if (!is_array($lineasRaw) || $lineasRaw === []) {
      throw new \InvalidArgumentException('Debe añadir al menos un producto al movimiento');
    }

    $lineas = [];
    $total = 0.0;
    foreach ($lineasRaw as $idx => $item) {
      if (!is_array($item)) {
        continue;
      }
      $art = trim((string) ($item['articulo'] ?? ''));
      if ($art === '') {
        throw new \InvalidArgumentException('Línea ' . ($idx + 1) . ': indique el artículo');
      }
      $cant = round((float) str_replace(',', '.', (string) ($item['cantidad'] ?? 0)), 4);
      if ($cant <= 0) {
        throw new \InvalidArgumentException("La cantidad del artículo {$art} debe ser mayor que cero");
      }
      $info = $this->obtenerDatosArticulo($art);
      $desc = trim((string) ($item['descripcion'] ?? ''));
      if ($desc === '') {
        $desc = $info['descripcion'] ?: $art;
      }
      $precioRaw = $item['precio'] ?? null;
      $precio = ($precioRaw === null || $precioRaw === '')
        ? $info['precioCoste']
        : round((float) str_replace(',', '.', (string) $precioRaw), 4);
      if ($precio < 0) {
        throw new \InvalidArgumentException("El precio de coste de {$art} no puede ser negativo");
      }
      $lote = mb_substr(trim((string) ($item['lote'] ?? '')), 0, 30);
      $total += $cant * $precio;
      $lineas[] = [
        'articulo' => $info['codigo'] ?: $art,
        'descripcion' => mb_substr($desc, 0, 50),
        'cantidad' => $cant,
        'precio' => $precio,
        'lote' => $lote,
      ];
    }

    if ($lineas === []) {
      throw new \InvalidArgumentException('Debe añadir al menos un producto al movimiento');
    }
    $total = round($total, 4);

    $this->pdo->beginTransaction();
    try {
      if ($albaranParam === null) {
        $albaran = $this->siguienteAlbaran($empresa);

        $insCab = $this->pdo->prepare(
          'INSERT INTO [AlbaranesTraspasoCab] (
             [Empresa], [Albaran], [SuAlbaran], [FechaAlbaran],
             [AlmacenOrigen], [AlmacenDestino], [ImporteAlb], [Observaciones],
             [Actualizado], [OrigenExterno], [DestinoExterno], [LUpdate]
           ) VALUES (
             :emp, :alb, :su, :fecha,
             :ao, :ad, :imp, :obs,
             0, :oe, :de, GETDATE()
           )'
        );
        $insCab->execute([
          'emp' => $empresa,
          'alb' => $albaran,
          'su' => $suAlbaran,
          'fecha' => $fecha,
          'ao' => $almacenOrigen,
          'ad' => $almacenDestino,
          'imp' => $total,
          'obs' => $observaciones,
          'oe' => $origenExterno,
          'de' => $destinoExterno,
        ]);
      } else {
        $albaran = $albaranParam;
        $chk = $this->pdo->prepare(
          'SELECT ISNULL([Actualizado], 0) FROM [AlbaranesTraspasoCab] WHERE RTRIM([Empresa]) = :emp AND [Albaran] = :alb'
        );
        $chk->execute(['emp' => $empresa, 'alb' => $albaran]);
        $act = $chk->fetchColumn();
        if ($act === false) {
          throw new \RuntimeException('Movimiento de stock no encontrado', 404);
        }
        if ((int) $act === 1) {
          throw new \InvalidArgumentException('El movimiento ya está actualizado y no se puede modificar');
        }

        $updCab = $this->pdo->prepare(
          'UPDATE [AlbaranesTraspasoCab]
           SET [SuAlbaran] = :su,
               [FechaAlbaran] = :fecha,
               [AlmacenOrigen] = :ao,
               [AlmacenDestino] = :ad,
               [ImporteAlb] = :imp,
               [Observaciones] = :obs,
               [OrigenExterno] = :oe,
               [DestinoExterno] = :de,
               [LUpdate] = GETDATE()
           WHERE RTRIM([Empresa]) = :emp AND [Albaran] = :alb'
        );
        $updCab->execute([
          'su' => $suAlbaran,
          'fecha' => $fecha,
          'ao' => $almacenOrigen,
          'ad' => $almacenDestino,
          'imp' => $total,
          'obs' => $observaciones,
          'oe' => $origenExterno,
          'de' => $destinoExterno,
          'emp' => $empresa,
          'alb' => $albaran,
        ]);

        $delLin = $this->pdo->prepare(
          'DELETE FROM [AlbaranesTraspasoLin] WHERE RTRIM([Empresa]) = :emp AND [Albaran] = :alb'
        );
        $delLin->execute(['emp' => $empresa, 'alb' => $albaran]);
      }

      $insLin = $this->pdo->prepare(
        'INSERT INTO [AlbaranesTraspasoLin] (
           [Empresa], [Albaran], [Articulo], [Cantidad], [Precio], [Descripcion], [Lote]
         ) VALUES (
           :emp, :alb, :art, :cant, :precio, :desc, :lote
         )'
      );
      foreach ($lineas as $lin) {
        $insLin->execute([
          'emp' => $empresa,
          'alb' => $albaran,
          'art' => $lin['articulo'],
          'cant' => $lin['cantidad'],
          'precio' => $lin['precio'],
          'desc' => $lin['descripcion'],
          'lote' => $lin['lote'],
        ]);
      }

      $this->pdo->commit();
    } catch (\Throwable $e) {
      if ($this->pdo->inTransaction()) {
        $this->pdo->rollBack();
      }
      throw $e;
    }

    return $this->obtener($empresa, $albaran);
  }

  public function eliminar(string $empresa, int $albaran): array
  {
    $empresa = trim($empresa);
    $this->pdo->beginTransaction();
    try {
      $chk = $this->pdo->prepare(
        'SELECT ISNULL([Actualizado], 0) FROM [AlbaranesTraspasoCab] WHERE RTRIM([Empresa]) = :emp AND [Albaran] = :alb'
      );
      $chk->execute(['emp' => $empresa, 'alb' => $albaran]);
      $act = $chk->fetchColumn();
      if ($act === false) {
        throw new \RuntimeException('Movimiento de stock no encontrado', 404);
      }
      if ((int) $act === 1) {
        throw new \InvalidArgumentException('No se puede eliminar un movimiento ya actualizado');
      }

      $this->pdo->prepare('DELETE FROM [AlbaranesTraspasoLin] WHERE RTRIM([Empresa]) = :emp AND [Albaran] = :alb')
        ->execute(['emp' => $empresa, 'alb' => $albaran]);
      $this->pdo->prepare('DELETE FROM [AlbaranesTraspasoCab] WHERE RTRIM([Empresa]) = :emp AND [Albaran] = :alb')
        ->execute(['emp' => $empresa, 'alb' => $albaran]);

      $this->pdo->commit();
    } catch (\Throwable $e) {
      if ($this->pdo->inTransaction()) {
        $this->pdo->rollBack();
      }
      throw $e;
    }

    return ['ok' => true, 'mensaje' => "Movimiento #{$albaran} eliminado"];
  }

  /**
   * Marca el movimiento como actualizado y modifica el stock de origen y/o destino.
   */
  public function actualizar(string $empresa, int $albaran): array
  {
    $empresa = trim($empresa);
    $this->pdo->beginTransaction();
    try {
      $stmt = $this->pdo->prepare(
        'SELECT [FechaAlbaran], ISNULL([AlmacenOrigen], 0) AS ao, ISNULL([AlmacenDestino], 0) AS ad,
                ISNULL([OrigenExterno], 0) AS oe, ISNULL([DestinoExterno], 0) AS de,
                ISNULL([Actualizado], 0) AS act
         FROM [AlbaranesTraspasoCab]
         WHERE RTRIM([Empresa]) = :emp AND [Albaran] = :alb'
      );
      $stmt->execute(['emp' => $empresa, 'alb' => $albaran]);
      $cab = $stmt->fetch(PDO::FETCH_ASSOC);
      if ($cab === false) {
        throw new \RuntimeException('Movimiento de stock no encontrado', 404);
      }
      if ((int) ($cab['act'] ?? 0) === 1) {
        throw new \InvalidArgumentException('Este movimiento ya está actualizado');
      }

      $fechaRaw = (string) ($cab['FechaAlbaran'] ?? '');
      $ts = $fechaRaw !== '' ? strtotime($fechaRaw) : time();
      if ($ts === false) {
        $ts = time();
      }
      $anio = (int) date('Y', $ts);
      $mes = (int) date('n', $ts);

      $ao = (int) ($cab['ao'] ?? 0);
      $ad = (int) ($cab['ad'] ?? 0);
      $oe = (int) ($cab['oe'] ?? 0) === 1;
      $de = (int) ($cab['de'] ?? 0) === 1;

      $stmtLin = $this->pdo->prepare(
        'SELECT RTRIM(ISNULL([Articulo], \'\')) AS art, ISNULL([Cantidad], 0) AS cant, ISNULL([Precio], 0) AS precio
         FROM [AlbaranesTraspasoLin]
         WHERE RTRIM([Empresa]) = :emp AND [Albaran] = :alb'
      );
      $stmtLin->execute(['emp' => $empresa, 'alb' => $albaran]);
      $lineas = $stmtLin->fetchAll(PDO::FETCH_ASSOC);
      if ($lineas === []) {
        throw new \InvalidArgumentException('El movimiento no tiene líneas para actualizar');
      }

      foreach ($lineas as $lin) {
        $art = (string) ($lin['art'] ?? '');
        $cant = round((float) ($lin['cant'] ?? 0), 4);
        $valor = round($cant * (float) ($lin['precio'] ?? 0), 4);
        if ($art === '' || $cant == 0.0) {
          continue;
        }
        if (!$de && $ad > 0) {
          $this->sumarStockTraspaso($ad, $art, $anio, $mes, $cant, $valor, true);
        }
        if (!$oe && $ao > 0) {
          $this->sumarStockTraspaso($ao, $art, $anio, $mes, $cant, $valor, false);
        }
      }

      $upd = $this->pdo->prepare(
        'UPDATE [AlbaranesTraspasoCab]
         SET [Actualizado] = 1, [LUpdate] = GETDATE()
         WHERE RTRIM([Empresa]) = :emp AND [Albaran] = :alb'
      );
      $upd->execute(['emp' => $empresa, 'alb' => $albaran]);

      $this->pdo->commit();
    } catch (\Throwable $e) {
      if ($this->pdo->inTransaction()) {
        $this->pdo->rollBack();
      }
      throw $e;
    }

    $res = $this->obtener($empresa, $albaran);
    $res['mensaje'] = "Movimiento #{$albaran} actualizado y stock modificado";

    return $res;
  }

  /**
   * Genera un movimiento pendiente con las unidades que faltan desde el stock actual hasta el óptimo.
   *
   * @param array<string, mixed> $body
   */
  public function generarRecarga(array $body): array
  {
    $empresa = trim((string) ($body['empresa'] ?? '001'));
    if ($empresa === '') {
      $empresa = '001';
    }
    $almacenDestino = (int) ($body['almacenDestino'] ?? 0);
    if ($almacenDestino <= 0) {
      throw new \InvalidArgumentException('Indique el almacén de destino para la recarga');
    }
    $origenExterno = !array_key_exists('origenExterno', $body) || !empty($body['origenExterno']);
    $almacenOrigen = $origenExterno ? 0 : (int) ($body['almacenOrigen'] ?? 0);
    if (!$origenExterno && ($almacenOrigen <= 0 || $almacenOrigen === $almacenDestino)) {
      throw new \InvalidArgumentException('Indique un almacén de origen válido distinto del destino');
    }

    $sql = "SELECT
              RTRIM(m.[Articulo]) AS articulo,
              RTRIM(ISNULL(a.[Descripcion], '')) AS descripcion,
              ISNULL(m.[Optimo], 0) AS optimo,
              ISNULL(st.[unidades], 0) AS stockActual,
              ISNULL(a.[PrecioUltimo], 0) AS precioUltimo,
              ISNULL(a.[PrecioMedio], 0) AS precioMedio
            FROM [Minimo] m
            INNER JOIN [Articulos] a ON RTRIM(a.[Codigo]) = RTRIM(m.[Articulo])
            LEFT JOIN (
              SELECT
                RTRIM(ISNULL(s.[Codigo], '')) AS articulo,
                SUM(
                  ISNULL(s.[Entradas], 0) - ISNULL(s.[Salidas], 0) - ISNULL(s.[Ventas], 0)
                  + ISNULL(s.[TraspasosEntradas], 0) - ISNULL(s.[TraspasosSalidas], 0)
                ) AS unidades
              FROM [Stock] s
              WHERE s.[Almacen] = :almStock
              GROUP BY s.[Codigo]
            ) st ON st.[articulo] = RTRIM(m.[Articulo])
            WHERE m.[Almacen] = :almMin
              AND ISNULL(m.[Optimo], 0) > 0
              AND ISNULL(st.[unidades], 0) < ISNULL(m.[Optimo], 0)
            ORDER BY m.[Articulo]";

    $stmt = $this->pdo->prepare($sql);
    $stmt->execute(['almStock' => $almacenDestino, 'almMin' => $almacenDestino]);

    $lineas = [];
    while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
      $optimo = (float) ($row['optimo'] ?? 0);
      $actual = (float) ($row['stockActual'] ?? 0);
      $faltan = round($optimo - $actual, 4);
      if ($faltan <= 0) {
        continue;
      }
      $pc = (float) ($row['precioUltimo'] ?? 0);
      $pm = (float) ($row['precioMedio'] ?? 0);
      $coste = $pc > 0 ? $pc : $pm;
      $lineas[] = [
        'articulo' => (string) ($row['articulo'] ?? ''),
        'descripcion' => (string) ($row['descripcion'] ?? ''),
        'cantidad' => $faltan,
        'precio' => round($coste, 4),
      ];
    }

    if ($lineas === []) {
      throw new \InvalidArgumentException('No hay productos por debajo de su stock óptimo en este almacén');
    }

    $obs = trim((string) ($body['observaciones'] ?? ''));
    if ($obs === '') {
      $obs = 'Recarga automática al stock óptimo';
    }

    return $this->guardar([
      'empresa' => $empresa,
      'fechaAlbaran' => date('Y-m-d'),
      'origenExterno' => $origenExterno,
      'almacenOrigen' => $almacenOrigen,
      'destinoExterno' => false,
      'almacenDestino' => $almacenDestino,
      'observaciones' => $obs,
      'lineas' => $lineas,
    ]);
  }

  /** @param array<string, mixed> $query */
  public function listarMinimos(array $query): array
  {
    $almacenes = $this->listarAlmacenes();
    $almacen = (int) ($query['almacen'] ?? 0);
    if ($almacen <= 0 && $almacenes !== []) {
      $almacen = $almacenes[0]['codigo'];
    }
    $q = trim((string) ($query['q'] ?? ''));
    $soloBajoMinimo = !empty($query['soloBajoMinimo']);
    $soloConfigurados = !empty($query['soloConfigurados']);

    $where = ["(a.[FechaBaja] IS NULL OR LTRIM(RTRIM(CAST(a.[FechaBaja] AS NVARCHAR(30)))) = '')"];
    $params = ['almStock' => $almacen, 'almMin' => $almacen];
    if ($q !== '') {
      $where[] = "(RTRIM(a.[Codigo]) LIKE :q1 OR ISNULL(a.[Descripcion], '') LIKE :q2)";
      $like = '%' . $q . '%';
      $params['q1'] = $like;
      $params['q2'] = $like;
    }
    if ($soloBajoMinimo) {
      $where[] = 'ISNULL(m.[Minimo], 0) > 0 AND ISNULL(st.[unidades], 0) < ISNULL(m.[Minimo], 0)';
    } elseif ($soloConfigurados) {
      $where[] = '(ISNULL(m.[Minimo], 0) > 0 OR ISNULL(m.[Optimo], 0) > 0)';
    }

    $sql = "SELECT TOP 500
              RTRIM(a.[Codigo]) AS articulo,
              RTRIM(ISNULL(a.[Descripcion], '')) AS descripcion,
              RTRIM(ISNULL(a.[Familia], '')) AS familia,
              ISNULL(st.[unidades], 0) AS stockActual,
              ISNULL(m.[Minimo], 0) AS minimo,
              ISNULL(m.[Optimo], 0) AS optimo,
              ISNULL(a.[PrecioUltimo], 0) AS precioUltimo,
              ISNULL(a.[PrecioMedio], 0) AS precioMedio
            FROM [Articulos] a
            LEFT JOIN [Minimo] m ON RTRIM(m.[Articulo]) = RTRIM(a.[Codigo]) AND m.[Almacen] = :almMin
            LEFT JOIN (
              SELECT
                RTRIM(ISNULL(s.[Codigo], '')) AS articulo,
                SUM(
                  ISNULL(s.[Entradas], 0) - ISNULL(s.[Salidas], 0) - ISNULL(s.[Ventas], 0)
                  + ISNULL(s.[TraspasosEntradas], 0) - ISNULL(s.[TraspasosSalidas], 0)
                ) AS unidades
              FROM [Stock] s
              WHERE s.[Almacen] = :almStock
              GROUP BY s.[Codigo]
            ) st ON st.[articulo] = RTRIM(a.[Codigo])
            WHERE " . implode(' AND ', $where) . '
            ORDER BY a.[Codigo]';

    $stmt = $this->pdo->prepare($sql);
    $stmt->execute($params);

    $items = [];
    while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
      $actual = round((float) ($row['stockActual'] ?? 0), 4);
      $min = round((float) ($row['minimo'] ?? 0), 4);
      $opt = round((float) ($row['optimo'] ?? 0), 4);
      $pc = (float) ($row['precioUltimo'] ?? 0);
      $pm = (float) ($row['precioMedio'] ?? 0);
      $items[] = [
        'articulo' => (string) ($row['articulo'] ?? ''),
        'descripcion' => (string) ($row['descripcion'] ?? ''),
        'familia' => (string) ($row['familia'] ?? ''),
        'stockActual' => $actual,
        'minimo' => $min,
        'optimo' => $opt,
        'bajoMinimo' => $min > 0 && $actual < $min,
        'faltaOptimo' => $opt > 0 && $actual < $opt ? round($opt - $actual, 4) : 0.0,
        'precioCoste' => round($pc > 0 ? $pc : $pm, 4),
      ];
    }

    return [
      'almacen' => $almacen,
      'almacenes' => $almacenes,
      'items' => $items,
    ];
  }

  /** @param array<string, mixed> $body */
  public function guardarMinimo(array $body): array
  {
    $almacen = (int) ($body['almacen'] ?? 0);
    $articulo = trim((string) ($body['articulo'] ?? ''));
    if ($almacen <= 0) {
      throw new \InvalidArgumentException('Indique el almacén');
    }
    if ($articulo === '') {
      throw new \InvalidArgumentException('Indique el artículo');
    }
    $minimo = round((float) str_replace(',', '.', (string) ($body['minimo'] ?? 0)), 4);
    $optimo = round((float) str_replace(',', '.', (string) ($body['optimo'] ?? 0)), 4);
    if ($minimo < 0 || $optimo < 0) {
      throw new \InvalidArgumentException('El stock mínimo y óptimo no pueden ser negativos');
    }

    $chk = $this->pdo->prepare(
      'SELECT COUNT(*) FROM [Minimo] WHERE [Almacen] = :alm AND RTRIM([Articulo]) = :art'
    );
    $chk->execute(['alm' => $almacen, 'art' => $articulo]);
    $existe = (int) $chk->fetchColumn() > 0;

    if ($existe) {
      $upd = $this->pdo->prepare(
        'UPDATE [Minimo] SET [Minimo] = :min, [Optimo] = :opt WHERE [Almacen] = :alm AND RTRIM([Articulo]) = :art'
      );
      $upd->execute(['min' => $minimo, 'opt' => $optimo, 'alm' => $almacen, 'art' => $articulo]);
    } else {
      $ins = $this->pdo->prepare(
        'INSERT INTO [Minimo] ([Articulo], [Almacen], [Minimo], [Optimo], [Stock])
         VALUES (:art, :alm, :min, :opt, 0)'
      );
      $ins->execute(['art' => $articulo, 'alm' => $almacen, 'min' => $minimo, 'opt' => $optimo]);
    }

    return [
      'ok' => true,
      'almacen' => $almacen,
      'articulo' => $articulo,
      'minimo' => $minimo,
      'optimo' => $optimo,
    ];
  }

  /** @param array<string, mixed> $query */
  public function alertasMinimos(array $query): array
  {
    $almacen = (int) ($query['almacen'] ?? 0);
    $sql = "SELECT TOP 100
              RTRIM(m.[Articulo]) AS articulo,
              RTRIM(ISNULL(a.[Descripcion], '')) AS descripcion,
              m.[Almacen] AS almacen,
              RTRIM(ISNULL(al.[Descripcion], '')) AS almacenNombre,
              ISNULL(m.[Minimo], 0) AS minimo,
              ISNULL(m.[Optimo], 0) AS optimo,
              ISNULL(st.[unidades], 0) AS stockActual
            FROM [Minimo] m
            INNER JOIN [Articulos] a ON RTRIM(a.[Codigo]) = RTRIM(m.[Articulo])
            LEFT JOIN [Almacenes] al ON al.[Codigo] = m.[Almacen]
            LEFT JOIN (
              SELECT
                RTRIM(ISNULL(s.[Codigo], '')) AS articulo,
                s.[Almacen] AS almacen,
                SUM(
                  ISNULL(s.[Entradas], 0) - ISNULL(s.[Salidas], 0) - ISNULL(s.[Ventas], 0)
                  + ISNULL(s.[TraspasosEntradas], 0) - ISNULL(s.[TraspasosSalidas], 0)
                ) AS unidades
              FROM [Stock] s
              GROUP BY s.[Codigo], s.[Almacen]
            ) st ON st.[articulo] = RTRIM(m.[Articulo]) AND st.[almacen] = m.[Almacen]
            WHERE ISNULL(m.[Minimo], 0) > 0
              AND ISNULL(st.[unidades], 0) < ISNULL(m.[Minimo], 0)
              AND (:almTodos = 0 OR m.[Almacen] = :alm)
            ORDER BY m.[Almacen], m.[Articulo]";

    $stmt = $this->pdo->prepare($sql);
    $stmt->execute(['almTodos' => $almacen, 'alm' => $almacen]);

    $items = [];
    while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
      $items[] = [
        'articulo' => (string) ($row['articulo'] ?? ''),
        'descripcion' => (string) ($row['descripcion'] ?? ''),
        'almacen' => (int) ($row['almacen'] ?? 0),
        'almacenNombre' => (string) ($row['almacenNombre'] ?? ''),
        'minimo' => round((float) ($row['minimo'] ?? 0), 4),
        'optimo' => round((float) ($row['optimo'] ?? 0), 4),
        'stockActual' => round((float) ($row['stockActual'] ?? 0), 4),
      ];
    }

    return [
      'total' => count($items),
      'items' => $items,
    ];
  }

  /**
   * Comprueba si alguno de los artículos vendidos ha quedado por debajo de su mínimo en el almacén.
   *
   * @param list<string> $codigos
   * @return list<array{articulo: string, descripcion: string, almacen: int, stockActual: float, minimo: float}>
   */
  public function comprobarBajoMinimoArticulos(int $almacen, array $codigos): array
  {
    $unicos = [];
    foreach ($codigos as $c) {
      $c = trim((string) $c);
      if ($c !== '') {
        $unicos[$c] = $c;
      }
    }
    if ($almacen <= 0 || $unicos === []) {
      return [];
    }

    $placeholders = [];
    $params = ['almMin' => $almacen, 'almStock' => $almacen];
    $i = 0;
    foreach ($unicos as $c) {
      $k = 'a' . ($i++);
      $placeholders[] = ':' . $k;
      $params[$k] = $c;
    }

    $sql = "SELECT
              RTRIM(m.[Articulo]) AS articulo,
              RTRIM(ISNULL(a.[Descripcion], '')) AS descripcion,
              ISNULL(m.[Minimo], 0) AS minimo,
              ISNULL(st.[unidades], 0) AS stockActual
            FROM [Minimo] m
            INNER JOIN [Articulos] a ON RTRIM(a.[Codigo]) = RTRIM(m.[Articulo])
            LEFT JOIN (
              SELECT
                RTRIM(ISNULL(s.[Codigo], '')) AS articulo,
                SUM(
                  ISNULL(s.[Entradas], 0) - ISNULL(s.[Salidas], 0) - ISNULL(s.[Ventas], 0)
                  + ISNULL(s.[TraspasosEntradas], 0) - ISNULL(s.[TraspasosSalidas], 0)
                ) AS unidades
              FROM [Stock] s
              WHERE s.[Almacen] = :almStock
              GROUP BY s.[Codigo]
            ) st ON st.[articulo] = RTRIM(m.[Articulo])
            WHERE m.[Almacen] = :almMin
              AND ISNULL(m.[Minimo], 0) > 0
              AND RTRIM(m.[Articulo]) IN (" . implode(', ', $placeholders) . ')
              AND ISNULL(st.[unidades], 0) < ISNULL(m.[Minimo], 0)';

    $stmt = $this->pdo->prepare($sql);
    $stmt->execute($params);

    $out = [];
    while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
      $out[] = [
        'articulo' => (string) ($row['articulo'] ?? ''),
        'descripcion' => (string) ($row['descripcion'] ?? ''),
        'almacen' => $almacen,
        'stockActual' => round((float) ($row['stockActual'] ?? 0), 4),
        'minimo' => round((float) ($row['minimo'] ?? 0), 4),
      ];
    }

    return $out;
  }

  private function sumarStockTraspaso(
    int $almacen,
    string $articulo,
    int $anio,
    int $mes,
    float $cantidad,
    float $valor,
    bool $esEntrada
  ): void {
    $colCant = $esEntrada ? '[TraspasosEntradas]' : '[TraspasosSalidas]';
    $colVal = $esEntrada ? '[ValorTraspasosEntradas]' : '[ValorTraspasosSalidas]';

    $upd = $this->pdo->prepare(
      "UPDATE [Stock]
       SET {$colCant} = ISNULL({$colCant}, 0) + :cant,
           {$colVal} = ISNULL({$colVal}, 0) + :val
       WHERE [Almacen] = :alm AND RTRIM([Codigo]) = :art AND [Año] = :anio AND [Mes] = :mes"
    );
    $upd->execute([
      'cant' => $cantidad,
      'val' => $valor,
      'alm' => $almacen,
      'art' => $articulo,
      'anio' => $anio,
      'mes' => $mes,
    ]);

    if ($upd->rowCount() === 0) {
      $ins = $this->pdo->prepare(
        "INSERT INTO [Stock] (
           [Almacen], [Codigo], [Año], [Mes],
           [Entradas], [ValorEntradas], [Salidas], [ValorSalidas], [Ventas], [ValorVentas],
           [TraspasosEntradas], [ValorTraspasosEntradas], [TraspasosSalidas], [ValorTraspasosSalidas]
         ) VALUES (
           :alm, :art, :anio, :mes,
           0, 0, 0, 0, 0, 0,
           :te, :vte, :ts, :vts
         )"
      );
      $ins->execute([
        'alm' => $almacen,
        'art' => $articulo,
        'anio' => $anio,
        'mes' => $mes,
        'te' => $esEntrada ? $cantidad : 0.0,
        'vte' => $esEntrada ? $valor : 0.0,
        'ts' => $esEntrada ? 0.0 : $cantidad,
        'vts' => $esEntrada ? 0.0 : $valor,
      ]);
    }
  }

  /**
   * Siguiente número de albarán de traspaso de la empresa. Mismo contador que inventario y traspasos
   * (Empresas_Ges.UltAlbaranTra), pero nunca por debajo del mayor albarán ya existente.
   */
  private function siguienteAlbaran(string $empresa): int
  {
    $stmt = $this->pdo->prepare(
      'SELECT ISNULL(UltAlbaranTra, 0) FROM Empresas_Ges WITH (UPDLOCK, ROWLOCK) WHERE RTRIM(Codigo) = :e'
    );
    $stmt->execute(['e' => $empresa]);
    $ult = (int) ($stmt->fetchColumn() ?: 0);

    $stmtMax = $this->pdo->prepare(
      'SELECT ISNULL(MAX([Albaran]), 0) FROM [AlbaranesTraspasoCab] WHERE RTRIM([Empresa]) = :emp'
    );
    $stmtMax->execute(['emp' => $empresa]);
    $max = (int) ($stmtMax->fetchColumn() ?: 0);

    $n = max($ult, $max) + 1;
    $this->pdo->prepare('UPDATE Empresas_Ges SET UltAlbaranTra = :n WHERE RTRIM(Codigo) = :e')
      ->execute(['n' => $n, 'e' => $empresa]);

    return $n;
  }

  /** @return array{codigo: string, descripcion: string, precioCoste: float} */
  private function obtenerDatosArticulo(string $ref): array
  {
    $stmt = $this->pdo->prepare(
      "SELECT TOP 1
         RTRIM([Codigo]) AS codigo,
         RTRIM(ISNULL([Descripcion], '')) AS descripcion,
         ISNULL([PrecioUltimo], 0) AS pc,
         ISNULL([PrecioMedio], 0) AS pm
       FROM [Articulos]
       WHERE RTRIM([Codigo]) = :c"
    );
    $stmt->execute(['c' => $ref]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    if ($row === false) {
      return ['codigo' => $ref, 'descripcion' => '', 'precioCoste' => 0.0];
    }
    $pc = (float) ($row['pc'] ?? 0);
    $pm = (float) ($row['pm'] ?? 0);

    return [
      'codigo' => (string) ($row['codigo'] ?? $ref),
      'descripcion' => (string) ($row['descripcion'] ?? ''),
      'precioCoste' => round($pc > 0 ? $pc : $pm, 4),
    ];
  }

  /** @param array<string, mixed> $row */
  private function mapearCabecera(array $row): array
  {
    $fecha = (string) ($row['fechaAlbaran'] ?? '');
    $origenExt = (int) ($row['origenExterno'] ?? 0) === 1;
    $destinoExt = (int) ($row['destinoExterno'] ?? 0) === 1;

    return [
      'empresa' => (string) ($row['empresa'] ?? ''),
      'albaran' => (int) ($row['albaran'] ?? 0),
      'suAlbaran' => (string) ($row['suAlbaran'] ?? ''),
      'fechaAlbaran' => $fecha !== '' ? substr($fecha, 0, 10) : '',
      'almacenOrigen' => (int) ($row['almacenOrigen'] ?? 0),
      'almacenOrigenNombre' => $origenExt ? 'Almacén exterior' : (string) ($row['almacenOrigenNombre'] ?? ''),
      'almacenDestino' => (int) ($row['almacenDestino'] ?? 0),
      'almacenDestinoNombre' => $destinoExt ? 'Almacén exterior' : (string) ($row['almacenDestinoNombre'] ?? ''),
      'origenExterno' => $origenExt,
      'destinoExterno' => $destinoExt,
      'importeAlb' => round((float) ($row['importeAlb'] ?? 0), 4),
      'actualizado' => (int) ($row['actualizado'] ?? 0) === 1,
      'observaciones' => (string) ($row['observaciones'] ?? ''),
      'numLineas' => isset($row['numLineas']) ? (int) $row['numLineas'] : null,
    ];
  }
}
