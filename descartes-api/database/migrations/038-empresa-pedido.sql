-- 038-empresa-pedido: empresa creadora del pedido de origen de un albarán de venta.
-- Un pedido creado por la empresa A puede servirse con un albarán emitido por la empresa B: el albarán
-- guarda su propia empresa (Empresa, emisora) y aquí la del pedido. NULL (histórico) = la misma empresa
-- del albarán. Aditivo e idempotente. En runtime lo asegura MejorasGestionSchema.

IF COL_LENGTH('dbo.AlbaranesVentasCab', 'EmpresaPedido') IS NULL
    ALTER TABLE [dbo].[AlbaranesVentasCab] ADD [EmpresaPedido] NVARCHAR(3) NULL;
GO

-- ========== MySQL (local / hosting / esquema unificado MySQL) ==========
-- ALTER TABLE `AlbaranesVentasCab` ADD COLUMN `EmpresaPedido` VARCHAR(3) NULL;