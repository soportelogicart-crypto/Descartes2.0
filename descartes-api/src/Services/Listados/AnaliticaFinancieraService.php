<?php

declare(strict_types=1);

namespace Descartes\Api\Services\Listados;

use PDO;

/**
 * Informes financieros y contables (Fase 3):
 *  - E7: Listado de cobros y pagos con desglose de forma de pago.
 *  - E4: Comparativa contable entre dos periodos/ejercicios (AsientosCab + AsientosLin + Cuentas).
 */
final class AnaliticaFinancieraService
{
  private PDO $pdo;

  public function __construct(PDO $pdo)
  {
    $this->pdo = $pdo;
  }

  /**
   * E7: Listado de cobros/pagos con forma de pago (Facturas emitidas).
   *
   * @param array<string, mixed> $query
   * @return array<string, mixed>
   */
  public function cobrosPagosFormaPago(array $query): array
  {
    $desde = $this->fechaValida($query['desde'] ?? null) ?? (new \DateTimeImmutable('first day of this month'))->format('Y-m-d');
    $hasta = $this->fechaValida($query['hasta'] ?? null) ?? (new \DateTimeImmutable('today'))->format('Y-m-d');
    $fpago = trim((string) ($query['fpago'] ?? ''));
    $empresa = trim((string) ($query['empresa'] ?? ''));

    $params = [
      'desde' => $desde . ' 00:00:00',
      'hasta' => $hasta . ' 23:59:59',
    ];
    $where = [
      'f.Fecha >= CONVERT(datetime, :desde, 120)',
      'f.Fecha <= CONVERT(datetime, :hasta, 120)',
    ];
    if ($empresa !== '') {
      $where[] = 'f.Empresa = :empresa';
      $params['empresa'] = $empresa;
    }
    if ($fpago !== '') {
      $where[] = 'f.Fpago = :fpago';
      $params['fpago'] = $fpago;
    }

    $sql = "SELECT TOP 1500
              RTRIM(ISNULL(f.Empresa, '')) AS empresa,
              RTRIM(ISNULL(f.FacturaTipo, '')) AS tipo,
              f.Factura AS numero,
              f.Fecha AS fecha,
              RTRIM(ISNULL(f.Cliente, '')) AS clienteCodigo,
              RTRIM(ISNULL(cl.RazonSocial, '')) AS clienteNombre,
              RTRIM(ISNULL(f.Fpago, '')) AS fpagoCodigo,
              RTRIM(ISNULL(fp.Descripcion, '')) AS fpagoNombre,
              ISNULL(f.Importe, 0) AS importe
            FROM Facturas f
            LEFT JOIN Clientes cl ON cl.Codigo = f.Cliente
            LEFT JOIN FormasPago fp ON fp.Codigo = f.Fpago
            WHERE " . implode(' AND ', $where) . "
            ORDER BY f.Fecha DESC, f.Factura DESC";

    $stmt = $this->pdo->prepare($sql);
    $stmt->execute($params);

    $items = [];
    $resumenFp = [];
    $total = 0.0;
    while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
      $imp = round((float) ($row['importe'] ?? 0), 2);
      $total += $imp;
      $fpCod = (string) ($row['fpagoCodigo'] ?? '');
      $fpNom = (string) ($row['fpagoNombre'] ?? '');
      $fpKey = $fpCod !== '' ? $fpCod : '(Sin forma)';
      if (!isset($resumenFp[$fpKey])) {
        $resumenFp[$fpKey] = [
          'codigo' => $fpCod,
          'nombre' => $fpNom !== '' ? $fpNom : $fpKey,
          'documentos' => 0,
          'importe' => 0.0,
        ];
      }
      $resumenFp[$fpKey]['documentos']++;
      $resumenFp[$fpKey]['importe'] = round($resumenFp[$fpKey]['importe'] + $imp, 2);

      $items[] = [
        'empresa' => (string) ($row['empresa'] ?? ''),
        'documento' => trim((string) ($row['tipo'] ?? '') . '-' . (string) ($row['numero'] ?? '')),
        'fecha' => substr((string) ($row['fecha'] ?? ''), 0, 10),
        'clienteCodigo' => (string) ($row['clienteCodigo'] ?? ''),
        'clienteNombre' => (string) ($row['clienteNombre'] ?? ''),
        'fpagoCodigo' => $fpCod,
        'fpagoNombre' => $fpNom !== '' ? $fpNom : $fpKey,
        'importe' => $imp,
      ];
    }

