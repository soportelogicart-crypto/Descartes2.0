<?php

declare(strict_types=1);

namespace Descartes\Api\Services\Instalacion;

use PDO;

/**
 * Columnas de las mejoras de gestión. Idempotente en MySQL y SQL Server.
 */
final class MejorasGestionSchema
{
  private static bool $comprobado = false;

  public static function asegurar(PDO $pdo): void
  {
    if (self::$comprobado) {
      return;
    }
    $driver = (string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
    $marca = self::archivoMarca($pdo, $driver);
    if ($marca !== null && is_file($marca)) {
      self::$comprobado = true;
      return;
    }
    $columnas = [
      ['Clientes', 'EmailAlbaranes', 'VARCHAR(1000) NULL', 'NVARCHAR(1000) NULL'],
      // Aseguradora de crédito (migración 036): por defecto de la tienda, propia del cliente y la
      // que queda grabada en cada pedido y albarán. Todas opcionales: vacío = sin aseguradora.
      ['Empresas_Ges', 'AseguradoraCodigo', 'VARCHAR(10) NULL', 'NVARCHAR(10) NULL'],
      ['Clientes', 'AseguradoraCodigo', 'VARCHAR(10) NULL', 'NVARCHAR(10) NULL'],
      ['PedidosClientes', 'AseguradoraCodigo', 'VARCHAR(10) NULL', 'NVARCHAR(10) NULL'],
      ['AlbaranesVentasCab', 'AseguradoraCodigo', 'VARCHAR(10) NULL', 'NVARCHAR(10) NULL'],
      // Empresa creadora del pedido de origen (migración 038). NULL = la misma empresa del albarán.
      ['AlbaranesVentasCab', 'EmpresaPedido', 'VARCHAR(3) NULL', 'NVARCHAR(3) NULL'],
      // Idioma de albaranes y facturas del cliente: 0 español, 1 francés, 2 inglés; NULL = según país.
      ['Clientes', 'Idioma', 'TINYINT NULL', 'TINYINT NULL'],
      // Comisiones (migraciones 029 y 040). Los mismos seis campos en cliente (valores por defecto),
      // pedido, albaran y factura: cada documento guarda su copia y se puede cambiar sin tocar los demas.
      // Proveedor = importe fijo; trabajadores 1 y 2 = porcentaje.
      ['PedidosClientes', 'ProveedorComision', 'VARCHAR(15) NULL', 'NVARCHAR(15) NULL'],
      ['PedidosClientes', 'ImporteComisionProveedor', 'DECIMAL(18,2) NULL', 'DECIMAL(18,2) NULL'],
      ['PedidosClientes', 'TrabajadorComision1', 'VARCHAR(4) NULL', 'NVARCHAR(4) NULL'],
      ['PedidosClientes', 'PjeComision1', 'DECIMAL(9,4) NULL', 'DECIMAL(9,4) NULL'],
      ['PedidosClientes', 'TrabajadorComision2', 'VARCHAR(4) NULL', 'NVARCHAR(4) NULL'],
      ['PedidosClientes', 'PjeComision2', 'DECIMAL(9,4) NULL', 'DECIMAL(9,4) NULL'],
      ['Clientes', 'TrabajadorComision1', 'VARCHAR(4) NULL', 'NVARCHAR(4) NULL'],
      ['Clientes', 'PjeComision1', 'DECIMAL(9,4) NULL', 'DECIMAL(9,4) NULL'],
      ['Clientes', 'TrabajadorComision2', 'VARCHAR(4) NULL', 'NVARCHAR(4) NULL'],
      ['Clientes', 'PjeComision2', 'DECIMAL(9,4) NULL', 'DECIMAL(9,4) NULL'],
      ['AlbaranesVentasCab', 'ProveedorComision', 'VARCHAR(15) NULL', 'NVARCHAR(15) NULL'],
      ['AlbaranesVentasCab', 'ImporteComisionProveedor', 'DECIMAL(18,2) NULL', 'DECIMAL(18,2) NULL'],
      ['AlbaranesVentasCab', 'TrabajadorComision1', 'VARCHAR(4) NULL', 'NVARCHAR(4) NULL'],
      ['AlbaranesVentasCab', 'PjeComision1', 'DECIMAL(9,4) NULL', 'DECIMAL(9,4) NULL'],
      ['AlbaranesVentasCab', 'TrabajadorComision2', 'VARCHAR(4) NULL', 'NVARCHAR(4) NULL'],
      ['AlbaranesVentasCab', 'PjeComision2', 'DECIMAL(9,4) NULL', 'DECIMAL(9,4) NULL'],
      ['Facturas', 'ProveedorComision', 'VARCHAR(15) NULL', 'NVARCHAR(15) NULL'],
      ['Facturas', 'ImporteComisionProveedor', 'DECIMAL(18,2) NULL', 'DECIMAL(18,2) NULL'],
      ['Facturas', 'TrabajadorComision1', 'VARCHAR(4) NULL', 'NVARCHAR(4) NULL'],
      ['Facturas', 'PjeComision1', 'DECIMAL(9,4) NULL', 'DECIMAL(9,4) NULL'],
      ['Facturas', 'TrabajadorComision2', 'VARCHAR(4) NULL', 'NVARCHAR(4) NULL'],
      ['Facturas', 'PjeComision2', 'DECIMAL(9,4) NULL', 'DECIMAL(9,4) NULL'],
      // Marca de etiqueta del pedido (texto libre, distinta de la marca comercial del articulo).
      ['PedidosClientes', 'MarcaEtiqueta', 'VARCHAR(40) NULL', 'NVARCHAR(40) NULL'],
      // Zona de cada linea de albaran (se copia de la linea del pedido); sirve para "ordenar por zona".
      ['AlbaranesVentasLin', 'Zona', 'VARCHAR(12) NULL', 'NVARCHAR(12) NULL'],
      // Cuenta (IBAN) de la empresa emisora que se informa en la factura electronica (Facturae).
      ['Empresas_Ges', 'IbanFacturae', 'VARCHAR(34) NULL', 'NVARCHAR(34) NULL'],
      // Declara SII (migración 041): solo las tiendas marcadas generan el XML del SII. Por defecto apagado.
      ['Empresas_Ges', 'DeclaraSii', 'TINYINT NULL DEFAULT 0', 'BIT NULL'],
      ['PedidosClientesLin', 'Anotacion', 'VARCHAR(80) NULL', 'NVARCHAR(80) NULL'],
      ['PedidosClientesLin', 'Transportista', 'VARCHAR(25) NULL', 'NVARCHAR(25) NULL'],
      ['AlbaranesVentasCab', 'ClienteFinal', 'VARCHAR(80) NULL', 'NVARCHAR(80) NULL'],
      ['AlbaranesVentasCab', 'Comisionista', 'VARCHAR(40) NULL', 'NVARCHAR(40) NULL'],
      ['AlbaranesVentasCab', 'PjeComision', 'DECIMAL(9,2) NULL', 'DECIMAL(9,2) NULL'],
      ['AlbaranesVentasCab', 'ImporteDtoFidelizacion', 'DOUBLE NOT NULL DEFAULT 0', 'FLOAT NOT NULL DEFAULT 0'],
      ['AlbaranesVentasCab', 'PuntosFidelizacionCompra', 'DOUBLE NOT NULL DEFAULT 0', 'FLOAT NOT NULL DEFAULT 0'],
      ['AlbaranesVentasCab', 'PuntosFidelizacionAcumulados', 'DOUBLE NOT NULL DEFAULT 0', 'FLOAT NOT NULL DEFAULT 0'],
      // Fecha de la factura a la que va el albarán (migración 031). Las estadísticas la usan si existe.
      ['AlbaranesVentasCab', 'FechaFactura', 'DATETIME NULL', 'DATETIME NULL'],
      ['AlbaranesVentasLin', 'Anotacion', 'VARCHAR(80) NULL', 'NVARCHAR(80) NULL'],
      ['Articulos', 'LlevaSobre', 'TINYINT NULL DEFAULT 0', 'BIT NULL DEFAULT 0'],
      ['Articulos', 'SobresPorUnidad', 'INT NULL DEFAULT 1', 'INT NULL DEFAULT 1'],
      ['Puestos', 'ImpresoraEtiquetasEncargo', 'VARCHAR(100) NULL', 'NVARCHAR(100) NULL'],
      ['Puestos', 'FormatoEtiquetasEncargo', 'VARCHAR(100) NULL', 'NVARCHAR(100) NULL'],
      // TPV a pantalla completa: oculta el menú lateral en el TPV de tienda y en el restaurante (migración 032).
      ['Puestos', 'OcultarMenuTpv', 'TINYINT NULL DEFAULT 0', 'BIT NULL DEFAULT 0'],
      // Puesto físico (con Electron) por cuyas impresoras sale lo que se imprime desde este puesto, p. ej. un móvil (migración 034).
      ['Puestos', 'PuestoImpresion', 'VARCHAR(10) NULL', 'NVARCHAR(10) NULL'],
      // Vendedor y usuario del puesto: en bases recuperadas de SQL Server no existen y el guardado los omitia en silencio.
      ['Puestos', 'Trabajador', 'VARCHAR(4) NULL', 'NVARCHAR(4) NULL'],
      ['Puestos', 'Usuario', 'VARCHAR(6) NULL', 'NVARCHAR(6) NULL'],
      // Otras tiendas en las que puede trabajar este puesto, ademas de la de arqueo.
      ['Puestos', 'TiendasExtra', 'VARCHAR(200) NULL', 'NVARCHAR(200) NULL'],
      // Otras tiendas en las que puede trabajar este usuario, ademas de la de arqueo del puesto.
      ['Usuarios_Ges', 'TiendasExtra', 'VARCHAR(200) NULL', 'NVARCHAR(200) NULL'],
      // Idioma por defecto (ca | es | en) y color de base del usuario (migracion 030).
      ['Usuarios_Ges', 'Idioma', 'VARCHAR(5) NULL', 'NVARCHAR(5) NULL'],
      ['Usuarios_Ges', 'ColorTema', 'VARCHAR(20) NULL', 'NVARCHAR(20) NULL'],
      ['Usuarios_Ges', 'AyudasMenu', 'TINYINT NULL DEFAULT 1', 'BIT NULL'],
      // Menú lateral: 0 = siempre expandido (completo), 1 = abreviado (solo iconos).
      ['Empresas_Ges', 'MenuAbreviado', 'TINYINT NULL DEFAULT 0', 'BIT NULL DEFAULT 0'],
      // Autorización de comunicaciones comerciales (RGPD) en clientes.
      ['Clientes', 'AutorizaComunicaciones', 'TINYINT NULL DEFAULT 0', 'BIT NULL DEFAULT 0'],
      // Trazabilidad del empleado/usuario que registra el albarán de compra.
      ['AlbaranesCompraCab', 'Usuario', 'VARCHAR(50) NULL', 'NVARCHAR(50) NULL'],
      // Datos del Registro Mercantil de la tienda/empresa para facturas.
      ['Empresas_Ges', 'RegistroMercantil', 'VARCHAR(250) NULL', 'NVARCHAR(250) NULL'],
    ];
    foreach ($columnas as [$tabla, $columna, $mysql, $sqlsrv]) {
      if (self::existe($pdo, $driver, $tabla, $columna)) {
        continue;
      }
      if ($driver === 'mysql') {
        $pdo->exec('ALTER TABLE `' . $tabla . '` ADD COLUMN `' . $columna . '` ' . $mysql);
      } else {
        $pdo->exec('ALTER TABLE [' . $tabla . '] ADD [' . $columna . '] ' . $sqlsrv);
      }
    }
    if ($driver === 'mysql') {
      self::asegurarEsquemaMysqlCompleto($pdo);
      try {
        ClubFidelizacionSchema::asegurarTiposCalculo($pdo);
      } catch (\Throwable $e) {
        error_log('Tipos de calculo de fidelizacion: ' . $e->getMessage());
      }
    }
    self::asegurarAseguradoras($pdo, $driver);
    self::asegurarSiiRegistros($pdo, $driver);
    self::asegurarPagosACuenta($pdo, $driver);
    self::asegurarPagosACuentaPedido($pdo, $driver);
    self::asegurarConfigInstalacion($pdo, $driver);
    self::asegurarPvpHistorico($pdo);
    self::asegurarCodigosJerarquiaTexto($pdo, $driver);
    self::ampliarCorreos($pdo, $driver);
    if ($marca !== null) {
      @file_put_contents($marca, '1');
    }
    self::$comprobado = true;
  }

  private static function archivoMarca(PDO $pdo, string $driver): ?string
  {
    try {
      $sql = $driver === 'mysql' ? 'SELECT DATABASE()' : 'SELECT DB_NAME()';
      $db = (string) ($pdo->query($sql)->fetchColumn() ?: '');
      if ($db === '') {
        return null;
      }
      $hash = md5($driver . '|' . strtolower($db) . '|' . (string) @filemtime(__FILE__) . '|' . (string) @filesize(__FILE__));
      return rtrim(sys_get_temp_dir(), '/\\') . DIRECTORY_SEPARATOR . 'descartes-schema-' . $hash . '.ok';
    } catch (\Throwable $e) {
      return null;
    }
  }

  /** Largo de las columnas de correo que admiten listas de direcciones. */
  private const LARGO_CORREOS = 1000;

  /**
   * Columnas donde se guarda el correo del cliente (una o varias direcciones separadas por , o ;).
   *
   * @var list<array{0: string, 1: string}>
   */
  private const COLUMNAS_CORREOS = [
    ['Clientes', 'Email'],
    ['Clientes', 'EmailComercial'],
    ['Clientes', 'EmailFacturacion'],
    ['Clientes', 'EmailAlbaranes'],
    ['AlbaranesVentasCab', 'Email'],
    ['PedidosClientes', 'Email'],
  ];

  /**
   * Amplia a 1000 caracteres las columnas de correo. Solo amplia: no recorta ni cambia datos,
   * y no hace nada si la tabla o la columna no existen, ya son mas largas o son text.
   * Si algo falla se registra y el resto de la instalacion sigue.
   */
  private static function ampliarCorreos(PDO $pdo, string $driver): void
  {
    foreach (self::COLUMNAS_CORREOS as [$tabla, $columna]) {
      try {
        if ($driver === 'mysql') {
          self::ampliarVarchar($pdo, $tabla, $columna, self::LARGO_CORREOS);
        } else {
          self::ampliarNvarcharSqlServer($pdo, $tabla, $columna, self::LARGO_CORREOS);
        }
      } catch (\Throwable $e) {
        error_log('Ampliar correo ' . $tabla . '.' . $columna . ': ' . $e->getMessage());
      }
    }
  }

  /**
   * SQL Server: amplia una columna de texto corta a NVARCHAR(minimo) conservando si admite NULL
   * y su valor por defecto (ALTER COLUMN falla si la columna tiene una restriccion DEFAULT).
   */
  private static function ampliarNvarcharSqlServer(PDO $pdo, string $tabla, string $columna, int $minimo): void
  {
    $objeto = 'dbo.' . $tabla;
    $stmt = $pdo->prepare(
      'SELECT t.name AS tipo, c.max_length AS bytes, c.is_nullable AS acepta_nulo
       FROM sys.columns c
       JOIN sys.types t ON t.user_type_id = c.user_type_id
       WHERE c.object_id = OBJECT_ID(:o) AND c.name = :c'
    );
    $stmt->execute(['o' => $objeto, 'c' => $columna]);
    $col = $stmt->fetch(PDO::FETCH_ASSOC);
    if ($col === false) {
      return;
    }
    $tipo = strtolower((string) ($col['tipo'] ?? ''));
    $bytes = (int) ($col['bytes'] ?? 0);
    if (!in_array($tipo, ['varchar', 'char', 'nvarchar', 'nchar'], true) || $bytes < 0) {
      return;
    }
    $largo = in_array($tipo, ['nvarchar', 'nchar'], true) ? intdiv($bytes, 2) : $bytes;
    if ($largo >= $minimo) {
      return;
    }
    $nulo = (int) ($col['acepta_nulo'] ?? 1) === 0 ? 'NOT NULL' : 'NULL';

    $def = $pdo->prepare(
      'SELECT dc.name AS nombre, dc.definition AS definicion
       FROM sys.default_constraints dc
       WHERE dc.parent_object_id = OBJECT_ID(:o)
         AND dc.parent_column_id = COLUMNPROPERTY(OBJECT_ID(:o2), :c, \'ColumnId\')'
    );
    $def->execute(['o' => $objeto, 'o2' => $objeto, 'c' => $columna]);
    $restriccion = $def->fetch(PDO::FETCH_ASSOC) ?: null;

    if ($restriccion !== null) {
      $pdo->exec('ALTER TABLE [' . $tabla . '] DROP CONSTRAINT [' . $restriccion['nombre'] . ']');
    }
    try {
      $pdo->exec(
        'ALTER TABLE [' . $tabla . '] ALTER COLUMN [' . $columna . '] NVARCHAR(' . $minimo . ') ' . $nulo
      );
    } finally {
      if ($restriccion !== null) {
        $pdo->exec(
          'ALTER TABLE [' . $tabla . '] ADD CONSTRAINT [' . $restriccion['nombre'] . '] DEFAULT '
          . $restriccion['definicion'] . ' FOR [' . $columna . ']'
        );
      }
    }
  }

  /**
   * Columnas y longitudes que la API escribe al dar de alta clientes, articulos y proveedores
   * y que el esquema MySQL no traia (o traia mas cortas que SQL Server). Solo MySQL.
   * Si algo falla se registra y el resto de la instalacion sigue.
   */
  private static function asegurarEsquemaMysqlCompleto(PDO $pdo): void
  {
    $columnas = [
      ['Clientes', 'EmailAlbaranes', 'VARCHAR(1000) NULL'],
      ['Clientes', 'Idioma', 'TINYINT NULL'],
      ['Clientes', 'CodigoPaisCliente', 'VARCHAR(4) NULL'],
      ['Clientes', 'CodigoPaisDireccion', 'VARCHAR(4) NULL'],
      ['Clientes', 'RegimenImpuestos', 'VARCHAR(4) NULL'],
      ['Clientes', 'CodigoDireccion', 'VARCHAR(4) NULL'],
      ['Clientes', 'FechaEntradaAdonix', 'DATETIME NULL'],
      ['Articulos', 'Categoria', 'VARCHAR(6) NULL'],
      ['Articulos', 'RegistroSanitario', 'VARCHAR(25) NULL'],
      ['Articulos', 'Contramarca', 'INT DEFAULT 0'],
      ['Articulos', 'NombreBotanico', 'VARCHAR(50) NULL'],
      ['Articulos', 'Floracion', 'VARCHAR(10) NULL'],
      ['Articulos', 'Exposicion', 'VARCHAR(10) NULL'],
      ['Articulos', 'Poda', 'VARCHAR(10) NULL'],
      ['Articulos', 'TipoPlanta', 'VARCHAR(10) NULL'],
      ['Articulos', 'LiteralPlanta1', 'VARCHAR(50) NULL'],
      ['Articulos', 'LiteralPlanta2', 'VARCHAR(50) NULL'],
      ['Articulos', 'Ficha', 'VARCHAR(20) NULL'],
      ['Articulos', 'NumAlveols', 'SMALLINT DEFAULT 0'],
      ['Articulos', 'UdsXAlveol', 'DOUBLE DEFAULT 0'],
      ['Articulos', 'UdsXSobre', 'FLOAT DEFAULT 0'],
      ['Articulos', 'Patron', 'TEXT NULL'],
      ['Articulos', 'Variedad', 'TEXT NULL'],
      ['Articulos', 'Altura', 'VARCHAR(50) NULL'],
      ['Articulos', 'StockBandejas', 'TINYINT(1) DEFAULT 0'],
    ];
    try {
      foreach ($columnas as [$tabla, $columna, $definicion]) {
        if (!self::existe($pdo, 'mysql', $tabla, $columna)) {
          $pdo->exec('ALTER TABLE `' . $tabla . '` ADD COLUMN `' . $columna . '` ' . $definicion);
        }
      }
      // Longitudes/tipos como en SQL Server (referencia larasa). Solo se amplian.
      $tipos = [
        ['Proveedores', 'Codigo', 'VARCHAR(6) NOT NULL', 6],
        ['Actividades', 'Codigo', 'VARCHAR(6) NOT NULL DEFAULT 0', 6],
        ['Clientes', 'Actividad', 'VARCHAR(6) NULL DEFAULT 0', 6],
        ['Articulos', 'UltProveedor', 'VARCHAR(6) NULL', 6],
        ['Articulos', 'UnidadStock', 'VARCHAR(10) NULL', 10],
        ['Articulos', 'UnidadEmpaquetado', 'VARCHAR(10) NULL', 10],
      ];
      foreach ($tipos as [$tabla, $columna, $definicion, $minimo]) {
        $stmt = $pdo->prepare(
          'SELECT DATA_TYPE AS tipo, CHARACTER_MAXIMUM_LENGTH AS largo
           FROM information_schema.COLUMNS
           WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :t AND COLUMN_NAME = :c'
        );
        $stmt->execute(['t' => $tabla, 'c' => $columna]);
        $actual = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($actual === false) {
          continue;
        }
        $largo = (int) ($actual['largo'] ?? 0);
        if (strtolower((string) $actual['tipo']) === 'varchar' && $largo >= $minimo) {
          continue;
        }
        $pdo->exec('ALTER TABLE `' . $tabla . '` MODIFY `' . $columna . '` ' . $definicion);
      }
      // Codigo de proveedor en compras, tarifas y contactos: varchar(6) como SQL Server.
      foreach (
        [
          ['AlbaranesCompraCab', 'Proveedor'],
          ['FacturasCompras', 'Proveedor'],
          ['GenPedidos', 'Proveedor'],
          ['Minimo', 'Proveedor'],
          ['OfertasProveedor', 'Proveedor'],
          ['PedidosCab', 'Proveedor'],
          ['PreciosArtProv', 'Proveedor'],
          ['ProveedoresContactos', 'Proveedor'],
          ['ListadoTarifas01', 'UltProveedor'],
        ] as [$tabla, $columna]
      ) {
        self::ampliarVarchar($pdo, $tabla, $columna, 6);
      }
      // Columnas que el esquema MySQL traia mas cortas que SQL Server (al migrar fallaban los datos).
      foreach (self::COLUMNAS_MAS_CORTAS_QUE_SQLSERVER as [$tabla, $columna, $largo]) {
        try {
          self::ampliarVarchar($pdo, $tabla, $columna, $largo);
        } catch (\Throwable $e) {
          error_log('Ampliar ' . $tabla . '.' . $columna . ': ' . $e->getMessage());
        }
      }
    } catch (\Throwable $e) {
      error_log('Esquema MySQL completo: ' . $e->getMessage());
    }
  }

  /**
   * Columnas de texto cuyo largo en el esquema MySQL era menor que en SQL Server (comparado con
   * una base real de Descartes 1.0). Se amplian al largo de SQL Server; nunca se recorta.
   *
   * @var list<array{0: string, 1: string, 2: int}>
   */
  private const COLUMNAS_MAS_CORTAS_QUE_SQLSERVER = [
    ['ProvCompras', 'Codigo', 6],
    ['Plantilla', 'Campo', 30],
    ['Siglas', 'Codigo', 6],
    ['Articulos', 'Siglas', 6],
    ['Empresas', 'Direccion', 50],
    ['Empresas', 'Poblacion', 50],
    ['Empresas', 'Provincia', 50],
    ['Empresas', 'Pais', 30],
  ];

  /**
   * Amplia un varchar de MySQL a la longitud indicada conservando NULL/NOT NULL y el valor
   * por defecto. No hace nada si la tabla o la columna no existen o ya es suficiente.
   */
  private static function ampliarVarchar(PDO $pdo, string $tabla, string $columna, int $minimo): void
  {
    $stmt = $pdo->prepare(
      'SELECT DATA_TYPE AS tipo, CHARACTER_MAXIMUM_LENGTH AS largo,
              IS_NULLABLE AS acepta_nulo, COLUMN_DEFAULT AS por_defecto
       FROM information_schema.COLUMNS
       WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :t AND COLUMN_NAME = :c'
    );
    $stmt->execute(['t' => $tabla, 'c' => $columna]);
    $col = $stmt->fetch(PDO::FETCH_ASSOC);
    if ($col === false) {
      return;
    }
    $tipo = strtolower((string) ($col['tipo'] ?? ''));
    if (!in_array($tipo, ['varchar', 'char'], true) || (int) ($col['largo'] ?? 0) >= $minimo) {
      return;
    }
    $nulo = strtoupper((string) ($col['acepta_nulo'] ?? 'YES')) === 'NO' ? 'NOT NULL' : 'NULL';
    // MariaDB devuelve el literal: NULL como texto y las cadenas entre comillas.
    $porDefecto = $col['por_defecto'] ?? null;
    if ($porDefecto !== null) {
      $porDefecto = trim((string) $porDefecto);
      if (preg_match("/^'(.*)'$/s", $porDefecto, $m) === 1) {
        $porDefecto = $m[1];
      } elseif (strcasecmp($porDefecto, 'NULL') === 0) {
        $porDefecto = null;
      }
    }
    $defecto = $porDefecto === null ? '' : ' DEFAULT ' . $pdo->quote((string) $porDefecto);
    $pdo->exec(
      'ALTER TABLE `' . $tabla . '` MODIFY `' . $columna . '` VARCHAR(' . $minimo . ') ' . $nulo . $defecto
    );
  }

  /**
   * Codigos de la jerarquia de articulos que en MySQL eran numericos (y perdian los ceros
   * de delante: 001 quedaba como 1). En SQL Server ya son texto.
   *
   * @var array<string, list<string>>
   */
  private const CODIGOS_JERARQUIA_TEXTO = [
    'Agrupaciones' => ['Codigo'],
    'MacroFamilias' => ['Codigo'],
    'Familias' => ['Codigo', 'MacroFamilia'],
    'Subfamilias' => ['Subfamilia', 'Familia'],
    'Articulos' => ['Agrupacion', 'Familia', 'Subfamilia'],
    'ListadoTarifas01' => ['Agrupacion', 'Familia', 'SubFamilia'],
  ];

  private const TIPOS_NUMERICOS_MYSQL = ['tinyint', 'smallint', 'mediumint', 'int', 'bigint', 'decimal', 'double', 'float'];

  /**
   * Convierte a VARCHAR(6) las columnas numericas de la jerarquia de articulos (solo MySQL).
   * Los valores se conservan ("1" sigue siendo "1"); a partir de aqui admiten ceros delante.
   * Si algo falla se deja como estaba: el programa sigue funcionando con codigos numericos.
   */
  private static function asegurarCodigosJerarquiaTexto(PDO $pdo, string $driver): void
  {
    if ($driver !== 'mysql') {
      return;
    }
    try {
      $tablas = array_keys(self::CODIGOS_JERARQUIA_TEXTO);
      $marcas = implode(', ', array_fill(0, count($tablas), '?'));
      $stmt = $pdo->prepare(
        'SELECT TABLE_NAME AS tabla, COLUMN_NAME AS columna, DATA_TYPE AS tipo,
                IS_NULLABLE AS acepta_nulo, COLUMN_DEFAULT AS por_defecto
         FROM information_schema.COLUMNS
         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME IN (' . $marcas . ')'
      );
      $stmt->execute($tablas);
      foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $col) {
        $tabla = (string) ($col['tabla'] ?? '');
        $columna = (string) ($col['columna'] ?? '');
        $tipo = strtolower((string) ($col['tipo'] ?? ''));
        if (!in_array($tipo, self::TIPOS_NUMERICOS_MYSQL, true)) {
          continue;
        }
        $deseadas = null;
        foreach (self::CODIGOS_JERARQUIA_TEXTO as $nombre => $columnas) {
          if (strcasecmp($nombre, $tabla) === 0) {
            $deseadas = $columnas;
            break;
          }
        }
        if ($deseadas === null || !in_array(strtolower($columna), array_map('strtolower', $deseadas), true)) {
          continue;
        }
        $nulo = strtoupper((string) ($col['acepta_nulo'] ?? 'YES')) === 'NO' ? 'NOT NULL' : 'NULL';
        // MariaDB devuelve el literal: NULL como texto y las cadenas entre comillas.
        $porDefecto = $col['por_defecto'] ?? null;
        if ($porDefecto !== null) {
          $porDefecto = trim((string) $porDefecto);
          if (preg_match("/^'(.*)'$/s", $porDefecto, $m) === 1) {
            $porDefecto = $m[1];
          } elseif (strcasecmp($porDefecto, 'NULL') === 0) {
            $porDefecto = null;
          }
        }
        $defecto = $porDefecto === null ? '' : ' DEFAULT ' . $pdo->quote((string) $porDefecto);
        $pdo->exec(
          'ALTER TABLE `' . $tabla . '` MODIFY `' . $columna . '` VARCHAR(6) ' . $nulo . $defecto
        );
      }
    } catch (\Throwable $e) {
      error_log('Codigos de jerarquia a texto: ' . $e->getMessage());
    }
  }

  /** Ajustes de toda la instalación (no de un PC): clave/valor. */
  private static function asegurarConfigInstalacion(PDO $pdo, string $driver): void
  {
    if (self::existeTabla($pdo, $driver, 'ConfigInstalacion')) {
      return;
    }
    if ($driver === 'mysql') {
      $pdo->exec(
        'CREATE TABLE IF NOT EXISTS `ConfigInstalacion` (
          `Clave` VARCHAR(40) NOT NULL,
          `Valor` VARCHAR(500) NULL,
          `Actualizado` DATETIME NULL,
          PRIMARY KEY (`Clave`)
        )'
      );
      return;
    }
    $pdo->exec(
      'CREATE TABLE [ConfigInstalacion] (
        [Clave] NVARCHAR(40) NOT NULL,
        [Valor] NVARCHAR(500) NULL,
        [Actualizado] DATETIME NULL,
        CONSTRAINT [PK_ConfigInstalacion] PRIMARY KEY ([Clave])
      )'
    );
  }

  /**
   * Registro de auditoría del recuento de inventario: quién congeló, contó, corrigió o actualizó cada artículo.
   * Se crea la primera vez que hace falta; no toca el resto del esquema.
   */
  public static function asegurarAuditoriaInventario(PDO $pdo): void
  {
    $driver = (string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
    if (self::existeTabla($pdo, $driver, 'InventarioAuditoria')) {
      return;
    }
    if ($driver === 'mysql') {
      $pdo->exec(
        'CREATE TABLE IF NOT EXISTS `InventarioAuditoria` (
          `Id` INT NOT NULL AUTO_INCREMENT,
          `Fecha` DATETIME NOT NULL,
          `Usuario` VARCHAR(20) NULL,
          `Operacion` VARCHAR(12) NOT NULL,
          `Empresa` VARCHAR(10) NULL,
          `Almacen` INT NOT NULL,
          `Articulo` VARCHAR(20) NULL,
          `Antes` DECIMAL(18,4) NULL,
          `Despues` DECIMAL(18,4) NULL,
          `Detalle` VARCHAR(200) NULL,
          PRIMARY KEY (`Id`)
        )'
      );
      return;
    }
    $pdo->exec(
      'CREATE TABLE [InventarioAuditoria] (
        [Id] INT IDENTITY(1,1) NOT NULL,
        [Fecha] DATETIME NOT NULL,
        [Usuario] NVARCHAR(20) NULL,
        [Operacion] NVARCHAR(12) NOT NULL,
        [Empresa] NVARCHAR(10) NULL,
        [Almacen] INT NOT NULL,
        [Articulo] NVARCHAR(20) NULL,
        [Antes] DECIMAL(18,4) NULL,
        [Despues] DECIMAL(18,4) NULL,
        [Detalle] NVARCHAR(200) NULL,
        CONSTRAINT [PK_InventarioAuditoria] PRIMARY KEY ([Id])
      )'
    );
  }

  /**
   * Histórico de cambios de PVP por artículo y tarifa (migración 042).
   * Origen: FICHA, TPV o EXCEL si lo registró la aplicación; VENTAS si se dedujo de las ventas antiguas.
   */
  public static function asegurarPvpHistorico(PDO $pdo): void
  {
    $driver = (string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
    if (self::existeTabla($pdo, $driver, 'ArticulosPvpHistorico')) {
      return;
    }
    // En MySQL un CREATE TABLE confirma la transacción abierta: se deja para la siguiente vez.
    if ($pdo->inTransaction()) {
      return;
    }
    if ($driver === 'mysql') {
      // Misma colación que Articulos para poder comparar los códigos entre las dos tablas.
      $colacion = self::colacionTablaMysql($pdo, 'Articulos');
      $sufijo = str_starts_with($colacion, 'utf8mb4') ? " DEFAULT CHARSET=utf8mb4 COLLATE={$colacion}" : '';
      $pdo->exec(
        'CREATE TABLE IF NOT EXISTS `ArticulosPvpHistorico` (
          `Id` INT NOT NULL AUTO_INCREMENT,
          `Articulo` VARCHAR(18) NOT NULL,
          `Tarifa` SMALLINT NOT NULL,
          `PvpAnterior` DECIMAL(18,4) NOT NULL,
          `PvpNuevo` DECIMAL(18,4) NOT NULL,
          `Fecha` DATETIME NOT NULL,
          `Usuario` VARCHAR(20) NULL,
          `Origen` VARCHAR(10) NOT NULL,
          PRIMARY KEY (`Id`),
          KEY `IX_ArticulosPvpHistorico_Articulo` (`Articulo`, `Tarifa`, `Id`)
        )' . $sufijo
      );
      return;
    }
    $pdo->exec(
      'CREATE TABLE [ArticulosPvpHistorico] (
        [Id] INT IDENTITY(1,1) NOT NULL,
        [Articulo] NVARCHAR(18) NOT NULL,
        [Tarifa] SMALLINT NOT NULL,
        [PvpAnterior] DECIMAL(18,4) NOT NULL,
        [PvpNuevo] DECIMAL(18,4) NOT NULL,
        [Fecha] DATETIME NOT NULL,
        [Usuario] NVARCHAR(20) NULL,
        [Origen] NVARCHAR(10) NOT NULL,
        CONSTRAINT [PK_ArticulosPvpHistorico] PRIMARY KEY ([Id])
      )'
    );
    $pdo->exec(
      'CREATE INDEX [IX_ArticulosPvpHistorico_Articulo]
       ON [ArticulosPvpHistorico] ([Articulo], [Tarifa], [Id])'
    );
  }

  /** Catálogo de aseguradoras de crédito (migración 036). Baja = 1 la desactiva. */
  private static function asegurarAseguradoras(PDO $pdo, string $driver): void
  {
    if (self::existeTabla($pdo, $driver, 'Aseguradoras')) {
      return;
    }
    if ($driver === 'mysql') {
      $pdo->exec(
        'CREATE TABLE IF NOT EXISTS `Aseguradoras` (
          `Codigo` VARCHAR(10) NOT NULL,
          `Nombre` VARCHAR(80) NOT NULL DEFAULT \'\',
          `CIF` VARCHAR(20) NULL,
          `Direccion` VARCHAR(100) NULL,
          `CodigoPostal` VARCHAR(10) NULL,
          `Poblacion` VARCHAR(60) NULL,
          `Provincia` VARCHAR(60) NULL,
          `Telefono` VARCHAR(30) NULL,
          `Email` VARCHAR(255) NULL,
          `Baja` TINYINT NOT NULL DEFAULT 0,
          PRIMARY KEY (`Codigo`)
        )'
      );
      return;
    }
    $pdo->exec(
      'CREATE TABLE [Aseguradoras] (
        [Codigo] NVARCHAR(10) NOT NULL,
        [Nombre] NVARCHAR(80) NOT NULL CONSTRAINT [DF_Aseguradoras_Nombre] DEFAULT \'\',
        [CIF] NVARCHAR(20) NULL,
        [Direccion] NVARCHAR(100) NULL,
        [CodigoPostal] NVARCHAR(10) NULL,
        [Poblacion] NVARCHAR(60) NULL,
        [Provincia] NVARCHAR(60) NULL,
        [Telefono] NVARCHAR(30) NULL,
        [Email] NVARCHAR(255) NULL,
        [Baja] BIT NOT NULL CONSTRAINT [DF_Aseguradoras_Baja] DEFAULT 0,
        CONSTRAINT [PK_Aseguradoras] PRIMARY KEY ([Codigo])
      )'
    );
  }

  /**
   * Registro de facturas preparadas para el SII (migración 039). Una fila por factura y tipo de
   * comunicación; la clave primaria impide duplicados. Por ahora solo se usan 'pendiente' y 'generado'.
   */
  private static function colacionTablaMysql(PDO $pdo, string $tabla): string
  {
    $stmt = $pdo->prepare(
      'SELECT TABLE_COLLATION FROM information_schema.TABLES
       WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :t'
    );
    $stmt->execute(['t' => $tabla]);
    $col = trim((string) ($stmt->fetchColumn() ?: ''));
    return preg_match('/^[a-zA-Z0-9_]+$/', $col) === 1 ? $col : '';
  }

  private static function asegurarSiiRegistros(PDO $pdo, string $driver): void
  {
    if ($driver === 'mysql') {
      $colFacturas = self::colacionTablaMysql($pdo, 'Facturas');
      if (!self::existeTabla($pdo, $driver, 'SiiRegistros')) {
        $sufijo = $colFacturas !== '' ? " DEFAULT CHARSET=utf8mb4 COLLATE={$colFacturas}" : '';
        $pdo->exec(
          'CREATE TABLE IF NOT EXISTS `SiiRegistros` (
            `Empresa` VARCHAR(10) NOT NULL,
            `FacturaTipo` VARCHAR(1) NOT NULL,
            `Factura` INT NOT NULL,
            `TipoComunicacion` VARCHAR(2) NOT NULL DEFAULT \'A0\',
            `Estado` VARCHAR(20) NOT NULL DEFAULT \'pendiente\',
            `Ejercicio` INT NOT NULL DEFAULT 0,
            `Periodo` VARCHAR(2) NOT NULL DEFAULT \'\',
            `NumSerieFactura` VARCHAR(60) NOT NULL DEFAULT \'\',
            `FechaFactura` DATETIME NULL,
            `NifEmisor` VARCHAR(20) NULL,
            `NifContraparte` VARCHAR(20) NULL,
            `ImporteTotal` DECIMAL(14,2) NOT NULL DEFAULT 0,
            `Xml` LONGTEXT NULL,
            `Huella` VARCHAR(64) NULL,
            `Respuesta` LONGTEXT NULL,
            `Usuario` VARCHAR(30) NULL,
            `FechaGeneracion` DATETIME NULL,
            `FechaAlta` DATETIME NULL,
            PRIMARY KEY (`Empresa`, `FacturaTipo`, `Factura`, `TipoComunicacion`)
          )' . $sufijo
        );
        return;
      }
      if ($colFacturas !== '') {
        $colSii = self::colacionTablaMysql($pdo, 'SiiRegistros');
        if ($colSii !== '' && strcasecmp($colSii, $colFacturas) !== 0) {
          $pdo->exec("ALTER TABLE `SiiRegistros` CONVERT TO CHARACTER SET utf8mb4 COLLATE {$colFacturas}");
        }
      }
      return;
    }
    if (self::existeTabla($pdo, $driver, 'SiiRegistros')) {
      return;
    }
    $pdo->exec(
      'CREATE TABLE [SiiRegistros] (
        [Empresa] NVARCHAR(10) NOT NULL,
        [FacturaTipo] NVARCHAR(1) NOT NULL,
        [Factura] INT NOT NULL,
        [TipoComunicacion] NVARCHAR(2) NOT NULL CONSTRAINT [DF_SiiRegistros_Tipo] DEFAULT \'A0\',
        [Estado] NVARCHAR(20) NOT NULL CONSTRAINT [DF_SiiRegistros_Estado] DEFAULT \'pendiente\',
        [Ejercicio] INT NOT NULL CONSTRAINT [DF_SiiRegistros_Ejercicio] DEFAULT 0,
        [Periodo] NVARCHAR(2) NOT NULL CONSTRAINT [DF_SiiRegistros_Periodo] DEFAULT \'\',
        [NumSerieFactura] NVARCHAR(60) NOT NULL CONSTRAINT [DF_SiiRegistros_Num] DEFAULT \'\',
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
      )'
    );
  }

  private static function asegurarPagosACuenta(PDO $pdo, string $driver): void
  {
    if (self::existeTabla($pdo, $driver, 'PagosACuentaAlbaran')) {
      return;
    }
    if ($driver === 'mysql') {
      $pdo->exec(
        'CREATE TABLE IF NOT EXISTS `PagosACuentaAlbaran` (
          `Empresa` VARCHAR(10) NOT NULL,
          `Tipo` VARCHAR(1) NOT NULL,
          `Albaran` INT NOT NULL,
          `Nro` INT NOT NULL,
          `NroMov` INT NOT NULL,
          `Fecha` DATETIME NULL,
          `Importe` DECIMAL(18,2) NOT NULL,
          `FormaPago` VARCHAR(5) NULL,
          `Puesto` VARCHAR(10) NULL,
          `Sesion` INT NOT NULL,
          `EmpresaArqueo` VARCHAR(10) NULL,
          `Contabilizado` TINYINT NOT NULL DEFAULT 0,
          PRIMARY KEY (`Empresa`, `Tipo`, `Albaran`, `Nro`, `NroMov`)
        )'
      );
      return;
    }
    $pdo->exec(
      'CREATE TABLE [PagosACuentaAlbaran] (
        [Empresa] NVARCHAR(10) NOT NULL,
        [Tipo] NVARCHAR(1) NOT NULL,
        [Albaran] INT NOT NULL,
        [Nro] INT NOT NULL,
        [NroMov] INT NOT NULL,
        [Fecha] DATETIME NULL,
        [Importe] DECIMAL(18,2) NOT NULL,
        [FormaPago] NVARCHAR(5) NULL,
        [Puesto] NVARCHAR(10) NULL,
        [Sesion] INT NOT NULL,
        [EmpresaArqueo] NVARCHAR(10) NULL,
        [Contabilizado] BIT NOT NULL CONSTRAINT [DF_PagosACuentaAlbaran_Contab] DEFAULT 0,
        CONSTRAINT [PK_PagosACuentaAlbaran] PRIMARY KEY ([Empresa], [Tipo], [Albaran], [Nro], [NroMov])
      )'
    );
  }

  private static function asegurarPagosACuentaPedido(PDO $pdo, string $driver): void
  {
    if (self::existeTabla($pdo, $driver, 'PagosACuentaPedido')) {
      return;
    }
    if ($driver === 'mysql') {
      $pdo->exec(
        'CREATE TABLE IF NOT EXISTS `PagosACuentaPedido` (
          `Empresa` VARCHAR(10) NOT NULL,
          `Pedido` INT NOT NULL,
          `Nro` INT NOT NULL,
          `NroMov` INT NOT NULL,
          `Fecha` DATETIME NULL,
          `Importe` DECIMAL(18,2) NOT NULL,
          `FormaPago` VARCHAR(5) NULL,
          `Puesto` VARCHAR(10) NULL,
          `Sesion` INT NOT NULL,
          `EmpresaArqueo` VARCHAR(10) NULL,
          `Contabilizado` TINYINT NOT NULL DEFAULT 0,
          PRIMARY KEY (`Empresa`, `Pedido`, `Nro`, `NroMov`)
        )'
      );
      return;
    }
    $pdo->exec(
      'CREATE TABLE [PagosACuentaPedido] (
        [Empresa] NVARCHAR(10) NOT NULL,
        [Pedido] INT NOT NULL,
        [Nro] INT NOT NULL,
        [NroMov] INT NOT NULL,
        [Fecha] DATETIME NULL,
        [Importe] DECIMAL(18,2) NOT NULL,
        [FormaPago] NVARCHAR(5) NULL,
        [Puesto] NVARCHAR(10) NULL,
        [Sesion] INT NOT NULL,
        [EmpresaArqueo] NVARCHAR(10) NULL,
        [Contabilizado] BIT NOT NULL CONSTRAINT [DF_PagosACuentaPedido_Contab] DEFAULT 0,
        CONSTRAINT [PK_PagosACuentaPedido] PRIMARY KEY ([Empresa], [Pedido], [Nro], [NroMov])
      )'
    );
  }

  private static function existeTabla(PDO $pdo, string $driver, string $tabla): bool
  {
    if ($driver === 'mysql') {
      $stmt = $pdo->prepare(
        'SELECT 1 FROM information_schema.TABLES
         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :t'
      );
    } else {
      $stmt = $pdo->prepare(
        'SELECT 1 FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_NAME = :t'
      );
    }
    $stmt->execute(['t' => $tabla]);

    return (bool) $stmt->fetchColumn();
  }

  private static function existe(PDO $pdo, string $driver, string $tabla, string $columna): bool
  {
    if ($driver === 'mysql') {
      $stmt = $pdo->prepare(
        'SELECT 1 FROM information_schema.COLUMNS
         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :t AND COLUMN_NAME = :c'
      );
    } else {
      $stmt = $pdo->prepare(
        'SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS
         WHERE TABLE_NAME = :t AND COLUMN_NAME = :c'
      );
    }
    $stmt->execute(['t' => $tabla, 'c' => $columna]);

    return (bool) $stmt->fetchColumn();
  }
}
