<?php

declare(strict_types=1);

/**
 * Prueba de humo del precio por tarifa en el TPV: de dónde sale el precio (tarifa de la sala,
 * tarifa 1 o ninguno) y el guardado del precio de una tarifa.
 *
 * Todo ocurre dentro de una transacción que se deshace al terminar.
 * Uso:
 *   php scripts/smoke-precio-tarifa.php [base]   (MySQL local; por defecto loxarel)
 *   Variables: SMOKE_MYSQL_HOST, SMOKE_MYSQL_USER, SMOKE_MYSQL_PASS
 *   Necesita artículos con precio en la tarifa 1 y a cero en la 2, y otro sin ningún precio.
 */

use Descartes\Api\Database\MysqlCompatPdo;
use Descartes\Api\Repositories\ArtBarrasRepository;
use Descartes\Api\Services\Tpv\TpvArticuloService;

require dirname(__DIR__) . '/vendor/autoload.php';

$base = $argv[1] ?? 'loxarel';
$pdo = new MysqlCompatPdo(
  'mysql:host=' . (getenv('SMOKE_MYSQL_HOST') ?: '127.0.0.1') . ';port=3306;dbname=' . $base . ';charset=utf8mb4',
  getenv('SMOKE_MYSQL_USER') ?: 'root',
  getenv('SMOKE_MYSQL_PASS') ?: '',
  [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]
);
echo "Base {$base}\n";

$fallos = [];
$check = function (string $nombre, bool $ok) use (&$fallos): void {
  echo ($ok ? '  ok   ' : '  FALLO ') . $nombre . PHP_EOL;
  if (!$ok) {
    $fallos[] = $nombre;
  }
};
$lanza = function (callable $fn): bool {
  try {
    $fn();
    return false;
  } catch (\InvalidArgumentException) {
    return true;
  }
};

$svc = new TpvArticuloService($pdo, new ArtBarrasRepository($pdo));

// Un artículo con precio en la tarifa 1 y otro sin ningún precio (se crean aquí y se deshacen).
$pdo->beginTransaction();
try {
  $ins = $pdo->prepare('INSERT INTO Articulos (Codigo, Descripcion, PrecioVen1, PrecioVen2) VALUES (:c, :d, :p1, 0)');
  $ins->execute(['c' => 'ZZ-SM-CON', 'd' => 'Smoke con precio', 'p1' => 4.0]);
  $ins->execute(['c' => 'ZZ-SM-SIN', 'd' => 'Smoke sin precio', 'p1' => 0.0]);

  echo "Origen del precio\n";
  $a = $svc->obtenerPrecio('ZZ-SM-CON', 1);
  $check('tarifa 1 con precio -> origen tarifa', $a['origenPrecio'] === 'tarifa' && $a['precio'] === 4.0);
  $a = $svc->obtenerPrecio('ZZ-SM-CON', 2);
  $check('tarifa 2 a cero y tarifa 1 con precio -> origen tarifa1, precio 4', $a['origenPrecio'] === 'tarifa1'
    && $a['precio'] === 4.0 && $a['precioTarifa'] === 0.0 && $a['precioBase'] === 4.0 && $a['tarifa'] === 2);
  $a = $svc->obtenerPrecio('ZZ-SM-SIN', 2);
  $check('sin precio en ninguna tarifa -> origen ninguno, precio 0', $a['origenPrecio'] === 'ninguno' && $a['precio'] === 0.0);
  $a = $svc->obtenerPrecio('ZZ-SM-SIN', 1);
  $check('sin precio en la tarifa 1 -> origen ninguno', $a['origenPrecio'] === 'ninguno');
  $r = $svc->resolver('ZZ-SM-CON', 2);
  $check('resolver también informa del origen', ($r['origenPrecio'] ?? '') === 'tarifa1');
  $items = $svc->buscar('Smoke', 2, 10, 'articulo');
  $porCodigo = [];
  foreach ($items as $it) {
    $porCodigo[$it['codigo']] = $it;
  }
  $check('buscar informa del origen en cada artículo', ($porCodigo['ZZ-SM-CON']['origenPrecio'] ?? '') === 'tarifa1'
    && ($porCodigo['ZZ-SM-SIN']['origenPrecio'] ?? '') === 'ninguno');

  echo "Guardar el precio de una tarifa\n";
  $g = $svc->guardarPrecioTarifa('ZZ-SM-SIN', 2, 5.5);
  $check('guarda en la tarifa 2 y pasa a origen tarifa', $g['origenPrecio'] === 'tarifa' && $g['precio'] === 5.5);
  $check('no toca la tarifa 1', $svc->obtenerPrecio('ZZ-SM-SIN', 1)['precioTarifa'] === 0.0);
  $g = $svc->guardarPrecioTarifa('ZZ-SM-CON', 2, 4.5);
  $check('una tarifa distinta de la 1 no cambia la 1', $g['precio'] === 4.5
    && $svc->obtenerPrecio('ZZ-SM-CON', 1)['precioTarifa'] === 4.0);
  $g = $svc->guardarPrecioTarifa('ZZ-SM-SIN', 1, 3.0);
  $check('se puede guardar la tarifa 1', $g['origenPrecio'] === 'tarifa' && $g['precio'] === 3.0);

  echo "Validaciones\n";
  $check('precio cero rechazado', $lanza(fn () => $svc->guardarPrecioTarifa('ZZ-SM-CON', 2, 0.0)));
  $check('precio negativo rechazado', $lanza(fn () => $svc->guardarPrecioTarifa('ZZ-SM-CON', 2, -1.0)));
  $check('tarifa 0 rechazada', $lanza(fn () => $svc->guardarPrecioTarifa('ZZ-SM-CON', 0, 2.0)));
  $check('tarifa 10 rechazada', $lanza(fn () => $svc->guardarPrecioTarifa('ZZ-SM-CON', 10, 2.0)));
  $check('artículo inexistente rechazado', $lanza(fn () => $svc->guardarPrecioTarifa('ZZ-NO-EXISTE', 2, 2.0)));
} finally {
  $pdo->rollBack();
}

$resto = (int) $pdo->query("SELECT COUNT(*) FROM Articulos WHERE Codigo LIKE 'ZZ-SM-%'")->fetchColumn();
$check('la prueba no deja artículos', $resto === 0);

echo PHP_EOL . ($fallos === [] ? 'TODO CORRECTO' : 'FALLOS: ' . count($fallos)) . PHP_EOL;
exit($fallos === [] ? 0 : 1);
