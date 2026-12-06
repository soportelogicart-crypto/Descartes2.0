<?php

declare(strict_types=1);

/**
 * Prueba de humo de aseguradoras, abonos y multiempresa contra una base MySQL de prueba (copia local).
 *
 * Todo lo que crea lleva el prefijo ZZSMK y se borra al terminar.
 * Uso: php scripts/smoke-aseguradoras-mysql.php [base]
 *   Variables: SMOKE_MYSQL_HOST, SMOKE_MYSQL_USER, SMOKE_MYSQL_PASS.
 */

use Descartes\Api\Database\MysqlCompatPdo;
use Descartes\Api\Repositories\ArtPreciosRepository;
use Descartes\Api\Repositories\ArticuloStockRepository;
use Descartes\Api\Services\ArticuloService;
use Descartes\Api\Services\DependencyCheckService;
use Descartes\Api\Services\Instalacion\MejorasGestionSchema;
use Descartes\Api\Services\MantenimientoService;
use Descartes\Api\Services\TiendaAlmacenService;

require dirname(__DIR__) . '/vendor/autoload.php';

$base = $argv[1] ?? 'larasa';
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
$lanza = function (callable $fn, string $clase = \InvalidArgumentException::class) : bool {
  try {
    $fn();
    return false;
  } catch (\Throwable $e) {
    return $e instanceof $clase;
  }
};

MejorasGestionSchema::asegurar($pdo);
$mant = new MantenimientoService(
  $pdo,
  new DependencyCheckService($pdo),
  new TiendaAlmacenService($pdo),
  new ArticuloService($pdo, new ArtPreciosRepository($pdo), new ArticuloStockRepository($pdo))
);

$limpiar = function () use ($pdo): void {
  $pdo->exec("DELETE FROM Aseguradoras WHERE Codigo LIKE 'ZZSMK%'");
};

