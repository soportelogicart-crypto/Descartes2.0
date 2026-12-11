<?php

declare(strict_types=1);

/**
 * Prueba de humo del módulo restaurante contra una base MySQL de prueba.
 *
 * Crea una sala, una mesa y un ticket de prueba, comprueba las reglas y lo deshace todo.
 * Uso: php scripts/smoke-restaurante-mysql.php <base> [tienda]
 *   <base> es obligatoria (no hay valor por defecto). Variables: SMOKE_MYSQL_HOST, SMOKE_MYSQL_USER, SMOKE_MYSQL_PASS.
 *   Escribe datos de prueba (tickets, mesas, sala) y los borra al final: usar solo una base de pruebas.
 */

use Descartes\Api\Config\Database;
use Descartes\Api\Services\Restaurante\RestauranteDivisionService;
use Descartes\Api\Services\Restaurante\RestauranteSchema;
use Descartes\Api\Services\Restaurante\RestauranteService;
use Descartes\Api\Services\Ventas\VentaConsultaService;
use Descartes\Api\Services\Ventas\VentaEscrituraService;

require dirname(__DIR__) . '/vendor/autoload.php';

$base = $argv[1] ?? '';
$tienda = $argv[2] ?? '1';
if ($base === '' || !preg_match('/^[A-Za-z0-9_]+$/', $base)) {
  fwrite(STDERR, "Indique la base de datos de pruebas: php scripts/smoke-restaurante-mysql.php <base> [tienda]\n");
  exit(1);
}

