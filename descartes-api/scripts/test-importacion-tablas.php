<?php

declare(strict_types=1);

/**
 * Prueba de ImportacionTablaService contra una base MySQL de pruebas (con el esquema de Descartes 2.0 cargado).
 *
 * Uso:  php scripts/test-importacion-tablas.php [base] [usuario] [clave]
 * Por defecto: migracion_excel_prueba, root, sin clave (XAMPP local). NO usar contra una base con datos reales:
 * la prueba inserta y borra filas de prueba en Vales, Facturas, ArtBarras y Auxiliar.
 */

use Descartes\Api\Database\MysqlCompatPdo;
use Descartes\Api\Services\Importacion\ImportacionFilaValidator;
use Descartes\Api\Services\Importacion\ImportacionTablaService;

require __DIR__ . '/../vendor/autoload.php';

$base = $argv[1] ?? 'migracion_excel_prueba';
$usuario = $argv[2] ?? 'root';
$clave = $argv[3] ?? '';
$pdo = new MysqlCompatPdo(
  "mysql:host=127.0.0.1;dbname={$base};charset=utf8mb4",
  $usuario,
  $clave,
  [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
);
$servicio = new ImportacionTablaService($pdo);

$fallos = 0;
function comprobar(string $nombre, bool $ok, string $detalle = ''): void
{
  global $fallos;
  echo ($ok ? '[ok]   ' : '[FALLO] ') . $nombre . ($ok || $detalle === '' ? '' : " -> {$detalle}") . PHP_EOL;
  if (!$ok) {
    $fallos++;
  }
}
function hoja(string $tabla): array
{
  return ImportacionFilaValidator::hoja('tabla-' . strtolower($tabla)) ?? throw new RuntimeException("Sin hoja {$tabla}");
}
function fila(int $n, array $datos): array
{
  return ['fila' => $n, 'datos' => $datos];
}

foreach (['Vales', 'Facturas', 'ArtBarras', 'Auxiliar'] as $t) {
  $pdo->exec("DELETE FROM `{$t}`");
}

// Definicion de columnas desde la base de datos
$def = $servicio->definicion('AlbaranesVentasCab');
comprobar('definicion AlbaranesVentasCab: columnas', $def !== null && count($def['columnas']) > 100, (string) count($def['columnas'] ?? []));
comprobar('definicion AlbaranesVentasCab: clave', ($def['pk'] ?? []) === ['Empresa', 'Tipo', 'Albaran'], json_encode($def['pk'] ?? []));
comprobar('definicion de tabla inexistente = null', $servicio->definicion('NoExiste') === null);

// Simulacro: no escribe
$filas = [
  fila(2, ['Empresa' => '001', 'Codigo' => '10', 'Fecha' => '2026-11-30 10:35:22.123']),
  fila(3, ['Empresa' => '001', 'Codigo' => '11']),
  fila(4, ['Empresa' => '001', 'Codigo' => 'abc']),     // entero invalido
  fila(5, ['Empresa' => '001', 'Codigo' => '10']),      // clave repetida en el lote
  fila(6, ['Codigo' => '12']),                          // sin clave completa
];
$r = $servicio->importar('tabla-vales', hoja('Vales'), $filas, true, ['columnas' => ['Empresa', 'Codigo', 'Fecha']]);
comprobar('simulacro Vales: se crearian 2', $r['creadas'] === 2, json_encode($r));
comprobar('simulacro Vales: 3 errores', count($r['errores']) === 3, json_encode($r['errores']));
comprobar('simulacro no escribe', (int) $pdo->query('SELECT COUNT(*) FROM Vales')->fetchColumn() === 0);

// Importacion real
$real = [
  fila(2, ['Empresa' => '001', 'Codigo' => '10', 'Fecha' => '2026-11-30 10:35:22.123']),
  fila(3, ['Empresa' => '001', 'Codigo' => '11']),
];
$r = $servicio->importar('tabla-vales', hoja('Vales'), $real, false, ['columnas' => ['Empresa', 'Codigo', 'Fecha']]);
comprobar('importacion Vales: 2 creadas', $r['creadas'] === 2 && $r['errores'] === [], json_encode($r));
$fecha = $pdo->query("SELECT Fecha FROM Vales WHERE Codigo = 10")->fetchColumn();
comprobar('fecha guardada', str_starts_with((string) $fecha, '2026-11-30 10:35:22'), (string) $fecha);
$nulo = $pdo->query("SELECT Fecha FROM Vales WHERE Codigo = 11")->fetchColumn();
comprobar('celda vacia en columna que admite NULL = NULL', $nulo === null, var_export($nulo, true));

// No sobrescribe
$r = $servicio->importar('tabla-vales', hoja('Vales'), $real, false, ['columnas' => ['Empresa', 'Codigo', 'Fecha']]);
comprobar('segunda importacion: 2 omitidas, 0 creadas', $r['omitidas'] === 2 && $r['creadas'] === 0, json_encode($r));
comprobar('sigue habiendo 2 filas', (int) $pdo->query('SELECT COUNT(*) FROM Vales')->fetchColumn() === 2);

// Clave que se parece por mayusculas/espacios (la base la considera igual)
$r = $servicio->importar('tabla-facturas', hoja('Facturas'), [fila(2, ['Empresa' => '001', 'FacturaTipo' => 'v', 'Factura' => '5'])], false, ['columnas' => ['Empresa', 'FacturaTipo', 'Factura']]);
$r2 = $servicio->importar('tabla-facturas', hoja('Facturas'), [fila(2, ['Empresa' => '001 ', 'FacturaTipo' => 'V', 'Factura' => '5'])], false, ['columnas' => ['Empresa', 'FacturaTipo', 'Factura']]);
comprobar('clave igual sin distinguir mayusculas ni espacios: se omite', $r['creadas'] === 1 && $r2['omitidas'] === 1, json_encode([$r, $r2]));

// Texto vacio ('') frente a NULL y binarios
$col = $pdo->query("SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'Facturas' AND DATA_TYPE IN ('varchar','char') AND IS_NULLABLE = 'YES' AND COLUMN_NAME NOT IN ('Empresa','FacturaTipo') LIMIT 1")->fetchColumn();
$r = $servicio->importar('tabla-facturas', hoja('Facturas'), [
  fila(2, ['Empresa' => '001', 'FacturaTipo' => 'V', 'Factura' => '6', $col => "''"]),
  fila(3, ['Empresa' => '001', 'FacturaTipo' => 'V', 'Factura' => '7']),
], false, ['columnas' => ['Empresa', 'FacturaTipo', 'Factura', $col]]);
$vacio = $pdo->query("SELECT `{$col}` FROM Facturas WHERE Factura = 6")->fetchColumn();
$nulo = $pdo->query("SELECT `{$col}` FROM Facturas WHERE Factura = 7")->fetchColumn();
comprobar("marca '' = texto vacio y celda vacia = NULL ({$col})", $r['creadas'] === 2 && $vacio === '' && $nulo === null, json_encode([$vacio, $nulo, $r['errores']]));

$r = $servicio->importar('tabla-artbarras', hoja('ArtBarras'), [fila(2, ['Ean' => '8412345678905', 'Codigo' => '1600', 'upsize_ts' => '0x00000000000007D0'])], false, ['columnas' => ['Ean', 'Codigo', 'upsize_ts']]);
$bin = $pdo->query("SELECT HEX(upsize_ts) FROM ArtBarras WHERE Ean = '8412345678905'")->fetchColumn();
comprobar('binario hexadecimal', $r['creadas'] === 1 && $bin === '00000000000007D0', json_encode([$r, $bin]));

// Longitud maxima
$r = $servicio->importar('tabla-artbarras', hoja('ArtBarras'), [fila(2, ['Ean' => '1', 'Codigo' => str_repeat('9', 40)])], true, ['columnas' => ['Ean', 'Codigo']]);
comprobar('texto demasiado largo = error', count($r['errores']) === 1, json_encode($r['errores']));

// Tabla sin clave primaria: solo si esta vacia al empezar la hoja
$def = $servicio->definicion('Auxiliar');
comprobar('Auxiliar sin clave primaria', $def !== null && $def['pk'] === [], json_encode($def['pk'] ?? null));
$colAux = $def['columnas'][0]['clave'];
$r1 = $servicio->importar('tabla-auxiliar', hoja('Auxiliar'), [fila(2, [$colAux => 'a'])], false, ['columnas' => [$colAux], 'inicio' => true]);
$r2 = $servicio->importar('tabla-auxiliar', hoja('Auxiliar'), [fila(2, [$colAux => 'b'])], false, ['columnas' => [$colAux], 'inicio' => false]);
$r3 = $servicio->importar('tabla-auxiliar', hoja('Auxiliar'), [fila(2, [$colAux => 'c'])], false, ['columnas' => [$colAux], 'inicio' => true]);
comprobar('tabla vacia: carga el primer lote y los siguientes', $r1['creadas'] === 1 && $r2['creadas'] === 1, json_encode([$r1, $r2]));
comprobar('tabla con datos al inicio: se omite entera', ($r3['tablaOmitida'] ?? false) === true && $r3['creadas'] === 0, json_encode($r3));

// Falta una columna de clave
try {
  $servicio->importar('tabla-vales', hoja('Vales'), [fila(2, ['Codigo' => '99'])], true, ['columnas' => ['Codigo']]);
  comprobar('falta columna de clave = excepcion', false);
} catch (InvalidArgumentException $e) {
  comprobar('falta columna de clave = excepcion', true);
}

foreach (['Vales', 'Facturas', 'ArtBarras', 'Auxiliar'] as $t) {
  $pdo->exec("DELETE FROM `{$t}`");
}
echo PHP_EOL . ($fallos === 0 ? 'Todo correcto.' : "{$fallos} fallos.") . PHP_EOL;
exit($fallos === 0 ? 0 : 1);
