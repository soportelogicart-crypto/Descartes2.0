-- 041-sii-declara-tienda: interruptor «Declara SII» por tienda (Empresas_Ges). Por defecto apagado:
-- solo las tiendas que declaran el SII ven el menu y pueden generar el XML. Idempotente (SQL Server).

IF OBJECT_ID('dbo.Empresas_Ges', 'U') IS NOT NULL
    AND COL_LENGTH('dbo.Empresas_Ges', 'DeclaraSii') IS NULL
BEGIN
    ALTER TABLE [dbo].[Empresas_Ges] ADD [DeclaraSii] bit NULL;
END
GO