$pdo = new PDO(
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
$lanza = function (callable $fn, int $codigo) use (&$fallos): bool {
  try {
    $fn();
    return false;
  } catch (\Throwable $e) {
    return $e->getCode() === $codigo || ($codigo === 0 && $e instanceof \InvalidArgumentException);
  }
};

RestauranteSchema::asegurar($pdo);
echo "Esquema restaurante aplicado.\n";

$previo = $pdo->query("SELECT IFNULL(Restaurante, 0) FROM Empresas_Ges WHERE Codigo = " . $pdo->quote($tienda))->fetchColumn();
$svc = new RestauranteService($pdo);
$mesaTest = 32000;
$albaranTest = 9999991;
$albaranOtro = 9999992;
$tablaTmp = 'tmp_smoke_cab_restaurante';

try {
  // Regla de activación: con el parámetro apagado no se opera.
  $pdo->exec("UPDATE Empresas_Ges SET Restaurante = 0 WHERE Codigo = " . $pdo->quote($tienda));
  $check('con el parámetro apagado se bloquea el mapa', $lanza(fn () => $svc->mapa($tienda), 409));

  $pdo->exec("UPDATE Empresas_Ges SET Restaurante = 1 WHERE Codigo = " . $pdo->quote($tienda));

  $sala = $svc->guardarSala($tienda, null, ['nombre' => 'Sala prueba', 'orden' => 99]);
  $check('crear sala', (int) $sala['sala'] > 0);

  // Tarifa por sala: 1 por defecto, de 1 a 9, y se conserva si el guardado no la envía.
  $check('la sala nueva tiene tarifa 1', $sala['tarifa'] === 1);
  $sala3 = $svc->guardarSala($tienda, (int) $sala['sala'], ['nombre' => 'Sala prueba', 'orden' => 99, 'tarifa' => 3]);
  $check('guardar tarifa 3', $sala3['tarifa'] === 3);
  $enMapa = array_values(array_filter($svc->mapa($tienda)['salas'], fn ($s) => $s['sala'] === (int) $sala['sala']))[0] ?? null;
  $check('el mapa devuelve la tarifa de la sala', $enMapa !== null && $enMapa['tarifa'] === 3);
  $sinTarifa = $svc->guardarSala($tienda, (int) $sala['sala'], ['nombre' => 'Sala prueba', 'orden' => 99]);
  $check('sin «tarifa» en la petición se conserva', $sinTarifa['tarifa'] === 3);
  $check('tarifa 0 se rechaza', $lanza(fn () => $svc->guardarSala($tienda, (int) $sala['sala'], ['nombre' => 'Sala prueba', 'tarifa' => 0]), 0));
  $check('tarifa 10 se rechaza', $lanza(fn () => $svc->guardarSala($tienda, (int) $sala['sala'], ['nombre' => 'Sala prueba', 'tarifa' => 10]), 0));
  $svc->guardarSala($tienda, (int) $sala['sala'], ['nombre' => 'Sala prueba', 'orden' => 99, 'tarifa' => 9]);
  $check('tarifa 9 vale', array_values(array_filter($svc->mapa($tienda)['salas'], fn ($s) => $s['sala'] === (int) $sala['sala']))[0]['tarifa'] === 9);

  $svc->guardarMesa($tienda, $mesaTest, ['sala' => $sala['sala'], 'nombre' => 'P1', 'asientos' => 4, 'forma' => 'redonda']);
  $mapa = $svc->mapa($tienda);
  $mesa = null;
  foreach ($mapa['mesas'] as $m) {
    if ($m['mesa'] === $mesaTest) {
      $mesa = $m;
    }
  }
  $check('la mesa aparece en el mapa libre', $mesa !== null && $mesa['ocupada'] === false && $mesa['asientos'] === 4);

  $check('forma no válida se rechaza', $lanza(fn () => $svc->guardarMesa($tienda, $mesaTest, ['sala' => $sala['sala'], 'forma' => 'ovalo']), 0));
  $check('asientos fuera de rango se rechazan', $lanza(fn () => $svc->guardarMesa($tienda, $mesaTest, ['sala' => $sala['sala'], 'asientos' => 0]), 0));

  // Solapes en la misma sala: no se pueden pisar; tocarse por el borde sí; mover sobre otra se rechaza.
  $geo = fn (int $x, int $y) => ['sala' => $sala['sala'], 'x' => $x, 'y' => $y, 'ancho' => 80, 'alto' => 80, 'forma' => 'cuadrada'];
  $svc->guardarMesa($tienda, $mesaTest, $geo(200, 200));
  $check('mesa que solapa otra se rechaza (409)', $lanza(fn () => $svc->guardarMesa($tienda, $mesaTest + 1, $geo(230, 230)), 409));
  $check('mesa pegada por el borde se permite', !$lanza(fn () => $svc->guardarMesa($tienda, $mesaTest + 1, $geo(280, 200)), 409));
  $check('mover sobre otra mesa se rechaza (409)', $lanza(fn () => $svc->guardarMesa($tienda, $mesaTest + 1, $geo(250, 200)), 409));
  $check('guardar sin mover no choca consigo misma', !$lanza(fn () => $svc->guardarMesa($tienda, $mesaTest, $geo(200, 200)), 409));
  // Regresion: 'rectangular' (11 caracteres) no debe truncarse al guardar.
  $svc->guardarMesa($tienda, $mesaTest, array_merge($geo(500, 400), ['forma' => 'rectangular', 'ancho' => 120, 'alto' => 60]));
  $leida = array_values(array_filter($svc->mapa($tienda)['mesas'], fn ($m) => $m['mesa'] === $mesaTest))[0] ?? null;
  $check('la forma rectangular se conserva al leerla', $leida !== null && $leida['forma'] === 'rectangular');
  // Ticket de prueba: copia de un ticket existente, abierto y con el puesto de ese ticket.
  $plantilla = $pdo->query("SELECT Puesto FROM AlbaranesVentasCab WHERE Empresa = " . $pdo->quote($tienda) . " AND Tipo = 'A' AND Puesto IS NOT NULL AND Puesto <> '' LIMIT 1")->fetchColumn();
  $puesto = trim((string) ($plantilla ?: '01'));
  $pdo->exec("DROP TABLE IF EXISTS `$tablaTmp`");
  $pdo->exec("CREATE TABLE `$tablaTmp` LIKE AlbaranesVentasCab");
  $pdo->exec("INSERT INTO `$tablaTmp` SELECT * FROM AlbaranesVentasCab WHERE Empresa = " . $pdo->quote($tienda) . " AND Tipo = 'A' LIMIT 1");
  foreach ([[$albaranTest], [$albaranOtro]] as [$nuevo]) {
    $pdo->exec("UPDATE `$tablaTmp` SET Albaran = $nuevo, Estado = 'B', FacturaTipo = 'R', Factura = 0, Sesion = 0, RebajeStock = 0, Mesa = 0, Puesto = " . $pdo->quote($puesto) . ", Empresa = " . $pdo->quote($tienda) . ", Tipo = 'A'");
    $pdo->exec("INSERT INTO AlbaranesVentasCab SELECT * FROM `$tablaTmp`");
  }
  $pdo->exec("DROP TABLE `$tablaTmp`");

  $svc->vincularTicket($tienda, 'A', $albaranTest, $puesto, $mesaTest, 3);
  $mapa = $svc->mapa($tienda);
  foreach ($mapa['mesas'] as $m) {
    if ($m['mesa'] === $mesaTest) {
      $mesa = $m;
    }
  }
  $check('tras vincular, la mesa figura ocupada con su cuenta', $mesa['ocupada'] === true && $mesa['cuenta']['albaran'] === $albaranTest && $mesa['cuenta']['comensales'] === 3);

  $check('otro ticket no puede ocupar la misma mesa', $lanza(fn () => $svc->vincularTicket($tienda, 'A', $albaranOtro, $puesto, $mesaTest, 2), 409));
  $check('no se puede eliminar una mesa con cuenta abierta', $lanza(fn () => $svc->eliminarMesa($tienda, $mesaTest), 409));
  $check('ticket de otro puesto se rechaza', $lanza(fn () => $svc->vincularTicket($tienda, 'A', $albaranOtro, 'ZZ', $mesaTest, 2), 409));
  $check('mesa inexistente devuelve 404', $lanza(fn () => $svc->vincularTicket($tienda, 'A', $albaranOtro, $puesto, 31999, 2), 404));
  $check('liberar mesa con ticket sin líneas', (function () use ($svc, $tienda, $albaranTest, $puesto) {
    $svc->liberarTicket($tienda, 'A', $albaranTest, $puesto);
    return true;
  })());
  $mapa = $svc->mapa($tienda);
  $libre = null;
  foreach ($mapa['mesas'] as $m) {
    if ($m['mesa'] === $mesaTest) {
      $libre = $m;
    }
  }
  $check('tras liberar, la mesa vuelve a estar libre', $libre !== null && $libre['ocupada'] === false);
  $check('ticket vacío liberado se borra', (int) $pdo->query("SELECT COUNT(*) FROM AlbaranesVentasCab WHERE Empresa = " . $pdo->quote($tienda) . " AND Tipo = 'A' AND Albaran = $albaranTest")->fetchColumn() === 0);

  // Cobro por comensal: validaciones y fallo forzado. No cierra ningún ticket (no toca caja ni contadores).
  echo "Cobro por comensal:\n";
  // Los servicios de ventas escriben SQL de SQL Server y lo traduce el PDO de la API (MysqlCompatPdo).
  $_ENV['DB_MOTOR'] = 'mysql';
  putenv('DB_MOTOR=mysql');
  $pdoApi = Database::createPdo([
    'motor' => 'mysql',
    'server' => getenv('SMOKE_MYSQL_HOST') ?: '127.0.0.1',
    'database' => $base,
    'user' => getenv('SMOKE_MYSQL_USER') ?: 'root',
    'password' => getenv('SMOKE_MYSQL_PASS') ?: '',
  ]);
  $consulta = new VentaConsultaService($pdoApi);
  $escritura = new VentaEscrituraService($pdoApi, $consulta);
  $division = new RestauranteDivisionService($pdoApi, $consulta, $escritura);
  $articulos = $pdo->query('SELECT Codigo FROM Articulos LIMIT 3')->fetchAll(PDO::FETCH_COLUMN);
  if (count($articulos) < 3) {
    echo "  (sin artículos suficientes en la base: se omite el cobro por comensal)\n";
  } else {
    $svc->vincularTicket($tienda, 'A', $albaranOtro, $puesto, $mesaTest, 3);
    $lineasPrueba = [];
    foreach ([1, 2, 2] as $i => $comensal) {
      $lineasPrueba[] = [
        'nroLin' => 0, 'articulo' => trim((string) $articulos[$i]), 'descripcion' => 'Prueba ' . ($i + 1),
        'cantidad' => 1, 'precio' => 10.0 * ($i + 1), 'pjeDto' => 0, 'importe' => 10.0 * ($i + 1), 'pjeIva' => 10,
        'comensal' => $comensal, 'impresaCocina' => $i === 0,
      ];
    }
    // Cuenta sin cliente real. El cierre forzado a fallar usa la falta de vendedor: finalizar la rechaza
    // antes de numerar nada (no crea facturas ni consume contadores de ticket o factura).
    $escritura->actualizar($tienda, 'A', $albaranOtro, [
      'lineas' => $lineasPrueba, 'cliente' => 'ZZZZZZZZZ', 'razonSocial' => '', 'razonSocial2' => '', 'nif' => '',
    ]);
    $antes = $consulta->obtenerFicha($tienda, 'A', $albaranOtro);
    $nros = array_map(fn ($l) => (int) $l['nroLin'], $antes['lineas']);
    $comensal2 = array_values(array_map(fn ($l) => (int) $l['nroLin'], array_filter($antes['lineas'], fn ($l) => (int) $l['comensal'] === 2)));
    $abiertosSinMesa = fn () => (int) $pdo->query(
      "SELECT COUNT(*) FROM AlbaranesVentasCab WHERE Empresa = " . $pdo->quote($tienda)
      . " AND Tipo = 'A' AND FacturaTipo = 'R' AND Estado = 'B' AND IFNULL(Mesa, 0) = 0"
    )->fetchColumn();
    $cierreT = ['tipo' => 'T', 'fpago1' => 'EU'];

    $check('sin líneas se rechaza', $lanza(fn () => $division->cobrarComensal($tienda, 'A', $albaranOtro, [], $cierreT), 0));
    $check('tipo de documento no válido se rechaza', $lanza(fn () => $division->cobrarComensal($tienda, 'A', $albaranOtro, $comensal2, ['tipo' => 'X']), 0));
    $check('una línea que ya no existe da 409', $lanza(fn () => $division->cobrarComensal($tienda, 'A', $albaranOtro, [999999], $cierreT), 409));
    $check('cobrar todas las líneas se rechaza (usar el cobro normal)', $lanza(fn () => $division->cobrarComensal($tienda, 'A', $albaranOtro, $nros, $cierreT), 0));

    $abiertosAntes = $abiertosSinMesa();
    $contadores = fn () => $pdo->query(
      "SELECT UltTicket, UltFactura FROM Empresas_Ges WHERE Codigo = " . $pdo->quote($tienda)
    )->fetch();
    $contadoresAntes = $contadores();
    $pdo->exec("UPDATE AlbaranesVentasCab SET Vendedor = '' WHERE Empresa = " . $pdo->quote($tienda) . " AND Tipo = 'A' AND Albaran = $albaranOtro");
    $check('ticket sin vendedor falla al cerrar', $lanza(fn () => $division->cobrarComensal($tienda, 'A', $albaranOtro, $comensal2, $cierreT), 0));
    $check('el fallo no consume contadores de ticket ni factura', $contadores() === $contadoresAntes);
    $despues = $consulta->obtenerFicha($tienda, 'A', $albaranOtro);
    $check('tras el fallo, la cuenta conserva todas sus líneas', array_map(fn ($l) => (int) $l['nroLin'], $despues['lineas']) === $nros);
    $check('tras el fallo, el importe de la cuenta no cambia', abs((float) $despues['importe'] - (float) $antes['importe']) < 0.005);
    $check('tras el fallo, los comensales de las líneas no cambian', array_map(fn ($l) => $l['comensal'], $despues['lineas']) === array_map(fn ($l) => $l['comensal'], $antes['lineas']));
    $check('tras el fallo, no queda ningún ticket huérfano', $abiertosSinMesa() === $abiertosAntes);
    $check('tras el fallo, la mesa sigue con su cuenta', (int) ($despues['mesa'] ?? 0) === $mesaTest);
  }
} finally {
  $pdo->exec("DELETE FROM AlbaranesVentasLin WHERE Empresa = " . $pdo->quote($tienda) . " AND Tipo = 'A' AND Albaran IN ($albaranTest, $albaranOtro)");
  $pdo->exec("DELETE FROM AlbaranesVentasCab WHERE Empresa = " . $pdo->quote($tienda) . " AND Tipo = 'A' AND Albaran IN ($albaranTest, $albaranOtro)");
  $pdo->exec("DELETE FROM RestMesas WHERE Empresa = " . $pdo->quote($tienda) . " AND Mesa IN ($mesaTest, " . ($mesaTest + 1) . ")");
  $pdo->exec("DELETE FROM RestSalas WHERE Empresa = " . $pdo->quote($tienda) . " AND Nombre = 'Sala prueba'");
  $pdo->exec("UPDATE Empresas_Ges SET Restaurante = " . (int) $previo . " WHERE Codigo = " . $pdo->quote($tienda));
  echo "Datos de prueba eliminados y parámetro restaurado.\n";
}

if ($fallos !== []) {
  echo 'FALLOS: ' . count($fallos) . PHP_EOL;
  exit(1);
}
echo "OK\n";
exit(0);
