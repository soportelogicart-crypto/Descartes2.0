<?php

declare(strict_types=1);

/**
 * Copia la base legacy Larasa (SQL Server) a MySQL y la prepara para Descartes2.
 *
 * Qué hace, por este orden (se detiene en cuanto algo falla):
 *   1. Exporta la estructura de Larasa a var/larasa-esquema.sql (no toca el esquema canónico del repositorio).
 *   2. Crea esa estructura en el MySQL de destino y copia todas las tablas, comprobando los recuentos.
 *   3. Convención de la base unificada: Empresas, Usuarios y Cuentas de gestión pasan a *_Ges.
 *   4. Añade a las tablas existentes las columnas que Descartes2 espera y a Larasa le faltan.
 *   5. Aplica el esquema canónico (todo IF NOT EXISTS): crea las tablas que faltan (contabilidad, roles...).
 *   6. Ejecuta la preparación estándar de Descartes2 (migraciones, extensiones, usuario administrador).
 *
 * No modifica var/instalacion.json. Solo escribe en una base cuyo nombre sea larasa o termine en _larasa,
 * y se niega a escribir si ya tiene tablas.
 *
 * Uso: php scripts/migrar-larasa-mysql.php [destino.json]
 *   destino.json (por defecto var/mysql-destino-larasa.json): server, port, database, user y, opcional, password.
 *   Variables de entorno opcionales:
 *     LARASA_DESTINO_PASS       contraseña del MySQL de destino (mejor que guardarla en el JSON)
 *     DESCARTES_ORIGEN_SQLSRV   servidor SQL Server de origen (por defecto localhost, autenticación de Windows)
 *     DESCARTES_ORIGEN_BD       base de origen (por defecto Larasa)
 */

use Descartes\Api\Config\Database;
use Descartes\Api\Config\InstalacionConfig;
use Descartes\Api\Services\Instalacion\InstalacionBootstrapService;
use Descartes\Api\Services\Instalacion\MigrationService;
use Descartes\Api\Services\Instalacion\SchemaRepairService;

require dirname(__DIR__) . '/vendor/autoload.php';

$dotenv = Dotenv\Dotenv::createImmutable(dirname(__DIR__));
$dotenv->safeLoad();

ini_set('memory_limit', '1024M');
set_time_limit(0);

$instalacionPath = InstalacionConfig::path();
$instalacionAntes = is_file($instalacionPath) ? sha1_file($instalacionPath) : null;

$origenServidor = trim((string) (getenv('DESCARTES_ORIGEN_SQLSRV') ?: '')) ?: 'localhost';
$origenBd = trim((string) (getenv('DESCARTES_ORIGEN_BD') ?: '')) ?: 'Larasa';
$origen = [
  'server' => $origenServidor,
  'database' => $origenBd,
  'user' => '',
  'password' => '',
  'trust_cert' => true,
  'encrypt' => false,
];

$destinoPath = isset($argv[1]) && trim((string) $argv[1]) !== ''
  ? trim((string) $argv[1])
  : dirname(__DIR__) . '/var/mysql-destino-larasa.json';
$destino = cargarDestino($destinoPath);
$passEntorno = getenv('LARASA_DESTINO_PASS');
if ($passEntorno !== false && $passEntorno !== '') {
  $destino['password'] = $passEntorno;
}
if (preg_match('/(^|_)larasa$/i', $destino['database']) !== 1) {
  fwrite(STDERR, "Por seguridad solo se escribe en una base llamada larasa o *_larasa (destino: {$destino['database']}).\n");
  exit(1);
}

$logPath = dirname(__DIR__) . '/var/migracion-larasa.log';
$log = fopen($logPath, 'wb');
if ($log === false) {
  fwrite(STDERR, "No se pudo crear el registro de la migración.\n");
  exit(1);
}

$sqlsrv = conectarSqlServer($origen);
$nombreOrigen = (string) $sqlsrv->query('SELECT DB_NAME()')->fetchColumn();
if (strcasecmp(trim($nombreOrigen), $origenBd) !== 0) {
  fwrite(STDERR, "SQL Server no está en {$origenBd}.\n");
  exit(1);
}

