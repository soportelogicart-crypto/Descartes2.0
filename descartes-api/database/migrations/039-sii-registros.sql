-- 039-sii-registros: registro de facturas preparadas para el SII (Suministro Inmediato de Informacion).
-- Tabla nueva y aditiva: no toca datos existentes. Una fila por factura y tipo de comunicacion; la clave
-- primaria impide duplicados. Estados previstos: pendiente, generado, enviado, aceptado, rechazado,
-- con errores. Por ahora la aplicacion solo genera y valida el XML (pendiente / generado): NO envia nada
-- a la AEAT, asi que 'enviado', 'aceptado' y 'rechazado' no se usan todavia.
-- Idempotente. En runtime lo asegura MejorasGestionSchema.

IF OBJECT_ID('dbo.SiiRegistros', 'U') IS NULL
BEGIN
    CREATE TABLE [dbo].[SiiRegistros] (
        [Empresa] NVARCHAR(10) NOT NULL,
        [FacturaTipo] NVARCHAR(1) NOT NULL,
        [Factura] INT NOT NULL,
        [TipoComunicacion] NVARCHAR(2) NOT NULL CONSTRAINT [DF_SiiRegistros_Tipo] DEFAULT 'A0',
        [Estado] NVARCHAR(20) NOT NULL CONSTRAINT [DF_SiiRegistros_Estado] DEFAULT 'pendiente',
        [Ejercicio] INT NOT NULL CONSTRAINT [DF_SiiRegistros_Ejercicio] DEFAULT 0,
        [Periodo] NVARCHAR(2) NOT NULL CONSTRAINT [DF_SiiRegistros_Periodo] DEFAULT '',
        [NumSerieFactura] NVARCHAR(60) NOT NULL CONSTRAINT [DF_SiiRegistros_Num] DEFAULT '',
        [FechaFactura] DATETIME NULL,
        [NifEmisor] NVARCHAR(20) NULL,
        [NifContraparte] NVARCHAR(20) NULL,
        [ImporteTotal] DECIMAL(14,2) NOT NULL CONSTRAINT [DF_SiiRegistros_Importe] DEFAULT 0,
        [Xml] NVARCHAR(MAX) NULL,
        [Huella] NVARCHAR(64) NULL,
        [Respuesta] NVARCHAR(MAX) NULL,
        [Usuario] NVARCHAR(30) NULL,
        [FechaGeneracion] DATETIME NULL,
        [FechaAlta] DATETIME NULL,
        CONSTRAINT [PK_SiiRegistros] PRIMARY KEY ([Empresa], [FacturaTipo], [Factura], [TipoComunicacion])
    );
END
GO

-- Permiso de la pantalla (hijo de `facturacion`). Roles con `facturacion` lo heredan si no hay fila propia.
IF NOT EXISTS (SELECT 1 FROM [dbo].[Roles] WHERE [Codigo] = 'ADMIN')
    INSERT INTO [dbo].[Roles] ([Codigo], [Nombre], [Baja]) VALUES ('ADMIN', 'Administrador', 0);
GO

INSERT INTO [dbo].[RolPermisos] ([Rol], [Modulo], [Ver], [Crear], [Editar], [Eliminar])
SELECT 'ADMIN', N'facturacion-sii', 1, 1, 1, 1
WHERE NOT EXISTS (
    SELECT 1 FROM [dbo].[RolPermisos] rp
    WHERE rp.[Rol] = 'ADMIN' AND rp.[Modulo] = N'facturacion-sii'
);
GO

-- ========== MySQL (local / hosting / esquema unificado MySQL) ==========
-- CREATE TABLE IF NOT EXISTS `SiiRegistros` (
--   `Empresa` VARCHAR(10) NOT NULL,
--   `FacturaTipo` VARCHAR(1) NOT NULL,
--   `Factura` INT NOT NULL,
--   `TipoComunicacion` VARCHAR(2) NOT NULL DEFAULT 'A0',
--   `Estado` VARCHAR(20) NOT NULL DEFAULT 'pendiente',
--   `Ejercicio` INT NOT NULL DEFAULT 0,
--   `Periodo` VARCHAR(2) NOT NULL DEFAULT '',
--   `NumSerieFactura` VARCHAR(60) NOT NULL DEFAULT '',
--   `FechaFactura` DATETIME NULL,
--   `NifEmisor` VARCHAR(20) NULL,
--   `NifContraparte` VARCHAR(20) NULL,
--   `ImporteTotal` DECIMAL(14,2) NOT NULL DEFAULT 0,
--   `Xml` LONGTEXT NULL,
--   `Huella` VARCHAR(64) NULL,
--   `Respuesta` LONGTEXT NULL,
--   `Usuario` VARCHAR(30) NULL,
--   `FechaGeneracion` DATETIME NULL,
--   `FechaAlta` DATETIME NULL,
--   PRIMARY KEY (`Empresa`, `FacturaTipo`, `Factura`, `TipoComunicacion`)
-- );
