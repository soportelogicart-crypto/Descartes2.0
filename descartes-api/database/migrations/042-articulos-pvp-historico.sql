-- 042-articulos-pvp-historico: guarda cada cambio de PVP y prepara el "PVP anterior" de los buscadores.
-- Idempotente (SQL Server). La version MySQL esta en database/schema/mysql/042-articulos-pvp-historico.sql.
-- La tabla tambien la crea la API sola; los pasos 2 y 3 hay que lanzarlos una vez por base.

-- 1. Tabla
IF OBJECT_ID('dbo.ArticulosPvpHistorico', 'U') IS NULL
BEGIN
    CREATE TABLE [dbo].[ArticulosPvpHistorico] (
        [Id] INT IDENTITY(1,1) NOT NULL,
        [Articulo] NVARCHAR(18) NOT NULL,
        [Tarifa] SMALLINT NOT NULL,
        [PvpAnterior] DECIMAL(18,4) NOT NULL,
        [PvpNuevo] DECIMAL(18,4) NOT NULL,
        [Fecha] DATETIME NOT NULL,
        [Usuario] NVARCHAR(20) NULL,
        [Origen] NVARCHAR(10) NOT NULL,
        CONSTRAINT [PK_ArticulosPvpHistorico] PRIMARY KEY ([Id])
    );
    CREATE INDEX [IX_ArticulosPvpHistorico_Articulo]
        ON [dbo].[ArticulosPvpHistorico] ([Articulo], [Tarifa], [Id]);
END
GO

-- 2. PVP anterior aproximado: el ultimo PrecioTarifa vendido distinto del PVP actual.
--    Solo articulos sin historico, para no tapar cambios ya registrados.
INSERT INTO [dbo].[ArticulosPvpHistorico] ([Articulo], [Tarifa], [PvpAnterior], [PvpNuevo], [Fecha], [Usuario], [Origen])
SELECT x.[Codigo], 1, ROUND(x.[PrecioTarifa], 4), ROUND(x.[PrecioVen1], 4), x.[Fecha], NULL, 'VENTAS'
FROM (
    SELECT a.[Codigo], l.[PrecioTarifa], a.[PrecioVen1], c.[Fecha],
           ROW_NUMBER() OVER (PARTITION BY a.[Codigo] ORDER BY c.[Fecha] DESC, l.[NroLin] DESC) AS [Orden]
    FROM [dbo].[AlbaranesVentasLin] l
    INNER JOIN [dbo].[Articulos] a ON a.[Codigo] = l.[Articulo]
    INNER JOIN [dbo].[AlbaranesVentasCab] c
        ON c.[Empresa] = l.[Empresa] AND c.[Tipo] = l.[Tipo] AND c.[Albaran] = l.[Albaran]
    WHERE l.[Cantidad] > 0 AND l.[PrecioTarifa] > 0 AND a.[PrecioVen1] > 0 AND c.[Fecha] IS NOT NULL
      AND ABS(l.[PrecioTarifa] - a.[PrecioVen1]) >= 0.005
) x
WHERE x.[Orden] = 1
  AND NOT EXISTS (
    SELECT 1 FROM [dbo].[ArticulosPvpHistorico] h
    WHERE h.[Tarifa] = 1 AND h.[Articulo] = x.[Codigo] COLLATE DATABASE_DEFAULT
  );
GO

-- 3. Indice para leer las dos ultimas compras sin recorrer todas las lineas.
IF NOT EXISTS (
    SELECT 1 FROM sys.indexes
    WHERE [name] = 'IX_AlbaranesComprasLin_Articulo' AND [object_id] = OBJECT_ID('dbo.AlbaranesComprasLin')
)
    CREATE INDEX [IX_AlbaranesComprasLin_Articulo] ON [dbo].[AlbaranesComprasLin] ([Articulo]);
GO
