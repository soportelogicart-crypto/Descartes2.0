<?php

declare(strict_types=1);

namespace Descartes\Api\Services;

use PDO;

/**
 * Precios de compra y venta de los artículos ya encontrados por un buscador.
 * Consulta por lote de códigos, nunca artículo por artículo. Un dato que no existe es null, nunca 0.
 */
final class ArticuloPreciosConsultaService
{
  private PDO $pdo;

  public function __construct(PDO $pdo)
  {
    $this->pdo = $pdo;
  }

  /**
   * Añade los precios a cada artículo de la lista.
   *
   * @param list<array<string, mixed>> $items con «codigo»
   * @param callable(array<string, mixed>): array{0: int, 1: float} $tarifaYPvp tarifa aplicada y PVP actual
   * @param bool $verCompras sin permiso, los datos de compra y el margen ni se consultan ni se envían
   * @return list<array<string, mixed>>
   */
  public function anexar(array $items, callable $tarifaYPvp, bool $verCompras): array
  {
    $codigos = [];
    foreach ($items as $item) {
      $codigo = trim((string) ($item['codigo'] ?? ''));
      if ($codigo !== '') {
        $codigos[self::clave($codigo)] = $codigo;
      }
    }
    if ($codigos === []) {
      return $items;
    }
    $codigos = array_values($codigos);

    $historico = $this->intentar(fn (): array => $this->ultimosCambiosPvp($codigos));
    $compras = $verCompras ? $this->intentar(fn (): array => $this->ultimasCompras($codigos)) : [];

    foreach ($items as &$item) {
      $clave = self::clave((string) ($item['codigo'] ?? ''));
      [$tarifa, $pvp] = $tarifaYPvp($item);
      $item['precios'] = self::pvpAnterior($historico[$clave][$tarifa] ?? null, $pvp);
      if ($verCompras) {
        $item['precios'] += self::datosCompra($compras[$clave] ?? [], $pvp);
      }
    }
    unset($item);

    return $items;
  }

  /**
   * @param array{anterior: float, nuevo: float, fecha: ?string, origen: string}|null $cambio
   * @return array{pvpAnterior: ?float, pvpFecha: ?string, pvpAprox: bool}
   */
  private static function pvpAnterior(?array $cambio, float $pvp): array
  {
    $vacio = ['pvpAnterior' => null, 'pvpFecha' => null, 'pvpAprox' => false];
    if ($cambio === null) {
      return $vacio;
    }
    if (abs($cambio['nuevo'] - $pvp) >= 0.005) {
      // El precio se cambió fuera de esta aplicación: el último conocido es el anterior, sin fecha segura.
      return $cambio['nuevo'] > 0
        ? ['pvpAnterior' => $cambio['nuevo'], 'pvpFecha' => null, 'pvpAprox' => true]
        : $vacio;
    }
    if ($cambio['anterior'] <= 0) {
      return $vacio;
    }

    return [
      'pvpAnterior' => $cambio['anterior'],
      'pvpFecha' => $cambio['fecha'],
      'pvpAprox' => $cambio['origen'] === 'VENTAS',
    ];
  }

  /**
   * @param list<array{neto: float, fecha: ?string}> $compras de la más reciente a la más antigua
   * @return array<string, float|string|null>
   */
  private static function datosCompra(array $compras, float $pvp): array
  {
    $ultima = $compras[0] ?? null;
    $anterior = $compras[1] ?? null;

    return [
      'compraUltima' => $ultima['neto'] ?? null,
      'compraUltimaFecha' => $ultima['fecha'] ?? null,
      'compraAnterior' => $anterior['neto'] ?? null,
      'compraAnteriorFecha' => $anterior['fecha'] ?? null,
      'compraVariacion' => $ultima !== null && $anterior !== null
        ? round(($ultima['neto'] / $anterior['neto'] - 1) * 100, 1)
        : null,
      // Igual que el % margen del albarán de compra: (PVP - coste) / PVP, sin descontar el IVA.
      'margen' => $ultima !== null && $pvp > 0
        ? round(($pvp - $ultima['neto']) / $pvp * 100, 1)
        : null,
    ];
  }

