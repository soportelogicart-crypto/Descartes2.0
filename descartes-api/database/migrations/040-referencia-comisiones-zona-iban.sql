-- 040-referencia-comisiones-zona-iban: comisiones en cliente, albaran y factura, marca de etiqueta del
-- pedido, zona de la linea de albaran y cuenta (IBAN) de la empresa para la factura electronica.
-- Las comisiones del pedido ya las crea 029; aqui se repiten con el mismo guard. Idempotente (SQL Server).

IF OBJECT_ID('dbo.PedidosClientes', 'U') IS NOT NULL
    AND COL_LENGTH('dbo.PedidosClientes', 'ProveedorComision') IS NULL
BEGIN
    ALTER TABLE [dbo].[PedidosClientes] ADD [ProveedorComision] nvarchar(15) NULL;
END
GO

IF OBJECT_ID('dbo.PedidosClientes', 'U') IS NOT NULL
    AND COL_LENGTH('dbo.PedidosClientes', 'ImporteComisionProveedor') IS NULL
BEGIN
    ALTER TABLE [dbo].[PedidosClientes] ADD [ImporteComisionProveedor] decimal(18, 2) NULL;
END
GO

IF OBJECT_ID('dbo.PedidosClientes', 'U') IS NOT NULL
    AND COL_LENGTH('dbo.PedidosClientes', 'TrabajadorComision1') IS NULL
BEGIN
    ALTER TABLE [dbo].[PedidosClientes] ADD [TrabajadorComision1] nvarchar(4) NULL;
END
GO

IF OBJECT_ID('dbo.PedidosClientes', 'U') IS NOT NULL
    AND COL_LENGTH('dbo.PedidosClientes', 'PjeComision1') IS NULL
BEGIN
    ALTER TABLE [dbo].[PedidosClientes] ADD [PjeComision1] decimal(9, 4) NULL;
END
GO

IF OBJECT_ID('dbo.PedidosClientes', 'U') IS NOT NULL
    AND COL_LENGTH('dbo.PedidosClientes', 'TrabajadorComision2') IS NULL
BEGIN
    ALTER TABLE [dbo].[PedidosClientes] ADD [TrabajadorComision2] nvarchar(4) NULL;
END
GO

IF OBJECT_ID('dbo.PedidosClientes', 'U') IS NOT NULL
    AND COL_LENGTH('dbo.PedidosClientes', 'PjeComision2') IS NULL
BEGIN
    ALTER TABLE [dbo].[PedidosClientes] ADD [PjeComision2] decimal(9, 4) NULL;
END
GO

IF OBJECT_ID('dbo.Clientes', 'U') IS NOT NULL
    AND COL_LENGTH('dbo.Clientes', 'TrabajadorComision1') IS NULL
BEGIN
    ALTER TABLE [dbo].[Clientes] ADD [TrabajadorComision1] nvarchar(4) NULL;
END
GO

IF OBJECT_ID('dbo.Clientes', 'U') IS NOT NULL
    AND COL_LENGTH('dbo.Clientes', 'PjeComision1') IS NULL
BEGIN
    ALTER TABLE [dbo].[Clientes] ADD [PjeComision1] decimal(9, 4) NULL;
END
GO

IF OBJECT_ID('dbo.Clientes', 'U') IS NOT NULL
    AND COL_LENGTH('dbo.Clientes', 'TrabajadorComision2') IS NULL
BEGIN
    ALTER TABLE [dbo].[Clientes] ADD [TrabajadorComision2] nvarchar(4) NULL;
END
GO

IF OBJECT_ID('dbo.Clientes', 'U') IS NOT NULL
    AND COL_LENGTH('dbo.Clientes', 'PjeComision2') IS NULL
BEGIN
    ALTER TABLE [dbo].[Clientes] ADD [PjeComision2] decimal(9, 4) NULL;
END
GO

IF OBJECT_ID('dbo.AlbaranesVentasCab', 'U') IS NOT NULL
    AND COL_LENGTH('dbo.AlbaranesVentasCab', 'ProveedorComision') IS NULL
BEGIN
    ALTER TABLE [dbo].[AlbaranesVentasCab] ADD [ProveedorComision] nvarchar(15) NULL;
END
GO

IF OBJECT_ID('dbo.AlbaranesVentasCab', 'U') IS NOT NULL
    AND COL_LENGTH('dbo.AlbaranesVentasCab', 'ImporteComisionProveedor') IS NULL
BEGIN
    ALTER TABLE [dbo].[AlbaranesVentasCab] ADD [ImporteComisionProveedor] decimal(18, 2) NULL;
END
GO

IF OBJECT_ID('dbo.AlbaranesVentasCab', 'U') IS NOT NULL
    AND COL_LENGTH('dbo.AlbaranesVentasCab', 'TrabajadorComision1') IS NULL
BEGIN
    ALTER TABLE [dbo].[AlbaranesVentasCab] ADD [TrabajadorComision1] nvarchar(4) NULL;
END
GO

IF OBJECT_ID('dbo.AlbaranesVentasCab', 'U') IS NOT NULL
    AND COL_LENGTH('dbo.AlbaranesVentasCab', 'PjeComision1') IS NULL
