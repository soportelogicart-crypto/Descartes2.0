<?php

declare(strict_types=1);

namespace Descartes\Api\Services\Utilidades;

use InvalidArgumentException;
use PDO;
use RuntimeException;
use ZipArchive;

/**
 * Exportación de ventas para importar en Factusol (Utilidades > Importaciones > Ficheros .XLSX / .XLS).
 *
 * Genera un ZIP con dos ficheros según la especificación oficial de importación de facturas emitidas:
 * - FAC.xlsx: una fila por documento (cabecera). Columnas A y B = tipo y número (índice).
 * - LFA.xlsx: una fila por línea. Columnas A, B y C = tipo, número y posición (índice).
 * La fila 1 son cabeceras de columna; en Factusol la «Fila inicial» es la 2.
 *
 * Tipo de documento (una letra): T = tickets, F = facturas, A = abonos, B = albaranes sin factura.
 * Código de cliente: CLIENTE_FACTUSOL para todas las ventas (los clientes de loxarel son genéricos).
 * Precios de venta con IVA incluido (columna Z = 1): J/K sin IVA; AA/AB con IVA.
 * Los presupuestos (FacturaTipo R) no son ventas y no se exportan.
 *
 * Cada exportación queda registrada como lote en FactusolLotes / FactusolVentas:
 * - «nuevas» (por defecto): solo las ventas que aún no están en ningún lote.
 * - «todas»: todas las del periodo, ya estén exportadas o no (regenerar).
 * - «lote»: las mismas ventas de un lote anterior (regenerar ese fichero).
 */
final class FactusolVentasExportService
{
  public const MODO_NUEVAS = 'nuevas';
  public const MODO_TODAS = 'todas';
  public const MODO_LOTE = 'lote';

  /** Código de cliente que se pone en todas las ventas. */
  public const CLIENTE_FACTUSOL = 1;
  /** Estado 0 = Pendiente (ver especificación, columna E de FAC). */
  public const ESTADO_PENDIENTE = 0;
  /** Tipo de creación 1 (valor fijo de la especificación, columna BY de FAC). */
  public const TIPO_CREACION = 1;

  private const LIMITE_LOTES = 100;
  /** Letras admitidas para el tipo de documento cuando hay factura. */
  private const LETRAS_CON_FACTURA = ['T', 'F', 'A'];
  private const LETRA_ALBARAN = 'B';
  /** Máximo de tipos de IVA distintos por documento en Factusol. */
  private const MAX_TIPOS_IVA = 3;
  private const MAX_NUMERO = 999999;

  private PDO $pdo;

  public function __construct(PDO $pdo)
  {
    $this->pdo = $pdo;
    FactusolVentasSchema::asegurar($pdo);
  }

