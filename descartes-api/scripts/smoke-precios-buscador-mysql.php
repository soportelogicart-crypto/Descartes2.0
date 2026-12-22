<?php

declare(strict_types=1);

/**
 * Prueba de humo de los precios en los buscadores de artículos y del histórico de PVP.
 *
 * Crea artículos y albaranes de compra de prueba (ZZP...), comprueba cada caso y los borra al terminar.
 * Uso: php scripts/smoke-precios-buscador-mysql.php <base>
 *   <base> es obligatoria. Escribe datos de prueba: usar solo una base de pruebas.
 */

use Descartes\Api\Config\Database;
use Descartes\Api\Repositories\ArtBarrasRepository;
use Descartes\Api\Repositories\ArtPreciosRepository;
use Descartes\Api\Repositories\ArticuloStockRepository;
use Descartes\Api\Services\ArticuloService;
use Descartes\Api\Services\DependencyCheckService;
use Descartes\Api\Services\MantenimientoService;
use Descartes\Api\Services\TiendaAlmacenService;
use Descartes\Api\Services\Tpv\TpvArticuloService;
use Descartes\Api\Services\Utilidades\CatalogoExcelService;
use Descartes\Api\Services\Utilidades\XlsxWriter;

require dirname(__DIR__) . '/vendor/autoload.php';

$base = $argv[1] ?? '';
if (!preg_match('/^[A-Za-z0-9_]+$/', $base)) {
  fwrite(STDERR, "Indique la base de datos de pruebas: php scripts/smoke-precios-buscador-mysql.php <base>\n");
  exit(1);
}

$host = getenv('SMOKE_MYSQL_HOST') ?: '127.0.0.1';
$usuario = getenv('SMOKE_MYSQL_USER') ?: 'root';
$clave = getenv('SMOKE_MYSQL_PASS') ?: '';
$raw = new PDO("mysql:host={$host};port=3306;dbname={$base};charset=utf8mb4", $usuario, $clave, [
  PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
  PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
]);
$pdo = Database::createPdo([
  'motor' => 'mysql', 'server' => $host, 'database' => $base, 'user' => $usuario, 'password' => $clave,
]);

$fallos = [];
$check = function (string $nombre, bool $ok) use (&$fallos): void {
  echo ($ok ? '  ok    ' : '  FALLO ') . $nombre . PHP_EOL;
  if (!$ok) {
    $fallos[] = $nombre;
  }
};
$casi = static fn (mixed $a, float $b): bool => $a !== null && abs((float) $a - $b) < 0.001;

$mant = new MantenimientoService(
  $pdo,
  new DependencyCheckService($pdo),
  new TiendaAlmacenService($pdo),
  new ArticuloService($pdo, new ArtPreciosRepository($pdo), new ArticuloStockRepository($pdo))
);
$tpv = new TpvArticuloService($pdo, new ArtBarrasRepository($pdo));

$limpiar = function () use ($raw): void {
  $raw->exec("DELETE FROM AlbaranesComprasLin WHERE Empresa = 'ZZP'");
  $raw->exec("DELETE FROM AlbaranesCompraCab WHERE Empresa = 'ZZP'");
  $raw->exec("DELETE FROM Articulos WHERE Codigo LIKE 'ZZP%'");
  $raw->exec("DELETE FROM Familias WHERE Codigo = 'ZZPF'");
  $raw->exec("DELETE FROM Proveedores WHERE Codigo = 'ZZPP'");
  $raw->exec("DELETE FROM ArticulosPvpHistorico WHERE Articulo LIKE 'ZZP%'");
};
$insertar = function (string $tabla, array $fila) use ($raw): void {
  $cols = implode(', ', array_map(static fn (string $c): string => "`{$c}`", array_keys($fila)));
  $raw->prepare("INSERT INTO `{$tabla}` ({$cols}) VALUES (" . implode(', ', array_fill(0, count($fila), '?')) . ')')
    ->execute(array_values($fila));
};
$albaran = function (int $nro, string $fecha, array $lineas, int $actualizado = 1, int $devolucion = 0) use ($insertar): void {
  $insertar('AlbaranesCompraCab', [
    'Empresa' => 'ZZP', 'Albaran' => $nro, 'FechaAlbaran' => $fecha,
    'Actualizado' => $actualizado, 'AlbaranDevolucion' => $devolucion,
  ]);
  foreach ($lineas as $i => [$articulo, $cantidad, $precio, $dtos]) {
    $insertar('AlbaranesComprasLin', [
      'Empresa' => 'ZZP', 'Albaran' => $nro, 'NroLin' => $nro * 100 + $i, 'Articulo' => $articulo,
      'Cantidad' => $cantidad, 'Precio' => $precio,
      'PjeDto' => $dtos[0] ?? 0, 'Dto1' => $dtos[1] ?? 0, 'Dto2' => $dtos[2] ?? 0, 'Dto3' => $dtos[3] ?? 0,
    ]);
  }
};
$buscar = function (string $q, bool $verCompras = true) use ($mant): array {
  $res = $mant->list('articulos', ['ligero' => 1, 'precios' => 1, 'q' => $q], $verCompras);
  return array_column($res['items'], null, 'codigo');
};

