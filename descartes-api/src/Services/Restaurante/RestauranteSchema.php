<?php

declare(strict_types=1);

namespace Descartes\Api\Services\Restaurante;

use PDO;

/**
 * Esquema del módulo restaurante (solo MySQL). Idempotente.
 *
 * - Empresas_Ges.Restaurante: activa las funciones de restaurante en la tienda.
 * - RestSalas / RestMesas: plano de salas y mesas de cada tienda.
 * - RestAdornos: decoración del plano (plantas, muros, barra, puertas, ventanas, columnas).
 * - Permiso «restaurante» concedido al rol ADMIN.
 */
final class RestauranteSchema
{
  private static bool $comprobado = false;

  public static function asegurar(PDO $pdo): void
  {
    if (self::$comprobado) {
      return;
    }
    if ($pdo->getAttribute(PDO::ATTR_DRIVER_NAME) !== 'mysql') {
      return;
    }

    if (self::existeTabla($pdo, 'Empresas_Ges') && !self::existeColumna($pdo, 'Empresas_Ges', 'Restaurante')) {
      $pdo->exec('ALTER TABLE `Empresas_Ges` ADD COLUMN `Restaurante` tinyint(1) NOT NULL DEFAULT 0');
    }
    // Parámetro de tienda: pedir el número de comensal en cada producto de la cuenta (por defecto, no).
    if (self::existeTabla($pdo, 'Empresas_Ges') && !self::existeColumna($pdo, 'Empresas_Ges', 'RestPedirComensal')) {
      $pdo->exec('ALTER TABLE `Empresas_Ges` ADD COLUMN `RestPedirComensal` tinyint(1) NOT NULL DEFAULT 0');
    }
    // Aspecto (skin) del TPV y de las salas de la tienda: «clasico», «loxarel»…
    if (self::existeTabla($pdo, 'Empresas_Ges') && !self::existeColumna($pdo, 'Empresas_Ges', 'RestSkin')) {
      $pdo->exec("ALTER TABLE `Empresas_Ges` ADD COLUMN `RestSkin` varchar(20) NULL DEFAULT 'clasico'");
    }
    // Comensal que ha pedido cada línea de la cuenta (null si la tienda no pide comensal).
    if (self::existeTabla($pdo, 'AlbaranesVentasLin') && !self::existeColumna($pdo, 'AlbaranesVentasLin', 'Comensal')) {
      $pdo->exec('ALTER TABLE `AlbaranesVentasLin` ADD COLUMN `Comensal` smallint NULL');
    }

    $pdo->exec(
      'CREATE TABLE IF NOT EXISTS `RestSalas` (
        `Empresa` varchar(3) NOT NULL,
        `Sala` smallint NOT NULL,
        `Nombre` varchar(50) NOT NULL DEFAULT \'\',
        `Orden` smallint NOT NULL DEFAULT 0,
        `Ancho` smallint NOT NULL DEFAULT 800,
        `Alto` smallint NOT NULL DEFAULT 500,
        `Baja` tinyint(1) NOT NULL DEFAULT 0,
        PRIMARY KEY (`Empresa`, `Sala`)
      ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4'
    );

    // Tarifa de precios de la sala (1 a 9): las cuentas de sus mesas se venden con esa tarifa.
    if (!self::existeColumna($pdo, 'RestSalas', 'Tarifa')) {
      $pdo->exec('ALTER TABLE `RestSalas` ADD COLUMN `Tarifa` tinyint NOT NULL DEFAULT 1');
    }

    $pdo->exec(
      'CREATE TABLE IF NOT EXISTS `RestMesas` (
        `Empresa` varchar(3) NOT NULL,
        `Mesa` smallint NOT NULL,
        `Sala` smallint NOT NULL,
        `Nombre` varchar(20) NULL,
        `Asientos` smallint NOT NULL DEFAULT 4,
        `X` smallint NOT NULL DEFAULT 0,
        `Y` smallint NOT NULL DEFAULT 0,
        `Ancho` smallint NOT NULL DEFAULT 80,
        `Alto` smallint NOT NULL DEFAULT 80,
        `Forma` varchar(12) NOT NULL DEFAULT \'cuadrada\',
        `Baja` tinyint(1) NOT NULL DEFAULT 0,
        PRIMARY KEY (`Empresa`, `Mesa`),
        KEY `IX_RestMesas_Sala` (`Empresa`, `Sala`)
      ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4'
    );

    // 'rectangular' tiene 11 caracteres; las instalaciones creadas antes tenían varchar(10) y lo truncaban.
    if (self::longitudColumna($pdo, 'RestMesas', 'Forma') < 12) {
      $pdo->exec("ALTER TABLE `RestMesas` MODIFY `Forma` varchar(12) NOT NULL DEFAULT 'cuadrada'");
    }

    // Decoración del plano. No son mesas: no tienen cuenta y pueden solaparse con ellas.
    $pdo->exec(
      'CREATE TABLE IF NOT EXISTS `RestAdornos` (
        `Id` int NOT NULL AUTO_INCREMENT,
        `Empresa` varchar(3) NOT NULL,
        `Sala` smallint NOT NULL,
        `Tipo` varchar(12) NOT NULL,
        `X` smallint NOT NULL DEFAULT 0,
        `Y` smallint NOT NULL DEFAULT 0,
        `Ancho` smallint NOT NULL DEFAULT 40,
        `Alto` smallint NOT NULL DEFAULT 40,
        PRIMARY KEY (`Id`),
        KEY `IX_RestAdornos_Sala` (`Empresa`, `Sala`)
      ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4'
    );

    // Comandas a cocina: una cabecera por cocina y envío, con sus líneas.
    $pdo->exec(
      'CREATE TABLE IF NOT EXISTS `RestComandas` (
        `Id` int NOT NULL AUTO_INCREMENT,
        `Empresa` varchar(3) NOT NULL,
        `Cocina` smallint NOT NULL,
        `Tipo` varchar(10) NOT NULL DEFAULT \'producto\',
        `Mesa` smallint NULL,
        `Albaran` int NULL,
        `Puesto` varchar(2) NOT NULL DEFAULT \'\',
        `Mensaje` varchar(200) NOT NULL DEFAULT \'\',
        `Estado` varchar(12) NOT NULL DEFAULT \'pendiente\',
        `Creado` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
        `Actualizado` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (`Id`),
        KEY `IX_RestComandas_Cocina` (`Empresa`, `Cocina`, `Estado`)
      ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4'
    );

    $pdo->exec(
      'CREATE TABLE IF NOT EXISTS `RestComandaLineas` (
        `ComandaId` int NOT NULL,
        `NroLin` int NOT NULL DEFAULT 0,
        `Articulo` varchar(18) NOT NULL DEFAULT \'\',
        `Descripcion` varchar(100) NOT NULL DEFAULT \'\',
        `Cantidad` decimal(12,3) NOT NULL DEFAULT 0,
        `Anotacion` varchar(80) NOT NULL DEFAULT \'\',
        PRIMARY KEY (`ComandaId`, `NroLin`)
      ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4'
    );
    // Nota del camarero sobre el producto («sin cebolla»): viaja en la comanda junto a la línea.
    if (!self::existeColumna($pdo, 'RestComandaLineas', 'Anotacion')) {
      $pdo->exec("ALTER TABLE `RestComandaLineas` ADD COLUMN `Anotacion` varchar(80) NOT NULL DEFAULT ''");
    }
    // Comensal que pidió la línea: sale en la pantalla de cocina y en el tiquete.
    if (!self::existeColumna($pdo, 'RestComandaLineas', 'Comensal')) {
      $pdo->exec('ALTER TABLE `RestComandaLineas` ADD COLUMN `Comensal` smallint NULL');
    }

    // Cola de impresión: la consume la app del puesto que tiene la impresora de cocina.
    $pdo->exec(
      'CREATE TABLE IF NOT EXISTS `RestColaImpresion` (
        `Id` int NOT NULL AUTO_INCREMENT,
        `Empresa` varchar(3) NOT NULL,
        `Puesto` varchar(2) NOT NULL,
        `Impresora` varchar(100) NOT NULL,
        `Tipo` varchar(20) NOT NULL DEFAULT \'comanda\',
        `ComandaId` int NULL,
        `Texto` mediumtext NOT NULL,
        `Estado` varchar(10) NOT NULL DEFAULT \'pendiente\',
        `Intentos` tinyint NOT NULL DEFAULT 0,
        `Error` varchar(255) NULL,
        `Creado` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
        `Impreso` datetime NULL,
        PRIMARY KEY (`Id`),
        KEY `IX_RestColaImpresion_Puesto` (`Puesto`, `Estado`)
      ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4'
    );

    // Mensajes predefinidos que el camarero puede enviar a cocina.
    $pdo->exec(
      'CREATE TABLE IF NOT EXISTS `RestMensajes` (
        `Id` int NOT NULL AUTO_INCREMENT,
        `Empresa` varchar(3) NOT NULL,
        `Texto` varchar(200) NOT NULL,
        `Activo` tinyint(1) NOT NULL DEFAULT 1,
        `Tipo` varchar(10) NOT NULL DEFAULT \'mesa\',
        PRIMARY KEY (`Id`),
        KEY `IX_RestMensajes_Empresa` (`Empresa`)
      ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4'
    );
    // «mesa»: mensaje general de la cuenta («marchen segundos»). «producto»: nota de una línea («sin cebolla»).
    // «apartado»: separador del ticket que encabeza los productos de la comanda («ENTRANTES»).
    if (!self::existeColumna($pdo, 'RestMensajes', 'Tipo')) {
      $pdo->exec("ALTER TABLE `RestMensajes` ADD COLUMN `Tipo` varchar(10) NOT NULL DEFAULT 'mesa'");
    }

    // Quién está trabajando ahora con una cuenta. Es una concesión con caducidad: el terminal que
    // edita la renueva cada pocos segundos; si se cae o se cierra, la cuenta queda libre sola.
    $pdo->exec(
      'CREATE TABLE IF NOT EXISTS `RestCuentaBloqueos` (
        `Empresa` varchar(3) NOT NULL,
        `Tipo` varchar(2) NOT NULL,
        `Albaran` int NOT NULL,
        `Sesion` varchar(64) NOT NULL,
        `Puesto` varchar(2) NOT NULL DEFAULT \'\',
        `Usuario` varchar(60) NOT NULL DEFAULT \'\',
        `Latido` datetime NOT NULL,
        PRIMARY KEY (`Empresa`, `Tipo`, `Albaran`)
      ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4'
    );

    $pdo->exec(
      "INSERT IGNORE INTO `RolPermisos` (`Rol`, `Modulo`, `Ver`, `Crear`, `Editar`, `Eliminar`)
       VALUES ('ADMIN', 'restaurante', 1, 1, 1, 1)"
    );

    self::$comprobado = true;
  }