    usort($resumenFp, static fn (array $a, array $b): int => $b['importe'] <=> $a['importe']);

    return [
      'desde' => $desde,
      'hasta' => $hasta,
      'total' => round($total, 2),
      'resumenFormasPago' => array_values($resumenFp),
      'items' => $items,
    ];
  }

  /**
   * E4: Comparativa contable entre Periodo A y Periodo B (AsientosCab + AsientosLin + Cuentas).
   *
   * @param array<string, mixed> $query
   * @return array<string, mixed>
   */
  public function comparativaContable(array $query): array
  {
    $desdeA = $this->fechaValida($query['desdeA'] ?? null) ?? (new \DateTimeImmutable('first day of january this year'))->format('Y-m-d');
    $hastaA = $this->fechaValida($query['hastaA'] ?? null) ?? (new \DateTimeImmutable('today'))->format('Y-m-d');
    $desdeB = $this->fechaValida($query['desdeB'] ?? null) ?? (new \DateTimeImmutable($desdeA . ' -1 year'))->format('Y-m-d');
    $hastaB = $this->fechaValida($query['hastaB'] ?? null) ?? (new \DateTimeImmutable($hastaA . ' -1 year'))->format('Y-m-d');
    $nivel = max(0, min(10, (int) ($query['nivel'] ?? 3)));
    $prefijo = trim((string) ($query['prefijo'] ?? ''));

    $mapA = $this->saldosPorCuenta($desdeA, $hastaA, $nivel, $prefijo);
    $mapB = $this->saldosPorCuenta($desdeB, $hastaB, $nivel, $prefijo);

    $claves = array_unique(array_merge(array_keys($mapA), array_keys($mapB)));
    sort($claves);

    $items = [];
    $totA = 0.0;
    $totB = 0.0;
    foreach ($claves as $k) {
      $a = $mapA[$k] ?? ['cuenta' => $k, 'nombre' => $mapB[$k]['nombre'] ?? '', 'debe' => 0.0, 'haber' => 0.0, 'saldo' => 0.0];
      $b = $mapB[$k] ?? ['cuenta' => $k, 'nombre' => $a['nombre'], 'debe' => 0.0, 'haber' => 0.0, 'saldo' => 0.0];
      $saldoA = round((float) $a['saldo'], 2);
      $saldoB = round((float) $b['saldo'], 2);
      $dif = round($saldoA - $saldoB, 2);
      $pct = abs($saldoB) > 0.005 ? round(($dif / abs($saldoB)) * 100, 2) : ($saldoA != 0.0 ? 100.0 : 0.0);

      $totA += $saldoA;
      $totB += $saldoB;

      $items[] = [
        'cuenta' => $k,
        'nombre' => $a['nombre'] ?: $b['nombre'],
        'debeA' => round((float) $a['debe'], 2),
        'haberA' => round((float) $a['haber'], 2),
        'saldoA' => $saldoA,
        'saldoB' => $saldoB,
        'diferencia' => $dif,
        'porcentaje' => $pct,
      ];
    }

    $difTot = round($totA - $totB, 2);
    $pctTot = abs($totB) > 0.005 ? round(($difTot / abs($totB)) * 100, 2) : ($totA != 0.0 ? 100.0 : 0.0);

    return [
      'periodoA' => ['desde' => $desdeA, 'hasta' => $hastaA],
      'periodoB' => ['desde' => $desdeB, 'hasta' => $hastaB],
      'totales' => [
        'saldoA' => round($totA, 2),
        'saldoB' => round($totB, 2),
        'diferencia' => $difTot,
        'porcentaje' => $pctTot,
      ],
      'items' => array_slice($items, 0, 1000),
    ];
  }

  /**
   * @return array<string, array{cuenta: string, nombre: string, debe: float, haber: float, saldo: float}>
   */
  private function saldosPorCuenta(string $desde, string $hasta, int $nivel, string $prefijo): array
  {
    $params = [
      'desde' => $desde . ' 00:00:00',
      'hasta' => $hasta . ' 23:59:59',
    ];
    $where = [
      'c.Fecha >= CONVERT(datetime, :desde, 120)',
      'c.Fecha <= CONVERT(datetime, :hasta, 120)',
    ];
    if ($prefijo !== '') {
      $where[] = 'l.Cuenta LIKE :prefijo';
      $params['prefijo'] = $prefijo . '%';
    }

    $selCuenta = $nivel > 0
      ? "LEFT(RTRIM(ISNULL(l.Cuenta, '')), {$nivel})"
      : "RTRIM(ISNULL(l.Cuenta, ''))";

    $sql = "SELECT {$selCuenta} AS cuenta,
                   MAX(RTRIM(ISNULL(ct.Descripcion, ''))) AS nombre,
                   ISNULL(SUM(l.ImpDebe), 0) AS debe,
                   ISNULL(SUM(l.ImpHaber), 0) AS haber
            FROM AsientosCab c
            INNER JOIN AsientosLin l ON c.Serie = l.Serie AND c.UltNum = l.UltNum
            LEFT JOIN Cuentas ct ON ct.Codigo = l.Cuenta
            WHERE " . implode(' AND ', $where) . "
            GROUP BY {$selCuenta}";

    $stmt = $this->pdo->prepare($sql);
    $stmt->execute($params);

    $out = [];
    while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
      $cta = (string) ($row['cuenta'] ?? '');
      if ($cta === '') {
        continue;
      }
      $debe = (float) ($row['debe'] ?? 0);
      $haber = (float) ($row['haber'] ?? 0);
      $out[$cta] = [
        'cuenta' => $cta,
        'nombre' => (string) ($row['nombre'] ?? ''),
        'debe' => $debe,
        'haber' => $haber,
        'saldo' => $debe - $haber,
      ];
    }
    return $out;
  }

  /**
   * E6: Cuadro de mando financiero (facturación, compras, margen, evolución mensual, formas de pago y top clientes).
   *
   * @param array<string, mixed> $query
   * @return array<string, mixed>
   */
  public function cuadroMando(array $query): array
  {
    $desde = $this->fechaValida($query['desde'] ?? null) ?? (new \DateTimeImmutable('first day of january this year'))->format('Y-m-d');
    $hasta = $this->fechaValida($query['hasta'] ?? null) ?? (new \DateTimeImmutable('today'))->format('Y-m-d');
    $empresa = trim((string) ($query['empresa'] ?? ''));

    $paramsV = ['desde' => $desde . ' 00:00:00', 'hasta' => $hasta . ' 23:59:59'];
    $whereV = [
      'f.Fecha >= CONVERT(datetime, :desde, 120)',
      'f.Fecha <= CONVERT(datetime, :hasta, 120)',
    ];
    if ($empresa !== '') {
      $whereV[] = 'f.Empresa = :empresa';
      $paramsV['empresa'] = $empresa;
    }
    $wV = implode(' AND ', $whereV);

    // 1. Resumen facturación
    $stmt = $this->pdo->prepare("SELECT COUNT(*) AS num, ISNULL(SUM(f.Importe), 0) AS total FROM Facturas f WHERE {$wV}");
    $stmt->execute($paramsV);
    $rowV = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];
    $numFacturas = (int) ($rowV['num'] ?? 0);
    $totalFacturado = round((float) ($rowV['total'] ?? 0), 2);
    $ticketMedio = $numFacturas > 0 ? round($totalFacturado / $numFacturas, 2) : 0.0;

    // 2. Resumen compras
    $paramsC = ['desde' => $desde . ' 00:00:00', 'hasta' => $hasta . ' 23:59:59'];
    $whereC = [
      'c.FechaAlbaran >= CONVERT(datetime, :desde, 120)',
      'c.FechaAlbaran <= CONVERT(datetime, :hasta, 120)',
    ];
    if ($empresa !== '') {
      $whereC[] = 'c.Empresa = :empresa';
      $paramsC['empresa'] = $empresa;
    }
    $wC = implode(' AND ', $whereC);

    $stmtC = $this->pdo->prepare("SELECT COUNT(*) AS num, ISNULL(SUM(c.ImporteAlb), 0) AS total FROM AlbaranesCompraCab c WHERE {$wC}");
    $stmtC->execute($paramsC);
    $rowC = $stmtC->fetch(PDO::FETCH_ASSOC) ?: [];
    $numCompras = (int) ($rowC['num'] ?? 0);
    $totalCompras = round((float) ($rowC['total'] ?? 0), 2);
    $margenEstimado = round($totalFacturado - $totalCompras, 2);

    // 3. Evolución mensual
    $meses = [];
    $stmtMv = $this->pdo->prepare(
      "SELECT YEAR(f.Fecha) AS anio, MONTH(f.Fecha) AS mes, ISNULL(SUM(f.Importe), 0) AS total
       FROM Facturas f WHERE {$wV}
       GROUP BY YEAR(f.Fecha), MONTH(f.Fecha)"
    );
    $stmtMv->execute($paramsV);
    while ($r = $stmtMv->fetch(PDO::FETCH_ASSOC)) {
      $k = sprintf('%04d-%02d', (int) ($r['anio'] ?? 0), (int) ($r['mes'] ?? 0));
      $meses[$k] = ['mes' => $k, 'facturado' => round((float) ($r['total'] ?? 0), 2), 'compras' => 0.0, 'margen' => 0.0];
    }

    $stmtMc = $this->pdo->prepare(
      "SELECT YEAR(c.FechaAlbaran) AS anio, MONTH(c.FechaAlbaran) AS mes, ISNULL(SUM(c.ImporteAlb), 0) AS total
       FROM AlbaranesCompraCab c WHERE {$wC}
       GROUP BY YEAR(c.FechaAlbaran), MONTH(c.FechaAlbaran)"
    );
    $stmtMc->execute($paramsC);
    while ($r = $stmtMc->fetch(PDO::FETCH_ASSOC)) {
      $k = sprintf('%04d-%02d', (int) ($r['anio'] ?? 0), (int) ($r['mes'] ?? 0));
      if (!isset($meses[$k])) {
        $meses[$k] = ['mes' => $k, 'facturado' => 0.0, 'compras' => 0.0, 'margen' => 0.0];
      }
      $meses[$k]['compras'] = round((float) ($r['total'] ?? 0), 2);
    }
    ksort($meses);
    foreach ($meses as &$m) {
      $m['margen'] = round($m['facturado'] - $m['compras'], 2);
    }
    unset($m);

    // 4. Formas de pago
    $stmtFp = $this->pdo->prepare(
      "SELECT RTRIM(ISNULL(f.Fpago, '')) AS codigo,
              MAX(RTRIM(ISNULL(fp.Descripcion, ''))) AS nombre,
              COUNT(*) AS num,
              ISNULL(SUM(f.Importe), 0) AS total
       FROM Facturas f
       LEFT JOIN FormasPago fp ON fp.Codigo = f.Fpago
       WHERE {$wV}
       GROUP BY RTRIM(ISNULL(f.Fpago, ''))"
    );
    $stmtFp->execute($paramsV);
    $formasPago = [];
    while ($r = $stmtFp->fetch(PDO::FETCH_ASSOC)) {
      $imp = round((float) ($r['total'] ?? 0), 2);
      $formasPago[] = [
        'codigo' => (string) ($r['codigo'] ?? ''),
        'nombre' => (string) ($r['nombre'] ?? '') ?: ((string) ($r['codigo'] ?? '') ?: 'Sin forma de pago'),
        'num' => (int) ($r['num'] ?? 0),
        'total' => $imp,
        'porcentaje' => $totalFacturado > 0.005 ? round(($imp / $totalFacturado) * 100, 2) : 0.0,
      ];
    }
    usort($formasPago, static fn (array $a, array $b): int => $b['total'] <=> $a['total']);

    // 5. Top 10 clientes
    $stmtCli = $this->pdo->prepare(
      "SELECT RTRIM(ISNULL(f.Cliente, '')) AS codigo,
              MAX(RTRIM(ISNULL(cl.RazonSocial, ''))) AS nombre,
              COUNT(*) AS num,
              ISNULL(SUM(f.Importe), 0) AS total
       FROM Facturas f
       LEFT JOIN Clientes cl ON cl.Codigo = f.Cliente
       WHERE {$wV}
       GROUP BY RTRIM(ISNULL(f.Cliente, ''))"
    );
    $stmtCli->execute($paramsV);
    $clientes = [];
    while ($r = $stmtCli->fetch(PDO::FETCH_ASSOC)) {
      $clientes[] = [
        'codigo' => (string) ($r['codigo'] ?? ''),
        'nombre' => (string) ($r['nombre'] ?? '') ?: (string) ($r['codigo'] ?? ''),
        'num' => (int) ($r['num'] ?? 0),
        'total' => round((float) ($r['total'] ?? 0), 2),
      ];
    }
    usort($clientes, static fn (array $a, array $b): int => $b['total'] <=> $a['total']);
    $topClientes = array_slice($clientes, 0, 10);

    return [
      'desde' => $desde,
      'hasta' => $hasta,
      'kpis' => [
        'totalFacturado' => $totalFacturado,
        'numFacturas' => $numFacturas,
        'ticketMedio' => $ticketMedio,
        'totalCompras' => $totalCompras,
        'numCompras' => $numCompras,
        'margenEstimado' => $margenEstimado,
      ],
      'evolucionMensual' => array_values($meses),
      'formasPago' => $formasPago,
      'topClientes' => $topClientes,
    ];
  }

  /**
   * E1: Parseo de fichero bancario Norma 43 (CSB43) y conciliación automática con Facturas.
   *
   * @return array<string, mixed>
   */
  public function conciliarNorma43(string $contenido, int $margenDias = 5): array
  {
    $margenDias = max(0, min(60, $margenDias));
    $lineas = preg_split('/\r\n|\r|\n/', $contenido) ?: [];

    $cabecera = [
      'entidad' => '',
      'oficina' => '',
      'cuenta' => '',
      'fechaInicial' => null,
      'fechaFinal' => null,
      'saldoInicial' => 0.0,
      'saldoFinal' => 0.0,
    ];
    $movimientos = [];
    $idxActual = -1;

    foreach ($lineas as $linea) {
      if (strlen($linea) < 2) {
        continue;
      }
      $tipo = substr($linea, 0, 2);
      if ($tipo === '11' && strlen($linea) >= 48) {
        $cabecera['entidad'] = trim(substr($linea, 2, 4));
        $cabecera['oficina'] = trim(substr($linea, 6, 4));
        $cabecera['cuenta'] = trim(substr($linea, 10, 10));
        $cabecera['fechaInicial'] = $this->fechaNorma43(substr($linea, 20, 6));
        $cabecera['fechaFinal'] = $this->fechaNorma43(substr($linea, 26, 6));
        $signo = substr($linea, 32, 1);
        $imp = ((float) ltrim(substr($linea, 33, 14), '0')) / 100.0;
        $cabecera['saldoInicial'] = round($signo === '1' ? -$imp : $imp, 2);
      } elseif ($tipo === '22' && strlen($linea) >= 42) {
        $fechaOp = $this->fechaNorma43(substr($linea, 10, 6));
        $fechaVal = $this->fechaNorma43(substr($linea, 16, 6));
        $signo = substr($linea, 27, 1); // 1 = Debe (cargo), 2 = Haber (abono)
        $imp = ((float) ltrim(substr($linea, 28, 14), '0')) / 100.0;
        $documento = trim(substr($linea, 42, 10));
        $ref1 = trim(substr($linea, 52, 12));
        $ref2 = trim(substr($linea, 64, 16));
        $movimientos[] = [
          'fechaOperacion' => $fechaOp,
          'fechaValor' => $fechaVal,
          'tipo' => $signo === '2' ? 'ABONO' : 'CARGO',
          'importe' => round($imp, 2),
          'documento' => $documento,
          'referencia' => trim($ref1 . ' ' . $ref2),
          'concepto' => '',
          'estado' => 'pendiente',
          'facturaCoincidente' => null,
        ];
        $idxActual = count($movimientos) - 1;
      } elseif ($tipo === '23' && $idxActual >= 0) {
        $c1 = trim(substr($linea, 4, 38));
        $c2 = trim(substr($linea, 42, 38));
        $txt = trim($c1 . ' ' . $c2);
        if ($txt !== '') {
          $movimientos[$idxActual]['concepto'] = trim($movimientos[$idxActual]['concepto'] . ' ' . $txt);
        }
      } elseif ($tipo === '33' && strlen($linea) >= 74) {
        $signo = substr($linea, 58, 1);
        $imp = ((float) ltrim(substr($linea, 59, 14), '0')) / 100.0;
        $cabecera['saldoFinal'] = round($signo === '1' ? -$imp : $imp, 2);
      }
    }

    // Buscar facturas en el rango de fechas de los movimientos para conciliar abonos
    $fechas = array_values(array_filter(array_column($movimientos, 'fechaOperacion')));
    $facturas = [];
    if ($fechas !== []) {
      sort($fechas);
      $minF = (new \DateTimeImmutable($fechas[0] . " -{$margenDias} days"))->format('Y-m-d') . ' 00:00:00';
      $maxF = (new \DateTimeImmutable($fechas[count($fechas) - 1] . " +{$margenDias} days"))->format('Y-m-d') . ' 23:59:59';

      $stmt = $this->pdo->prepare(
        "SELECT RTRIM(ISNULL(f.Empresa, '')) AS empresa,
                RTRIM(ISNULL(f.FacturaTipo, '')) AS tipo,
                f.Factura AS numero,
                RTRIM(ISNULL(f.Cliente, '')) AS cliente,
                RTRIM(ISNULL(cl.RazonSocial, '')) AS nombreCliente,
                CONVERT(varchar(10), f.Fecha, 23) AS fecha,
                ISNULL(f.Importe, 0) AS importe
         FROM Facturas f
         LEFT JOIN Clientes cl ON cl.Codigo = f.Cliente
         WHERE f.Fecha >= CONVERT(datetime, :desde, 120)
           AND f.Fecha <= CONVERT(datetime, :hasta, 120)"
      );
      $stmt->execute(['desde' => $minF, 'hasta' => $maxF]);
      while ($r = $stmt->fetch(PDO::FETCH_ASSOC)) {
        $facturas[] = [
          'usada' => false,
          'empresa' => (string) ($r['empresa'] ?? ''),
          'tipo' => (string) ($r['tipo'] ?? ''),
          'numero' => (int) ($r['numero'] ?? 0),
          'cliente' => (string) ($r['cliente'] ?? ''),
          'nombreCliente' => (string) ($r['nombreCliente'] ?? ''),
          'fecha' => (string) ($r['fecha'] ?? ''),
          'importe' => round((float) ($r['importe'] ?? 0), 2),
        ];
      }
    }

    $conciliados = 0;
    $totalAbonos = 0.0;
    $totalCargos = 0.0;

    foreach ($movimientos as &$mov) {
      if ($mov['tipo'] === 'ABONO') {
        $totalAbonos += $mov['importe'];
        if ($mov['fechaOperacion'] !== null) {
          $tsMov = strtotime($mov['fechaOperacion']);
          foreach ($facturas as &$fac) {
            if ($fac['usada'] || $fac['fecha'] === '') {
              continue;
            }
            if (abs($fac['importe'] - $mov['importe']) <= 0.02) {
              $dias = abs((int) round(($tsMov - strtotime($fac['fecha'])) / 86400));
              if ($dias <= $margenDias) {
                $fac['usada'] = true;
                $mov['estado'] = 'conciliado';
                $mov['facturaCoincidente'] = [
                  'empresa' => $fac['empresa'],
                  'tipo' => $fac['tipo'],
                  'numero' => $fac['numero'],
                  'cliente' => $fac['cliente'],
                  'nombreCliente' => $fac['nombreCliente'],
                  'fecha' => $fac['fecha'],
                  'importe' => $fac['importe'],
                ];
                $conciliados++;
                break;
              }
            }
          }
          unset($fac);
        }
      } else {
        $totalCargos += $mov['importe'];
      }
    }
    unset($mov);

    return [
      'cabecera' => $cabecera,
      'resumen' => [
        'totalMovimientos' => count($movimientos),
        'conciliados' => $conciliados,
        'pendientes' => count($movimientos) - $conciliados,
        'totalAbonos' => round($totalAbonos, 2),
        'totalCargos' => round($totalCargos, 2),
      ],
      'movimientos' => $movimientos,
    ];
  }

  /**
   * E2/E3: Cálculo de cuadro de amortización lineal y asientos sugeridos.
   *
   * @param array<string, mixed> $payload
   * @return array<string, mixed>
   */
  public function calcularAmortizacion(array $payload): array
  {
    $descripcion = trim((string) ($payload['descripcion'] ?? 'Elemento de inmovilizado'));
    $cuentaActivo = trim((string) ($payload['cuentaActivo'] ?? '2170000')) ?: '2170000';
    $cuentaAcumulada = trim((string) ($payload['cuentaAcumulada'] ?? '2817000')) ?: '2817000';
    $cuentaGasto = trim((string) ($payload['cuentaGasto'] ?? '6810000')) ?: '6810000';
    $fechaInicio = $this->fechaValida($payload['fechaInicio'] ?? null) ?? (new \DateTimeImmutable('today'))->format('Y-m-d');
    $valorAdquisicion = max(0.0, (float) ($payload['valorAdquisicion'] ?? 0));
    $valorResidual = max(0.0, min($valorAdquisicion, (float) ($payload['valorResidual'] ?? 0)));
    $vidaUtilAnios = max(1, min(50, (int) ($payload['vidaUtilAnios'] ?? 5)));
    $periodicidad = ((string) ($payload['periodicidad'] ?? 'anual')) === 'mensual' ? 'mensual' : 'anual';

    $base = round($valorAdquisicion - $valorResidual, 2);
    $periodos = $periodicidad === 'mensual' ? $vidaUtilAnios * 12 : $vidaUtilAnios;
    $cuotaBase = $periodos > 0 ? round($base / $periodos, 2) : 0.0;

    $cuadro = [];
    $acumulada = 0.0;
    $fechaBase = new \DateTimeImmutable($fechaInicio);

    for ($i = 1; $i <= $periodos; $i++) {
      $cuota = ($i === $periodos) ? round($base - $acumulada, 2) : $cuotaBase;
      $acumulada = round($acumulada + $cuota, 2);
      $valorNeto = round($valorAdquisicion - $acumulada, 2);
      $fechaCuota = $periodicidad === 'mensual'
        ? $fechaBase->modify("+{$i} months")->format('Y-m-d')
        : $fechaBase->modify("+{$i} years")->format('Y-m-d');

      $cuadro[] = [
        'periodo' => $i,
        'fecha' => $fechaCuota,
        'cuota' => $cuota,
        'acumulada' => $acumulada,
        'valorNeto' => $valorNeto,
        'asiento' => "Debe {$cuentaGasto} / Haber {$cuentaAcumulada}",
      ];
    }

    return [
      'descripcion' => $descripcion,
      'cuentaActivo' => $cuentaActivo,
      'cuentaAcumulada' => $cuentaAcumulada,
      'cuentaGasto' => $cuentaGasto,
      'fechaInicio' => $fechaInicio,
      'valorAdquisicion' => round($valorAdquisicion, 2),
      'valorResidual' => round($valorResidual, 2),
      'baseAmortizable' => $base,
      'vidaUtilAnios' => $vidaUtilAnios,
      'periodicidad' => $periodicidad,
      'porcentajeAnual' => round(100 / $vidaUtilAnios, 2),
      'cuadro' => $cuadro,
    ];
  }

  private function fechaNorma43(string $yymmdd): ?string
  {
    if (!preg_match('/^\d{6}$/', $yymmdd)) {
      return null;
    }
    $yy = (int) substr($yymmdd, 0, 2);
    $mm = substr($yymmdd, 2, 2);
    $dd = substr($yymmdd, 4, 2);
    $yyyy = ($yy >= 70 ? 1900 : 2000) + $yy;
    return sprintf('%04d-%s-%s', $yyyy, $mm, $dd);
  }

  private function fechaValida(mixed $raw): ?string
  {
    $s = trim((string) ($raw ?? ''));
    return preg_match('/^\d{4}-\d{2}-\d{2}$/', $s) ? $s : null;
  }
}
