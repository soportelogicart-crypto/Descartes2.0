<?php

declare(strict_types=1);

/**
 * Smoke test: rebaje de stock en ventas (alta, reordenar, editar, insertar, eliminar y abono).
 * Uso: php scripts/smoke-venta-stock-mysql.php [bd]
 */

require_once __DIR__ . '/../vendor/autoload.php';

use Descartes\Api\Database\MysqlCompatPdo;
use Descartes\Api\Repositories\ArticuloStockRepository;
use Descartes\Api\Services\Ventas\VentaConsultaService;
use Descartes\Api\Services\Ventas\VentaEscrituraService;

$db = $argv[1] ?? 'larasa';
$pdo = new MysqlCompatPdo(
  "mysql:host=127.0.0.1;dbname={$db};charset=utf8mb4",
  'root',
  '',
  [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
  ]
);

$fallos = [];
$check = function (string $desc, bool $ok) use (&$fallos): void {
  echo ($ok ? '  ok   ' : '  FAIL ') . $desc . "\n";
  if (!$ok) {
    $fallos[] = $desc;
  }
};

$emp = trim((string) $pdo->query('SELECT Codigo FROM Empresas_Ges WHERE Almacen IS NOT NULL AND Almacen > 0 ORDER BY Codigo LIMIT 1')->fetchColumn());
if ($emp === '') {
  $emp = trim((string) $pdo->query('SELECT Codigo FROM Empresas_Ges ORDER BY Codigo LIMIT 1')->fetchColumn());
}
$almacenTienda = (int) $pdo->query("SELECT Almacen FROM Empresas_Ges WHERE RTRIM(Codigo) = '{$emp}'")->fetchColumn();
$cli = trim((string) $pdo->query('SELECT Codigo FROM Clientes ORDER BY Codigo LIMIT 1')->fetchColumn());
$arts = $pdo->query("SELECT Codigo FROM Articulos WHERE Codigo <> 'NO' ORDER BY Codigo LIMIT 3")->fetchAll(PDO::FETCH_COLUMN);
[$artA, $artB, $artC] = array_map(fn ($v) => trim((string) $v), $arts);
$hoy = date('Y-m-d');
$year = (int) date('Y');
$month = (int) date('n');

$stockRepo = new ArticuloStockRepository($pdo);
$getStock = function (string $art) use ($stockRepo, $almacenTienda): float {
  foreach ($stockRepo->findByArticulo($art) as $row) {
    if ((int) $row['almacenCodigo'] === $almacenTienda) {
      return (float) $row['cantidad'];
    }
  }
  return 0.0;
};

$contAntes = $pdo->query("SELECT UltAlbaranVen FROM Empresas_Ges WHERE RTRIM(Codigo) = '{$emp}'")->fetchColumn();
$stockAntes = [$artA => $getStock($artA), $artB => $getStock($artB), $artC => $getStock($artC)];

$consulta = new VentaConsultaService($pdo);
$escritura = new VentaEscrituraService($pdo, $consulta);
$creados = [];

