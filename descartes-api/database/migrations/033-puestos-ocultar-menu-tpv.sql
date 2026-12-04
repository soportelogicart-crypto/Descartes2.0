-- 033-puestos-ocultar-menu-tpv: parámetro de puesto «Ocultar menú en el TPV».
-- Con el parámetro activo, el TPV de tienda y el restaurante (mapa y cuenta) se muestran
-- sin el menú lateral ni la barra de pestañas, y la cabecera ofrece «Salir» para volver
-- a pedir usuario y contraseña. Idempotente. En runtime lo asegura MejorasGestionSchema.

IF OBJECT_ID('dbo.Puestos', 'U') IS NOT NULL
    AND COL_LENGTH('dbo.Puestos', 'OcultarMenuTpv') IS NULL
BEGIN
    ALTER TABLE [dbo].[Puestos] ADD [OcultarMenuTpv] bit NULL CONSTRAINT [DF_Puestos_OcultarMenuTpv] DEFAULT 0;
END
GO

-- ========== MySQL (local / hosting / esquema unificado MySQL) ==========
-- ALTER TABLE `Puestos` ADD COLUMN `OcultarMenuTpv` TINYINT NULL DEFAULT 0;
