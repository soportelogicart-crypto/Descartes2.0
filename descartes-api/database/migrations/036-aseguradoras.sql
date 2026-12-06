-- 036-aseguradoras: catálogo de empresas aseguradoras de crédito.
-- Tabla nueva y aditiva: no toca datos existentes. Se desactivan (Baja = 1), no se borran, para que
-- los pedidos y albaranes históricos conserven la aseguradora con la que se hicieron.
-- Idempotente. En runtime lo asegura MejorasGestionSchema.

IF OBJECT_ID('dbo.Aseguradoras', 'U') IS NULL
BEGIN
    CREATE TABLE [dbo].[Aseguradoras] (
        [Codigo] NVARCHAR(10) NOT NULL,
        [Nombre] NVARCHAR(80) NOT NULL CONSTRAINT [DF_Aseguradoras_Nombre] DEFAULT '',
        [CIF] NVARCHAR(20) NULL,
        [Direccion] NVARCHAR(100) NULL,
        [CodigoPostal] NVARCHAR(10) NULL,
        [Poblacion] NVARCHAR(60) NULL,
        [Provincia] NVARCHAR(60) NULL,
        [Telefono] NVARCHAR(30) NULL,
        [Email] NVARCHAR(255) NULL,
        [Baja] BIT NOT NULL CONSTRAINT [DF_Aseguradoras_Baja] DEFAULT 0,
        CONSTRAINT [PK_Aseguradoras] PRIMARY KEY ([Codigo])
    );
END
GO

-- Permiso del catálogo (hijo de `clientes`). Roles con `clientes` ya lo heredan vía MODULO_PADRE si no hay fila propia.
IF NOT EXISTS (SELECT 1 FROM [dbo].[Roles] WHERE [Codigo] = 'ADMIN')
    INSERT INTO [dbo].[Roles] ([Codigo], [Nombre], [Baja]) VALUES ('ADMIN', 'Administrador', 0);
GO

INSERT INTO [dbo].[RolPermisos] ([Rol], [Modulo], [Ver], [Crear], [Editar], [Eliminar])
SELECT 'ADMIN', N'aseguradoras', 1, 1, 1, 1
WHERE NOT EXISTS (
    SELECT 1 FROM [dbo].[RolPermisos] rp
    WHERE rp.[Rol] = 'ADMIN' AND rp.[Modulo] = N'aseguradoras'
);
GO

-- ========== MySQL (local / hosting / esquema unificado MySQL) ==========
-- CREATE TABLE IF NOT EXISTS `Aseguradoras` (
--   `Codigo` VARCHAR(10) NOT NULL,
--   `Nombre` VARCHAR(80) NOT NULL DEFAULT '',
--   `CIF` VARCHAR(20) NULL,
--   `Direccion` VARCHAR(100) NULL,
--   `CodigoPostal` VARCHAR(10) NULL,
--   `Poblacion` VARCHAR(60) NULL,
--   `Provincia` VARCHAR(60) NULL,
--   `Telefono` VARCHAR(30) NULL,
--   `Email` VARCHAR(255) NULL,
--   `Baja` TINYINT NOT NULL DEFAULT 0,
--   PRIMARY KEY (`Codigo`)
-- );