  private static function existeTabla(PDO $pdo, string $tabla): bool
  {
    $stmt = $pdo->prepare(
      'SELECT 1 FROM information_schema.TABLES
       WHERE TABLE_SCHEMA = DATABASE() AND LOWER(TABLE_NAME) = LOWER(:tabla)'
    );
    $stmt->execute(['tabla' => $tabla]);

    return (bool) $stmt->fetchColumn();
  }

  private static function longitudColumna(PDO $pdo, string $tabla, string $columna): int
  {
    $stmt = $pdo->prepare(
      'SELECT CHARACTER_MAXIMUM_LENGTH FROM information_schema.COLUMNS
       WHERE TABLE_SCHEMA = DATABASE() AND LOWER(TABLE_NAME) = LOWER(:tabla)
         AND LOWER(COLUMN_NAME) = LOWER(:columna)'
    );
    $stmt->execute(['tabla' => $tabla, 'columna' => $columna]);

    return (int) $stmt->fetchColumn();
  }

  private static function existeColumna(PDO $pdo, string $tabla, string $columna): bool
  {
    $stmt = $pdo->prepare(
      'SELECT 1 FROM information_schema.COLUMNS
       WHERE TABLE_SCHEMA = DATABASE() AND LOWER(TABLE_NAME) = LOWER(:tabla)
         AND LOWER(COLUMN_NAME) = LOWER(:columna)'
    );
    $stmt->execute(['tabla' => $tabla, 'columna' => $columna]);

    return (bool) $stmt->fetchColumn();
  }
}
