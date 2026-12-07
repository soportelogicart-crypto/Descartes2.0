<?php

declare(strict_types=1);

namespace Descartes\Api\Services\Ventas;

use PDO;

/**
 * Comisiones que llevan las cabeceras de albarán y de factura.
 *
 * Son los mismos seis campos que ya tiene el pedido: comisión de proveedor (código + IMPORTE FIJO) y
 * hasta dos comisionistas (trabajador + PORCENTAJE). Cada documento guarda su copia, de modo que
 * cambiarla en un documento no toca el pedido ni los demás documentos.
 *
 * Al crear un albarán desde un pedido se copian los datos del pedido. Como un pedido puede servirse con
 * varios albaranes, el importe fijo del proveedor se reparte entre ellos en proporción a lo servido y
 * suma exactamente lo pactado; los porcentajes se copian tal cual y se aplican sobre la base de cada
 * albarán, así que no se duplican.
 */
final class ComisionesDocumentoService
{
  /** Columnas de comisión, iguales en pedido, albarán y factura. */
  public const COLUMNAS = [
    'ProveedorComision',
    'ImporteComisionProveedor',
    'TrabajadorComision1',
    'PjeComision1',
    'TrabajadorComision2',
    'PjeComision2',
  ];

  private PDO $pdo;

  public function __construct(PDO $pdo)
  {
    $this->pdo = $pdo;
  }

  /**
   * Valida y normaliza las comisiones del cuerpo; lo que no venga se toma de $actual (fila de BD).
   * Vacío en los dos campos de un par = sin esa comisión.
   *
   * @param array<string, mixed> $body
   * @param array<string, mixed>|null $actual
   * @return array{proveedorComision: ?string, importeComisionProveedor: ?float, trabajadorComision1: ?string, pjeComision1: ?float, trabajadorComision2: ?string, pjeComision2: ?float}
   */
  public function normalizar(array $body, ?array $actual): array
  {
    $texto = function (string $key, string $col) use ($body, $actual): string {
      if (array_key_exists($key, $body)) {
        return trim((string) $body[$key]);
      }

      return $actual === null ? '' : trim((string) ($this->campo($actual, $col) ?? ''));
    };
    $numero = function (string $key, string $col) use ($body, $actual): float {
      if (array_key_exists($key, $body)) {
        return (float) $body[$key];
      }

      return $actual === null ? 0.0 : (float) ($this->campo($actual, $col) ?? 0);
    };

    $proveedor = $texto('proveedorComision', 'ProveedorComision');
    $importeProv = $numero('importeComisionProveedor', 'ImporteComisionProveedor');
    if ($proveedor === '' && $importeProv <= 0) {
      $proveedorOut = null;
      $importeOut = null;
    } elseif ($proveedor === '' || $importeProv <= 0) {
      throw new \InvalidArgumentException(
        'La comisión de proveedor necesita el código del proveedor y un importe mayor que cero'
      );
    } elseif (!$this->existe('SELECT 1 FROM Proveedores WHERE RTRIM(Codigo) = :c', $proveedor)) {
      throw new \InvalidArgumentException("El proveedor {$proveedor} no existe");
    } else {
      $proveedorOut = mb_substr($proveedor, 0, 15);
      $importeOut = round($importeProv, 2);
    }

    [$t1, $p1] = $this->trabajador($texto('trabajadorComision1', 'TrabajadorComision1'), $numero('pjeComision1', 'PjeComision1'), '1');
    [$t2, $p2] = $this->trabajador($texto('trabajadorComision2', 'TrabajadorComision2'), $numero('pjeComision2', 'PjeComision2'), '2');
    if ($t1 !== null && $t2 !== null && strcasecmp($t1, $t2) === 0) {
      throw new \InvalidArgumentException('El mismo trabajador no puede llevar las dos comisiones');
    }

    return [
      'proveedorComision' => $proveedorOut,
      'importeComisionProveedor' => $importeOut,
      'trabajadorComision1' => $t1,
      'pjeComision1' => $p1,
      'trabajadorComision2' => $t2,
      'pjeComision2' => $p2,
    ];
  }

