<?php

declare(strict_types=1);

/**
 * Prueba de humo de la exportación / importación del catálogo en Excel (Utilidades).
 *
 * Exporta, vuelve a leer el libro, simula la importación del propio fichero (no debe dar errores ni
 * cambiar nada) y prueba una importación real con una macrofamilia, familia, subfamilia y artículo
 * de prueba, que se borran al terminar.
 * Uso: php scripts/smoke-catalogo-excel-mysql.php [base]
 */

use Descartes\Api\Database\MysqlCompatPdo;
use Descartes\Api\Repositories\ArtPreciosRepository;
use Descartes\Api\Repositories\ArticuloStockRepository;
use Descartes\Api\Services\ArticuloService;
use Descartes\Api\Services\DependencyCheckService;
use Descartes\Api\Services\MantenimientoService;
use Descartes\Api\Services\TiendaAlmacenService;
use Descartes\Api\Services\Utilidades\CatalogoExcelService;
use Descartes\Api\Services\Utilidades\XlsxReader;
use Descartes\Api\Services\Utilidades\XlsxWriter;

require dirname(__DIR__) . '/vendor/autoload.php';

$base = $argv[1] ?? 'loxarel';
if (!preg_match('/^[A-Za-z0-9_]+$/', $base)) {
  fwrite(STDERR, "Nombre de base no válido\n");
  exit(1);
}

$pdo = new MysqlCompatPdo(
  'mysql:host=' . (getenv('SMOKE_MYSQL_HOST') ?: '127.0.0.1') . ';port=3306;dbname=' . $base . ';charset=utf8mb4',
  getenv('SMOKE_MYSQL_USER') ?: 'root',
  getenv('SMOKE_MYSQL_PASS') ?: '',
  [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]
);

$fallos = [];
$check = function (string $nombre, bool $ok) use (&$fallos): void {
  echo ($ok ? '  ok   ' : '  FALLO ') . $nombre . PHP_EOL;
  if (!$ok) {
    $fallos[] = $nombre;
  }
};

$mantenimiento = new MantenimientoService(
  $pdo,
  new DependencyCheckService($pdo),
  new TiendaAlmacenService($pdo),
  new ArticuloService($pdo, new ArtPreciosRepository($pdo), new ArticuloStockRepository($pdo))
);
$svc = new CatalogoExcelService($pdo, $mantenimiento);
$todo = fn (string $m, string $a): bool => true;
$nada = fn (string $m, string $a): bool => false;

$fichero = tempnam(sys_get_temp_dir(), 'smk');
$fichero2 = tempnam(sys_get_temp_dir(), 'smk');
$contar = fn (string $tabla): int => (int) $pdo->query("SELECT COUNT(*) FROM {$tabla}")->fetchColumn();
$antes = ['Articulos' => $contar('Articulos'), 'Familias' => $contar('Familias'), 'Subfamilias' => $contar('Subfamilias'), 'MacroFamilias' => $contar('MacroFamilias')];
const M = '9901';
const F = 'ZZSMF';
const S = 'ZZSMS';
const A = 'ZZSMART';

$limpiar = function () use ($pdo): void {
  $pdo->exec("DELETE FROM Articulos WHERE RTRIM(Codigo) = '" . A . "'");
  $pdo->exec("DELETE FROM Subfamilias WHERE RTRIM(Subfamilia) = '" . S . "'");
  $pdo->exec("DELETE FROM Familias WHERE RTRIM(Codigo) = '" . F . "'");
  $pdo->exec("DELETE FROM MacroFamilias WHERE RTRIM(Codigo) = '" . M . "'");
};

