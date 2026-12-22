<?php

declare(strict_types=1);

namespace Descartes\Api\Services;

use Descartes\Api\Services\Instalacion\MejorasGestionSchema;
use PDO;

/**
 * Guarda cada cambio de PVP (Articulos.PrecioVen1..9) en ArticulosPvpHistorico.
 *
 * Uso: leer precios() antes del UPDATE y llamar a registrarCambios() después. Un fallo del histórico
 * nunca impide guardar el precio: queda en el log.
 */
final class ArticuloPvpHistoricoService
{
  /** Diferencia mínima para considerar que el precio ha cambiado (las columnas son float). */
  public const TOLERANCIA = 0.00005;

  private PDO $pdo;

  public function __construct(PDO $pdo)
  {
    $this->pdo = $pdo;
  }

  /** Crea la tabla si falta. Llamar antes de abrir una transacción. */
  public function asegurar(): void
  {
    try {
      MejorasGestionSchema::asegurarPvpHistorico($this->pdo);
    } catch (\Throwable $e) {
      error_log('Historico de PVP: ' . $e->getMessage());
    }
  }

  /**
   * PVP guardados ahora mismo en el artículo.
   *
   * @return array<int, float> tarifa (1 a 9) => precio; vacío si el artículo no existe
   */
  public function precios(string $codigo): array
  {
    try {
      $st = $this->pdo->prepare(
        'SELECT PrecioVen1, PrecioVen2, PrecioVen3, PrecioVen4, PrecioVen5,
                PrecioVen6, PrecioVen7, PrecioVen8, PrecioVen9
         FROM Articulos WHERE Codigo = :c'
      );
      $st->execute(['c' => $codigo]);
      $row = $st->fetch(PDO::FETCH_ASSOC);
    } catch (\Throwable $e) {
      error_log('Historico de PVP: ' . $e->getMessage());
      return [];
    }
    if (!$row) {
      return [];
    }
    $out = [];
    for ($t = 1; $t <= 9; $t++) {
      $out[$t] = round((float) ($row['PrecioVen' . $t] ?? 0), 4);
    }

    return $out;
  }

  /**
   * Compara con los precios actuales y guarda una fila por cada tarifa que haya cambiado.
   *
   * @param array<int, float> $antes resultado de precios() previo al cambio
   */
  public function registrarCambios(string $codigo, array $antes, string $origen): void
  {
    if ($antes === []) {
      return;
    }
    $cambios = [];
    foreach ($this->precios($codigo) as $tarifa => $nuevo) {
      $anterior = $antes[$tarifa] ?? 0.0;
      if (abs($nuevo - $anterior) > self::TOLERANCIA) {
        $cambios[$tarifa] = [$anterior, $nuevo];
      }
    }
    if ($cambios === []) {
      return;
    }

    $usuario = mb_substr(trim((string) ($_SESSION['usuario']['codigo'] ?? '')), 0, 20);
    try {
      MejorasGestionSchema::asegurarPvpHistorico($this->pdo);
      $st = $this->pdo->prepare(
        'INSERT INTO ArticulosPvpHistorico (Articulo, Tarifa, PvpAnterior, PvpNuevo, Fecha, Usuario, Origen)
         VALUES (:articulo, :tarifa, :anterior, :nuevo, :fecha, :usuario, :origen)'
      );
      foreach ($cambios as $tarifa => [$anterior, $nuevo]) {
        $st->execute([
          'articulo' => trim($codigo),
          'tarifa' => $tarifa,
          'anterior' => $anterior,
          'nuevo' => $nuevo,
          'fecha' => date('Y-m-d H:i:s'),
          'usuario' => $usuario !== '' ? $usuario : null,
          'origen' => $origen,
        ]);
      }
    } catch (\Throwable $e) {
      error_log('Historico de PVP: ' . $e->getMessage());
    }
  }
}
