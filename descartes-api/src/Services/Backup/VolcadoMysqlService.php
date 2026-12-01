<?php

declare(strict_types=1);

namespace Descartes\Api\Services\Backup;

use PDO;
use RuntimeException;

/**
 * Volcado de una base MySQL en PHP puro: estructura (SHOW CREATE TABLE) y datos por lotes, comprimido en .sql.gz.
 * No usa mysqldump ni proc_open, que el hosting no permite.
 * No incluye triggers, rutinas ni vistas: el proyecto no las usa.
 */
final class VolcadoMysqlService
{
  private const FILAS_POR_INSERT = 500;

  /**
   * @return int número de tablas volcadas
   */
  public function volcar(PDO $pdo, string $base, string $archivoGz): int
  {
    if (!preg_match('/^[A-Za-z0-9_]+$/', $base)) {
      throw new RuntimeException('El nombre de la base solo puede tener letras, números y _');
    }

    $gz = gzopen($archivoGz, 'wb9');
    if ($gz === false) {
      throw new RuntimeException('No se pudo crear la copia ' . $archivoGz);
    }

    try {
      gzwrite($gz, "-- Copia de seguridad de {$base} (" . date('Y-m-d H:i:s') . ")\n");
      gzwrite($gz, "SET NAMES utf8mb4;\nSET FOREIGN_KEY_CHECKS=0;\nSET UNIQUE_CHECKS=0;\n\n");

      $tablas = $pdo->query("SHOW FULL TABLES WHERE Table_type = 'BASE TABLE'")->fetchAll(PDO::FETCH_NUM);
      $numero = 0;
      foreach ($tablas as $fila) {
        $tabla = (string) $fila[0];
        $creacion = $pdo->query('SHOW CREATE TABLE `' . $tabla . '`')->fetchAll(PDO::FETCH_NUM)[0];
        gzwrite($gz, 'DROP TABLE IF EXISTS `' . $tabla . "`;\n" . $creacion[1] . ";\n\n");
        $this->volcarDatos($pdo, $gz, $tabla);
        $numero++;
      }

      gzwrite($gz, "\nSET FOREIGN_KEY_CHECKS=1;\nSET UNIQUE_CHECKS=1;\n");
      return $numero;
    } finally {
      gzclose($gz);
    }
  }

  /** @param resource $gz */
  private function volcarDatos(PDO $pdo, $gz, string $tabla): void
  {
    // Sin buffer: las tablas grandes se leen fila a fila sin cargarlas enteras en memoria.
    $stmt = $pdo->query('SELECT * FROM `' . $tabla . '`');
    $binarias = [];
    for ($i = 0; $i < $stmt->columnCount(); $i++) {
      $meta = $stmt->getColumnMeta($i);
      if (in_array('binary', $meta['flags'] ?? [], true)) {
        $binarias[$i] = true;
      }
    }

    $lote = [];
    while (($fila = $stmt->fetch(PDO::FETCH_NUM)) !== false) {
      $valores = [];
      foreach ($fila as $i => $valor) {
        $valores[] = $this->valorSql($pdo, $valor, isset($binarias[$i]));
      }
      $lote[] = '(' . implode(',', $valores) . ')';
      if (count($lote) >= self::FILAS_POR_INSERT) {
        $this->escribirLote($gz, $tabla, $lote);
        $lote = [];
      }
    }
    $stmt->closeCursor();
    if ($lote !== []) {
      $this->escribirLote($gz, $tabla, $lote);
    }
  }

  /** @param resource $gz @param list<string> $lote */
  private function escribirLote($gz, string $tabla, array $lote): void
  {
    gzwrite($gz, 'INSERT INTO `' . $tabla . "` VALUES\n" . implode(",\n", $lote) . ";\n");
  }

  private function valorSql(PDO $pdo, mixed $valor, bool $binario): string
  {
    if ($valor === null) {
      return 'NULL';
    }
    if ($binario) {
      return '0x' . bin2hex((string) $valor);
    }
    return $pdo->quote((string) $valor);
  }
}
