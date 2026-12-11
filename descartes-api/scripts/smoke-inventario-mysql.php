<?php

declare(strict_types=1);

/**
 * Prueba de humo del recuento de inventario contra una base MySQL de pruebas.
 *
 * Crea stock temporal de un artículo, congela, cuenta, hace una venta después de congelar y actualiza.
 * Comprueba que el ajuste deja el stock igual al contado (la venta no se pierde) y deshace los cambios.
 * Uso: php scripts/smoke-inventario-mysql.php <base> [almacen] [empresa]
 *   <base> es obligatoria. Escribe stock y traspasos de prueba: usar solo una base de pruebas.
 */

use Descartes\Api\Config\Database;
use Descartes\Api\Repositories\ArtBarrasRepository;
use Descartes\Api\Services\Inventario\InventarioRecuentoService;
use Descartes\Api\Services\TiendaAlmacenService;

require dirname(__DIR__) . '/vendor/autoload.php';

$base = $argv[1] ?? '';
$almacen = (int) ($argv[2] ?? 1);
$empresa = (string) ($argv[3] ?? '1');
if ($base === '' || !preg_match('/^[A-Za-z0-9_]+$/', $base)) {
  fwrite(STDERR, "Indique la base de datos de pruebas: php scripts/smoke-inventario-mysql.php <base> [almacen] [empresa]\n");
  exit(1);
}

$host = getenv('SMOKE_MYSQL_HOST') ?: '127.0.0.1';
$usuario = getenv('SMOKE_MYSQL_USER') ?: 'root';
$clave = getenv('SMOKE_MYSQL_PASS') ?: '';

// PDO directo para preparar y comprobar datos (SQL de MySQL) y PDO traductor para el servicio (T-SQL).
$raw = new PDO(
  'mysql:host=' . $host . ';port=3306;dbname=' . $base . ';charset=utf8mb4',
  $usuario,
  $clave,
  [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]
);
$pdo = Database::createPdo([
  'motor' => 'mysql',
  'server' => $host,
  'database' => $base,
  'user' => $usuario,
  'password' => $clave,
]);

$servicio = new InventarioRecuentoService($pdo, new ArtBarrasRepository($pdo), new TiendaAlmacenService($pdo));

$fallos = [];
$check = function (string $nombre, bool $ok) use (&$fallos): void {
  echo ($ok ? '  ok   ' : '  FALLO ') . $nombre . PHP_EOL;
  if (!$ok) {
    $fallos[] = $nombre;
  }
};

$anio = (int) date('Y');
$mes = (int) date('n');
$articulo = (string) $raw->query("SELECT RTRIM(Codigo) FROM Articulos WHERE FechaBaja IS NULL ORDER BY Codigo LIMIT 1")->fetchColumn();
$stockDe = function () use ($raw, $articulo, $almacen): float {
  $st = $raw->prepare(
    'SELECT COALESCE(SUM(Entradas - Salidas - Ventas + TraspasosEntradas - TraspasosSalidas), 0)
     FROM Stock WHERE RTRIM(Codigo) = :c AND Almacen = :a'
  );
  $st->execute(['c' => $articulo, 'a' => $almacen]);
  return round((float) $st->fetchColumn(), 4);
};

$previoInventario = (int) $raw->query("SELECT COUNT(*) FROM Inventario")->fetchColumn();
if ($previoInventario > 0) {
  fwrite(STDERR, "Hay un recuento abierto en esta base. No se ejecuta la prueba para no tocarlo.\n");
  exit(1);
}
if ($articulo === '') {
  fwrite(STDERR, "No hay artículos en la base.\n");
  exit(1);
}

$previoStockFilas = (int) $raw->query("SELECT COUNT(*) FROM Stock WHERE RTRIM(Codigo) = " . $raw->quote($articulo) . " AND Almacen = " . $almacen)->fetchColumn();
$previoUltTraspaso = $raw->query("SELECT UltAlbaranTra FROM Empresas_Ges WHERE Codigo = " . $raw->quote($empresa))->fetchColumn();
$previoFinventario = $raw->query("SELECT Finventario FROM Articulos WHERE RTRIM(Codigo) = " . $raw->quote($articulo))->fetchColumn();
// La tabla de auditoría la crea el servicio al construirse: se lee el último Id después de crearlo.
$auditoriaPrevia = (int) $raw->query("SELECT COALESCE(MAX(Id), 0) FROM InventarioAuditoria")->fetchColumn();
$albaranCreado = null;