try {
  echo "Almacén de prueba: {$almacenTienda} (empresa {$emp})\n";

  // 1. Alta sin almacén en body (usa almacén de la tienda)
  $v = $escritura->crear([
    'empresa' => $emp,
    'tipo' => 'A',
    'cliente' => $cli,
    'fecha' => $hoy,
    'comoAlbaranVenta' => true,
    'lineas' => [
      ['articulo' => $artA, 'descripcion' => 'A', 'cantidad' => 4, 'precio' => 10, 'pjeDto' => 0, 'pjeIva' => 21],
      ['articulo' => $artB, 'descripcion' => 'B', 'cantidad' => 6, 'precio' => 5, 'pjeDto' => 0, 'pjeIva' => 21],
    ],
  ]);
  $alb = (int) $v['albaran'];
  $creados[] = [$emp, 'A', $alb];

  $check('alta reduce stock de A en 4', abs($getStock($artA) - ($stockAntes[$artA] - 4)) < 0.001);
  $check('alta reduce stock de B en 6', abs($getStock($artB) - ($stockAntes[$artB] - 6)) < 0.001);

  // 2. Reordenar líneas sin cambiar cantidades
  $escritura->actualizar($emp, 'A', $alb, [
    'fecha' => $hoy,
    'lineas' => [
      ['articulo' => $artB, 'descripcion' => 'B', 'cantidad' => 6, 'precio' => 5, 'pjeDto' => 0, 'pjeIva' => 21],
      ['articulo' => $artA, 'descripcion' => 'A', 'cantidad' => 4, 'precio' => 10, 'pjeDto' => 0, 'pjeIva' => 21],
    ],
  ]);
  $check('reordenar líneas mantiene stock de A intacto', abs($getStock($artA) - ($stockAntes[$artA] - 4)) < 0.001);
  $check('reordenar líneas mantiene stock de B intacto', abs($getStock($artB) - ($stockAntes[$artB] - 6)) < 0.001);

  // 3. Insertar línea C + comentario NO, editar A (4 -> 7), eliminar B
  $escritura->actualizar($emp, 'A', $alb, [
    'fecha' => $hoy,
    'lineas' => [
      ['articulo' => $artA, 'descripcion' => 'A', 'cantidad' => 7, 'precio' => 10, 'pjeDto' => 0, 'pjeIva' => 21],
      ['articulo' => 'NO', 'descripcion' => 'Comentario', 'cantidad' => 1, 'precio' => 0, 'pjeDto' => 0, 'pjeIva' => 0],
      ['articulo' => $artC, 'descripcion' => 'C', 'cantidad' => 2, 'precio' => 8, 'pjeDto' => 0, 'pjeIva' => 21],
    ],
  ]);
  $check('editar A de 4 a 7 reduce stock en 7 total', abs($getStock($artA) - ($stockAntes[$artA] - 7)) < 0.001);
  $check('eliminar línea B devuelve su stock', abs($getStock($artB) - $stockAntes[$artB]) < 0.001);
  $check('insertar línea C reduce stock de C en 2', abs($getStock($artC) - ($stockAntes[$artC] - 2)) < 0.001);

  // 4. Abono parcial de la línea C (devuelve 2)
  $ficha = $consulta->obtenerFicha($emp, 'A', $alb);
  $nroLinC = null;
  foreach ($ficha['lineas'] ?? [] as $l) {
    if (trim((string) ($l['articulo'] ?? '')) === $artC) {
      $nroLinC = (int) $l['nroLin'];
    }
  }
  $abono = $escritura->crearAbonoDesdeAlbaran($emp, 'A', $alb, ['nroLins' => [$nroLinC], 'observacion' => 'smoke']);
  $creados[] = [$emp, 'A', (int) $abono['albaran']];
  $check('abono de línea C devuelve stock de C', abs($getStock($artC) - $stockAntes[$artC]) < 0.001);

  // 5. Eliminar abono y albarán devuelve todo el stock a su estado inicial
  $escritura->eliminar($emp, 'A', (int) $abono['albaran']);
  $escritura->eliminar($emp, 'A', $alb);
  $creados = [];
  $check('eliminar devuelve stock de A al inicial', abs($getStock($artA) - $stockAntes[$artA]) < 0.001);
  $check('eliminar devuelve stock de B al inicial', abs($getStock($artB) - $stockAntes[$artB]) < 0.001);
  $check('eliminar devuelve stock de C al inicial', abs($getStock($artC) - $stockAntes[$artC]) < 0.001);
} finally {
  foreach (array_reverse($creados) as [$e, $t, $n]) {
    try {
      $escritura->eliminar($e, $t, $n);
    } catch (\Throwable) {
    }
  }
  $pdo->prepare('UPDATE Empresas_Ges SET UltAlbaranVen = :u WHERE RTRIM(Codigo) = :e')
    ->execute(['u' => $contAntes, 'e' => $emp]);
  echo "Datos de prueba eliminados.\n";
}

if ($fallos !== []) {
  echo 'FALLOS: ' . count($fallos) . PHP_EOL;
  exit(1);
}
echo "OK\n";