BEGIN
    ALTER TABLE [dbo].[AlbaranesVentasCab] ADD [PjeComision1] decimal(9, 4) NULL;
END
GO

IF OBJECT_ID('dbo.AlbaranesVentasCab', 'U') IS NOT NULL
    AND COL_LENGTH('dbo.AlbaranesVentasCab', 'TrabajadorComision2') IS NULL
BEGIN
    ALTER TABLE [dbo].[AlbaranesVentasCab] ADD [TrabajadorComision2] nvarchar(4) NULL;
END
GO

IF OBJECT_ID('dbo.AlbaranesVentasCab', 'U') IS NOT NULL
    AND COL_LENGTH('dbo.AlbaranesVentasCab', 'PjeComision2') IS NULL
BEGIN
    ALTER TABLE [dbo].[AlbaranesVentasCab] ADD [PjeComision2] decimal(9, 4) NULL;
END
GO

IF OBJECT_ID('dbo.Facturas', 'U') IS NOT NULL
    AND COL_LENGTH('dbo.Facturas', 'ProveedorComision') IS NULL
BEGIN
    ALTER TABLE [dbo].[Facturas] ADD [ProveedorComision] nvarchar(15) NULL;
END
GO

IF OBJECT_ID('dbo.Facturas', 'U') IS NOT NULL
    AND COL_LENGTH('dbo.Facturas', 'ImporteComisionProveedor') IS NULL
BEGIN
    ALTER TABLE [dbo].[Facturas] ADD [ImporteComisionProveedor] decimal(18, 2) NULL;
END
GO

IF OBJECT_ID('dbo.Facturas', 'U') IS NOT NULL
    AND COL_LENGTH('dbo.Facturas', 'TrabajadorComision1') IS NULL
BEGIN
    ALTER TABLE [dbo].[Facturas] ADD [TrabajadorComision1] nvarchar(4) NULL;
END
GO

IF OBJECT_ID('dbo.Facturas', 'U') IS NOT NULL
    AND COL_LENGTH('dbo.Facturas', 'PjeComision1') IS NULL
BEGIN
    ALTER TABLE [dbo].[Facturas] ADD [PjeComision1] decimal(9, 4) NULL;
END
GO

IF OBJECT_ID('dbo.Facturas', 'U') IS NOT NULL
    AND COL_LENGTH('dbo.Facturas', 'TrabajadorComision2') IS NULL
BEGIN
    ALTER TABLE [dbo].[Facturas] ADD [TrabajadorComision2] nvarchar(4) NULL;
END
GO

IF OBJECT_ID('dbo.Facturas', 'U') IS NOT NULL
    AND COL_LENGTH('dbo.Facturas', 'PjeComision2') IS NULL
BEGIN
    ALTER TABLE [dbo].[Facturas] ADD [PjeComision2] decimal(9, 4) NULL;
END
GO

IF OBJECT_ID('dbo.PedidosClientes', 'U') IS NOT NULL
    AND COL_LENGTH('dbo.PedidosClientes', 'MarcaEtiqueta') IS NULL
BEGIN
    ALTER TABLE [dbo].[PedidosClientes] ADD [MarcaEtiqueta] nvarchar(40) NULL;
END
GO

IF OBJECT_ID('dbo.AlbaranesVentasLin', 'U') IS NOT NULL
    AND COL_LENGTH('dbo.AlbaranesVentasLin', 'Zona') IS NULL
BEGIN
    ALTER TABLE [dbo].[AlbaranesVentasLin] ADD [Zona] nvarchar(12) NULL;
END
GO

IF OBJECT_ID('dbo.Empresas_Ges', 'U') IS NOT NULL
    AND COL_LENGTH('dbo.Empresas_Ges', 'IbanFacturae') IS NULL
BEGIN
    ALTER TABLE [dbo].[Empresas_Ges] ADD [IbanFacturae] nvarchar(34) NULL;
END
GO

INSERT INTO [dbo].[RolPermisos] ([Rol], [Modulo], [Ver], [Crear], [Editar], [Eliminar])
SELECT rp.[Rol], N'listados-comisiones-albaranes', rp.[Ver], rp.[Crear], rp.[Editar], rp.[Eliminar]
FROM [dbo].[RolPermisos] rp
WHERE rp.[Modulo] = N'listados-detalle-ventas'
  AND NOT EXISTS (
    SELECT 1 FROM [dbo].[RolPermisos] x
    WHERE x.[Rol] = rp.[Rol] AND x.[Modulo] = N'listados-comisiones-albaranes'
  );
GO

INSERT INTO [dbo].[RolPermisos] ([Rol], [Modulo], [Ver], [Crear], [Editar], [Eliminar])
SELECT rp.[Rol], N'listados-pendientes-entrega', rp.[Ver], rp.[Crear], rp.[Editar], rp.[Eliminar]
FROM [dbo].[RolPermisos] rp
WHERE rp.[Modulo] = N'listados-detalle-ventas'
  AND NOT EXISTS (
    SELECT 1 FROM [dbo].[RolPermisos] x
    WHERE x.[Rol] = rp.[Rol] AND x.[Modulo] = N'listados-pendientes-entrega'
  );
GO

-- MySQL: las crea MejorasGestionSchema::asegurar al arrancar la API.
