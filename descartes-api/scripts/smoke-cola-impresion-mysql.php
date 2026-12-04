<?php

declare(strict_types=1);

/**
 * Prueba de humo de la cola de impresión por puesto (móvil / nube → Electron del puesto).
 *
 * Usa puestos ficticios (ZZ, ZY) para no cruzarse con los Electron reales, y borra lo que crea.
 * Uso: php scripts/smoke-cola-impresion-mysql.php [base]
 */

use Descartes\Api\Services\Ventas\ColaImpresionService;

require dirname(__DIR__) . '/vendor/autoload.php';

$base = $argv[1] ?? 'loxarel';
if (!preg_match('/^[A-Za-z0-9_]+$/', $base)) {
  fwrite(STDERR, "Nombre de base no válido\n");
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
$lanza = function (callable $fn, string $clase, ?int $codigo = null): bool {
  try {
    $fn();
    return false;
  } catch (\Throwable $e) {
    return $e instanceof $clase && ($codigo === null || $e->getCode() === $codigo);
  }
};

\Descartes\Api\Services\Instalacion\MejorasGestionSchema::asegurar($pdo);
$svc = new ColaImpresionService($pdo);
const PUESTO = 'ZZ';
const OTRO_PUESTO = 'ZY';

try {
  $job = $svc->encolar(PUESTO, ['texto' => "LINEA 1\n@@EMBLEMA@@\nLINEA 2", 'impresora' => 'SMOKE_IMPRESORA', 'tipo' => 'ticket', 'abrirCajon' => true, 'ancho' => 42]);
  $check('encolar devuelve un trabajo pendiente', $job['id'] > 0 && $job['estado'] === 'pendiente' && $job['impresora'] === 'SMOKE_IMPRESORA');
  $guardado = (string) $pdo->query('SELECT Texto FROM ColaImpresion WHERE Id = ' . $job['id'])->fetchColumn();
  $check('la marca de logo se conserva para que Electron ponga el logo', str_contains($guardado, '@@EMBLEMA@@') && str_contains($guardado, 'LINEA 2'));

  $check('sin texto se rechaza', $lanza(fn () => $svc->encolar(PUESTO, ['texto' => '  ', 'impresora' => 'X']), \InvalidArgumentException::class));
  $check('sin impresora (y puesto sin configurar) se rechaza', $lanza(fn () => $svc->encolar(PUESTO, ['texto' => 'hola']), \InvalidArgumentException::class));
  $check('puesto vacío se rechaza', $lanza(fn () => $svc->encolar('', ['texto' => 'hola', 'impresora' => 'X']), \InvalidArgumentException::class));

  $otro = $svc->pendientes(OTRO_PUESTO);
  $check('otro puesto no ve el trabajo', $otro === []);

  $lote = $svc->pendientes(PUESTO);
  $check('el puesto recibe su trabajo con sus opciones', count($lote) === 1 && $lote[0]['id'] === $job['id'] && $lote[0]['abrirCajon'] === true && $lote[0]['cortar'] === true && $lote[0]['ancho'] === 42 && $lote[0]['impresora'] === 'SMOKE_IMPRESORA');
  $check('un segundo equipo del mismo puesto no lo recibe otra vez', $svc->pendientes(PUESTO) === []);
  $check('mientras se imprime, el estado es enviado', $svc->estado(PUESTO, $job['id'])['estado'] === 'enviado');

  $pdo->exec("UPDATE ColaImpresion SET Reclamado = '" . date('Y-m-d H:i:s', time() - 120) . "' WHERE Id = " . $job['id']);
  $check('si el equipo no confirma, el trabajo vuelve a estar disponible', count($svc->pendientes(PUESTO)) === 1);

  $r = $svc->resultado(PUESTO, $job['id'], false, 'impresora apagada');
  $check('un fallo lo deja pendiente para reintentar', $r['estado'] === 'pendiente');
  $e1 = $svc->estado(PUESTO, $job['id']);
  $check('el estado informa del error', $e1['estado'] === 'pendiente' && $e1['error'] === 'impresora apagada');
  $svc->pendientes(PUESTO);
  $svc->resultado(PUESTO, $job['id'], false, 'impresora apagada');
  $svc->pendientes(PUESTO);
  $r = $svc->resultado(PUESTO, $job['id'], false, 'impresora apagada');
  $check('tras 3 fallos queda en error', $r['estado'] === 'error' && $svc->pendientes(PUESTO) === []);

  $ok = $svc->encolar(PUESTO, ['texto' => 'OTRO TICKET', 'impresora' => 'SMOKE_IMPRESORA']);
  $svc->pendientes(PUESTO);
  $r = $svc->resultado(PUESTO, $ok['id'], true, '');
  $check('confirmar impresión lo marca como impreso', $r['estado'] === 'impreso' && $svc->estado(PUESTO, $ok['id'])['estado'] === 'impreso');
  $check('un trabajo impreso no vuelve a salir', $svc->pendientes(PUESTO) === []);

  $viejo = $svc->encolar(PUESTO, ['texto' => 'TICKET VIEJO', 'impresora' => 'SMOKE_IMPRESORA']);
  $pdo->exec("UPDATE ColaImpresion SET Creado = '" . date('Y-m-d H:i:s', time() - 3600) . "' WHERE Id = " . $viejo['id']);
  $check('un trabajo que nadie recogió caduca y no se imprime horas después', $svc->pendientes(PUESTO) === [] && $svc->estado(PUESTO, $viejo['id'])['estado'] === 'caducado');

  $check('estado de otro puesto devuelve 404', $lanza(fn () => $svc->estado(OTRO_PUESTO, $job['id']), \RuntimeException::class, 404));
  $check('resultado de un trabajo inexistente devuelve 404', $lanza(fn () => $svc->resultado(PUESTO, 999999999, true, ''), \RuntimeException::class, 404));

  // --- Puesto de impresión: un móvil (ZM) imprime por las impresoras del puesto físico (ZF).
  $pdo->exec("INSERT INTO Puestos (Puesto, Descripcion, ImpresoraTickets) VALUES ('ZF', 'SMOKE fisico', 'IMPRESORA_FISICA')");
  $pdo->exec("INSERT INTO Puestos (Puesto, Descripcion, ImpresoraTickets, PuestoImpresion) VALUES ('ZM', 'SMOKE movil', 'IMPRESORA_DEL_MOVIL', 'ZF')");

  $m = $svc->encolar('ZM', ['texto' => 'DESDE EL MOVIL', 'impresora' => 'IMPRESORA_DEL_MOVIL']);
  $check('el ticket del móvil va a la cola del puesto físico', $m['puesto'] === 'ZF');
  $check('usa la impresora del puesto físico, no la del móvil', $m['impresora'] === 'IMPRESORA_FISICA');
  $check('el móvil no tiene cola propia', $svc->pendientes('ZM') === []);
  $lote = $svc->pendientes('ZF');
  $check('el Electron del puesto físico lo recoge', count($lote) === 1 && $lote[0]['id'] === $m['id'] && $lote[0]['impresora'] === 'IMPRESORA_FISICA');
  $svc->resultado('ZF', $m['id'], true, '');
  $check('el estado se consulta en el puesto físico', $svc->estado('ZF', $m['id'])['estado'] === 'impreso');

  $pdo->exec("UPDATE Puestos SET PuestoImpresion = '' WHERE Puesto = 'ZM'");
  $propio = $svc->encolar('ZM', ['texto' => 'PROPIO']);
  $check('sin puesto de impresión imprime en su propio puesto', $propio['puesto'] === 'ZM' && $propio['impresora'] === 'IMPRESORA_DEL_MOVIL');

  $pdo->exec("UPDATE Puestos SET PuestoImpresion = 'ZM' WHERE Puesto = 'ZM'");
  $check('apuntar a sí mismo equivale a no redirigir', $svc->encolar('ZM', ['texto' => 'SI MISMO'])['puesto'] === 'ZM');

  $pdo->exec("UPDATE Puestos SET PuestoImpresion = 'QQ' WHERE Puesto = 'ZM'");
  $check('un puesto de impresión inexistente da error claro', $lanza(fn () => $svc->encolar('ZM', ['texto' => 'X']), \InvalidArgumentException::class));
} finally {
  $pdo->exec("DELETE FROM Puestos WHERE Puesto IN ('ZF', 'ZM')");
  $pdo->exec("DELETE FROM ColaImpresion WHERE Puesto IN ('" . PUESTO . "', '" . OTRO_PUESTO . "', 'ZF', 'ZM')");
  echo "Datos de prueba eliminados.\n";
}

if ($fallos !== []) {
  echo 'FALLOS: ' . count($fallos) . PHP_EOL;
  exit(1);
}
echo "OK\n";
exit(0);