  /**
   * Escribe en $ruta el ZIP con FAC.xlsx y LFA.xlsx y registra el lote.
   *
   * @param array{modo?: mixed, desde?: mixed, hasta?: mixed, lote?: mixed} $opciones
   * @return array<string, mixed>
   */
  public function exportar(string $ruta, array $opciones, string $usuario): array
  {
    $modo = strtolower(trim((string) ($opciones['modo'] ?? self::MODO_NUEVAS)));
    if (!in_array($modo, [self::MODO_NUEVAS, self::MODO_TODAS, self::MODO_LOTE], true)) {
      throw new InvalidArgumentException('El modo debe ser nuevas, todas o lote');
    }

    $desde = null;
    $hasta = null;
    $origen = null;
    if ($modo === self::MODO_LOTE) {
      $origen = (int) ($opciones['lote'] ?? 0);
      if ($origen < 1 || !$this->existeLote($origen)) {
        throw new InvalidArgumentException('El lote indicado no existe');
      }
    } else {
      $desde = $this->fecha($opciones['desde'] ?? null, 'desde');
      $hasta = $this->fecha($opciones['hasta'] ?? null, 'hasta');
      if ($desde !== null && $hasta !== null && $desde > $hasta) {
        throw new InvalidArgumentException('La fecha desde no puede ser posterior a la fecha hasta');
      }
    }

    $filas = $this->lineasVenta($modo, $desde, $hasta, $origen);
    if ($filas === []) {
      throw new InvalidArgumentException(
        $modo === self::MODO_NUEVAS
          ? 'No hay ventas nuevas por exportar en este periodo'
          : 'No hay ventas que exportar con estos filtros'
      );
    }

    $ventas = $this->agrupar($filas);

    $this->pdo->beginTransaction();
    try {
      $lote = $this->registrarLote($usuario, $modo, $desde, $hasta, $origen, $ventas);
      $this->registrarVentas($lote, array_keys($ventas));
      $this->escribirZip($ruta, $ventas);
      $this->pdo->commit();
    } catch (\Throwable $e) {
      if ($this->pdo->inTransaction()) {
        $this->pdo->rollBack();
      }
      throw $e;
    }

    $lineas = 0;
    $importe = 0.0;
    foreach ($ventas as $v) {
      $lineas += count($v['lineas']);
      $importe += $v['totales']['importe'];
    }

    return [
      'lote' => $lote,
      'modo' => $modo,
      'desde' => $desde,
      'hasta' => $hasta,
      'documentos' => count($ventas),
      'lineas' => $lineas,
      'importe' => round($importe, 2),
    ];
  }

  /**
   * Cuántas ventas del periodo están exportadas y cuántas no.
   *
   * @return array<string, mixed>
   */
  public function resumen(?string $desde, ?string $hasta): array
  {
    $desde = $this->fecha($desde, 'desde');
    $hasta = $this->fecha($hasta, 'hasta');
    [$where, $params] = $this->filtros(self::MODO_TODAS, $desde, $hasta, null);

    $st = $this->pdo->prepare(
      "SELECT RTRIM(c.Empresa) AS empresa, RTRIM(c.Tipo) AS tipo, c.Albaran AS albaran,
              CASE WHEN EXISTS (
                SELECT 1 FROM FactusolVentas x
                WHERE RTRIM(x.Empresa) = RTRIM(c.Empresa) AND RTRIM(x.Tipo) = RTRIM(c.Tipo) AND x.Albaran = c.Albaran
              ) THEN 1 ELSE 0 END AS exportada,
              ISNULL(c.Importe, 0) AS importe
       FROM AlbaranesVentasCab c
       WHERE " . implode(' AND ', $where)
    );
    $st->execute($params);

    $total = 0;
    $exportadas = 0;
    $importePendiente = 0.0;
    while ($r = $st->fetch(PDO::FETCH_ASSOC)) {
      $total++;
      if ((int) $r['exportada'] === 1) {
        $exportadas++;
      } else {
        $importePendiente += (float) $r['importe'];
      }
    }

    return [
      'desde' => $desde,
      'hasta' => $hasta,
      'total' => $total,
      'exportadas' => $exportadas,
      'pendientes' => $total - $exportadas,
      'importePendiente' => round($importePendiente, 2),
    ];
  }

  /**
   * Últimos lotes generados, del más nuevo al más antiguo.
   *
   * @return list<array<string, mixed>>
   */
  public function lotes(): array
  {
    $st = $this->pdo->query(
      'SELECT Lote, Fecha, Usuario, Modo, Desde, Hasta, LoteOrigen, Documentos, Lineas, Importe
       FROM FactusolLotes
       ORDER BY Lote DESC'
    );
    $out = [];
    while ($r = $st->fetch(PDO::FETCH_ASSOC)) {
      if (count($out) >= self::LIMITE_LOTES) {
        break;
      }
      $out[] = [
        'lote' => (int) $r['Lote'],
        'fecha' => substr((string) $r['Fecha'], 0, 16),
        'usuario' => trim((string) ($r['Usuario'] ?? '')),
        'modo' => trim((string) $r['Modo']),
        'desde' => $r['Desde'] !== null ? substr((string) $r['Desde'], 0, 10) : null,
        'hasta' => $r['Hasta'] !== null ? substr((string) $r['Hasta'], 0, 10) : null,
        'loteOrigen' => $r['LoteOrigen'] !== null ? (int) $r['LoteOrigen'] : null,
        'documentos' => (int) $r['Documentos'],
        'lineas' => (int) $r['Lineas'],
        'importe' => round((float) $r['Importe'], 2),
      ];
    }
    return $out;
  }