try {
  $limpiar();
  $insertar('Familias', ['Codigo' => 'ZZPF', 'Descripcion' => 'FAMILIAZZP']);
  $insertar('Proveedores', ['Codigo' => 'ZZPP', 'RazonSocial' => 'PROVEEDORZZP']);
  foreach ([
    ['ZZPDOS', 10, 0], ['ZZPUNA', 10, 0], ['ZZPNADA', 10, 0], ['ZZPULT', 10, 4], ['ZZPDTO', 10, 0],
    ['ZZPDEV', 10, 0], ['ZZPPEND', 10, 0], ['ZZPREP', 10, 0], ['ZZPCERO', 0, 0],
  ] as [$cod, $pvp, $ultimo]) {
    $insertar('Articulos', [
      'Codigo' => $cod, 'Alternativo' => $cod === 'ZZPDOS' ? 'ALTZZP1' : '', 'Descripcion' => 'Prueba precios',
      'Familia' => 'ZZPF', 'UltProveedor' => 'ZZPP', 'PrecioVen1' => $pvp, 'PrecioVen2' => 0, 'PrecioUltimo' => $ultimo,
    ]);
  }
  $albaran(1, '2025-01-10', [['ZZPDOS', 5, 4, []], ['ZZPDTO', 1, 8, []], ['ZZPDEV', 1, 4, []], ['ZZPPEND', 1, 4, []], ['ZZPREP', 1, 4, []]]);
  $albaran(2, '2025-02-10', [['ZZPDOS', 5, 5, []], ['ZZPUNA', 1, 6, []], ['ZZPDTO', 1, 10, [10, 20, 0, 50]], ['ZZPDEV', -1, 7, []], ['ZZPREP', 1, 5, []], ['ZZPREP', 1, 6, []]]);
  $albaran(3, '2025-03-10', [['ZZPDEV', 1, 9, []]], 1, 1);
  $albaran(4, '2025-03-11', [['ZZPPEND', 1, 9, []]], 0, 0);
  $albaran(5, '2024-01-01', [['ZZPDOS', 5, 1, []]]);
  $albaran(6, '2025-04-01', [['ZZPDOS', 5, 0, []]]);

  echo "Búsqueda:\n";
  $check('encuentra por código alternativo', isset($buscar('ALTZZP1')['ZZPDOS']));
  $check('encuentra por descripción de familia', count($buscar('FAMILIAZZP')) === 9);
  $check('encuentra por código de familia', isset($buscar('ZZPF')['ZZPUNA']));
  $check('encuentra por proveedor', count($buscar('PROVEEDORZZP')) === 9);
  $sinPrecios = $mant->list('articulos', ['ligero' => 1, 'q' => 'ZZPDOS'])['items'][0];
  $check('sin precios=1 la respuesta no cambia', array_keys($sinPrecios) === ['codigo', 'descripcion', 'stockTotal']);

  echo "Compras:\n";
  $r = $buscar('ZZP');
  $p = $r['ZZPDOS']['precios'];
  $check('dos compras: última 5 y anterior 4 (ignora la línea a cero)', $casi($p['compraUltima'], 5) && $casi($p['compraAnterior'], 4));
  $check('fechas de cada compra', $p['compraUltimaFecha'] === '2025-02-10' && $p['compraAnteriorFecha'] === '2025-01-10');
  $check('variación +25 % y margen 50 %', $casi($p['compraVariacion'], 25) && $casi($p['margen'], 50));
  $p = $r['ZZPUNA']['precios'];
  $check('una compra: anterior y variación vacías', $casi($p['compraUltima'], 6) && $p['compraAnterior'] === null && $p['compraVariacion'] === null);
  $p = $r['ZZPNADA']['precios'];
  $check('sin compras: todo vacío, nunca 0', $p['compraUltima'] === null && $p['compraAnterior'] === null && $p['margen'] === null);
  $p = $r['ZZPULT']['precios'];
  $check('sin albaranes usa PrecioUltimo, sin fecha', $casi($p['compraUltima'], 4) && $p['compraUltimaFecha'] === null && $p['compraAnterior'] === null);
  $check('descuentos 10+20+0+50 sobre 10 = 3,6', $casi($r['ZZPDTO']['precios']['compraUltima'], 3.6));
  $check('ignora devoluciones y cantidades negativas', $casi($r['ZZPDEV']['precios']['compraUltima'], 4) && $r['ZZPDEV']['precios']['compraAnterior'] === null);
  $check('ignora albaranes sin actualizar', $casi($r['ZZPPEND']['precios']['compraUltima'], 4));
  $check('artículo repetido en un albarán cuenta una vez', $casi($r['ZZPREP']['precios']['compraUltima'], 6) && $casi($r['ZZPREP']['precios']['compraAnterior'], 4));
  $check('sin PVP no hay margen', $r['ZZPCERO']['precios']['margen'] === null);

  echo "Permisos:\n";
  $claves = array_keys($buscar('ZZPDOS', false)['ZZPDOS']['precios']);
  $check('sin compras:ver solo llega el PVP anterior', $claves === ['pvpAnterior', 'pvpFecha', 'pvpAprox']);
  $deTpv = fn (string $q, int $tarifa, bool $ver): array => array_column($tpv->buscar($q, $tarifa, 30, 'articulo', [], true, $ver), null, 'codigo');
  $check('TPV sin permiso tampoco recibe compras', array_keys($deTpv('ZZPDOS', 1, false)['ZZPDOS']['precios']) === $claves);
  $check('TPV con permiso recibe compras', $casi($deTpv('ZZPDOS', 1, true)['ZZPDOS']['precios']['compraUltima'], 5));

  echo "Histórico de PVP:\n";
  $filas = fn (string $c): int => (int) $raw->query("SELECT COUNT(*) FROM ArticulosPvpHistorico WHERE Articulo = '{$c}'")->fetchColumn();
  $check('sin cambios el anterior está vacío', $r['ZZPDOS']['precios']['pvpAnterior'] === null);
  $_SESSION['usuario'] = ['codigo' => 'SMOKE'];
  $tpv->guardarPrecioTarifa('ZZPDOS', 1, 10.0);
  $check('guardar el mismo precio no registra nada', $filas('ZZPDOS') === 0);
  $tpv->guardarPrecioTarifa('ZZPDOS', 1, 12.35);
  $p = $buscar('ZZPDOS')['ZZPDOS'];
  $check('cambio desde el TPV: anterior 10, actual 12,35, con fecha de hoy', $casi($p['precios']['pvpAnterior'], 10) && $casi($p['pvp'], 12.35) && $p['precios']['pvpFecha'] === date('Y-m-d') && !$p['precios']['pvpAprox']);
  $fila = $raw->query("SELECT * FROM ArticulosPvpHistorico WHERE Articulo = 'ZZPDOS'")->fetch();
  $check('guarda usuario y origen', $fila['Usuario'] === 'SMOKE' && $fila['Origen'] === 'TPV');
  $tpv->guardarPrecioTarifa('ZZPDOS', 2, 9.0);
  $tpv->guardarPrecioTarifa('ZZPDOS', 2, 9.5);
  $check('la tarifa 2 tiene su propio anterior', $casi($deTpv('ZZPDOS', 2, false)['ZZPDOS']['precios']['pvpAnterior'], 9));
  $check('y no altera el de la tarifa 1', $casi($deTpv('ZZPDOS', 1, false)['ZZPDOS']['precios']['pvpAnterior'], 10));
  $check('una tarifa a cero usa el anterior de la 1', $casi($deTpv('ZZPDOS', 3, false)['ZZPDOS']['precios']['pvpAnterior'], 10));
  $raw->exec("UPDATE Articulos SET PrecioVen1 = 15 WHERE Codigo = 'ZZPDOS'");
  $p = $buscar('ZZPDOS')['ZZPDOS']['precios'];
  $check('cambio hecho fuera: anterior 12,35 aproximado y sin fecha', $casi($p['pvpAnterior'], 12.35) && $p['pvpAprox'] && $p['pvpFecha'] === null);
  try {
    $mant->update('articulos', 'ZZPUNA', ['precioVen1' => 11.0]);
  } catch (\Throwable $e) {
    echo '        (ficha: ' . $e->getMessage() . ")\n";
  }
  $check('cambio desde la ficha registrado', $casi($buscar('ZZPUNA')['ZZPUNA']['precios']['pvpAnterior'], 10) && $filas('ZZPUNA') === 1);

  $libro = tempnam(sys_get_temp_dir(), 'smk');
  $xlsx = new XlsxWriter();
  $xlsx->anadirHoja('Artículos', ['Codigo', 'PrecioVen1'], [['ZZPREP', '13,25']]);
  $xlsx->guardar($libro);
  $excel = new CatalogoExcelService($pdo, $mant);
  $todo = static fn (string $m, string $a): bool => true;
  $excel->importar($libro, true, $todo);
  $check('simular el Excel no registra nada', $filas('ZZPREP') === 0);
  $excel->importar($libro, false, $todo);
  @unlink($libro);
  $check('cambio desde el Excel registrado con su origen', $casi($buscar('ZZPREP')['ZZPREP']['precios']['pvpAnterior'], 10)
    && $raw->query("SELECT Origen FROM ArticulosPvpHistorico WHERE Articulo = 'ZZPREP'")->fetchColumn() === 'EXCEL');
} catch (\Throwable $e) {
  $check('sin errores: ' . $e->getMessage() . ' en ' . basename($e->getFile()) . ':' . $e->getLine(), false);
} finally {
  $limpiar();
  echo "Datos de prueba eliminados.\n";
}

if ($fallos !== []) {
  echo 'FALLOS: ' . count($fallos) . PHP_EOL;
  exit(1);
}
echo "OK\n";
