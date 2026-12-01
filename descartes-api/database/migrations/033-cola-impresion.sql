-- Cola de impresión de tickets por puesto (SQL Server).
-- El móvil / la nube deja el ticket aquí y el Electron del puesto asignado lo imprime.
-- Idempotente. La API también la crea al primer uso si el usuario tiene permiso de DDL.
SET NOCOUNT ON;

IF OBJECT_ID('dbo.ColaImpresion', 'U') IS NULL
BEGIN
    CREATE TABLE [dbo].[ColaImpresion] (
        [Id]         int IDENTITY(1,1) NOT NULL PRIMARY KEY,
        [Puesto]     varchar(10)  NOT NULL,
        [Impresora]  nvarchar(100) NOT NULL DEFAULT '',
        [Tipo]       varchar(20)  NOT NULL DEFAULT 'ticket',
        [Texto]      nvarchar(max) NOT NULL,
        [AbrirCajon] bit          NOT NULL DEFAULT 0,
        [Cortar]     bit          NOT NULL DEFAULT 1,
        [Ancho]      smallint     NOT NULL DEFAULT 56,
        [Estado]     varchar(10)  NOT NULL DEFAULT 'pendiente',
        [Intentos]   tinyint      NOT NULL DEFAULT 0,
        [Error]      nvarchar(255) NULL,
        [Creado]     datetime     NOT NULL,
        [Reclamado]  datetime     NULL,
        [Impreso]    datetime     NULL
    );
    CREATE INDEX [IX_ColaImpresion_Puesto] ON [dbo].[ColaImpresion] ([Puesto], [Estado]);
END;

-- MySQL (la API la crea sola; solo por referencia):
-- CREATE TABLE IF NOT EXISTS `ColaImpresion` (
--   `Id` int NOT NULL AUTO_INCREMENT, `Puesto` varchar(10) NOT NULL, `Impresora` varchar(100) NOT NULL DEFAULT '',
--   `Tipo` varchar(20) NOT NULL DEFAULT 'ticket', `Texto` mediumtext NOT NULL, `AbrirCajon` tinyint(1) NOT NULL DEFAULT 0,
--   `Cortar` tinyint(1) NOT NULL DEFAULT 1, `Ancho` smallint NOT NULL DEFAULT 56, `Estado` varchar(10) NOT NULL DEFAULT 'pendiente',
--   `Intentos` tinyint NOT NULL DEFAULT 0, `Error` varchar(255) NULL, `Creado` datetime NOT NULL, `Reclamado` datetime NULL,
--   `Impreso` datetime NULL, PRIMARY KEY (`Id`), KEY `IX_ColaImpresion_Puesto` (`Puesto`, `Estado`)
-- ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