  /* ------------------------------------------------------------------ consulta */

  /**
   * Filtros comunes de cabecera: venta válida, con alguna línea real, periodo y modo.
   *
   * @return array{0: list<string>, 1: array<string, mixed>}
   */
  private function filtros(string $modo, ?string $desde, ?string $hasta, ?int $origen): array
  {
    $where = [
      'ISNULL(c.Anulado, 0) = 0',
      "RTRIM(ISNULL(c.Estado, '')) <> 'B'",
      "RTRIM(ISNULL(c.FacturaTipo, '')) <> 'R'",
      "EXISTS (SELECT 1 FROM AlbaranesVentasLin n
               WHERE n.Empresa = c.Empresa AND n.Albaran = c.Albaran AND n.Tipo = c.Tipo
                 AND RTRIM(UPPER(ISNULL(n.Articulo, ''))) <> 'NO')",
    ];
    $params = [];

    if ($desde !== null) {
      $where[] = "CONVERT(varchar(10), COALESCE(c.FechaFactura, c.Fecha), 23) >= :desde";
      $params['desde'] = $desde;
    }
    if ($hasta !== null) {
      $where[] = "CONVERT(varchar(10), COALESCE(c.FechaFactura, c.Fecha), 23) <= :hasta";
      $params['hasta'] = $hasta;
    }

