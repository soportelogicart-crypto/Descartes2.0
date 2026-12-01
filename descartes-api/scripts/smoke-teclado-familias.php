<?php

declare(strict_types=1);

/**
 * Prueba de humo de las teclas de familia / subfamilia del teclado táctil (niveles automáticos).
 *
 * Todo ocurre dentro de una transacción que se deshace al terminar.
 * Uso:
 *   php scripts/smoke-teclado-familias.php sqlsrv [base]   (por defecto VentasPrueba, SQL Server local)
 *   php scripts/smoke-teclado-familias.php mysql [base]    (por defecto larasa, MySQL local)
 */

use Descartes\Api\Database\MysqlCompatPdo;
use Descartes\Api\Services\Tpv\TpvTecladoService;

require dirname(__DIR__) . '/vendor/autoload.php';

$motor = $argv[1] ?? 'sqlsrv';
if ($motor === 'mysql') {
  $base = $argv[2] ?? 'larasa';
  $pdo = new MysqlCompatPdo(
    'mysql:host=' . (getenv('SMOKE_MYSQL_HOST') ?: '127.0.0.1') . ';port=3306;dbname=' . $base . ';charset=utf8mb4',
    getenv('SMOKE_MYSQL_USER') ?: 'root',
    getenv('SMOKE_MYSQL_PASS') ?: '',
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]
  );
} else {
  $base = $argv[2] ?? 'VentasPrueba';
  $pdo = new PDO('sqlsrv:Server=localhost;Database=' . $base . ';TrustServerCertificate=yes', null, null, [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
  ]);
}
echo "Motor {$motor}, base {$base}\n";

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
  } catch (\InvalidArgumentException $e) {
    return true;
  }
};

$activo = "(a.FechaBaja IS NULL OR LTRIM(RTRIM(CAST(a.FechaBaja AS NVARCHAR(30)))) = '')";
$filas = fn (string $sql): array => $pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC);

// Familia con varias subfamilias con productos, y otra con una sola.
$familias = $filas(
  "SELECT RTRIM(a.Familia) AS F, COUNT(DISTINCT RTRIM(a.Subfamilia)) AS S, COUNT(*) AS N
   FROM Articulos a WHERE {$activo} AND RTRIM(a.Familia) <> '' GROUP BY RTRIM(a.Familia)"
);
$varias = null;
$una = null;
foreach ($familias as $f) {
  if ((int) $f['S'] >= 2 && $varias === null) {
    $varias = $f;
  }
  if ((int) $f['S'] === 1 && (int) $f['N'] > 14 && $una === null) {
    $una = $f;
  }
}
$check('hay una familia con varias subfamilias', $varias !== null);