  /**
   * Graba las comisiones de un albarán.
   * - Si el cuerpo trae algún campo de comisión: se validan y se guardan (edición del propio albarán).
   * - Si no y es un alta con pedido: se copian del pedido (repartiendo el importe del proveedor).
   * - Si no: no se toca nada.
   *
   * @param array<string, mixed> $body
   */
  public function grabarAlbaran(string $empresa, string $tipo, int $albaran, array $body, bool $alta, ?string $empresaPedido = null): void
  {
    $claves = ['proveedorComision', 'importeComisionProveedor', 'trabajadorComision1', 'pjeComision1', 'trabajadorComision2', 'pjeComision2'];
    $traeComision = false;
    foreach ($claves as $k) {
      if (array_key_exists($k, $body)) {
        $traeComision = true;
        break;
      }
    }

    try {
      if ($traeComision) {
        $actual = $alta ? null : $this->cabAlbaran($empresa, $tipo, $albaran);
        $valores = $this->normalizar($body, $actual);
      } elseif ($alta) {
        $pedido = (int) ($body['pedido'] ?? 0);
        if ($pedido <= 0) {
          return;
        }
        $valores = $this->desdePedido($empresaPedido !== null && $empresaPedido !== '' ? $empresaPedido : $empresa, $pedido, $empresa, $tipo, $albaran);
        if ($valores === null) {
          return;
        }
      } else {
        return;
      }
    } catch (\PDOException $e) {
      // Esquema antiguo sin las columnas de comisión: se ignora.
      return;
    }

    $this->actualizar('AlbaranesVentasCab', ['Empresa' => $empresa, 'Tipo' => $tipo, 'Albaran' => $albaran], $valores);
  }

  /**
   * Comisiones de un pedido listas para un albarán que sale de él: porcentajes tal cual y el importe
   * fijo del proveedor repartido según lo que ya llevan los demás albaranes del pedido.
   *
   * @return array{proveedorComision: ?string, importeComisionProveedor: ?float, trabajadorComision1: ?string, pjeComision1: ?float, trabajadorComision2: ?string, pjeComision2: ?float}|null
   */
  public function desdePedido(string $empresaPedido, int $pedido, string $empresaAlbaran, string $tipo, int $albaran): ?array
  {
    $st = $this->pdo->prepare(
      'SELECT Importe, ProveedorComision, ImporteComisionProveedor,
              TrabajadorComision1, PjeComision1, TrabajadorComision2, PjeComision2
       FROM PedidosClientes WHERE Empresa = :e AND Pedido = :p'
    );
    $st->execute(['e' => $empresaPedido, 'p' => $pedido]);
    $ped = $st->fetch(PDO::FETCH_ASSOC);
    if (!is_array($ped)) {
      return null;
    }

    $proveedor = trim((string) ($ped['ProveedorComision'] ?? ''));
    $total = round((float) ($ped['ImporteComisionProveedor'] ?? 0), 2);
    $importeProv = null;
    if ($proveedor !== '' && $total > 0) {
      $netoPedido = (float) ($ped['Importe'] ?? 0);
      $netoAlbaran = $this->netoAlbaran($empresaAlbaran, $tipo, $albaran);
      $yaAsignado = $this->comisionProveedorYaAsignada($empresaPedido, $pedido, $empresaAlbaran, $tipo, $albaran);
      $queda = max(0.0, round($total - $yaAsignado, 2));
      $parte = $netoPedido > 0 ? round($total * $netoAlbaran / $netoPedido, 2) : $queda;
      $importeProv = min($queda, max(0.0, $parte));
    } else {
      $proveedor = '';
    }

    $t1 = trim((string) ($ped['TrabajadorComision1'] ?? ''));
    $p1 = (float) ($ped['PjeComision1'] ?? 0);
    $t2 = trim((string) ($ped['TrabajadorComision2'] ?? ''));
    $p2 = (float) ($ped['PjeComision2'] ?? 0);

    if ($proveedor === '' && $t1 === '' && $t2 === '') {
      return null;
    }

    return [
      'proveedorComision' => $proveedor !== '' ? $proveedor : null,
      'importeComisionProveedor' => $proveedor !== '' ? $importeProv : null,
      'trabajadorComision1' => $t1 !== '' && $p1 > 0 ? $t1 : null,
      'pjeComision1' => $t1 !== '' && $p1 > 0 ? round($p1, 4) : null,
      'trabajadorComision2' => $t2 !== '' && $p2 > 0 ? $t2 : null,
      'pjeComision2' => $t2 !== '' && $p2 > 0 ? round($p2, 4) : null,
    ];
  }