    if ($modo === self::MODO_NUEVAS) {
      $where[] = 'NOT EXISTS (
        SELECT 1 FROM FactusolVentas x
        WHERE RTRIM(x.Empresa) = RTRIM(c.Empresa) AND RTRIM(x.Tipo) = RTRIM(c.Tipo) AND x.Albaran = c.Albaran
      )';
    } elseif ($modo === self::MODO_LOTE) {
      $where[] = 'EXISTS (
        SELECT 1 FROM FactusolVentas x
        WHERE x.Lote = :lote AND RTRIM(x.Empresa) = RTRIM(c.Empresa) AND RTRIM(x.Tipo) = RTRIM(c.Tipo) AND x.Albaran = c.Albaran
      )';
      $params['lote'] = $origen;
    }

    return [$where, $params];
  }

  /** @return list<array<string, mixed>> Una fila por línea de venta. */
  private function lineasVenta(string $modo, ?string $desde, ?string $hasta, ?int $origen): array
  {
    [$where, $params] = $this->filtros($modo, $desde, $hasta, $origen);

    $st = $this->pdo->prepare(
      "SELECT RTRIM(c.Empresa) AS empresa, RTRIM(c.Tipo) AS tipo, c.Albaran AS albaran,
              RTRIM(ISNULL(c.FacturaTipo, '')) AS facturaTipo, ISNULL(c.Factura, 0) AS factura,
              CONVERT(varchar(10), COALESCE(c.FechaFactura, c.Fecha), 23) AS fecha,
              RTRIM(ISNULL(c.Cliente, '')) AS cliente, RTRIM(ISNULL(c.RazonSocial, '')) AS razonSocial,
              RTRIM(ISNULL(c.NIF, '')) AS nif,
              l.NroLin AS nroLin, RTRIM(ISNULL(l.Articulo, '')) AS articulo,
              RTRIM(ISNULL(l.Descripcion, '')) AS descripcion,
              ISNULL(l.Cantidad, 0) AS cantidad, ISNULL(l.Precio, 0) AS precio,
              ISNULL(l.PjeDto, 0) AS pjeDto, ISNULL(l.Importe, 0) AS importe, ISNULL(l.PjeIva, 0) AS pjeIva
       FROM AlbaranesVentasCab c
       INNER JOIN AlbaranesVentasLin l
         ON c.Empresa = l.Empresa AND c.Albaran = l.Albaran AND c.Tipo = l.Tipo
       WHERE " . implode(' AND ', $where) . "
         AND RTRIM(UPPER(ISNULL(l.Articulo, ''))) <> 'NO'
       ORDER BY RTRIM(c.Empresa), RTRIM(c.Tipo), c.Albaran, l.NroLin"
    );
    $st->execute($params);
    return $st->fetchAll(PDO::FETCH_ASSOC) ?: [];
  }

  /**
   * Agrupa las líneas por venta (empresa, tipo, albarán) con sus totales.
   *
   * @param list<array<string, mixed>> $filas
   * @return array<string, array{clave: string, letra: string, numero: int, fecha: string, razonSocial: string, nif: string, lineas: list<array<string, mixed>>, totales: array{base: float, iva: float, importe: float}}>
   */
  private function agrupar(array $filas): array
  {
    $ventas = [];
    foreach ($filas as $f) {
      $clave = $f['empresa'] . '|' . $f['tipo'] . '|' . $f['albaran'];
      if (!isset($ventas[$clave])) {
        $ft = strtoupper(trim((string) $f['facturaTipo']));
        $factura = (int) $f['factura'];
        // Con factura T/F/A: letra = tipo de factura y número = factura. Si no, albarán (B) y número = albarán.
        $conFactura = in_array($ft, self::LETRAS_CON_FACTURA, true) && $factura > 0;
        $ventas[$clave] = [
          'clave' => $clave,
          'letra' => $conFactura ? $ft : self::LETRA_ALBARAN,
          'numero' => $conFactura ? $factura : (int) $f['albaran'],
          'fecha' => (string) $f['fecha'],
          'razonSocial' => (string) $f['razonSocial'],
          'nif' => (string) $f['nif'],
          'lineas' => [],
          'totales' => ['base' => 0.0, 'iva' => 0.0, 'importe' => 0.0],
        ];
      }

      $pje = (float) $f['pjeIva'];
      $importe = round((float) $f['importe'], 2);
      $base = round($importe / (1 + $pje / 100), 2);
      $iva = round($importe - $base, 2);
      $precioConIva = round((float) $f['precio'], 2);
      $precioSinIva = round($precioConIva / (1 + $pje / 100), 2);

      $venta = &$ventas[$clave];
      $venta['lineas'][] = [
        'linea' => (int) $f['nroLin'],
        'articulo' => (string) $f['articulo'],
        'descripcion' => (string) $f['descripcion'],
        'cantidad' => (float) $f['cantidad'],
        'precioSinIva' => $precioSinIva,
        'precioConIva' => $precioConIva,
        'pjeDto' => (float) $f['pjeDto'],
        'pjeIva' => $pje,
        'base' => $base,
        'importe' => $importe,
      ];
      $venta['totales']['base'] += $base;
      $venta['totales']['iva'] += $iva;
      $venta['totales']['importe'] += $importe;
      unset($venta);
    }

    foreach ($ventas as &$v) {
      $v['totales'] = [
        'base' => round($v['totales']['base'], 2),
        'iva' => round($v['totales']['iva'], 2),
        'importe' => round($v['totales']['importe'], 2),
      ];
    }
    unset($v);

    return $ventas;
  }

  /* ------------------------------------------------------------------ registro */

  /**
   * @param array<string, array<string, mixed>> $ventas
   */
  private function registrarLote(string $usuario, string $modo, ?string $desde, ?string $hasta, ?int $origen, array $ventas): int
  {
    $lineas = 0;
    $importe = 0.0;
    foreach ($ventas as $v) {
      $lineas += count($v['lineas']);
      $importe += $v['totales']['importe'];
    }

    $st = $this->pdo->prepare(
      'INSERT INTO FactusolLotes (Fecha, Usuario, Modo, Desde, Hasta, LoteOrigen, Documentos, Lineas, Importe)
       VALUES (:fecha, :usuario, :modo, :desde, :hasta, :origen, :documentos, :lineas, :importe)'
    );
    $st->execute([
      'fecha' => date('Y-m-d H:i:s'),
      'usuario' => mb_substr($usuario, 0, 20),
      'modo' => $origen !== null ? 'regenerar' : $modo,
      'desde' => $desde,
      'hasta' => $hasta,
      'origen' => $origen,
      'documentos' => count($ventas),
      'lineas' => $lineas,
      'importe' => round($importe, 2),
    ]);

    $id = (int) $this->pdo->lastInsertId();
    if ($id < 1) {
      throw new RuntimeException('No se pudo registrar el lote de exportación');
    }
    return $id;
  }

  /**
   * @param list<string> $claves
   */
  private function registrarVentas(int $lote, array $claves): void
  {
    $st = $this->pdo->prepare(
      'INSERT INTO FactusolVentas (Lote, Empresa, Tipo, Albaran) VALUES (:lote, :empresa, :tipo, :albaran)'
    );
    foreach ($claves as $clave) {
      [$empresa, $tipo, $albaran] = explode('|', $clave);
      $st->execute([
        'lote' => $lote,
        'empresa' => $empresa,
        'tipo' => $tipo,
        'albaran' => (int) $albaran,
      ]);
    }
  }

  /* ------------------------------------------------------------------ libro */

  /**
   * Escribe FAC.xlsx y LFA.xlsx en un ZIP en $ruta.
   *
   * @param array<string, array<string, mixed>> $ventas
   */
  private function escribirZip(string $ruta, array $ventas): void
  {
    $carpeta = sys_get_temp_dir();
    $sufijo = bin2hex(random_bytes(4));
    $fac = $carpeta . DIRECTORY_SEPARATOR . 'FAC-' . $sufijo . '.xlsx';
    $lfa = $carpeta . DIRECTORY_SEPARATOR . 'LFA-' . $sufijo . '.xlsx';

    try {
      [$filasFac, $filasLfa] = $this->filasFactusol($ventas);

      $libroFac = new XlsxWriter();
      $libroFac->anadirHoja('FAC', $this->cabecerasFac(), $filasFac);
      $libroFac->guardar($fac);

      $libroLfa = new XlsxWriter();
      $libroLfa->anadirHoja('LFA', $this->cabecerasLfa(), $filasLfa);
      $libroLfa->guardar($lfa);

      $zip = new ZipArchive();
      if ($zip->open($ruta, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
        throw new RuntimeException('No se pudo crear el fichero ZIP');
      }
      $zip->addFile($fac, 'FAC.xlsx');
      $zip->addFile($lfa, 'LFA.xlsx');
      $zip->close();
    } finally {
      @unlink($fac);
      @unlink($lfa);
    }
  }

  /**
   * Filas de FAC (una por documento) y LFA (una por línea), con las columnas en su posición oficial.
   *
   * @param array<string, array<string, mixed>> $ventas
   * @return array{0: list<list<mixed>>, 1: list<list<mixed>>}
   */
  private function filasFactusol(array $ventas): array
  {
    $cabeceras = [];
    $lineas = [];
    $usados = [];

    foreach ($ventas as $v) {
      $clave = $v['letra'] . '|' . $v['numero'];
      if ((int) $v['numero'] > self::MAX_NUMERO) {
        throw new InvalidArgumentException("El número de documento {$v['letra']}{$v['numero']} es demasiado grande para Factusol (máximo " . self::MAX_NUMERO . ')');
      }
      if (isset($usados[$clave])) {
        throw new InvalidArgumentException(
          "El documento {$v['letra']}{$v['numero']} se repite (mismo número en otra empresa o tipo). Factusol no admite números repetidos"
        );
      }
      $usados[$clave] = true;

      $tipos = $this->tiposIva($v['lineas']);
      if (count($tipos) > self::MAX_TIPOS_IVA) {
        throw new InvalidArgumentException(
          "El documento {$v['letra']}{$v['numero']} tiene más de " . self::MAX_TIPOS_IVA . ' tipos de IVA; Factusol admite ' . self::MAX_TIPOS_IVA
        );
      }

      $fila = $this->filaVacia(self::columna('BY') + 1);
      $fila[self::columna('A')] = $v['letra'];
      $fila[self::columna('B')] = (int) $v['numero'];
      $fila[self::columna('D')] = $this->fechaFactolsol($v['fecha']);
      $fila[self::columna('E')] = self::ESTADO_PENDIENTE;
      $fila[self::columna('I')] = self::CLIENTE_FACTUSOL;
      $fila[self::columna('J')] = $this->texto($v['razonSocial'], 50);
      $fila[self::columna('O')] = $this->texto($v['nif'], 18);
      $fila[self::columna('P')] = 0; // Tipo de IVA: con IVA
      $fila[self::columna('Q')] = 0; // Sin recargo de equivalencia

      $baseTotal = 0.0;
      $ivaTotal = 0.0;
      foreach ($tipos as $i => $pje) {
        $neto = 0.0;
        $base = 0.0;
        $iva = 0.0;
        foreach ($v['lineas'] as $l) {
          if ((float) $l['pjeIva'] !== $pje) {
            continue;
          }
          $neto += round((float) $l['cantidad'] * (float) $l['precioSinIva'], 2);
          $base += (float) $l['base'];
          $iva += round((float) $l['importe'] - (float) $l['base'], 2);
        }
        $neto = round($neto, 2);
        $base = round($base, 2);
        $iva = round($iva, 2);
        $baseTotal += $base;
        $ivaTotal += $iva;

        $fila[self::columna(['S', 'T', 'U'][$i])] = $neto;
        $fila[self::columna(['AT', 'AU', 'AV'][$i])] = $base;
        $fila[self::columna(['AW', 'AX', 'AY'][$i])] = $pje;
        $fila[self::columna(['AZ', 'BA', 'BB'][$i])] = $iva;
      }
      $fila[self::columna('BK')] = round($baseTotal + $ivaTotal, 2);
      $fila[self::columna('BY')] = self::TIPO_CREACION;
      $cabeceras[] = $fila;

      foreach ($v['lineas'] as $l) {
        $fl = $this->filaVacia(self::columna('AB') + 1);
        $fl[self::columna('A')] = $v['letra'];
        $fl[self::columna('B')] = (int) $v['numero'];
        $fl[self::columna('C')] = (int) $l['linea'];
        $fl[self::columna('D')] = $this->texto((string) $l['articulo'], 13);
        $fl[self::columna('E')] = (string) $l['descripcion'];
        $fl[self::columna('F')] = (float) $l['cantidad'];
        $fl[self::columna('G')] = (float) $l['pjeDto'];
        $fl[self::columna('J')] = (float) $l['precioSinIva'];
        $fl[self::columna('K')] = round((float) $l['cantidad'] * (float) $l['precioSinIva'], 2);
        $fl[self::columna('L')] = (int) array_search((float) $l['pjeIva'], $tipos, true);
        $fl[self::columna('Z')] = 1; // IVA incluido en la línea
        $fl[self::columna('AA')] = (float) $l['precioConIva'];
        $fl[self::columna('AB')] = (float) $l['importe'];
        $lineas[] = $fl;
      }
    }

    return [$cabeceras, $lineas];
  }

  /**
   * Tipos de IVA distintos de un documento, ascendentes. Son los que Factusol llama tipo 1, 2 y 3.
   *
   * @param list<array<string, mixed>> $lineas
   * @return list<float>
   */
  private function tiposIva(array $lineas): array
  {
    $tipos = [];
    foreach ($lineas as $l) {
      $tipos[] = (float) $l['pjeIva'];
    }
    $tipos = array_values(array_unique($tipos));
    sort($tipos);
    return $tipos;
  }

  /** @return list<string> */
  private function cabecerasFac(): array
  {
    return $this->cabeceras(self::columna('BY') + 1, [
      'A' => 'Tipo de documento', 'B' => 'Número de documento', 'C' => 'Referencia', 'D' => 'Fecha',
      'E' => 'Estado', 'I' => 'Código de cliente', 'J' => 'Nombre del cliente', 'O' => 'N.I.F.',
      'P' => 'Tipo de IVA', 'Q' => 'Recargo de equivalencia',
      'S' => 'Importe neto 1', 'T' => 'Importe neto 2', 'U' => 'Importe neto 3',
      'AT' => 'Base imponible 1', 'AU' => 'Base imponible 2', 'AV' => 'Base imponible 3',
      'AW' => 'Porcentaje de IVA 1', 'AX' => 'Porcentaje de IVA 2', 'AY' => 'Porcentaje de IVA 3',
      'AZ' => 'Importe de IVA 1', 'BA' => 'Importe de IVA 2', 'BB' => 'Importe de IVA 3',
      'BK' => 'Total', 'BY' => 'Tipo de creación',
    ]);
  }

  /** @return list<string> */
  private function cabecerasLfa(): array
  {
    return $this->cabeceras(self::columna('AB') + 1, [
      'A' => 'Tipo de documento', 'B' => 'Número de documento', 'C' => 'Posición de la línea',
      'D' => 'Artículo', 'E' => 'Descripción', 'F' => 'Cantidad', 'G' => 'Porcentaje descuento 1',
      'J' => 'Precio del artículo', 'K' => 'Total', 'L' => 'Tipo de IVA',
      'Z' => 'IVA incluido en la línea', 'AA' => 'Precio IVA incluido en la línea',
      'AB' => 'Total IVA incluido en la línea',
    ]);
  }

  /**
   * @param array<string, string> $nombres Cabecera por letra de columna.
   * @return list<string>
   */
  private function cabeceras(int $ancho, array $nombres): array
  {
    $fila = array_fill(0, $ancho, '');
    foreach ($nombres as $letras => $nombre) {
      $fila[self::columna($letras)] = $nombre;
    }
    return $fila;
  }

  /** @return list<mixed> */
  private function filaVacia(int $ancho): array
  {
    return array_fill(0, $ancho, '');
  }

  /** Índice (0 = A) de una columna de Excel por sus letras (A, Z, AA, BY…). */
  private static function columna(string $letras): int
  {
    $n = 0;
    foreach (str_split($letras) as $c) {
      $n = $n * 26 + (ord($c) - 64);
    }
    return $n - 1;
  }

  private function texto(string $valor, int $max): string
  {
    return mb_substr(trim($valor), 0, $max);
  }

  private function fechaFactolsol(string $fecha): string
  {
    return preg_match('/^\d{4}-\d{2}-\d{2}$/', $fecha) === 1
      ? substr($fecha, 8, 2) . '/' . substr($fecha, 5, 2) . '/' . substr($fecha, 0, 4)
      : $fecha;
  }

  private function existeLote(int $lote): bool
  {
    $st = $this->pdo->prepare('SELECT COUNT(*) FROM FactusolLotes WHERE Lote = :lote');
    $st->execute(['lote' => $lote]);
    return (int) $st->fetchColumn() > 0;
  }

  private function fecha(mixed $valor, string $nombre): ?string
  {
    $t = trim((string) ($valor ?? ''));
    if ($t === '') {
      return null;
    }
    if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $t) !== 1 || !checkdate((int) substr($t, 5, 2), (int) substr($t, 8, 2), (int) substr($t, 0, 4))) {
      throw new InvalidArgumentException("La fecha {$nombre} no es válida (AAAA-MM-DD)");
    }
    return $t;
  }
}
