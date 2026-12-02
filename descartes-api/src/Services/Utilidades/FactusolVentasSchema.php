<?php

declare(strict_types=1);

namespace Descartes\Api\Services\Utilidades;

use PDO;

/**
 * Control de las exportaciones de ventas a Factusol. Idempotente en MySQL y SQL Server.
 *
 * - FactusolLotes: un registro por fichero generado (fecha, usuario, modo y periodo, totales).
 * - FactusolVentas: qué documentos de venta (empresa, tipo, albarán) entraron en cada lote.
 *   Un documento está exportado si aparece en algún lote.
 */
final class FactusolVentasSchema
{
  private static bool $comprobado = false;

  public static function asegurar(PDO $pdo): void
  {
    if (self::$comprobado) {
      return;
    }
    $driver = (string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);

    if (!self::existeTabla($pdo, $driver, 'FactusolLotes')) {
      if ($driver === 'mysql') {
        $pdo->exec(
          'CREATE TABLE `FactusolLotes` (
            `Lote` INT NOT NULL AUTO_INCREMENT,
            `Fecha` DATETIME NOT NULL,
            `Usuario` VARCHAR(20) NULL,
            `Modo` VARCHAR(12) NOT NULL,
            `Desde` DATE NULL,
            `Hasta` DATE NULL,
            `LoteOrigen` INT NULL,
            `Documentos` INT NOT NULL DEFAULT 0,
            `Lineas` INT NOT NULL DEFAULT 0,
            `Importe` DECIMAL(18,2) NOT NULL DEFAULT 0,
            PRIMARY KEY (`Lote`)
          ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4'
        );
      } else {
        $pdo->exec(
          'CREATE TABLE [FactusolLotes] (
            [Lote] INT IDENTITY(1,1) NOT NULL,
            [Fecha] DATETIME NOT NULL,
            [Usuario] NVARCHAR(20) NULL,
            [Modo] NVARCHAR(12) NOT NULL,
            [Desde] DATE NULL,
            [Hasta] DATE NULL,
            [LoteOrigen] INT NULL,
            [Documentos] INT NOT NULL DEFAULT 0,
            [Lineas] INT NOT NULL DEFAULT 0,
            [Importe] DECIMAL(18,2) NOT NULL DEFAULT 0,
            CONSTRAINT [PK_FactusolLotes] PRIMARY KEY ([Lote])
          )'
        );
      }
    }

    if (!self::existeTabla($pdo, $driver, 'FactusolVentas')) {
      if ($driver === 'mysql') {
        $pdo->exec(
          'CREATE TABLE `FactusolVentas` (
            `Lote` INT NOT NULL,
            `Empresa` VARCHAR(10) NOT NULL,
            `Tipo` VARCHAR(1) NOT NULL,
            `Albaran` INT NOT NULL,
            PRIMARY KEY (`Lote`, `Empresa`, `Tipo`, `Albaran`),
            KEY `IX_FactusolVentas_Doc` (`Empresa`, `Tipo`, `Albaran`)
          ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4'
        );
      } else {
        $pdo->exec(
          'CREATE TABLE [FactusolVentas] (
            [Lote] INT NOT NULL,
            [Empresa] NVARCHAR(10) NOT NULL,
            [Tipo] NVARCHAR(1) NOT NULL,
            [Albaran] INT NOT NULL,
            CONSTRAINT [PK_FactusolVentas] PRIMARY KEY ([Lote], [Empresa], [Tipo], [Albaran])
          )'
        );
        $pdo->exec('CREATE INDEX [IX_FactusolVentas_Doc] ON [FactusolVentas] ([Empresa], [Tipo], [Albaran])');
      }
    }

    self::$comprobado = true;
  }

  private static function existeTabla(PDO $pdo, string $driver, string $tabla): bool
  {
    if ($driver === 'mysql') {
      $st = $pdo->query('SHOW TABLES LIKE ' . $pdo->quote($tabla));
      return $st !== false && $st->fetchColumn() !== false;
    }
    $st = $pdo->prepare('SELECT OBJECT_ID(:n)');
    $st->execute(['n' => $tabla]);
    $id = $st->fetchColumn();
    return $id !== false && $id !== null;
  }
}
