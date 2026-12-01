-- 031-albaranes-fecha-factura: fecha de la factura en el albarán.
-- Las estadísticas de ventas (ABC, detalle, clientes, IVA por albaranes) usan esta fecha
-- cuando el albarán está facturado; si está vacía, usan la fecha del albarán.
-- Idempotente. En runtime tambien lo asegura MejorasGestionSchema.

IF OBJECT_ID('dbo.AlbaranesVentasCab', 'U') IS NOT NULL
    AND COL_LENGTH('dbo.AlbaranesVentasCab', 'FechaFactura') IS NULL
BEGIN
    ALTER TABLE [dbo].[AlbaranesVentasCab] ADD [FechaFactura] datetime NULL;
END
GO

-- Histórico: fecha de la factura de los albaranes ya facturados.
UPDATE c SET c.[FechaFactura] = f.[Fecha]
FROM [dbo].[AlbaranesVentasCab] c
INNER JOIN [dbo].[Facturas] f
    ON f.[Empresa] = c.[EmpresaFacturacion]
   AND f.[FacturaTipo] = c.[FacturaTipo]
   AND f.[Factura] = c.[Factura]
WHERE ISNULL(c.[Factura], 0) > 0 AND c.[FechaFactura] IS NULL
  AND RTRIM(ISNULL(c.[FacturaTipo], '')) <> 'T'; -- los tickets (T) siguen por su fecha
GO

-- ========== MySQL (local / hosting / esquema unificado MySQL) ==========
-- ALTER TABLE `AlbaranesVentasCab` ADD COLUMN `FechaFactura` DATETIME NULL;
-- UPDATE AlbaranesVentasCab c
--   INNER JOIN Facturas f
--     ON f.Empresa = c.EmpresaFacturacion AND f.FacturaTipo = c.FacturaTipo AND f.Factura = c.Factura
--   SET c.FechaFactura = f.Fecha
--   WHERE IFNULL(c.Factura, 0) > 0 AND c.FechaFactura IS NULL
--     AND RTRIM(IFNULL(c.FacturaTipo, '')) <> 'T';
