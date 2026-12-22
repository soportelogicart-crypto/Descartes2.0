-- 042-articulos-pvp-historico (MySQL / MariaDB): se lanza una vez por base, por ejemplo desde phpMyAdmin.
-- Se puede repetir sin duplicar datos. Equivale a database/migrations/042-articulos-pvp-historico.sql.

-- 1. Tabla (la API tambien la crea sola si falta)
CREATE TABLE IF NOT EXISTS `ArticulosPvpHistorico` (
  `Id` int NOT NULL AUTO_INCREMENT,
  `Articulo` varchar(18) NOT NULL,
  `Tarifa` smallint NOT NULL,
  `PvpAnterior` decimal(18,4) NOT NULL,
  `PvpNuevo` decimal(18,4) NOT NULL,
  `Fecha` datetime NOT NULL,
  `Usuario` varchar(20) NULL,
  `Origen` varchar(10) NOT NULL,
  PRIMARY KEY (`Id`),
  KEY `IX_ArticulosPvpHistorico_Articulo` (`Articulo`, `Tarifa`, `Id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 2. PVP anterior aproximado: el ultimo PrecioTarifa vendido distinto del PVP actual.
--    Solo articulos sin historico, para no tapar cambios ya registrados.
INSERT INTO `ArticulosPvpHistorico` (`Articulo`, `Tarifa`, `PvpAnterior`, `PvpNuevo`, `Fecha`, `Usuario`, `Origen`)
SELECT x.`Codigo`, 1, ROUND(x.`PrecioTarifa`, 4), ROUND(x.`PrecioVen1`, 4), x.`Fecha`, NULL, 'VENTAS'
FROM (
  SELECT a.`Codigo`, l.`PrecioTarifa`, a.`PrecioVen1`, c.`Fecha`,
         ROW_NUMBER() OVER (PARTITION BY a.`Codigo` ORDER BY c.`Fecha` DESC, l.`NroLin` DESC) AS `Orden`
  FROM `AlbaranesVentasLin` l
  INNER JOIN `Articulos` a ON a.`Codigo` = l.`Articulo`
  INNER JOIN `AlbaranesVentasCab` c
    ON c.`Empresa` = l.`Empresa` AND c.`Tipo` = l.`Tipo` AND c.`Albaran` = l.`Albaran`
  WHERE l.`Cantidad` > 0 AND l.`PrecioTarifa` > 0 AND a.`PrecioVen1` > 0 AND c.`Fecha` IS NOT NULL
    AND ABS(l.`PrecioTarifa` - a.`PrecioVen1`) >= 0.005
) x
WHERE x.`Orden` = 1
  AND NOT EXISTS (
    SELECT 1 FROM `ArticulosPvpHistorico` h
    WHERE h.`Tarifa` = 1
      AND CONVERT(h.`Articulo` USING utf8mb4) COLLATE utf8mb4_unicode_ci
        = CONVERT(x.`Codigo` USING utf8mb4) COLLATE utf8mb4_unicode_ci
  );

-- 3. Indice para leer las dos ultimas compras sin recorrer todas las lineas.
--    Si responde "Duplicate key name", ya estaba creado y no hay que hacer nada.
ALTER TABLE `AlbaranesComprasLin` ADD INDEX `IX_AlbaranesComprasLin_Articulo` (`Articulo`(18));
