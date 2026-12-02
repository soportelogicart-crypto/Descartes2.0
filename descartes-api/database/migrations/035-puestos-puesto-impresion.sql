-- 035-puestos-puesto-impresion: puesto físico por cuyas impresoras sale lo que se imprime desde este puesto.
-- Un móvil o un equipo en la nube no tiene impresoras: en su ficha de puesto se indica el puesto con
-- Electron cuyas impresoras debe usar. El ticket se deja en la cola de ese puesto (migración 033).
-- Vacío = imprime en las impresoras de su propio puesto. Idempotente. En runtime lo asegura MejorasGestionSchema.

IF OBJECT_ID('dbo.Puestos', 'U') IS NOT NULL
    AND COL_LENGTH('dbo.Puestos', 'PuestoImpresion') IS NULL
BEGIN
    ALTER TABLE [dbo].[Puestos] ADD [PuestoImpresion] nvarchar(10) NULL;
END
GO

-- ========== MySQL (local / hosting / esquema unificado MySQL) ==========
-- ALTER TABLE `Puestos` ADD COLUMN `PuestoImpresion` VARCHAR(10) NULL;