  /**
   * Cuando el pedido queda totalmente servido, el último albarán se queda con lo que falte (o sobre)
   * para que la suma de los albaranes sea exactamente el importe pactado con el proveedor.
   */
  public function cuadrarProveedorPedido(string $empresaPedido, int $pedido, string $empresaAlbaran, string $tipo, int $albaran): void
  {
    try {
      $st = $this->pdo->prepare(
        'SELECT ISNULL(ImporteComisionProveedor, 0) FROM PedidosClientes WHERE Empresa = :e AND Pedido = :p'
      );
      $st->execute(['e' => $empresaPedido, 'p' => $pedido]);
      $total = round((float) $st->fetchColumn(), 2);
      if ($total <= 0) {
        return;
      }
      $otros = $this->comisionProveedorYaAsignada($empresaPedido, $pedido, $empresaAlbaran, $tipo, $albaran);
      $resto = round($total - $otros, 2);
      if ($resto < 0) {
        $resto = 0.0;
      }
      $this->pdo->prepare(
        'UPDATE AlbaranesVentasCab SET ImporteComisionProveedor = :i
         WHERE Empresa = :e AND Tipo = :t AND Albaran = :a AND RTRIM(ISNULL(ProveedorComision, \'\')) <> \'\''
      )->execute(['i' => $resto, 'e' => $empresaAlbaran, 't' => $tipo, 'a' => $albaran]);
    } catch (\PDOException $e) {
      // Esquema antiguo.
    }
  }

  /**
   * Copia a una factura las comisiones de los albaranes que incluye. Si son varios, el proveedor y los
   * trabajadores son los del primer albarán que los tenga y el importe fijo es la suma de los
   * albaranes de ese proveedor.
   *
   * @param list<array{empresa: string, tipo: string, albaran: int}> $albaranes
   */
  public function copiarAFactura(string $empresa, string $facturaTipo, int $factura, array $albaranes): void
  {
    if ($albaranes === []) {
      return;
    }
    try {
      $proveedor = '';
      $importeProv = 0.0;
      $w = [1 => ['', 0.0], 2 => ['', 0.0]];
      $st = $this->pdo->prepare(
        'SELECT ProveedorComision, ImporteComisionProveedor, TrabajadorComision1, PjeComision1,
                TrabajadorComision2, PjeComision2
         FROM AlbaranesVentasCab WHERE Empresa = :e AND Tipo = :t AND Albaran = :a'
      );
      foreach ($albaranes as $ref) {
        $st->execute(['e' => $ref['empresa'], 't' => $ref['tipo'], 'a' => $ref['albaran']]);
        $c = $st->fetch(PDO::FETCH_ASSOC);
        if (!is_array($c)) {
          continue;
        }
        $prov = trim((string) ($c['ProveedorComision'] ?? ''));
        if ($prov !== '' && ($proveedor === '' || strcasecmp($proveedor, $prov) === 0)) {
          $proveedor = $prov;
          $importeProv += (float) ($c['ImporteComisionProveedor'] ?? 0);
        }
        foreach ([1, 2] as $n) {
          $cod = trim((string) ($c['TrabajadorComision' . $n] ?? ''));
          if ($w[$n][0] === '' && $cod !== '') {
            $w[$n] = [$cod, (float) ($c['PjeComision' . $n] ?? 0)];
          }
        }
      }
      if ($proveedor === '' && $w[1][0] === '' && $w[2][0] === '') {
        return;
      }
      $this->actualizar('Facturas', ['Empresa' => $empresa, 'FacturaTipo' => $facturaTipo, 'Factura' => $factura], [
        'proveedorComision' => $proveedor !== '' ? $proveedor : null,
        'importeComisionProveedor' => $proveedor !== '' ? round($importeProv, 2) : null,
        'trabajadorComision1' => $w[1][0] !== '' ? $w[1][0] : null,
        'pjeComision1' => $w[1][0] !== '' ? $w[1][1] : null,
        'trabajadorComision2' => $w[2][0] !== '' ? $w[2][0] : null,
        'pjeComision2' => $w[2][0] !== '' ? $w[2][1] : null,
      ]);
    } catch (\PDOException $e) {
      // Esquema antiguo sin las columnas de comisión.
    }
  }

  /**
   * Comisiones de una fila de cabecera en formato de la API.
   *
   * @param array<string, mixed> $cab
   * @return array<string, mixed>
   */
  public function aDetalle(array $cab): array
  {
    $num = static fn (mixed $v): float => $v === null || $v === '' ? 0.0 : (float) $v;

    return [
      'proveedorComision' => trim((string) ($this->campo($cab, 'ProveedorComision') ?? '')),
      'importeComisionProveedor' => $num($this->campo($cab, 'ImporteComisionProveedor')),
      'trabajadorComision1' => trim((string) ($this->campo($cab, 'TrabajadorComision1') ?? '')),
      'pjeComision1' => $num($this->campo($cab, 'PjeComision1')),
      'trabajadorComision2' => trim((string) ($this->campo($cab, 'TrabajadorComision2') ?? '')),
      'pjeComision2' => $num($this->campo($cab, 'PjeComision2')),
    ];
  }

  /**
   * @param array{0?: mixed} $claves
   * @param array<string, mixed> $valores
   */
  private function actualizar(string $tabla, array $claves, array $valores): void
  {
    $where = [];
    $params = [
      'proveedor' => $valores['proveedorComision'],
      'importe' => $valores['importeComisionProveedor'],
      't1' => $valores['trabajadorComision1'],
      'p1' => $valores['pjeComision1'],
      't2' => $valores['trabajadorComision2'],
      'p2' => $valores['pjeComision2'],
    ];
    foreach ($claves as $col => $valor) {
      $where[] = $col . ' = :k_' . $col;
      $params['k_' . $col] = $valor;
    }
    try {
      $this->pdo->prepare(
        'UPDATE ' . $tabla . ' SET ProveedorComision = :proveedor, ImporteComisionProveedor = :importe,
            TrabajadorComision1 = :t1, PjeComision1 = :p1, TrabajadorComision2 = :t2, PjeComision2 = :p2
         WHERE ' . implode(' AND ', $where)
      )->execute($params);
    } catch (\PDOException $e) {
      // Esquema antiguo sin las columnas de comisión.
    }
  }

  /** @return array<string, mixed>|null */
  private function cabAlbaran(string $empresa, string $tipo, int $albaran): ?array
  {
    $st = $this->pdo->prepare(
      'SELECT ProveedorComision, ImporteComisionProveedor, TrabajadorComision1, PjeComision1,
              TrabajadorComision2, PjeComision2
       FROM AlbaranesVentasCab WHERE Empresa = :e AND Tipo = :t AND Albaran = :a'
    );
    $st->execute(['e' => $empresa, 't' => $tipo, 'a' => $albaran]);
    $fila = $st->fetch(PDO::FETCH_ASSOC);

    return is_array($fila) ? $fila : null;
  }

  /** Importe neto (sin impuestos) de las líneas del albarán, sin contar los comentarios. */
  private function netoAlbaran(string $empresa, string $tipo, int $albaran): float
  {
    $st = $this->pdo->prepare(
      'SELECT ISNULL(SUM(Importe), 0) FROM AlbaranesVentasLin
       WHERE Empresa = :e AND Tipo = :t AND Albaran = :a AND UPPER(RTRIM(Articulo)) <> \'NO\''
    );
    $st->execute(['e' => $empresa, 't' => $tipo, 'a' => $albaran]);

    return round((float) $st->fetchColumn(), 2);
  }

  /** Importe fijo de proveedor ya asignado a los demás albaranes del pedido. */
  private function comisionProveedorYaAsignada(string $empresaPedido, int $pedido, string $empresaAlbaran, string $tipo, int $albaran): float
  {
    $sql = 'SELECT ISNULL(SUM(ISNULL(ImporteComisionProveedor, 0)), 0) FROM AlbaranesVentasCab
            WHERE Pedido = :p AND Tipo = :t
              AND (RTRIM(ISNULL(EmpresaPedido, \'\')) = :ep OR (RTRIM(ISNULL(EmpresaPedido, \'\')) = \'\' AND RTRIM(Empresa) = :ep2))
              AND NOT (Empresa = :e AND Tipo = :t2 AND Albaran = :a)';
    $st = $this->pdo->prepare($sql);
    $st->execute([
      'p' => $pedido, 't' => 'A', 'ep' => $empresaPedido, 'ep2' => $empresaPedido,
      'e' => $empresaAlbaran, 't2' => $tipo, 'a' => $albaran,
    ]);

    return round((float) $st->fetchColumn(), 2);
  }

  /** @return array{0: ?string, 1: ?float} */
  private function trabajador(string $codigo, float $pje, string $cual): array
  {
    if ($codigo === '' && $pje <= 0) {
      return [null, null];
    }
    if ($codigo === '' || $pje <= 0) {
      throw new \InvalidArgumentException("La comisión del trabajador {$cual} necesita el código y un porcentaje mayor que cero");
    }
    if ($pje > 100) {
      throw new \InvalidArgumentException("El porcentaje de la comisión del trabajador {$cual} no puede pasar de 100");
    }
    if (!$this->existe('SELECT 1 FROM Vendedores WHERE RTRIM(Codigo) = :c AND ISNULL(Baja, 0) = 0', $codigo)) {
      throw new \InvalidArgumentException("El trabajador {$codigo} no existe o está de baja");
    }

    return [mb_substr($codigo, 0, 4), round($pje, 4)];
  }

  private function existe(string $sql, string $codigo): bool
  {
    $st = $this->pdo->prepare($sql);
    $st->execute(['c' => $codigo]);

    return $st->fetchColumn() !== false;
  }

  /** @param array<string, mixed> $fila */
  private function campo(array $fila, string $nombre): mixed
  {
    if (array_key_exists($nombre, $fila)) {
      return $fila[$nombre];
    }
    $buscado = strtolower($nombre);
    foreach ($fila as $clave => $valor) {
      if (strtolower((string) $clave) === $buscado) {
        return $valor;
      }
    }

    return null;
  }
}