try {
  $limpiar();

  // Exportación y relectura.
  $cuenta = $svc->exportar($fichero);
  $check('exporta las cuatro hojas', array_keys($cuenta) === ['macrofamilias', 'familias', 'subfamilias', 'articulos']);
  $check('exporta todos los artículos', $cuenta['articulos'] === $antes['Articulos']);
  $libro = (new XlsxReader())->leer($fichero);
  $check('el libro tiene las hojas esperadas', array_keys($libro) === ['Macrofamilias', 'Familias', 'Subfamilias', 'Artículos']);
  $check('la primera fila son las cabeceras', ($libro['Artículos'][0][0] ?? '') === 'Codigo' && ($libro['Artículos'][0][1] ?? '') === 'Descripcion' && ($libro['Artículos'][0][2] ?? '') === 'Familia' && ($libro['Artículos'][0][6] ?? '') === 'Impuesto' && count($libro['Artículos'][0]) > 60);
  $check('hay una fila de cabecera más los artículos', count($libro['Artículos']) === $antes['Articulos'] + 1);

  // Importar el propio fichero: sin errores y sin cambios.
  $res = $svc->importar($fichero, true, $todo);
  $check('importar lo exportado (simulación) no da errores', $res['errores'] === 0 && $res['simulado'] === true && $res['aplicado'] === false);
  if ($res['errores'] !== 0) {
    foreach ($res['hojas'] as $h) {
      foreach ($h['detalle'] as $d) {
        echo "      {$h['hoja']} fila {$d['fila']} {$d['codigo']}: {$d['mensaje']}\n";
      }
    }
  }
  $check('la simulación actualiza todos los artículos existentes', ($res['hojas'][3]['actualizados'] ?? -1) === $antes['Articulos']);

  // Referencias de las tablas auxiliares existentes para el artículo de prueba.
  $agrupacion = trim((string) $pdo->query('SELECT Codigo FROM Agrupaciones ORDER BY Codigo LIMIT 1')->fetchColumn());
  $proveedor = trim((string) $pdo->query('SELECT Codigo FROM Proveedores ORDER BY Codigo LIMIT 1')->fetchColumn());
  $impuesto = trim((string) $pdo->query('SELECT Codigo FROM Impuestos ORDER BY Codigo LIMIT 1')->fetchColumn());

  $verErr = function (array $r): void { foreach ($r["hojas"] as $h) { foreach ($h["detalle"] as $d) { echo "      {$h["hoja"]} fila {$d["fila"]} {$d["codigo"]}: {$d["mensaje"]}\n"; } } };
  $libroNuevo = function (array $filaArticulo) use ($fichero2): void {
    $w = new XlsxWriter();
    $w->anadirHoja('Macrofamilias', ['Código', 'Descripción'], [[M, 'SMOKE MACRO']]);
    $w->anadirHoja('Familias', ['Código', 'Descripción', 'Código macrofamilia'], [[F, 'SMOKE FAMILIA', M]]);
    $w->anadirHoja('Subfamilias', ['Código', 'Descripción', 'Código familia'], [[S, 'SMOKE SUBFAMILIA', F]]);
    $w->anadirHoja(
      'Artículos',
      ['Codigo', 'Descripcion', 'Familia', 'Subfamilia', 'Agrupacion', 'UltProveedor', 'Impuesto', 'PrecioVen1', 'Activo (SI/NO)'],
      [$filaArticulo]
    );
    $w->guardar($fichero2);
  };

  // Una fila con error: no se guarda nada (todo o nada).
  $libroNuevo([A, 'ARTICULO SMOKE', F, 'NOEXISTE', $agrupacion, $proveedor, $impuesto, '12,50', 'SI']);
  $res = $svc->importar($fichero2, false, $todo); $verErr($res);
  $check('un error impide guardar todo el fichero', $res['errores'] === 1 && $res['aplicado'] === false);
  $check('el error indica la subfamilia inexistente', str_contains($res['hojas'][3]['detalle'][0]['mensaje'] ?? '', 'NOEXISTE'));
  $check('no se ha creado nada tras el error', $contar('MacroFamilias') === $antes['MacroFamilias'] && $contar('Articulos') === $antes['Articulos']);

  // Importación correcta con la cadena macro → familia → subfamilia → artículo en el mismo fichero.
  $libroNuevo([A, 'ARTICULO SMOKE', F, S, $agrupacion, $proveedor, $impuesto, '12,50', 'SI']);
  $res = $svc->importar($fichero2, true, $todo);
  $check('simular no guarda', $res['errores'] === 0 && $res['aplicado'] === false && $contar('Articulos') === $antes['Articulos']);
  $res = $svc->importar($fichero2, false, $nada);
  $check('sin permisos no se crea nada', $res['errores'] === 4 && $res['aplicado'] === false && $contar('Articulos') === $antes['Articulos']);
  $res = $svc->importar($fichero2, false, $todo); $verErr($res);
  $check('importación real: una fila creada por hoja', $res['errores'] === 0 && $res['aplicado'] === true
    && array_sum(array_column($res['hojas'], 'creados')) === 4);
  $art = $pdo->query("SELECT Descripcion, Familia, Subfamilia, PrecioVen1 FROM Articulos WHERE RTRIM(Codigo) = '" . A . "'")->fetch();
  $check('el artículo se guarda con su familia, subfamilia y precio', $art && trim((string) $art['Familia']) === F
    && trim((string) $art['Subfamilia']) === S && abs((float) $art['PrecioVen1'] - 12.5) < 0.001);

  // Reimportar con otra descripción y una celda vacía: actualiza y no borra lo que no viene.
  $libroNuevo([A, 'ARTICULO SMOKE CAMBIADO', '', '', '', '', '', '', '']);
  $res = $svc->importar($fichero2, false, $todo); $verErr($res);
  $art = $pdo->query("SELECT Descripcion, Familia, PrecioVen1 FROM Articulos WHERE RTRIM(Codigo) = '" . A . "'")->fetch();
  $check('reimportar actualiza la descripción', $res['errores'] === 0 && trim((string) $art['Descripcion']) === 'ARTICULO SMOKE CAMBIADO');
  $check('las celdas vacías no cambian el dato', trim((string) $art['Familia']) === F && abs((float) $art['PrecioVen1'] - 12.5) < 0.001);

  // Columnas de la tabla que la ficha no conoce (Sectorial) y las que sí (Alternativo), sin hoja de familias.
  $w = new XlsxWriter();
  $w->anadirHoja('Artículos', ['Codigo', 'Alternativo', 'Sectorial', 'PrecioUltimo'], [[A, 'ALT-SMK', 'S', '999']]);
  $w->guardar($fichero2);
  $res = $svc->importar($fichero2, false, $todo); $verErr($res);
  $art = $pdo->query("SELECT Alternativo, Sectorial, PrecioUltimo FROM Articulos WHERE RTRIM(Codigo) = '" . A . "'")->fetch();
  $check('escribe una columna conocida y otra directa de la tabla', $res['errores'] === 0
    && trim((string) $art['Alternativo']) === 'ALT-SMK' && trim((string) $art['Sectorial']) === 'S');
  $check('las columnas informativas no se importan', abs((float) $art['PrecioUltimo'] - 999.0) > 0.001);

  // Un libro que no es de Excel.
  file_put_contents($fichero2, 'no es un zip');
  $falla = false;
  try {
    $svc->importar($fichero2, true, $todo);
  } catch (\InvalidArgumentException $e) {
    $falla = true;
  }
  $check('un fichero que no es .xlsx se rechaza', $falla);
} finally {
  $limpiar();
  @unlink($fichero);
  @unlink($fichero2);
}

$check('la prueba no deja datos', $contar('Articulos') === $antes['Articulos'] && $contar('Familias') === $antes['Familias']
  && $contar('Subfamilias') === $antes['Subfamilias'] && $contar('MacroFamilias') === $antes['MacroFamilias']);

if ($fallos !== []) {
  echo "\nFALLOS: " . count($fallos) . PHP_EOL;
  exit(1);
}
echo "\nOK\n";