// En Hostinger la base ya existe y el usuario no puede crearla: ese intento se ignora.
try {
  $admin = conectarMysql($destino, false);
  $nombreBd = str_replace('`', '``', $destino['database']);
  $admin->exec('CREATE DATABASE IF NOT EXISTS `' . $nombreBd . '` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
} catch (Throwable) {
}
$mysql = conectarMysql($destino, true);
$yaHay = tablasDestino($mysql, $destino['database']);
if ($yaHay > 0) {
  fwrite(STDERR, "La base MySQL «{$destino['database']}» ya tiene {$yaHay} tablas. No se borra nada.\n");
  exit(1);
}

$esquemaPath = dirname(__DIR__) . '/var/larasa-esquema.sql';
echo "Exportando la estructura de {$origenBd}...\n";
putenv('DESCARTES_ORIGEN_SQLSRV=' . $origenServidor);
$export = escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/export-mysql-schema.php')
  . ' ' . escapeshellarg($origenBd) . ' ' . escapeshellarg($esquemaPath);
passthru($export, $codigoExport);
if ($codigoExport !== 0 || !is_file($esquemaPath)) {
  fwrite(STDERR, "No se pudo exportar la estructura de {$origenBd}.\n");
  exit(1);
}

$mysql->exec('SET FOREIGN_KEY_CHECKS = 0');
$mysql->exec('SET UNIQUE_CHECKS = 0');
$creadas = aplicarSqlArchivo($mysql, $esquemaPath);
echo "Estructura creada: {$creadas} sentencias.\n";

$tablas = tablasOrigen($sqlsrv);
$diferencias = [];
$fechas = 0;
$total = count($tablas);
$n = 0;
$filasTotal = 0;
foreach ($tablas as $tabla) {
  $n++;
  $copiadas = copiarTabla($sqlsrv, $mysql, $tabla, $log, $fechas);
  $enDestino = (int) $mysql->query('SELECT COUNT(*) FROM ' . qi($tabla))->fetchColumn();
  $filasTotal += $copiadas;
  echo sprintf("%d/%d %s %d %d\n", $n, $total, $tabla, $copiadas, $enDestino);
  fflush(STDOUT);
  if ($copiadas !== $enDestino) {
    $diferencias[] = $tabla . ' origen=' . $copiadas . ' destino=' . $enDestino;
    fwrite($log, "DIFERENCIA {$tabla} origen={$copiadas} destino={$enDestino}\n");
  }
}
echo 'Tablas copiadas: ' . $total . ' | filas: ' . $filasTotal . ' | fechas ajustadas: ' . $fechas . PHP_EOL;
if ($diferencias !== []) {
  fwrite(STDERR, "Recuentos distintos, no se continúa con la preparación:\n" . implode("\n", $diferencias) . "\n");
  exit(1);
}

echo "\n=== Preparación para Descartes2 ===\n";
$canonico = dirname(__DIR__) . '/database/schema/mysql/001-esquema.sql';
if (!is_file($canonico)) {
  fwrite(STDERR, "Falta el esquema canónico {$canonico}\n");
  exit(1);
}

$renombradas = [];
foreach (['Empresas', 'Usuarios', 'Cuentas'] as $maestro) {
  $destinoNombre = $maestro . '_Ges';
  if (tablaExisteMysql($mysql, $maestro) && !tablaExisteMysql($mysql, $destinoNombre)) {
    $mysql->exec('RENAME TABLE ' . qi($maestro) . ' TO ' . qi($destinoNombre));
    $renombradas[] = $maestro . ' -> ' . $destinoNombre;
    echo "Renombrada {$maestro} a {$destinoNombre}\n";
  }
}

$anadidas = reconciliarColumnas($mysql, $canonico, $log);
echo 'Columnas añadidas a tablas existentes: ' . count($anadidas) . PHP_EOL;
foreach ($anadidas as $linea) {
  echo '  + ' . $linea . PHP_EOL;
}

$creadasCanon = aplicarSqlArchivo($mysql, $canonico);
echo "Esquema canónico aplicado ({$creadasCanon} sentencias, solo se crean las tablas que faltan).\n";

foreach ($renombradas as $r) {
  $mysql->prepare(
    "INSERT INTO `__MigracionUnificadaLog` (`Fase`, `Objeto`, `Accion`, `Detalle`) VALUES ('LARASA', ?, 'PROMOTE_CTB', ?)"
  )->execute([$r, 'Gestión legacy renombrada a *_Ges; la tabla sin sufijo queda para contabilidad']);
}
$mysql->prepare(
  "INSERT INTO `__MigracionUnificadaLog` (`Fase`, `Objeto`, `Accion`, `Detalle`) VALUES ('LARASA', ?, 'IMPORT', ?)"
)->execute([$origenBd, 'Copia desde SQL Server: ' . $total . ' tablas, ' . $filasTotal . ' filas']);

$config = [
  'motor' => 'mysql',
  'tipo' => 'local',
  'server' => $destino['port'] === 3306 ? $destino['server'] : $destino['server'] . ':' . $destino['port'],
  'database' => $destino['database'],
  'user' => $destino['user'],
  'password' => $destino['password'],
  'trust_cert' => true,
];
$migraciones = new MigrationService();
$resultado = $migraciones->aplicarTodasIdempotentes($config);
echo 'Migraciones: ' . count($resultado['aplicadas']) . ' registradas; '
  . ($resultado['ok'] ? 'OK' : 'ERROR ' . implode(' | ', $resultado['errores'])) . PHP_EOL;
if (!$resultado['ok']) {
  exit(1);
}

$pdoApp = Database::createPdo($config);
$reparacion = (new SchemaRepairService($migraciones))->asegurarExtensionesBase($pdoApp);
echo 'Extensiones base: ' . ($reparacion['ok'] ? 'OK' : 'ERROR ' . implode(' | ', $reparacion['errores'])) . PHP_EOL;
if (!$reparacion['ok']) {
  exit(1);
}

$admin = (new InstalacionBootstrapService())->asegurarUsuarioAdministrador($pdoApp);
echo 'Usuario administrador ' . $admin['usuario'] . ': ' . ($admin['creado'] ? 'creado' : 'ya existía') . PHP_EOL;

$instalacionDespues = is_file($instalacionPath) ? sha1_file($instalacionPath) : null;
if ($instalacionAntes !== $instalacionDespues) {
  fwrite(STDERR, "Se ha modificado var/instalacion.json. No debería ocurrir.\n");
  exit(1);
}

echo "OK\n";
exit(0);

function tablaExisteMysql(PDO $pdo, string $tabla): bool
{
  $stmt = $pdo->prepare(
    'SELECT COUNT(*) FROM information_schema.TABLES
     WHERE TABLE_SCHEMA = DATABASE() AND LOWER(TABLE_NAME) = LOWER(:tabla)'
  );
  $stmt->execute(['tabla' => $tabla]);

  return (int) $stmt->fetchColumn() > 0;
}

/** Ejecuta un fichero de sentencias separadas por «;» y salto de línea. Devuelve cuántas ejecutó. */
function aplicarSqlArchivo(PDO $pdo, string $path): int
{
  $sql = file_get_contents($path);
  if ($sql === false || trim($sql) === '') {
    throw new RuntimeException("El fichero {$path} está vacío");
  }
  $sinComentarios = preg_replace('/^--.*$/m', '', $sql) ?? $sql;
  $partes = preg_split('/;\s*(?:\r?\n|$)/', $sinComentarios) ?: [];
  $pdo->exec('SET FOREIGN_KEY_CHECKS = 0');
  $n = 0;
  foreach ($partes as $parte) {
    $parte = trim($parte);
    if ($parte === '') {
      continue;
    }
    try {
      $pdo->exec($parte);
    } catch (Throwable $e) {
      $nombre = preg_match('/CREATE\s+TABLE\s+(?:IF\s+NOT\s+EXISTS\s+)?`([^`]+)`/i', $parte, $m) === 1 ? $m[1] : '';
      throw new RuntimeException(($nombre !== '' ? $nombre . ': ' : '') . $e->getMessage(), 0, $e);
    }
    $n++;
  }

  return $n;
}

/**
 * Para cada tabla del esquema canónico que ya existe en la base, añade las columnas que le faltan.
 * Compara sin distinguir mayúsculas. No toca columnas AUTO_INCREMENT (se informa y se omiten).
 *
 * @param resource $log
 * @return list<string>
 */
function reconciliarColumnas(PDO $pdo, string $canonico, $log): array
{
  $sql = (string) file_get_contents($canonico);
  preg_match_all('/CREATE\s+TABLE\s+IF\s+NOT\s+EXISTS\s+`([^`]+)`\s*\((.*?)\)\s*ENGINE/is', $sql, $bloques, PREG_SET_ORDER);

  $existentes = [];
  $stmt = $pdo->query(
    'SELECT TABLE_NAME, COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE()'
  );
  while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
    $existentes[strtolower((string) $row['TABLE_NAME'])][strtolower((string) $row['COLUMN_NAME'])] = (string) $row['TABLE_NAME'];
  }

  $nombresReales = [];
  $stmt = $pdo->query(
    "SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_TYPE = 'BASE TABLE'"
  );
  while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
    $nombresReales[strtolower((string) $row['TABLE_NAME'])] = (string) $row['TABLE_NAME'];
  }

  $hechas = [];
  foreach ($bloques as $bloque) {
    $tabla = $bloque[1];
    $clave = strtolower($tabla);
    if (!isset($existentes[$clave])) {
      continue;
    }
    foreach (preg_split('/\r?\n/', $bloque[2]) ?: [] as $linea) {
      if (preg_match('/^\s*`([^`]+)`\s+(.+?),?\s*$/', $linea, $m) !== 1) {
        continue;
      }
      $columna = $m[1];
      if (isset($existentes[$clave][strtolower($columna)])) {
        continue;
      }
      if (stripos($m[2], 'AUTO_INCREMENT') !== false) {
        fwrite($log, "OMITIDA columna autoincremental {$tabla}.{$columna}\n");
        continue;
      }
      $real = $nombresReales[$clave] ?? $tabla;
      $pdo->exec('ALTER TABLE ' . qi($real) . ' ADD COLUMN `' . str_replace('`', '``', $columna) . '` ' . $m[2]);
      $hechas[] = $real . '.' . $columna;
      fwrite($log, "COLUMNA AÑADIDA {$real}.{$columna}\n");
    }
  }

  return $hechas;
}

