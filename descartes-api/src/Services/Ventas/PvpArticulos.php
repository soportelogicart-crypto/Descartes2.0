<?php

declare(strict_types=1);

namespace Descartes\Api\Services\Ventas;

use PDO;

/**
 * PVP vigente de los artículos (Articulos.PrecioVen1 = Tarifa 1).
 * Solo lectura: sirve para imprimir albaranes y pedidos con precio de venta al público.
 */
final class PvpArticulos
{
  /**
   * @param list<string> $codigos
   * @return array<string, float> código de artículo => PVP; vacío si no se pudo consultar
   */
  public static function porCodigo(PDO $pdo, array $codigos): array
  {
    $unicos = [];
    foreach ($codigos as $codigo) {
      $c = trim((string) $codigo);
      if ($c !== '' && strtoupper($c) !== 'NO') {
        $unicos[$c] = true;
      }
    }
    if ($unicos === []) {
      return [];
    }

    $precios = [];
    try {
      foreach (array_chunk(array_keys($unicos), 200) as $trozo) {
        $marcas = implode(',', array_fill(0, count($trozo), '?'));
        $st = $pdo->prepare("SELECT Codigo, PrecioVen1 FROM Articulos WHERE Codigo IN ($marcas)");
        $st->execute($trozo);
        while ($row = $st->fetch(PDO::FETCH_ASSOC)) {
          $precios[trim((string) $row['Codigo'])] = (float) ($row['PrecioVen1'] ?? 0);
        }
      }
    } catch (\Throwable) {
      // Sin PVP la copia a Tarifa 1 usa el precio del documento; no se bloquea la ficha.
      return [];
    }
    return $precios;
  }
}
