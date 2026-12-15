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

  private function fechaValida(mixed $raw): ?string
  {
    $s = trim((string) ($raw ?? ''));
    return preg_match('/^\d{4}-\d{2}-\d{2}$/', $s) ? $s : null;
  }
}