  /**
   * Las dos últimas compras de cada artículo, netas de descuentos. Solo albaranes con el stock
   * actualizado, sin devoluciones ni líneas a cero. Si un albarán repite el artículo cuenta una vez.
   *
   * @param list<string> $codigos
   * @return array<string, list<array{neto: float, fecha: ?string}>>
   */
  private function ultimasCompras(array $codigos): array
  {
    [$in, $params] = self::marcadores($codigos);
    $neto = 'l.Precio * (1 - ISNULL(l.PjeDto, 0) / 100.0) * (1 - ISNULL(l.Dto1, 0) / 100.0)
             * (1 - ISNULL(l.Dto2, 0) / 100.0) * (1 - ISNULL(l.Dto3, 0) / 100.0)';
    $st = $this->pdo->prepare(
      "SELECT x.Articulo, x.Neto, x.FechaAlbaran, x.Orden
       FROM (
         SELECT l.Articulo, l.NroLin, {$neto} AS Neto, c.FechaAlbaran,
                DENSE_RANK() OVER (
                  PARTITION BY l.Articulo
                  ORDER BY c.FechaAlbaran DESC, c.Albaran DESC, c.Empresa DESC
                ) AS Orden
         FROM AlbaranesComprasLin l
         INNER JOIN AlbaranesCompraCab c ON c.Empresa = l.Empresa AND c.Albaran = l.Albaran
         WHERE l.Articulo IN ({$in})
           AND c.Actualizado = 1
           AND ISNULL(c.AlbaranDevolucion, 0) = 0
           AND l.Cantidad > 0
           AND {$neto} > 0.00001
       ) x
       WHERE x.Orden <= 2
       ORDER BY x.Articulo, x.Orden, x.NroLin DESC"
    );
    $st->execute($params);

    $porOrden = [];
    while ($row = $st->fetch(PDO::FETCH_ASSOC)) {
      $porOrden[self::clave((string) $row['Articulo'])][(int) $row['Orden']] ??= [
        'neto' => round((float) $row['Neto'], 4),
        'fecha' => self::fecha($row['FechaAlbaran'] ?? null),
      ];
    }
    $out = array_map('array_values', $porOrden);

    $sinCompras = array_values(array_filter(
      $codigos,
      static fn (string $c): bool => !isset($out[self::clave($c)])
    ));
    if ($sinCompras === []) {
      return $out;
    }

    [$in, $params] = self::marcadores($sinCompras);
    $st = $this->pdo->prepare("SELECT Codigo, PrecioUltimo FROM Articulos WHERE Codigo IN ({$in}) AND PrecioUltimo > 0");
    $st->execute($params);
    while ($row = $st->fetch(PDO::FETCH_ASSOC)) {
      $out[self::clave((string) $row['Codigo'])] = [
        ['neto' => round((float) $row['PrecioUltimo'], 4), 'fecha' => null],
      ];
    }

    return $out;
  }

  /**
   * Último cambio de PVP registrado de cada artículo, por tarifa.
   *
   * @param list<string> $codigos
   * @return array<string, array<int, array{anterior: float, nuevo: float, fecha: ?string, origen: string}>>
   */
  private function ultimosCambiosPvp(array $codigos): array
  {
    [$in, $params] = self::marcadores($codigos);
    $st = $this->pdo->prepare(
      "SELECT h.Articulo, h.Tarifa, h.PvpAnterior, h.PvpNuevo, h.Fecha, h.Origen
       FROM ArticulosPvpHistorico h
       INNER JOIN (
         SELECT MAX(u.Id) AS Id
         FROM ArticulosPvpHistorico u
         WHERE u.Articulo IN ({$in})
         GROUP BY u.Articulo, u.Tarifa
       ) m ON m.Id = h.Id"
    );
    $st->execute($params);

    $out = [];
    while ($row = $st->fetch(PDO::FETCH_ASSOC)) {
      $out[self::clave((string) $row['Articulo'])][(int) $row['Tarifa']] = [
        'anterior' => (float) $row['PvpAnterior'],
        'nuevo' => (float) $row['PvpNuevo'],
        'fecha' => self::fecha($row['Fecha'] ?? null),
        'origen' => trim((string) $row['Origen']),
      ];
    }

    return $out;
  }

  /**
   * Los precios acompañan a la búsqueda: si su consulta falla, el buscador sigue funcionando.
   *
   * @param callable(): array<string, mixed> $consulta
   * @return array<string, mixed>
   */
  private function intentar(callable $consulta): array
  {
    try {
      return $consulta();
    } catch (\Throwable $e) {
      error_log('Precios en el buscador de articulos: ' . $e->getMessage());
      return [];
    }
  }

  /**
   * ODBC no permite repetir un parámetro con nombre: uno por código.
   *
   * @param list<string> $codigos
   * @return array{0: string, 1: array<string, string>}
   */
  private static function marcadores(array $codigos): array
  {
    $params = [];
    foreach ($codigos as $i => $codigo) {
      $params['c' . $i] = $codigo;
    }

    return [':' . implode(', :', array_keys($params)), $params];
  }

  /** La base no distingue mayúsculas en los códigos; el prefijo evita que PHP los convierta en enteros. */
  private static function clave(string $codigo): string
  {
    return '#' . mb_strtoupper(trim($codigo));
  }

  private static function fecha(mixed $valor): ?string
  {
    $texto = substr(trim((string) $valor), 0, 10);

    return preg_match('/^[12]\d{3}-\d{2}-\d{2}$/', $texto) === 1 ? $texto : null;
  }
}