echo "Inventario de prueba en almacén {$almacen} con el artículo {$articulo}:\n";
try {
  // Stock inicial de 10 unidades (una entrada de prueba).
  $raw->exec(
    "INSERT INTO Stock (Codigo, Almacen, `Año`, Mes, Entradas, ValorEntradas, Salidas, ValorSalidas, Ventas, ValorVentas,
       MargenEnvios, TraspasosEntradas, ValorTraspasosEntradas, TraspasosSalidas, ValorTraspasosSalidas)
     VALUES (" . $raw->quote($articulo) . ", {$almacen}, {$anio}, {$mes}, 10, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0)"
  );

  $servicio->congelar(['almacen' => $almacen, 'empresa' => $empresa, 'articuloDesde' => $articulo, 'articuloHasta' => $articulo]);
  $congelado = (float) $raw->query("SELECT StockFechaInventario FROM Inventario WHERE RTRIM(Articulo) = " . $raw->quote($articulo))->fetchColumn();
  $check('congelar guarda el stock de 10', abs($congelado - 10) < 0.0001);

  // Cuento 7 unidades.
  $servicio->anotar(['almacen' => $almacen, 'empresa' => $empresa, 'articulo' => $articulo, 'cantidad' => 7]);

  // Venta de 2 unidades después de congelar: el stock real pasa a 8.
  $raw->exec("UPDATE Stock SET Ventas = Ventas + 2 WHERE RTRIM(Codigo) = " . $raw->quote($articulo) . " AND Almacen = {$almacen}");
  $check('la venta deja el stock real en 8', abs($stockDe() - 8) < 0.0001);

  // Corrección de la cantidad contada: 6,5 con coma, después vuelve a 7. Negativa se rechaza.
  $corregido = $servicio->corregir(['almacen' => $almacen, 'empresa' => $empresa, 'articulo' => $articulo, 'cantidad' => '6,5', 'usuario' => 'SMOKE']);
  $check('corregir fija la cantidad contada (6,5)', abs((float) ($corregido['contado'] ?? 0) - 6.5) < 0.0001);
  $servicio->corregir(['almacen' => $almacen, 'empresa' => $empresa, 'articulo' => $articulo, 'cantidad' => 7, 'usuario' => 'SMOKE']);
  $check('corregir vuelve a dejar 7 contadas', (float) $raw->query("SELECT Inventario FROM Inventario WHERE RTRIM(Articulo) = " . $raw->quote($articulo))->fetchColumn() == 7.0);
  $negativa = false;
  try {
    $servicio->corregir(['almacen' => $almacen, 'empresa' => $empresa, 'articulo' => $articulo, 'cantidad' => -1]);
  } catch (\InvalidArgumentException $e) {
    $negativa = true;
  }
  $check('una cantidad contada negativa se rechaza', $negativa);

  // La vista previa muestra lo mismo que aplicará la actualización, sin cambiar nada.
  $previa = $servicio->previa(['almacen' => $almacen, 'empresa' => $empresa]);
  $linea = $previa['lineas'][0] ?? [];
  $check('la vista previa tiene la línea del artículo', ($linea['articulo'] ?? '') === $articulo);
  $check('la vista previa usa el stock real (8)', abs((float) ($linea['stockReal'] ?? -1) - 8) < 0.0001);
  $check('la vista previa calcula la diferencia (-1)', abs((float) ($linea['diferencia'] ?? 0) + 1) < 0.0001);
  $check('la vista previa no cambia el stock', abs($stockDe() - 8) < 0.0001);

  $res = $servicio->actualizar(['almacen' => $almacen, 'empresa' => $empresa]);
  $albaranCreado = $res['albaran'] ?? null;
  $check('la actualización genera un albarán de inventario', $albaranCreado !== null);
  $check('tras actualizar, el stock queda igual al contado (7)', abs($stockDe() - 7) < 0.0001);
  $check('el recuento se cierra al actualizar', (int) $raw->query("SELECT COUNT(*) FROM Inventario")->fetchColumn() === 0);

  // Auditoría: cada operación deja su registro (solo los creados por esta prueba).
  $operaciones = $raw->query("SELECT DISTINCT Operacion FROM InventarioAuditoria WHERE Id > " . $auditoriaPrevia)->fetchAll(PDO::FETCH_COLUMN);
  foreach (['CONGELAR', 'CONTAR', 'CORREGIR', 'AJUSTAR'] as $op) {
    $check("la auditoría registra {$op}", in_array($op, $operaciones, true));
  }
  $usuarioAuditoria = (string) $raw->query("SELECT Usuario FROM InventarioAuditoria WHERE Id > " . $auditoriaPrevia . " AND Operacion = 'CORREGIR' LIMIT 1")->fetchColumn();
  $check('la auditoría guarda el usuario de la petición', $usuarioAuditoria === 'SMOKE');
} catch (\Throwable $e) {
  $check('la prueba se ejecuta sin errores: ' . $e->getMessage(), false);
} finally {
  // Deshacer: stock, traspaso, contador y fecha de inventario del artículo tal como estaban.
  $raw->exec("DELETE FROM Stock WHERE RTRIM(Codigo) = " . $raw->quote($articulo) . " AND Almacen = {$almacen}");
  $raw->exec("DELETE FROM Inventario WHERE Almacen = {$almacen}");
  $raw->exec("DELETE FROM InventarioAuditoria WHERE Id > " . $auditoriaPrevia);
  if ($albaranCreado !== null) {
    $raw->exec("DELETE FROM AlbaranesTraspasoLin WHERE Empresa = " . $raw->quote($empresa) . " AND Albaran = " . (int) $albaranCreado);
    $raw->exec("DELETE FROM AlbaranesTraspasoCab WHERE Empresa = " . $raw->quote($empresa) . " AND Albaran = " . (int) $albaranCreado);
  }
  $raw->exec("UPDATE Empresas_Ges SET UltAlbaranTra = " . ($previoUltTraspaso === null ? 'NULL' : (int) $previoUltTraspaso) . " WHERE Codigo = " . $raw->quote($empresa));
  $raw->exec("UPDATE Articulos SET Finventario = " . ($previoFinventario === null ? 'NULL' : $raw->quote((string) $previoFinventario)) . " WHERE RTRIM(Codigo) = " . $raw->quote($articulo));
  echo "Datos de prueba eliminados.\n";
}

if ($fallos !== []) {
  echo 'FALLOS: ' . count($fallos) . PHP_EOL;
  exit(1);
}
echo "OK\n";
