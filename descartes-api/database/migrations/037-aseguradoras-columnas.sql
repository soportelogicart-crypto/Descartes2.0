-- 037-aseguradoras-columnas: aseguradora por defecto de la tienda, aseguradora del cliente y aseguradora
-- grabada en cada pedido y albarán de cliente. Todas opcionales (NULL = sin aseguradora): aditivo y
-- compatible con los datos históricos, que quedan sin aseguradora. Idempotente.
-- En runtime lo asegura MejorasGestionSchema.

IF COL_LENGTH('dbo.Empresas_Ges', 'AseguradoraCodigo') IS NULL
    ALTER TABLE [dbo].[Empresas_Ges] ADD [AseguradoraCodigo] NVARCHAR(10) NULL;
GO

IF COL_LENGTH('dbo.Clientes', 'AseguradoraCodigo') IS NULL
    ALTER TABLE [dbo].[Clientes] ADD [AseguradoraCodigo] NVARCHAR(10) NULL;
GO

IF COL_LENGTH('dbo.PedidosClientes', 'AseguradoraCodigo') IS NULL
    ALTER TABLE [dbo].[PedidosClientes] ADD [AseguradoraCodigo] NVARCHAR(10) NULL;
GO

IF COL_LENGTH('dbo.AlbaranesVentasCab', 'AseguradoraCodigo') IS NULL
    ALTER TABLE [dbo].[AlbaranesVentasCab] ADD [AseguradoraCodigo] NVARCHAR(10) NULL;
GO

-- ========== MySQL (local / hosting / esquema unificado MySQL) ==========
-- ALTER TABLE `Empresas_Ges` ADD COLUMN `AseguradoraCodigo` VARCHAR(10) NULL;
-- ALTER TABLE `Clientes` ADD COLUMN `AseguradoraCodigo` VARCHAR(10) NULL;
-- ALTER TABLE `PedidosClientes` ADD COLUMN `AseguradoraCodigo` VARCHAR(10) NULL;
-- ALTER TABLE `AlbaranesVentasCab` ADD COLUMN `AseguradoraCodigo` VARCHAR(10) NULL;