/**
 * @return array{server: string, port: int, database: string, user: string, password: string}
 */
function cargarDestino(string $path): array
{
  if (!is_file($path)) {
    fwrite(STDERR, "Falta {$path}\n");
    fwrite(STDERR, "Cree ese fichero local con server, port, database, user y password. No se versiona.\n");
    exit(1);
  }
  $data = json_decode((string) file_get_contents($path), true);
  if (!is_array($data)) {
    fwrite(STDERR, "mysql-destino.json no es un JSON válido.\n");
    exit(1);
  }
  $server = trim((string) ($data['server'] ?? ''));
  $database = trim((string) ($data['database'] ?? ''));
  $user = trim((string) ($data['user'] ?? ''));
  if ($server === '' || $database === '' || $user === '') {
    fwrite(STDERR, "mysql-destino.json necesita server, database y user.\n");
    exit(1);
  }
  if (!preg_match('/^[A-Za-z0-9_]+$/', $database)) {
    fwrite(STDERR, "El nombre de la base MySQL solo puede tener letras, números y _.\n");
    exit(1);
  }

  return [
    'server' => $server,
    'port' => max(1, (int) ($data['port'] ?? 3306)),
    'database' => $database,
    'user' => $user,
    'password' => (string) ($data['password'] ?? ''),
  ];
}

