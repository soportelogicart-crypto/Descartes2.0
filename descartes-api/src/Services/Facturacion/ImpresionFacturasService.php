<?php

declare(strict_types=1);

namespace Descartes\Api\Services\Facturacion;

use Descartes\Api\Services\Instalacion\MejorasGestionSchema;
use Descartes\Api\Support\SimplePdf;
use PDO;

/**
 * Impresión de facturas (legacy FacturaStd.rpt / Prg_ImpFacturas).
 * MVP: listar + PDF SimplePdf + marcar Impresa=1.
 */
final class ImpresionFacturasService
{
  private PDO $pdo;

  public function __construct(PDO $pdo)
  {
    $this->pdo = $pdo;
    try {
      // Crea Clientes.Idioma si aún no existe (la consulta de facturas la lee).
      MejorasGestionSchema::asegurar($pdo);
    } catch (\Throwable) {
      // Si no se puede alterar, la consulta sigue y muestra el error de columna.
    }
  }

  /**
   * @param array<string, mixed> $query
   * @return array{items: list<array<string, mixed>>, totales: array{facturas: int, importe: float}}
   */
  public function listar(array $query): array
  {
    [$where, $params] = $this->buildWhere($query);

    $orden = strtolower(trim((string) ($query['ordenFecha'] ?? 'desc')));
    if ($orden === 'asc') {
      $orderSql = 'ORDER BY f.Fecha ASC, f.FacturaTipo ASC, f.Factura ASC';
    } else {
      $orderSql = 'ORDER BY f.Fecha DESC, f.FacturaTipo DESC, f.Factura DESC';
    }

    $conDesglose = !empty($query['desgloseIva']);
    $columnasIva = '';
    if ($conDesglose) {
      $partes = [];
      for ($i = 1; $i <= 6; $i++) {
        $partes[] = "ISNULL(f.ImporteBase{$i}, 0) AS ImporteBase{$i}";
        $partes[] = "ISNULL(f.ImporteIva{$i}, 0) AS ImporteIva{$i}";
        $partes[] = "ISNULL(f.PjeIva{$i}, 0) AS PjeIva{$i}";
        $partes[] = "ISNULL(f.PjeRec{$i}, 0) AS PjeRec{$i}";
        $partes[] = "ISNULL(f.ImporteRec{$i}, 0) AS ImporteRec{$i}";
      }
      $partes[] = 'ISNULL(f.PjeRetIrpf, 0) AS PjeRetIrpf';
      $partes[] = 'ISNULL(f.ImpRetIrpf, 0) AS ImpRetIrpf';
      $columnasIva = ",\n        " . implode(",\n        ", $partes);
    }

    // El grid filtra por columna sobre lo devuelto: conviene no recortar de más.
    $sql = "SELECT TOP 5000
        f.Empresa, f.FacturaTipo, f.Factura, f.Fecha, f.Cliente, f.Importe, f.Fpago,
        ISNULL(f.Impresa, 0) AS Impresa, f.Estado,
        ISNULL(c.FacturaE, 0) AS FacturaE,
        ISNULL(f.FacturaContadoDiferida, 0) AS FacturaContadoDiferida,
        c.RazonSocial, c.NIF,
        ISNULL(
          NULLIF(LTRIM(RTRIM(c.EmailFacturacion)), ''),
          LTRIM(RTRIM(ISNULL(c.Email, '')))
        ) AS EmailDestino{$columnasIva}
      FROM Facturas f
      INNER JOIN Clientes c ON c.Codigo = f.Cliente
      WHERE {$where}
      {$orderSql}";

    $stmt = $this->pdo->prepare($sql);
    $stmt->execute($params);
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];

    $items = [];
    $importe = 0.0;
    $baseTotal = 0.0;
    $cuotaTotal = 0.0;
    /** @var array<string, array{pjeIva: float, baseImponible: float, cuotaIva: float}> $resumen */
    $resumen = [];
    foreach ($rows as $r) {
      $imp = (float) ($r['Importe'] ?? 0);
      $importe += $imp;
      $estado = strtoupper(trim((string) ($r['Estado'] ?? '')));
      $contadoDif = !empty($r['FacturaContadoDiferida']);
      // Crédito/generación (G) o contado diferido → diferida; resto contado.
      $tipoCobro = ($estado === 'G' || $contadoDif) ? 'diferida' : 'contado';
      $item = [
        'empresa' => trim((string) ($r['Empresa'] ?? '')),
        'facturaTipo' => trim((string) ($r['FacturaTipo'] ?? '')),
        'factura' => (int) ($r['Factura'] ?? 0),
        'fecha' => $this->fmtFecha($r['Fecha'] ?? null),
        'cliente' => trim((string) ($r['Cliente'] ?? '')),
        'razonSocial' => trim((string) ($r['RazonSocial'] ?? '')),
        'nif' => trim((string) ($r['NIF'] ?? '')),
        'email' => trim((string) ($r['EmailDestino'] ?? '')),
        'importe' => $imp,
        'fpago' => trim((string) ($r['Fpago'] ?? '')),
        'impresa' => !empty($r['Impresa']),
        'facturaE' => !empty($r['FacturaE']),
        'estado' => $estado,
        'facturaContadoDiferida' => $contadoDif,
        'tipoCobro' => $tipoCobro,
      ];
      if ($conDesglose) {
        $desglose = $this->desgloseIvaFila($r);
        $base = 0.0;
        $cuota = 0.0;
        foreach ($desglose as $d) {
          $base += $d['baseImponible'];
          $cuota += $d['cuotaIva'];
          $clave = number_format($d['pjeIva'], 2, '.', '');
          if (!isset($resumen[$clave])) {
            $resumen[$clave] = ['pjeIva' => $d['pjeIva'], 'baseImponible' => 0.0, 'cuotaIva' => 0.0];
          }
          $resumen[$clave]['baseImponible'] += $d['baseImponible'];
          $resumen[$clave]['cuotaIva'] += $d['cuotaIva'];
        }
        $item['desgloseIva'] = $desglose;
        $item['baseImponible'] = round($base, 2);
        $item['cuotaIva'] = round($cuota, 2);
        $item['pjeIrpf'] = round((float) ($r['PjeRetIrpf'] ?? 0), 2);
        $item['cuotaIrpf'] = round((float) ($r['ImpRetIrpf'] ?? 0), 2);
        $baseTotal += $base;
        $cuotaTotal += $cuota;
      }
      $items[] = $item;
    }