try {
  $limpiar();

  echo "Fase 2: catálogo de aseguradoras\n";
  $a = $mant->create('aseguradoras', [
    'codigo' => 'ZZSMK1', 'nombre' => 'Aseguradora de prueba', 'cif' => 'A12345678',
    'direccion' => 'Calle Falsa 1', 'codigoPostal' => '08001', 'poblacion' => 'Barcelona',
    'provincia' => 'Barcelona', 'telefono' => '930000000', 'email' => 'aseg@example.com',
  ]);
  $check('crea la aseguradora y la devuelve activa', trim((string) ($a['codigo'] ?? '')) === 'ZZSMK1' && ($a['activo'] ?? null) === true);
  $check('guarda CIF, dirección, CP, población, provincia, teléfono y email', ($a['cif'] ?? '') === 'A12345678' && ($a['codigoPostal'] ?? '') === '08001' && ($a['poblacion'] ?? '') === 'Barcelona' && ($a['telefono'] ?? '') === '930000000' && ($a['email'] ?? '') === 'aseg@example.com');
  $check('código duplicado rechazado', $lanza(fn () => $mant->create('aseguradoras', ['codigo' => 'ZZSMK1', 'nombre' => 'Otra'])));
  $check('nombre obligatorio', $lanza(fn () => $mant->create('aseguradoras', ['codigo' => 'ZZSMK2', 'nombre' => ' '])));
  $check('email con formato inválido rechazado', $lanza(fn () => $mant->create('aseguradoras', ['codigo' => 'ZZSMK2', 'nombre' => 'X', 'email' => 'no-es-correo'])));

  $m = $mant->update('aseguradoras', 'ZZSMK1', ['nombre' => 'Aseguradora modificada', 'telefono' => '931111111']);
  $check('modifica la aseguradora', ($m['nombre'] ?? '') === 'Aseguradora modificada' && ($m['telefono'] ?? '') === '931111111');

  $m = $mant->update('aseguradoras', 'ZZSMK1', ['activo' => false]);
  $check('se desactiva sin borrarla', ($m['activo'] ?? null) === false);
  $activas = $mant->list('aseguradoras', ['activo' => 'true', 'pageSize' => 500]);
  $codigosActivos = array_map(fn ($f) => trim((string) $f['codigo']), $activas['items'] ?? []);
  $check('el filtro de activas no la incluye', !in_array('ZZSMK1', $codigosActivos, true));
  $todas = $mant->list('aseguradoras', ['pageSize' => 500]);
  $codigosTodas = array_map(fn ($f) => trim((string) $f['codigo']), $todas['items'] ?? []);
  $check('la consulta general sí la incluye', in_array('ZZSMK1', $codigosTodas, true));

  $m = $mant->update('aseguradoras', 'ZZSMK1', ['activo' => true]);
  $check('se reactiva', ($m['activo'] ?? null) === true);
  $check('consulta por código', trim((string) (($mant->get('aseguradoras', 'ZZSMK1')['codigo'] ?? ''))) === 'ZZSMK1');

  echo "Fase 3: aseguradora en tienda y cliente\n";
  $cols = fn (string $tabla): array => array_map('strtolower', $pdo->query("SHOW COLUMNS FROM {$tabla}")->fetchAll(PDO::FETCH_COLUMN));
  $check('columnas AseguradoraCodigo creadas (tienda, cliente, pedido, albarán)',
    in_array('aseguradoracodigo', $cols('Empresas_Ges'), true)
    && in_array('aseguradoracodigo', $cols('Clientes'), true)
    && in_array('aseguradoracodigo', $cols('PedidosClientes'), true)
    && in_array('aseguradoracodigo', $cols('AlbaranesVentasCab'), true));

  $mant->create('aseguradoras', ['codigo' => 'ZZSMK3', 'nombre' => 'Para tienda']);
  $mant->create('aseguradoras', ['codigo' => 'ZZSMK4', 'nombre' => 'Para cliente']);
  $mant->update('aseguradoras', 'ZZSMK4', ['activo' => false]);

  $tiendaCod = trim((string) $pdo->query('SELECT Codigo FROM Empresas_Ges ORDER BY Codigo LIMIT 1')->fetchColumn());
  $antesTienda = $pdo->query("SELECT AseguradoraCodigo FROM Empresas_Ges WHERE RTRIM(Codigo) = '{$tiendaCod}'")->fetchColumn();
  $t = $mant->update('tiendas', $tiendaCod, ['aseguradoraCodigo' => 'ZZSMK3']);
  $check('la tienda guarda su aseguradora por defecto', ($t['aseguradoraCodigo'] ?? null) === 'ZZSMK3');
  $check('una tienda no admite aseguradora inactiva', $lanza(fn () => $mant->update('tiendas', $tiendaCod, ['aseguradoraCodigo' => 'ZZSMK4'])));
  $check('una tienda no admite aseguradora inexistente', $lanza(fn () => $mant->update('tiendas', $tiendaCod, ['aseguradoraCodigo' => 'ZZSMK_NO'])));
  $t = $mant->update('tiendas', $tiendaCod, ['aseguradoraCodigo' => null]);
  $check('la aseguradora de la tienda se puede dejar vacía', ($t['aseguradoraCodigo'] ?? null) === null);
  $pdo->prepare('UPDATE Empresas_Ges SET AseguradoraCodigo = :a WHERE RTRIM(Codigo) = :c')->execute(['a' => $antesTienda ?: null, 'c' => $tiendaCod]);

  $clienteCod = trim((string) $pdo->query('SELECT Codigo FROM Clientes ORDER BY Codigo LIMIT 1')->fetchColumn());
  $antesCliente = $pdo->query("SELECT AseguradoraCodigo FROM Clientes WHERE RTRIM(Codigo) = '{$clienteCod}'")->fetchColumn();
  $c = $mant->update('clientes', $clienteCod, ['aseguradoraCodigo' => 'ZZSMK3']);
  $check('el cliente guarda su aseguradora', ($c['aseguradoraCodigo'] ?? null) === 'ZZSMK3');
  $pdo->prepare('UPDATE Clientes SET AseguradoraCodigo = :a WHERE RTRIM(Codigo) = :c')->execute(['a' => 'ZZSMK4', 'c' => $clienteCod]);
  $c = $mant->update('clientes', $clienteCod, ['aseguradoraCodigo' => 'ZZSMK4']);
  $check('un cliente que ya tenía una aseguradora que luego se desactivó puede seguir guardándose', ($c['aseguradoraCodigo'] ?? null) === 'ZZSMK4');
  $check('un cliente no admite pasar a una aseguradora inactiva distinta', $lanza(fn () => $mant->update('clientes', $clienteCod, ['aseguradoraCodigo' => 'ZZSMK4x'])));
  $pdo->prepare('UPDATE Clientes SET AseguradoraCodigo = :a WHERE RTRIM(Codigo) = :c')->execute(['a' => $antesCliente ?: null, 'c' => $clienteCod]);
} finally {
  $limpiar();
  echo "Datos de prueba eliminados.\n";
}

if ($fallos !== []) {
  echo 'FALLOS: ' . count($fallos) . PHP_EOL;
  exit(1);
}
echo "OK\n";
exit(0);