/** @param array{server: string, database: string, user: string, password: string, trust_cert: bool, encrypt: bool} $config */
function conectarSqlServer(array $config): PDO
{
  $partes = [
    'Server=' . $config['server'],
    'Database=' . $config['database'],
  ];
  if (!empty($config['encrypt'])) {
    $partes[] = 'Encrypt=yes';
  }
  $partes[] = 'TrustServerCertificate=' . (!empty($config['trust_cert']) ? 'yes' : 'no');
  $pdo = new PDO('sqlsrv:' . implode(';', $partes), $config['user'], $config['password'], [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
  ]);
  $pdo->exec('SET DATEFORMAT ymd');
  if (defined('PDO::SQLSRV_ATTR_ENCODING') && defined('PDO::SQLSRV_ENCODING_UTF8')) {
    $pdo->setAttribute(PDO::SQLSRV_ATTR_ENCODING, PDO::SQLSRV_ENCODING_UTF8);
  }

  return $pdo;
}

/** @param array{server: string, port: int, database: string, user: string, password: string} $destino */
function conectarMysql(array $destino, bool $conBase): PDO
{
  if (!extension_loaded('pdo_mysql')) {
    fwrite(STDERR, "Falta la extensión pdo_mysql de PHP.\n");
    exit(1);
  }
  $dsn = 'mysql:host=' . $destino['server'] . ';port=' . $destino['port'] . ';charset=utf8mb4';
  if ($conBase) {
    $dsn .= ';dbname=' . $destino['database'];
  }
  $pdo = new PDO($dsn, $destino['user'], $destino['password'], [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    PDO::ATTR_EMULATE_PREPARES => false,
    PDO::MYSQL_ATTR_INIT_COMMAND => "SET SESSION sql_mode = 'NO_ENGINE_SUBSTITUTION'",
  ]);

  return $pdo;
}