    $totales = [
      'facturas' => count($items),
      'importe' => round($importe, 2),
    ];
    $respuesta = [
      'items' => $items,
      'totales' => $totales,
    ];
    if ($conDesglose) {
      $resumenPorIva = array_values($resumen);
      foreach ($resumenPorIva as &$fila) {
        $fila['baseImponible'] = round($fila['baseImponible'], 2);
        $fila['cuotaIva'] = round($fila['cuotaIva'], 2);
      }
      unset($fila);
      usort($resumenPorIva, static fn (array $a, array $b): int => $a['pjeIva'] <=> $b['pjeIva']);
      $respuesta['resumenPorIva'] = $resumenPorIva;
      $respuesta['totales']['baseImponible'] = round($baseTotal, 2);
      $respuesta['totales']['cuotaIva'] = round($cuotaTotal, 2);
    }

    return $respuesta;
  }

  /**
   * @param array<string, mixed> $row
   * @return list<array{pjeIva: float, baseImponible: float, cuotaIva: float, pjeRec: float, cuotaRec: float}>
   */
  private function desgloseIvaFila(array $row): array
  {
    $out = [];
    for ($i = 1; $i <= 6; $i++) {
      $base = (float) ($row["ImporteBase{$i}"] ?? 0);
      $cuota = (float) ($row["ImporteIva{$i}"] ?? 0);
      $pje = round((float) ($row["PjeIva{$i}"] ?? 0), 2);
      $pjeRec = round((float) ($row["PjeRec{$i}"] ?? 0), 2);
      $cuotaRec = (float) ($row["ImporteRec{$i}"] ?? 0);
      if (abs($base) < 0.005 && abs($cuota) < 0.005 && abs($cuotaRec) < 0.005) {
        continue;
      }
      $out[] = [
        'pjeIva' => $pje,
        'baseImponible' => round($base, 2),
        'cuotaIva' => round($cuota, 2),
        'pjeRec' => $pjeRec,
        'cuotaRec' => round($cuotaRec, 2),
      ];
    }

    return $out;
  }

  /**
   * @param array<string, mixed> $body
   * @return string PDF bytes
   */
  public function informePdf(array $body): string
  {
    $keys = $this->resolveKeys($body);
    if ($keys === []) {
      throw new \InvalidArgumentException('Indique facturas a imprimir o filtros de búsqueda');
    }

    // Por defecto no marcar: el preview PDF no debe alterar Impresa.
    $marcar = array_key_exists('marcarImpresa', $body) && !empty($body['marcarImpresa']);
    $pdf = new SimplePdf();
    $primera = true;

    foreach ($keys as $key) {
      $doc = $this->cargarFactura($key['empresa'], $key['facturaTipo'], $key['factura']);
      if ($doc === null) {
        continue;
      }
      if (!$primera) {
        $pdf->pageBreak();
      }
      $primera = false;
      $this->renderFactura($pdf, $doc);
      if ($marcar) {
        $this->marcarImpresa($key['empresa'], $key['facturaTipo'], $key['factura']);
      }
    }

    if ($primera) {
      throw new \RuntimeException('Ninguna factura encontrada para imprimir', 404);
    }

    return $pdf->build();
  }

  /**
   * Cabecera, líneas y vencimientos tal como están en la base.
   * Lo usa el XML Facturae, que necesita centros DIR3 y la forma de pago FACe.
   *
   * @return array{cab: array<string, mixed>, lineas: list<array<string, mixed>>, albaranes: list<array<string, mixed>>, recibos: list<array<string, mixed>>}|null
   */
  public function cargarCruda(string $empresa, string $facturaTipo, int $factura): ?array
  {
    return $this->cargarFactura($empresa, $facturaTipo, $factura);
  }

  /**
   * Datos de una factura para pintarla con la plantilla del diseñador
   * (Configuración → Documentos). La empresa la resuelve el cliente desde la
   * ficha de tienda, igual que en la impresión de ventas.
   *
   * @return array<string, mixed>
   */
  public function documento(string $empresa, string $facturaTipo, int $factura): array
  {
    $doc = $this->cargarFactura($empresa, $facturaTipo, $factura);
    if ($doc === null) {
      throw new \RuntimeException('Factura no encontrada', 404);
    }

    $c = $doc['cab'];
    $estado = strtoupper(trim((string) ($c['Estado'] ?? '')));
    $contadoDif = !empty($c['FacturaContadoDiferida']);

    $ivas = [];
    for ($i = 1; $i <= 6; $i++) {
      $base = (float) ($c["ImporteBase{$i}"] ?? 0);
      if (abs($base) < 0.0001) {
        continue;
      }
      $ivas[] = [
        'pje' => round((float) ($c["PjeIva{$i}"] ?? 0), 2),
        'base' => round($base, 2),
        'cuota' => round((float) ($c["ImporteIva{$i}"] ?? 0), 2),
        'recargo' => round((float) ($c["ImporteRec{$i}"] ?? 0), 2),
      ];
    }
    $base = 0.0;
    foreach ($ivas as $iva) {
      $base += $iva['base'];
    }

    $lineas = [];
    foreach ($doc['lineas'] as $l) {
      $lineas[] = [
        'albaran' => (int) ($l['Albaran'] ?? 0),
        'albaranFecha' => $this->fmtFecha($l['FechaAlb'] ?? null),
        'articulo' => trim((string) ($l['Articulo'] ?? '')),
        'descripcion' => trim((string) ($l['Descripcion'] ?? '')),
        'unidades' => (float) ($l['Cantidad'] ?? 0),
        'precio' => (float) ($l['Precio'] ?? 0),
        'dto' => (float) ($l['PjeDto'] ?? 0),
        'pjeIva' => (float) ($l['PjeIva'] ?? 0),
        'importe' => (float) ($l['Importe'] ?? 0),
        'pasaporteFitosanitario' => !empty($l['Pasaporte']),
      ];
    }
    $this->marcarPasaporteLineas($lineas);

    $vencimientos = [];
    foreach ($doc['recibos'] as $r) {
      $vencimientos[] = [
        'recibo' => (int) ($r['Recibo'] ?? 0),
        'fecha' => $this->fmtFecha($r['Vencimiento'] ?? null),
        'importe' => round((float) ($r['Importe'] ?? 0), 2),
      ];
    }

    return [
      'empresa' => trim((string) ($c['Empresa'] ?? '')),
      'facturaTipo' => trim((string) ($c['FacturaTipo'] ?? '')),
      'factura' => (int) ($c['Factura'] ?? 0),
      'fecha' => $this->fmtFecha($c['Fecha'] ?? null),
      'estado' => $estado,
      'facturaContadoDiferida' => $contadoDif,
      'tipoCobro' => ($estado === 'G' || $contadoDif) ? 'diferida' : 'contado',
      'formaPago' => [
        'codigo' => trim((string) ($c['Fpago'] ?? '')),
        'descripcion' => trim((string) ($c['FpagoDescripcion'] ?? '')),
        'tipo' => trim((string) ($c['FpagoTipo'] ?? '')),
        'nota' => trim((string) ($c['FpagoNota'] ?? '')),
      ],
      'cliente' => [
        'codigo' => trim((string) ($c['Cliente'] ?? '')),
        'razonSocial' => trim((string) ($c['RazonSocial'] ?? '')),
        'razonSocial2' => trim((string) ($c['RazonSocial2'] ?? '')),
        'nif' => trim((string) ($c['NIF'] ?? '')),
        'direccion' => trim((string) ($c['Direccion'] ?? '')),
        'codigoPostal' => trim((string) ($c['CodigoPostal'] ?? '')),
        'poblacion' => trim((string) ($c['Poblacion'] ?? '')),
        'provincia' => trim((string) ($c['Provincia'] ?? '')),
        'pais' => trim((string) ($c['Pais'] ?? '')),
        // 0 español, 1 francés, 2 inglés; null = según país.
        'idioma' => isset($c['ClienteIdioma']) && $c['ClienteIdioma'] !== '' ? (int) $c['ClienteIdioma'] : null,
        'telefono' => trim((string) ($c['Telefono1'] ?? '')),
        'cuentaBancaria' => self::enmascararCuentaBancaria((string) ($c['CuentaBancaria'] ?? '')),
        'iban' => trim((string) ($c['IBAN'] ?? '')),
        'swift' => trim((string) ($c['Swift'] ?? '')),
        'banco' => self::nombreEntidadBancaria($c),
      ],
      'lineas' => $lineas,
      'vencimientos' => $vencimientos,
      'totales' => [
        'base' => round($base, 2),
        'ivas' => $ivas,
        'descuento' => round((float) ($c['ImporteDtos'] ?? 0), 2),
        'pjeDto' => round((float) ($c['PjeDto'] ?? 0), 2),
        'importe' => round((float) ($c['Importe'] ?? 0), 2),
        'pjeRetIrpf' => round((float) ($c['PjeRetIrpf'] ?? 0), 4),
        'basRetIrpf' => round((float) ($c['BasRetIrpf'] ?? 0), 2),
        'impRetIrpf' => round((float) ($c['ImpRetIrpf'] ?? 0), 2),
        'liquido' => round(
          (float) ($c['Importe'] ?? 0)
          - (float) ($c['ImpRetIrpf'] ?? 0)
          - (float) ($c['PagoACuenta'] ?? 0),
          2
        ),
      ],
      'facturaOrigen' => $this->facturaOrigenLegible($c),
      'pagoACuenta' => round((float) ($c['PagoACuenta'] ?? 0), 2),
      'referenciasCliente' => $this->referenciasCliente($empresa, $facturaTipo, $factura),
      'pasaporteFitosanitarioEmpresa' => $this->pasaporteEmpresa($empresa),
      'registroMercantilEmpresa' => trim((string) ($cab['EmpRegistroMercantil'] ?? '')),
    ];
  }

  /** @param list<array<string, mixed>> $lineas */
  private function marcarPasaporteLineas(array &$lineas): void
  {
    $codigos = [];
    foreach ($lineas as $lin) {
      $art = trim((string) ($lin['articulo'] ?? ''));
      if ($art !== '' && strtoupper($art) !== 'NO') {
        $codigos[$art] = $art;
      }
    }
    if ($codigos === []) {
      return;
    }
    try {
      $marcas = [];
      $lista = array_values($codigos);
      foreach (array_chunk($lista, 80) as $trozo) {
        $ph = implode(',', array_fill(0, count($trozo), '?'));
        $stmt = $this->pdo->prepare(
          "SELECT RTRIM(Codigo) AS Codigo FROM Articulos
           WHERE ISNULL(PasaporteFitosanitario, 0) <> 0 AND RTRIM(Codigo) IN ($ph)"
        );
        $stmt->execute($trozo);
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
          $marcas[trim((string) $row['Codigo'])] = true;
        }
      }
      foreach ($lineas as &$lin) {
        $art = trim((string) ($lin['articulo'] ?? ''));
        if (isset($marcas[$art])) {
          $lin['pasaporteFitosanitario'] = true;
        }
      }
      unset($lin);
    } catch (\Throwable $e) {
      // Sin la columna del artículo, la factura se imprime igual.
    }
  }

  private function referenciasCliente(string $empresa, string $facturaTipo, int $factura): string
  {
    try {
      $stmt = $this->pdo->prepare(
        "SELECT TOP 40 RTRIM(ISNULL(Referencia1, '')) AS R1,
                RTRIM(ISNULL(Referencia2, '')) AS R2,
                RTRIM(ISNULL(SuPedido, '')) AS Su
         FROM AlbaranesVentasCab
         WHERE FacturaTipo = :ft AND Factura = :f
           AND (EmpresaFacturacion = :e OR Empresa = :e2)"
      );
      $stmt->execute(['ft' => $facturaTipo, 'f' => $factura, 'e' => $empresa, 'e2' => $empresa]);
      $refs = [];
      foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
        foreach (['R1', 'R2', 'Su'] as $k) {
          $v = trim((string) ($row[$k] ?? ''));
          if ($v !== '' && !in_array($v, $refs, true)) {
            $refs[] = $v;
          }
        }
      }

      return implode(' · ', $refs);
    } catch (\Throwable $e) {
      return '';
    }
  }

  private function pasaporteEmpresa(string $empresa): string
  {
    try {
      $stmt = $this->pdo->prepare(
        'SELECT TOP 1 RTRIM(ISNULL(PasaporteFitosanitario, \'\')) FROM Empresas_Ges WHERE Codigo = :e'
      );
      $stmt->execute(['e' => $empresa]);

      return trim((string) ($stmt->fetchColumn() ?: ''));
    } catch (\Throwable $e) {
      return '';
    }
  }

  /** RECT:F/123 → F/123. Vacío si la factura no rectifica a otra. */
  private function facturaOrigenLegible(array $cab): string
  {
    $raw = trim((string) ($cab['FirmaFacturaAnterior'] ?? ''));
    if (preg_match('/^RECT:([A-Za-z])\/(\d+)$/', $raw, $m) === 1) {
      return strtoupper($m[1]) . '/' . $m[2];
    }
    return '';
  }

  /**
   * @param array<string, mixed> $body
   * @return array{marcadas: int}
   */
  public function marcar(array $body): array
  {
    $keys = $this->resolveKeys($body);
    if ($keys === []) {
      throw new \InvalidArgumentException('Indique facturas a marcar');
    }
    $n = 0;
    foreach ($keys as $key) {
      if ($this->marcarImpresa($key['empresa'], $key['facturaTipo'], $key['factura'])) {
        $n++;
      }
    }
    return ['marcadas' => $n];
  }

  /**
   * @param array<string, mixed> $body
   * @return list<array{empresa: string, facturaTipo: string, factura: int}>
   */
  private function resolveKeys(array $body): array
  {
    $sel = $body['facturas'] ?? null;
    if (is_array($sel) && $sel !== []) {
      $keys = [];
      foreach ($sel as $row) {
        if (!is_array($row)) {
          continue;
        }
        $e = trim((string) ($row['empresa'] ?? ''));
        $ft = strtoupper(trim((string) ($row['facturaTipo'] ?? 'F')));
        $f = (int) ($row['factura'] ?? 0);
        if ($e === '' || $f <= 0) {
          continue;
        }
        if (!in_array($ft, ['F', 'A'], true)) {
          $ft = 'F';
        }
        $keys[$e . '|' . $ft . '|' . $f] = [
          'empresa' => $e,
          'facturaTipo' => $ft,
          'factura' => $f,
        ];
      }
      return array_values($keys);
    }

    // Sin selección explícita: todas las del filtro (máx 100).
    $list = $this->listar($body);
    $keys = [];
    foreach (array_slice($list['items'], 0, 100) as $item) {
      $keys[] = [
        'empresa' => $item['empresa'],
        'facturaTipo' => $item['facturaTipo'],
        'factura' => $item['factura'],
      ];
    }
    return $keys;
  }

  /**
   * @param array<string, mixed> $query
   * @return array{0: string, 1: array<string, mixed>}
   */
  private function buildWhere(array $query): array
  {
    $where = ['1=1'];
    $params = [];

    // Tienda facturación: exacta o rango (legacy Desde/Hasta Tienda).
    $empresa = trim((string) ($query['empresa'] ?? ''));
    $empresaDesde = trim((string) ($query['empresaDesde'] ?? ''));
    $empresaHasta = trim((string) ($query['empresaHasta'] ?? ''));
    if ($empresaDesde !== '' || $empresaHasta !== '') {
      if ($empresaDesde !== '') {
        $where[] = 'f.Empresa >= :empresaDesde';
        $params['empresaDesde'] = $empresaDesde;
      }
      if ($empresaHasta !== '') {
        $where[] = 'f.Empresa <= :empresaHasta';
        $params['empresaHasta'] = $empresaHasta;
      }
    } elseif ($empresa !== '') {
      $where[] = 'f.Empresa = :empresa';
      $params['empresa'] = $empresa;
    } else {
      throw new \InvalidArgumentException('Indique tienda (empresa)');
    }

    // Estado impresión: pendientes / impresas / todas (legacy Combo Estado).
    $estadoImp = strtolower(trim((string) ($query['estadoImpresion'] ?? '')));
    if ($estadoImp === '') {
      // Compat: soloNoImpresas
      $soloNo = $query['soloNoImpresas'] ?? '1';
      if ($soloNo === true || $soloNo === 1 || $soloNo === '1' || $soloNo === 'true') {
        $estadoImp = 'pendientes';
      } elseif ($soloNo === false || $soloNo === 0 || $soloNo === '0' || $soloNo === 'false') {
        $estadoImp = 'todas';
      } else {
        $estadoImp = 'pendientes';
      }
    }
    if ($estadoImp === 'pendientes') {
      $where[] = 'ISNULL(f.Impresa, 0) = 0';
    } elseif ($estadoImp === 'impresas') {
      $where[] = 'ISNULL(f.Impresa, 0) <> 0';
    }

    // Tipo cobro (legacy Combo Tipo en Impresión):
    // - Diferidas: crédito/generación (Estado G) o contado diferido (FacturaContadoDiferida=1).
    // - Contado: Estado F (cobro inmediato). FacturaContadoDiferida NO es "crédito".
    $tipoCobro = strtolower(trim((string) ($query['tipoCobro'] ?? 'todas')));
    if ($tipoCobro === 'diferidas') {
      $where[] = "(RTRIM(ISNULL(f.Estado, '')) = 'G' OR ISNULL(f.FacturaContadoDiferida, 0) <> 0)";
    } elseif ($tipoCobro === 'contado') {
      $where[] = "(RTRIM(ISNULL(f.Estado, '')) = 'F' AND ISNULL(f.FacturaContadoDiferida, 0) = 0)";
    }

    // Estado documento legado (G/F) si se fuerza explícitamente.
    $estado = strtoupper(trim((string) ($query['estado'] ?? '')));
    if ($estado !== '' && $estado !== 'TODOS') {
      $where[] = 'f.Estado = :estado';
      $params['estado'] = $estado;
    }

    // Tipo factura F / A / todas.
    $tipo = strtoupper(trim((string) ($query['facturaTipo'] ?? '')));
    if ($tipo === 'F' || $tipo === 'A') {
      $where[] = 'f.FacturaTipo = :facturaTipo';
      $params['facturaTipo'] = $tipo;
    }

    $fechaDesde = trim((string) ($query['fechaDesde'] ?? ''));
    if ($fechaDesde !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $fechaDesde)) {
      $where[] = 'f.Fecha >= CONVERT(datetime, :fechaDesde, 120)';
      $params['fechaDesde'] = $fechaDesde . ' 00:00:00';
    }
    $fechaHasta = trim((string) ($query['fechaHasta'] ?? ''));
    if ($fechaHasta !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $fechaHasta)) {
      $where[] = 'f.Fecha <= CONVERT(datetime, :fechaHasta, 120)';
      $params['fechaHasta'] = $fechaHasta . ' 23:59:59';
    }

    $facturaDesde = (int) ($query['facturaDesde'] ?? 0);
    if ($facturaDesde > 0) {
      $where[] = 'f.Factura >= :facturaDesde';
      $params['facturaDesde'] = $facturaDesde;
    }
    $facturaHasta = (int) ($query['facturaHasta'] ?? 0);
    if ($facturaHasta > 0) {
      $where[] = 'f.Factura <= :facturaHasta';
      $params['facturaHasta'] = $facturaHasta;
    }

    $cliente = trim((string) ($query['cliente'] ?? ''));
    if ($cliente !== '') {
      $where[] = 'f.Cliente = :cliente';
      $params['cliente'] = $cliente;
    }
    $clienteDesde = trim((string) ($query['clienteDesde'] ?? ''));
    if ($clienteDesde !== '') {
      $where[] = 'f.Cliente >= :clienteDesde';
      $params['clienteDesde'] = $clienteDesde;
    }
    $clienteHasta = trim((string) ($query['clienteHasta'] ?? ''));
    if ($clienteHasta !== '') {
      $where[] = 'f.Cliente <= :clienteHasta';
      $params['clienteHasta'] = $clienteHasta;
    }

    // Actividad del cliente (legacy intervalo Actividad; Clientes.Actividad numérico).
    $actividadDesde = trim((string) ($query['actividadDesde'] ?? ''));
    if ($actividadDesde !== '' && is_numeric($actividadDesde)) {
      $where[] = 'ISNULL(c.Actividad, 0) >= :actividadDesde';
      $params['actividadDesde'] = (int) $actividadDesde;
    }
    $actividadHasta = trim((string) ($query['actividadHasta'] ?? ''));
    if ($actividadHasta !== '' && is_numeric($actividadHasta)) {
      $where[] = 'ISNULL(c.Actividad, 0) <= :actividadHasta';
      $params['actividadHasta'] = (int) $actividadHasta;
    }

    // Facturación: sujeto pasivo (legacy combo Facturación).
    $facturacion = strtolower(trim((string) ($query['facturacion'] ?? 'normal')));
    if ($facturacion === 'sujeto_pasivo') {
      $where[] = 'ISNULL(f.SujetoPasivo, 0) <> 0';
    } elseif ($facturacion === 'normal') {
      // Sin filtro estricto: incluye todos salvo si se pide solo sujeto pasivo.
    }

    // Canal impresión: email → pendientes de envío (legacy Combo Impresión).
    $canal = strtolower(trim((string) ($query['canalImpresion'] ?? 'impresora')));
    if ($canal === 'email') {
      $where[] = 'ISNULL(f.EnviadaPorEmail, 0) = 0';
    }

    return [implode(' AND ', $where), $params];
  }

  /**
   * @return array<string, mixed>|null
   */
  private function cargarFactura(string $empresa, string $facturaTipo, int $factura): ?array
  {
    $sql = "SELECT
        f.Empresa, f.FacturaTipo, f.Factura, f.Fecha, f.Cliente, f.Fpago, f.Estado,
        f.FirmaFacturaAnterior,
        ISNULL(f.FacturaContadoDiferida, 0) AS FacturaContadoDiferida,
        f.Importe, f.ImporteDtos, f.PjeDto, f.PagoACuenta,
        f.PjeRetIrpf, f.BasRetIrpf, f.ImpRetIrpf,
        f.ImporteBase1, f.ImporteBase2, f.ImporteBase3, f.ImporteBase4, f.ImporteBase5, f.ImporteBase6,
        f.PjeIva1, f.PjeIva2, f.PjeIva3, f.PjeIva4, f.PjeIva5, f.PjeIva6,
        f.ImporteIva1, f.ImporteIva2, f.ImporteIva3, f.ImporteIva4, f.ImporteIva5, f.ImporteIva6,
        f.PjeRec1, f.PjeRec2, f.PjeRec3, f.PjeRec4, f.PjeRec5, f.PjeRec6,
        f.ImporteRec1, f.ImporteRec2, f.ImporteRec3, f.ImporteRec4, f.ImporteRec5, f.ImporteRec6,
        c.RazonSocial, c.RazonSocial2, c.NIF, c.Direccion, c.Poblacion, c.CodigoPostal, c.Provincia,
        c.Pais, c.Idioma AS ClienteIdioma, c.Telefono1, c.CuentaBancaria, c.IBAN, c.Swift, c.Agencia, c.Banco,
        ISNULL(c.FacturaE, 0) AS FacturaE, c.OficinaContable, c.OrganoGestor,
        c.UnidadTramitadora, c.OrganoProponente, c.TratamientoFiscal,
        fp.Descripcion AS FpagoDescripcion, fp.Tipo AS FpagoTipo, fp.Nota AS FpagoNota,
        ISNULL(fp.FACTEFPCodigo, 0) AS FacteFpCodigo,
        ISNULL(fp.FACTETransferencia, 0) AS FacteTransferencia,
        ISNULL(fp.FACTEReciboDom, 0) AS FacteReciboDom,
        fp.FACTEIban AS FacteIban,
        fp.FACTEBanco AS FacteBanco, fp.FACTESucursal AS FacteSucursal,
        fp.FACTEBanDir AS FacteBanDir, fp.FACTEBanCodPos AS FacteBanCodPos,
        fp.FACTEBanPob AS FacteBanPob, fp.FACTEBanPrv AS FacteBanPrv, fp.FACTEBanPai AS FacteBanPai,
        e.Nombre AS EmpNombre, e.NombreFiscal AS EmpNombreFiscal, e.NIF AS EmpNif,
        e.Direccion AS EmpDireccion, e.Poblacion AS EmpPoblacion,
        e.CodigoPostal AS EmpCodigoPostal, e.Provincia AS EmpProvincia, e.Pais AS EmpPais,
        ISNULL(e.SW_IVA, 0) AS EmpSwIva,
        RTRIM(ISNULL(e.RegistroMercantil, '')) AS EmpRegistroMercantil
      FROM Facturas f
      INNER JOIN Clientes c ON c.Codigo = f.Cliente
      LEFT JOIN FormasPago fp ON fp.Codigo = f.Fpago
      INNER JOIN Empresas_Ges e ON e.Codigo = f.Empresa
      WHERE f.Empresa = :e AND f.FacturaTipo = :ft AND f.Factura = :f";

    $stmt = $this->pdo->prepare($sql);
    $stmt->execute(['e' => $empresa, 'ft' => $facturaTipo, 'f' => $factura]);
    $cab = $stmt->fetch(PDO::FETCH_ASSOC);
    if ($cab === false) {
      return null;
    }

    $lineas = $this->cargarLineas($empresa, $facturaTipo, $factura);
    $albaranes = $this->cargarAlbaranesResumen($empresa, $facturaTipo, $factura);
    $recibos = $this->cargarRecibos($empresa, $facturaTipo, $factura);

    return [
      'cab' => $cab,
      'lineas' => $lineas,
      'albaranes' => $albaranes,
      'recibos' => $recibos,
    ];
  }

  /** @return list<array<string, mixed>> */
  private function cargarRecibos(string $empresa, string $facturaTipo, int $factura): array
  {
    $stmt = $this->pdo->prepare(
      'SELECT Recibo, Vencimiento, Importe, ISNULL(Liquidado, 0) AS Liquidado
       FROM Recibos
       WHERE Empresa = :empresa AND FacturaTipo = :tipo AND Factura = :factura
       ORDER BY Recibo'
    );
    $stmt->execute(['empresa' => $empresa, 'tipo' => $facturaTipo, 'factura' => $factura]);
    return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
  }

  /**
   * @return list<array<string, mixed>>
   */
  private function cargarLineas(string $empresa, string $facturaTipo, int $factura): array
  {
    try {
      $sql = "SELECT TOP 2000
          a.Albaran, a.Fecha AS FechaAlb,
          l.NroLin, l.Articulo, l.Descripcion, l.Cantidad, l.Precio, l.PjeDto, l.PjeIva, l.Importe
        FROM AlbaranesVentasCab a
        INNER JOIN AlbaranesVentasLin l
          ON l.Empresa = a.Empresa AND l.Tipo = a.Tipo AND l.Albaran = a.Albaran
        WHERE a.FacturaTipo = :ft AND a.Factura = :f
          AND (a.EmpresaFacturacion = :e OR (ISNULL(a.EmpresaFacturacion, '') = '' AND a.Empresa = :e2))
        ORDER BY a.Albaran, l.NroLin";
      $stmt = $this->pdo->prepare($sql);
      $stmt->execute(['ft' => $facturaTipo, 'f' => $factura, 'e' => $empresa, 'e2' => $empresa]);
      return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    } catch (\Throwable $ex) {
      // EmpresaFacturacion puede faltar en esquemas antiguos.
      try {
        $sql = "SELECT TOP 2000
            a.Albaran, a.Fecha AS FechaAlb,
            l.NroLin, l.Articulo, l.Descripcion, l.Cantidad, l.Precio, l.PjeDto, l.PjeIva, l.Importe
          FROM AlbaranesVentasCab a
          INNER JOIN AlbaranesVentasLin l
            ON l.Empresa = a.Empresa AND l.Tipo = a.Tipo AND l.Albaran = a.Albaran
          WHERE a.Empresa = :e AND a.FacturaTipo = :ft AND a.Factura = :f
          ORDER BY a.Albaran, l.NroLin";
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute(['e' => $empresa, 'ft' => $facturaTipo, 'f' => $factura]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
      } catch (\Throwable $ex2) {
        return [];
      }
    }
  }

  /**
   * @return list<array<string, mixed>>
   */
  private function cargarAlbaranesResumen(string $empresa, string $facturaTipo, int $factura): array
  {
    try {
      $sql = "SELECT a.Empresa, a.Albaran, a.Fecha, a.Importe
        FROM AlbaranesVentasCab a
        WHERE a.FacturaTipo = :ft AND a.Factura = :f
          AND (a.EmpresaFacturacion = :e OR (ISNULL(a.EmpresaFacturacion, '') = '' AND a.Empresa = :e2))
        ORDER BY a.Albaran";
      $stmt = $this->pdo->prepare($sql);
      $stmt->execute(['ft' => $facturaTipo, 'f' => $factura, 'e' => $empresa, 'e2' => $empresa]);
      return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    } catch (\Throwable $ex) {
      try {
        $sql = "SELECT a.Empresa, a.Albaran, a.Fecha, a.Importe
          FROM AlbaranesVentasCab a
          WHERE a.Empresa = :e AND a.FacturaTipo = :ft AND a.Factura = :f
          ORDER BY a.Albaran";
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute(['e' => $empresa, 'ft' => $facturaTipo, 'f' => $factura]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
      } catch (\Throwable $ex2) {
        return [];
      }
    }
  }

  /**
   * @param array{
   *   cab: array<string, mixed>,
   *   lineas: list<array<string, mixed>>,
   *   albaranes: list<array<string, mixed>>,
   *   recibos: list<array<string, mixed>>
   * } $doc
   */
  private function renderFactura(SimplePdf $pdf, array $doc): void
  {
    $c = $doc['cab'];
    $tipo = trim((string) ($c['FacturaTipo'] ?? 'F'));
    $num = (int) ($c['Factura'] ?? 0);
    $titulo = ($tipo === 'A' ? 'ABONO' : 'FACTURA') . ' ' . $tipo . '-' . $num;

    $pdf->title($titulo);
    $empNom = trim((string) ($c['EmpNombreFiscal'] ?: $c['EmpNombre'] ?: ''));
    $pdf->text($empNom, 11, true);
    $pdf->text(
      trim((string) ($c['EmpDireccion'] ?? ''))
      . '  ' . trim((string) ($c['EmpCodigoPostal'] ?? ''))
      . ' ' . trim((string) ($c['EmpPoblacion'] ?? ''))
      . '  NIF ' . trim((string) ($c['EmpNif'] ?? '')),
      9
    );
    $pdf->spacer(6);
    $pdf->text('Fecha: ' . $this->fmtFecha($c['Fecha'] ?? null), 10);
    $pdf->text(
      'Cliente: ' . trim((string) ($c['Cliente'] ?? ''))
      . '  ' . trim((string) ($c['RazonSocial'] ?? ''))
      . '  NIF ' . trim((string) ($c['NIF'] ?? '')),
      10
    );
    $dirCli = trim(
      trim((string) ($c['Direccion'] ?? ''))
      . '  ' . trim((string) ($c['CodigoPostal'] ?? ''))
      . ' ' . trim((string) ($c['Poblacion'] ?? ''))
    );
    if ($dirCli !== '') {
      $pdf->text($dirCli, 9);
    }
    $fp = trim((string) ($c['Fpago'] ?? ''));
    if ($fp !== '') {
      $fpDescripcion = trim((string) ($c['FpagoDescripcion'] ?? ''));
      $pdf->text(
        'Forma de pago: ' . $fp . ($fpDescripcion !== '' ? ' - ' . $fpDescripcion : ''),
        9
      );
    }
    if ($doc['recibos'] !== []) {
      $pdf->text('Vencimientos', 9, true);
      $vencimientos = [];
      foreach ($doc['recibos'] as $recibo) {
        $vencimientos[] = [
          (string) ($recibo['Recibo'] ?? ''),
          $this->fmtFecha($recibo['Vencimiento'] ?? null),
          $this->num((float) ($recibo['Importe'] ?? 0)),
        ];
      }
      $pdf->table(['Nº', 'Fecha', 'Importe'], $vencimientos, [45, 80, 80]);
    }
    $pdf->spacer(8);

    $lineas = $doc['lineas'];
    if ($lineas !== []) {
      $rows = [];
      foreach ($lineas as $l) {
        $art = trim((string) ($l['Articulo'] ?? ''));
        if (strtoupper($art) === 'NO') {
          $nota = trim((string) ($l['Descripcion'] ?? ''));
          if ($nota === '') {
            continue;
          }
          $rows[] = [
            (string) ($l['Albaran'] ?? ''),
            '',
            $this->trunc($nota, 80),
            '',
            '',
            '',
          ];
          continue;
        }
        $rows[] = [
          (string) ($l['Albaran'] ?? ''),
          $art,
          $this->trunc(trim((string) ($l['Descripcion'] ?? '')), 28),
          $this->num((float) ($l['Cantidad'] ?? 0)),
          $this->num((float) ($l['Precio'] ?? 0)),
          $this->num((float) ($l['Importe'] ?? 0)),
        ];
      }
      $pdf->table(
        ['Alb', 'Art.', 'Descripcion', 'Cant', 'Precio', 'Importe'],
        $rows,
        [45, 55, 180, 45, 55, 60]
      );
    } elseif ($doc['albaranes'] !== []) {
      $rows = [];
      foreach ($doc['albaranes'] as $a) {
        $rows[] = [
          (string) ($a['Albaran'] ?? ''),
          $this->fmtFecha($a['Fecha'] ?? null),
          $this->num((float) ($a['Importe'] ?? 0)),
        ];
      }
      $pdf->table(['Albaran', 'Fecha', 'Importe'], $rows, [80, 100, 80]);
    } else {
      $pdf->text('(Sin lineas de detalle)', 9);
    }

    $pdf->spacer(10);
    $pdf->text('Desglose IVA', 10, true);
    $ivaRows = [];
    for ($i = 1; $i <= 6; $i++) {
      $base = (float) ($c["ImporteBase{$i}"] ?? 0);
      if (abs($base) < 0.0001) {
        continue;
      }
      $ivaRows[] = [
        $this->num((float) ($c["PjeIva{$i}"] ?? 0)) . '%',
        $this->num($base),
        $this->num((float) ($c["ImporteIva{$i}"] ?? 0)),
        $this->num((float) ($c["ImporteRec{$i}"] ?? 0)),
      ];
    }
    if ($ivaRows !== []) {
      $pdf->table(['% IVA', 'Base', 'IVA', 'Recargo'], $ivaRows, [60, 90, 90, 90]);
    }

    $dto = (float) ($c['ImporteDtos'] ?? 0);
    if (abs($dto) > 0.0001) {
      $pdf->text(
        'Descuento ' . $this->num((float) ($c['PjeDto'] ?? 0)) . '%: ' . $this->num($dto),
        10
      );
    }
    $pagoACuenta = (float) ($c['PagoACuenta'] ?? 0);
    if (abs($pagoACuenta) > 0.0001) {
      $pdf->text('A cuenta: ' . $this->num($pagoACuenta), 10);
    }
    $impRetIrpf = (float) ($c['ImpRetIrpf'] ?? 0);
    if (abs($impRetIrpf) > 0.0001) {
      $pdf->text(
        'Ret. IRPF ' . $this->num((float) ($c['PjeRetIrpf'] ?? 0)) . '%'
        . ' sobre ' . $this->num((float) ($c['BasRetIrpf'] ?? 0))
        . ': ' . $this->num(-$impRetIrpf),
        10
      );
    }
    $pdf->spacer(4);
    $importe = (float) ($c['Importe'] ?? 0);
    $pdf->text('TOTAL FACTURA: ' . $this->num($importe) . ' EUR', 12, true);
    if (abs($impRetIrpf) > 0.0001 || abs($pagoACuenta) > 0.0001) {
      $pdf->text(
        'LIQUIDO A PAGAR: ' . $this->num($importe - $impRetIrpf - $pagoACuenta) . ' EUR',
        14,
        true
      );
    }
  }

  private function marcarImpresa(string $empresa, string $facturaTipo, int $factura): bool
  {
    $stmt = $this->pdo->prepare(
      'UPDATE Facturas SET Impresa = 1
       WHERE Empresa = :e AND FacturaTipo = :ft AND Factura = :f
         AND ISNULL(Impresa, 0) = 0'
    );
    $stmt->execute(['e' => $empresa, 'ft' => $facturaTipo, 'f' => $factura]);
    return $stmt->rowCount() > 0;
  }

  /** Agencia del cliente; si está vacía, el campo Banco. */
  private static function nombreEntidadBancaria(array $c): string
  {
    $agencia = trim((string) ($c['Agencia'] ?? ''));
    if ($agencia !== '') {
      return $agencia;
    }
    return trim((string) ($c['Banco'] ?? ''));
  }

  /** Sustituye los 4 últimos dígitos de la cuenta del cliente. */
  private static function enmascararCuentaBancaria(string $valor): string
  {
    $texto = trim($valor);
    if ($texto === '' || str_contains($texto, 'XXXX')) {
      return $texto;
    }
    if (!preg_match('/^(\d{5,})(.*)$/u', $texto, $m)) {
      return $texto;
    }
    return substr($m[1], 0, -4) . 'XXXX' . $m[2];
  }

  private function fmtFecha(mixed $v): string
  {
    if ($v === null || $v === '') {
      return '';
    }
    if ($v instanceof \DateTimeInterface) {
      return $v->format('d/m/Y');
    }
    $s = (string) $v;
    if (preg_match('/^(\d{4})-(\d{2})-(\d{2})/', $s, $m)) {
      return $m[3] . '/' . $m[2] . '/' . $m[1];
    }
    return $s;
  }

  private function num(float $n): string
  {
    return number_format($n, 2, ',', '.');
  }

  private function trunc(string $text, int $max): string
  {
    if (mb_strlen($text, 'UTF-8') <= $max) {
      return $text;
    }
    return mb_substr($text, 0, max(1, $max - 1), 'UTF-8') . '…';
  }
}