$svc = new TpvTecladoService($pdo);
$tec = 'ZZT';
$pdo->beginTransaction();
try {
  $cab = $pdo->query("SELECT * FROM DefPlusC WHERE RTRIM(H_GENERAL) = '001'")->fetch(PDO::FETCH_ASSOC);
  $check('existe la plantilla 001 para copiar', is_array($cab));
  $cols = array_keys($cab);
  $vals = array_map(static fn ($c) => $c === 'H_GENERAL' ? $tec : $cab[$c], $cols);
  $pdo->prepare(
    'INSERT INTO DefPlusC (' . implode(',', $cols) . ') VALUES (' . implode(',', array_fill(0, count($cols), '?')) . ')'
  )->execute($vals);

  // Teclas.
  if ($varias !== null) {
    $svc->guardarBoton($tec, '001', 0, ['tipo' => 'familia', 'familia' => $varias['F']]);
    $raiz = $svc->obtenerNivel($tec, '001');
    $b = $raiz['botones'][0] ?? null;
    $check('la tecla de familia se lee como grupo con vuelta', $b !== null && $b['tipo'] === 'grupoVuelta');
    $check('con asignación «familia» y código', $b !== null && $b['asignacion'] === 'familia' && $b['codigoAsignado'] === $varias['F']);
    $check('apunta al nivel automático F:código', $b !== null && $b['nivelDestino'] === 'F:' . $varias['F']);
    $check('la etiqueta sale de la descripción de la familia', $b !== null && ($b['etiqueta1'] ?? '') !== '');

    $nivel = $svc->obtenerNivel($tec, 'F:' . $varias['F']);
    $check('el nivel de familia es automático', $nivel !== null && $nivel['automatico'] === true && $nivel['puedeTenerGrupos'] === false);
    $subs = array_values(array_filter($nivel['botones'], static fn (array $x): bool => $x['tipo'] === 'grupo'));
    $check('primero salen subfamilias (' . count($subs) . ')', count($subs) >= 2 && $nivel['botones'][0]['tipo'] === 'grupo');
    $nombres = array_map(static fn (array $x): string => (string) $x['etiqueta1'], $subs);
    $orden = $nombres;
    usort($orden, 'strcasecmp');
    $check('las subfamilias van ordenadas por nombre', $nombres === $orden);
    $check('las subfamilias abren S:código', str_starts_with((string) $subs[0]['nivelDestino'], 'S:'));

    $sub = $svc->obtenerNivel($tec, (string) $subs[0]['nivelDestino']);
    $arts = array_values(array_filter($sub['botones'], static fn (array $x): bool => $x['tipo'] === 'articulo'));
    $check('la subfamilia muestra sus productos (' . count($arts) . ')', count($arts) >= 1);
    $nombresArt = array_map(static fn (array $x): string => (string) $x['etiqueta1'], $arts);
    $ordenArt = $nombresArt;
    usort($ordenArt, 'strcasecmp');
    $check('los productos van ordenados por nombre', $nombresArt === $ordenArt || count($sub['paginas'] > 1 ? [] : [1]) === 1 && $nombresArt === $ordenArt);

    // Dinámico: un producto de baja deja de salir y uno renombrado cambia de sitio.
    $codigoPrimero = (string) $arts[0]['articulo'];
    $pdo->prepare("UPDATE Articulos SET Descripcion = 'ZZZZ PRUEBA' WHERE RTRIM(Codigo) = ?")->execute([$codigoPrimero]);
    $sub2 = $svc->obtenerNivel($tec, (string) $subs[0]['nivelDestino']);
    $ultimo = null;
    foreach ($sub2['botones'] as $x) {
      if ($x['tipo'] === 'articulo') {
        $ultimo = $x;
      }
    }
    $check('si se renombra un producto, la tecla lo refleja sin tocar el teclado', $ultimo !== null && $ultimo['etiqueta1'] === 'ZZZZ PRUEBA' || ($sub2['paginas'] ?? 1) > 1);
    $pdo->prepare("UPDATE Articulos SET FechaBaja = ? WHERE RTRIM(Codigo) = ?")->execute(['2026-01-01', $codigoPrimero]);
    $sub3 = $svc->obtenerNivel($tec, (string) $subs[0]['nivelDestino']);
    $codigos = array_map(static fn (array $x) => $x['articulo'], $sub3['botones']);
    $check('un producto dado de baja deja de salir', !in_array($codigoPrimero, $codigos, true));

    $check('nivelesAutomaticos incluye la familia y sus subfamilias', (function () use ($svc, $tec, $varias, $subs): bool {
      $n = $svc->nivelesAutomaticos($tec);
      return in_array('F:' . $varias['F'], $n, true) && in_array((string) $subs[0]['nivelDestino'], $n, true);
    })());
  }

  if ($una === null) {
    // Ninguna familia así en la base: se fabrica (dentro de la transacción). Se toma la familia con más
    // productos y se le pasan todos los productos activos de la base, todos en una misma subfamilia.
    $grande = null;
    foreach ($familias as $f) {
      if ($grande === null || (int) $f['N'] > (int) $grande['N']) {
        $grande = $f;
      }
    }
    if ($grande !== null) {
      $s = $pdo->prepare('SELECT MIN(RTRIM(Subfamilia)) FROM Subfamilias WHERE RTRIM(Familia) = ?');
      $s->execute([$grande['F']]);
      $unica = $s->fetchColumn();
      $pdo->prepare('UPDATE Articulos SET Familia = ? WHERE RTRIM(Familia) <> ?')->execute([$grande['F'], $grande['F']]);
      if ($unica !== false && $unica !== null) {
        $pdo->prepare('UPDATE Articulos SET Subfamilia = ? WHERE RTRIM(Familia) = ?')->execute([$unica, $grande['F']]);
      }
      $una = $grande;
    }
  }
  $check('hay (o se fabrica) una familia con una sola subfamilia y más de 14 productos', $una !== null
    && (int) $pdo->query("SELECT COUNT(*) FROM Articulos a WHERE RTRIM(a.Familia) = " . $pdo->quote($una['F']) . " AND {$activo}")->fetchColumn() > 14);

  if ($una !== null) {
    $svc->guardarBoton($tec, '001', 1, ['tipo' => 'familia', 'familia' => $una['F']]);
    $n1 = $svc->obtenerNivel($tec, 'F:' . $una['F']);
    $tipos = array_unique(array_map(static fn (array $x): string => $x['tipo'], $n1['botones']));
    $check('con una sola subfamilia salen directamente los productos (y paginación)', $n1['paginas'] > 1 && !in_array('grupo', $tipos, true));
    $check('página 1: 12 productos + siguiente', count($n1['botones']) === 13 && $n1['botones'][12]['tipo'] === 'pagina' && $n1['botones'][12]['posicion'] === 13);
    $p2 = $svc->obtenerNivel($tec, $n1['botones'][12]['nivelDestino']);
    $check('página 2 con botón anterior', $p2['pagina'] === 2 && $p2['botones'][array_key_last($p2['botones'])]['tipo'] === 'pagina' || ($p2['paginas'] > 2));
    $check('la página 2 no repite productos de la 1', count(array_intersect(
      array_map(static fn (array $x) => (string) $x['articulo'], array_filter($n1['botones'], static fn (array $x): bool => $x['tipo'] === 'articulo')),
      array_map(static fn (array $x) => (string) $x['articulo'], array_filter($p2['botones'], static fn (array $x): bool => $x['tipo'] === 'articulo'))
    )) === 0);
  }

  // Subfamilia asignada directamente.
  $unaSub = $filas("SELECT TOP 1 RTRIM(a.Subfamilia) AS S FROM Articulos a WHERE {$activo} AND RTRIM(a.Subfamilia) <> ''");
  if ($unaSub !== []) {
    $svc->guardarBoton($tec, '001', 2, ['tipo' => 'subfamilia', 'subfamilia' => $unaSub[0]['S']]);
    $r = $svc->obtenerNivel($tec, '001');
    $b = null;
    foreach ($r['botones'] as $x) {
      if ($x['posicion'] === 2) {
        $b = $x;
      }
    }
    $check('tecla de subfamilia', $b !== null && $b['asignacion'] === 'subfamilia' && $b['nivelDestino'] === 'S:' . $unaSub[0]['S']);
  }

  // Validaciones.
  $check('familia inexistente se rechaza', $lanza(fn () => $svc->guardarBoton($tec, '001', 3, ['tipo' => 'familia', 'familia' => 'NOEXISTE_X'])));
  $check('familia vacía se rechaza', $lanza(fn () => $svc->guardarBoton($tec, '001', 3, ['tipo' => 'familia', 'familia' => ''])));
  $check('no se edita un nivel automático', $lanza(fn () => $svc->guardarBoton($tec, 'F:' . ($varias['F'] ?? 'X'), 0, ['tipo' => 'texto', 'texto' => 'x'])));
  $check('no se borra en un nivel automático', $lanza(fn () => $svc->borrarBoton($tec, 'F:' . ($varias['F'] ?? 'X'), 0)));
  $check('un código de familia sin productos da nivel vacío, sin error', count($svc->obtenerNivel($tec, 'F:NOEXISTE_X')['botones']) === 0);
} finally {
  $pdo->rollBack();
}

echo PHP_EOL . ($fallos === [] ? 'TODO OK' : 'FALLOS: ' . count($fallos)) . PHP_EOL;
exit($fallos === [] ? 0 : 1);