function tablasDestino(PDO $pdo, string $database): int
{
  $stmt = $pdo->prepare(
    "SELECT COUNT(*) FROM information_schema.tables
     WHERE table_schema = :db AND table_type = 'BASE TABLE'"
  );
  $stmt->execute(['db' => $database]);

  return (int) $stmt->fetchColumn();
}

/** @return list<string> */
function clavePrimaria(PDO $pdo, string $tabla): array
{
  $stmt = $pdo->prepare(
    'SELECT c.name AS nombre
     FROM sys.indexes i
     INNER JOIN sys.tables t ON t.object_id = i.object_id
     INNER JOIN sys.schemas s ON s.schema_id = t.schema_id
     INNER JOIN sys.index_columns ic ON ic.object_id = i.object_id AND ic.index_id = i.index_id
     INNER JOIN sys.columns c ON c.object_id = ic.object_id AND c.column_id = ic.column_id
     WHERE i.is_primary_key = 1 AND s.name = \'dbo\' AND t.name = :tabla
     ORDER BY ic.key_ordinal'
  );
  $stmt->execute(['tabla' => $tabla]);
  $claves = [];
  while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
    $claves[] = (string) $row['nombre'];
  }

  return $claves;
}

function sqlMayor(array $pk): string
{
  $partes = [];
  $total = count($pk);
  for ($i = 0; $i < $total; $i++) {
    $trozo = [];
    for ($j = 0; $j < $i; $j++) {
      $trozo[] = qiSql($pk[$j]) . ' = ?';
    }
    $trozo[] = qiSql($pk[$i]) . ' > ?';
    $partes[] = '(' . implode(' AND ', $trozo) . ')';
  }

  return implode(' OR ', $partes);
}

/** @param array<string, mixed> $ultima */
function paramsMayor(array $pk, array $ultima): array
{
  $params = [];
  $total = count($pk);
  for ($i = 0; $i < $total; $i++) {
    for ($j = 0; $j <= $i; $j++) {
      $params[] = valorFila($ultima, $pk[$j]);
    }
  }

  return $params;
}

/** @param array<string, mixed> $fila */
function firmaPk(array $pk, array $fila): string
{
  $partes = [];
  foreach ($pk as $columna) {
    $valor = valorFila($fila, $columna);
    if ($valor instanceof DateTimeInterface) {
      $valor = $valor->format('Y-m-d H:i:s.u');
    }
    $partes[] = is_scalar($valor) || $valor === null ? (string) $valor : serialize($valor);
  }

  return implode("\x1e", $partes);
}

/** @param array<string, mixed> $fila */
function valorFila(array $fila, string $nombre): mixed
{
  if (array_key_exists($nombre, $fila)) {
    return $fila[$nombre];
  }
  foreach ($fila as $clave => $valor) {
    if (strcasecmp((string) $clave, $nombre) === 0) {
      return $valor;
    }
  }

  return null;
}

/** @return list<string> */
function tablasOrigen(PDO $pdo): array
{
  $nombres = [];
  $stmt = $pdo->query(
    "SELECT t.name AS nombre
     FROM sys.tables t
     INNER JOIN sys.schemas s ON s.schema_id = t.schema_id
     WHERE t.is_ms_shipped = 0 AND s.name = 'dbo'
     ORDER BY t.name"
  );
  while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
    $nombres[] = (string) $row['nombre'];
  }

  return $nombres;
}

/** @param resource $log */
function copiarTabla(PDO $sqlsrv, PDO $mysql, string $tabla, $log, int &$fechas): int
{
  $stmt = $sqlsrv->prepare(
    'SELECT c.name AS nombre, c.is_computed AS calculada
     FROM sys.columns c
     INNER JOIN sys.tables t ON t.object_id = c.object_id
     INNER JOIN sys.schemas s ON s.schema_id = t.schema_id
     WHERE s.name = \'dbo\' AND t.name = :tabla
     ORDER BY c.column_id'
  );
  $stmt->execute(['tabla' => $tabla]);
  $origenCols = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];

  $metaStmt = $mysql->prepare(
    'SELECT COLUMN_NAME, COLUMN_TYPE, IS_NULLABLE, EXTRA
     FROM information_schema.COLUMNS
     WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :tabla
     ORDER BY ORDINAL_POSITION'
  );
  $metaStmt->execute(['tabla' => $tabla]);
  $destino = [];
  while ($row = $metaStmt->fetch(PDO::FETCH_ASSOC)) {
    $destino[strtolower((string) $row['COLUMN_NAME'])] = $row;
  }
  if ($destino === []) {
    throw new RuntimeException("No existe la tabla {$tabla} en MySQL");
  }

  $usar = [];
  foreach ($origenCols as $col) {
    $nombre = (string) $col['nombre'];
    $clave = strtolower(identificador($nombre));
    if (!isset($destino[$clave])) {
      if (!empty($col['calculada'])) {
        continue;
      }
      throw new RuntimeException("Falta la columna {$tabla}.{$nombre} en MySQL");
    }
    $usar[] = [
      'src' => $nombre,
      'dest' => (string) $destino[$clave]['COLUMN_NAME'],
      'tipo' => (string) $destino[$clave]['COLUMN_TYPE'],
      'nulo' => strtoupper((string) $destino[$clave]['IS_NULLABLE']) === 'YES',
      'identidad' => stripos((string) $destino[$clave]['EXTRA'], 'auto_increment') !== false,
    ];
  }

  if ($usar === []) {
    throw new RuntimeException("La tabla {$tabla} no tiene columnas que copiar");
  }

  $listaSrc = implode(', ', array_map(static fn (array $c): string => qiSql($c['src']), $usar));
  $listaDest = implode(', ', array_map(static fn (array $c): string => qi($c['dest']), $usar));
  $marcas = '(' . implode(', ', array_fill(0, count($usar), '?')) . ')';
  $tamano = max(1, min(80, intdiv(1500, count($usar))));
  $pk = clavePrimaria($sqlsrv, $tabla);
  $orden = implode(', ', array_map(static fn (string $col): string => qiSql($col), $pk));
  $copiadas = 0;
  $ultima = null;
  $firmaAnterior = '';

  while (true) {
    if ($pk === []) {
      $lectura = $sqlsrv->query('SELECT ' . $listaSrc . ' FROM ' . qiSql($tabla));
      $filas = $lectura === false ? [] : ($lectura->fetchAll(PDO::FETCH_ASSOC) ?: []);
    } elseif ($ultima === null) {
      $lectura = $sqlsrv->query(
        'SELECT TOP ' . $tamano . ' ' . $listaSrc . ' FROM ' . qiSql($tabla) . ' ORDER BY ' . $orden
      );
      $filas = $lectura === false ? [] : ($lectura->fetchAll(PDO::FETCH_ASSOC) ?: []);
    } else {
      $lectura = $sqlsrv->prepare(
        'SELECT TOP ' . $tamano . ' ' . $listaSrc . ' FROM ' . qiSql($tabla)
        . ' WHERE ' . sqlMayor($pk) . ' ORDER BY ' . $orden
      );
      $lectura->execute(paramsMayor($pk, $ultima));
      $filas = $lectura->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }
    if ($filas === []) {
      break;
    }

    foreach (array_chunk($filas, $tamano) as $grupo) {
      $valoresSql = [];
      $params = [];
      foreach ($grupo as $fila) {
        $valoresSql[] = $marcas;
        foreach ($usar as $col) {
          $params[] = valorMysql(valorFila($fila, $col['src']), $col, $tabla, $log, $fechas);
        }
      }
      try {
        $mysql->prepare(
          'INSERT INTO ' . qi($tabla) . " ({$listaDest}) VALUES " . implode(', ', $valoresSql)
        )->execute($params);
      } catch (PDOException $e) {
        throw new RuntimeException($tabla . ': ' . $e->getMessage(), 0, $e);
      }
    }
    $copiadas += count($filas);
    if ($pk === [] || count($filas) < $tamano) {
      break;
    }
    $ultima = $filas[count($filas) - 1];
    $firma = firmaPk($pk, $ultima);
    if ($firma === $firmaAnterior) {
      throw new RuntimeException("No avanza la lectura de {$tabla}");
    }
    $firmaAnterior = $firma;
  }

  foreach ($usar as $col) {
    if (!$col['identidad']) {
      continue;
    }
    $max = $mysql->query('SELECT MAX(' . qi($col['dest']) . ') FROM ' . qi($tabla))->fetchColumn();
    if ($max !== null && $max !== false && is_numeric($max)) {
      $siguiente = (int) $max + 1;
      $mysql->exec('ALTER TABLE ' . qi($tabla) . ' AUTO_INCREMENT = ' . $siguiente);
    }
    break;
  }

  return $copiadas;
}

/**
 * @param array{src: string, dest: string, tipo: string, nulo: bool, identidad: bool} $col
 * @param resource $log
 */
function valorMysql(mixed $valor, array $col, string $tabla, $log, int &$fechas): mixed
{
  if (is_bool($valor)) {
    $valor = $valor ? 1 : 0;
  }
  if ($valor instanceof DateTimeInterface) {
    $valor = $valor->format('Y-m-d H:i:s');
  }
  if (is_resource($valor)) {
    $leido = stream_get_contents($valor);
    $valor = $leido === false ? null : $leido;
  }

  $tipo = strtolower($col['tipo']);
  if ($valor === null) {
    return $col['nulo'] ? null : (esFecha($tipo) ? fechaMinima($tipo) : null);
  }

  if (esFecha($tipo)) {
    $normal = normalizarFecha((string) $valor, $tipo);
    if ($normal === null) {
      $fechas++;
      if ($fechas <= 200) {
        fwrite($log, "Fecha {$tabla}.{$col['src']}: " . str_replace(["\r", "\n"], ' ', (string) $valor) . "\n");
      }
      return $col['nulo'] ? null : fechaMinima($tipo);
    }
    return $normal;
  }

  if (str_contains($tipo, 'tinyint') && is_string($valor) && strlen($valor) === 1 && ($valor === "\x00" || $valor === "\x01")) {
    return ord($valor);
  }

  if (is_string($valor) && str_contains($tipo, 'char(36)') && strlen($valor) === 38 && $valor[0] === '{') {
    return substr($valor, 1, 36);
  }

  if (is_string($valor) && preg_match('/^(?:var)?char\((\d+)\)/', $tipo, $m) === 1) {
    $max = (int) $m[1];
    if (mb_strlen($valor) > $max) {
      fwrite($log, "Recorte {$tabla}.{$col['src']} a {$max} caracteres\n");
      return mb_substr($valor, 0, $max);
    }
  }

  return $valor;
}

function esFecha(string $tipo): bool
{
  return str_contains($tipo, 'date') || str_contains($tipo, 'time');
}

function fechaMinima(string $tipo): string
{
  if (str_starts_with($tipo, 'time')) {
    return '00:00:00';
  }
  if (str_starts_with($tipo, 'date') && !str_contains($tipo, 'datetime')) {
    return '1000-01-01';
  }

  return '1000-01-01 00:00:00';
}

function normalizarFecha(string $valor, string $tipo): ?string
{
  $valor = trim($valor);
  if ($valor === '' || str_starts_with($valor, '0000')) {
    return null;
  }
  if (preg_match('/^(\d{4})-(\d{2})-(\d{2})(?:[ T](\d{2}):(\d{2}):(\d{2}))?/', $valor, $m) !== 1) {
    return null;
  }
  $anio = (int) $m[1];
  $mes = (int) $m[2];
  $dia = (int) $m[3];
  if ($anio < 1000 || $anio > 9999 || !checkdate($mes, $dia, $anio)) {
    return null;
  }
  if (str_starts_with($tipo, 'time')) {
    return sprintf('%02d:%02d:%02d', (int) ($m[4] ?? 0), (int) ($m[5] ?? 0), (int) ($m[6] ?? 0));
  }
  if (str_starts_with($tipo, 'date') && !str_contains($tipo, 'datetime')) {
    return sprintf('%04d-%02d-%02d', $anio, $mes, $dia);
  }
  $hora = sprintf('%02d:%02d:%02d', (int) ($m[4] ?? 0), (int) ($m[5] ?? 0), (int) ($m[6] ?? 0));

  return sprintf('%04d-%02d-%02d %s', $anio, $mes, $dia, $hora);
}

function qi(string $nombre): string
{
  return '`' . str_replace('`', '``', identificador($nombre)) . '`';
}

function qiSql(string $nombre): string
{
  return '[' . str_replace(']', ']]', $nombre) . ']';
}

function identificador(string $nombre): string
{
  if (strlen($nombre) <= 64) {
    return $nombre;
  }

  return substr($nombre, 0, 55) . '_' . substr(md5($nombre), 0, 8);
}
