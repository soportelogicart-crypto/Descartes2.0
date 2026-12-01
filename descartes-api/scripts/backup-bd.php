<?php

declare(strict_types=1);

/**
 * Copia de seguridad de cada base MySQL del hosting: la de var/instalacion.json
 * y una por cada cliente de var/clientes.
 * Se ejecuta en el servidor (cron de hPanel), porque esas bases solo se alcanzan desde allí.
 * No usa mysqldump (el hosting no permite proc_open): el volcado lo hace VolcadoMysqlService.
 *
 * Uso: php scripts/backup-bd.php [--destino=ruta] [--retener=14]
 * Por defecto guarda en var/backups y conserva 14 copias de cada base.
 * Cron diario en hPanel (la hora es UTC):
 *   php /home/u887121068/domains/gestion.topay-comunicacion.es/public_html/api-descartes/scripts/backup-bd.php
 */

require dirname(__DIR__) . '/vendor/autoload.php';

use Descartes\Api\Config\Database;
use Descartes\Api\Config\InstalacionConfig;
use Descartes\Api\Services\Backup\VolcadoMysqlService;
use Dotenv\Dotenv;

$raiz = dirname(__DIR__);
Dotenv::createImmutable($raiz)->safeLoad();

$opciones = getopt('', ['destino:', 'retener:']);
$destino = (string) ($opciones['destino'] ?? (getenv('BACKUP_DESTINO') ?: ($raiz . '/var/backups')));
$retener = max(1, (int) ($opciones['retener'] ?? 14));

/** Escribe en consola y en var/backup.log. */
function registrar(string $linea, string $raiz): void
{
  $dir = $raiz . '/var';
  if (!is_dir($dir)) {
    @mkdir($dir, 0775, true);
  }
  @file_put_contents(
    $dir . '/backup.log',
    '[' . date('Y-m-d H:i:s') . '] ' . $linea . PHP_EOL,
    FILE_APPEND | LOCK_EX
  );
  echo $linea . PHP_EOL;
}

/**
 * La instalación por defecto y cada cliente de var/clientes. Una sola vez por base.
 *
 * @return list<array{id: string, config: array{server: string, database: string, user: string, password: string, motor: string}}>
 */
function basesACopiar(): array
{
  $lista = [];
  $vistas = [];

  $anadir = static function (string $id, array $config) use (&$lista, &$vistas): void {
    $preparada = Database::prepareConfig($config);
    $base = $preparada['database'];
    if ($preparada['motor'] !== 'mysql' || $base === '' || isset($vistas[$base])) {
      return;
    }
    $id = preg_replace('/[^a-zA-Z0-9_-]/', '', $id) ?: 'cliente';
    $lista[] = ['id' => $id, 'config' => $preparada];
    $vistas[$base] = true;
  };

  $anadir('default', Database::resolveConfig());

  $dir = dirname(InstalacionConfig::path()) . '/clientes';
  foreach (glob($dir . '/*.json') ?: [] as $ruta) {
    $raw = file_get_contents($ruta);
    $data = is_string($raw) ? json_decode($raw, true) : null;
    if (!is_array($data)) {
      continue;
    }
    $id = (string) ($data['id'] ?? pathinfo($ruta, PATHINFO_FILENAME));
    $anadir($id, $data);
  }

  return $lista;
}

/** Borra las copias antiguas de este cliente (solo nombres con el formato de este script). */
function aplicarRetencion(string $destino, string $prefijo, int $retener): int
{
  $patron = '/^' . preg_quote($prefijo, '/') . '-\d{8}-\d{6}\.sql\.gz$/';
  $nombres = array_values(array_filter(
    scandir($destino) ?: [],
    static fn(string $n): bool => preg_match($patron, $n) === 1
  ));
  // El sello AAAAMMDD-HHMMSS ordena cronológicamente como texto.
  rsort($nombres, SORT_STRING);

  $borradas = 0;
  foreach (array_slice($nombres, $retener) as $antigua) {
    if (@unlink($destino . DIRECTORY_SEPARATOR . $antigua)) {
      $borradas++;
    }
  }
  return $borradas;
}

try {
  if (!is_dir($destino) && !mkdir($destino, 0775, true) && !is_dir($destino)) {
    throw new RuntimeException('No se pudo crear la carpeta de copias: ' . $destino);
  }

  $bases = basesACopiar();
  if ($bases === []) {
    throw new RuntimeException('No hay bases MySQL de clientes para copiar');
  }

  $sello = date('Ymd-His');
  $fallos = 0;
  foreach ($bases as $entrada) {
    $config = $entrada['config'];
    $base = (string) $config['database'];
    $prefijo = $entrada['id'] . '_' . $base;
    try {
      $archivo = $destino . DIRECTORY_SEPARATOR . $prefijo . '-' . $sello . '.sql.gz';
      $pdo = Database::createPdo($config);
      $pdo->setAttribute(PDO::MYSQL_ATTR_USE_BUFFERED_QUERY, false);
      $tablas = (new VolcadoMysqlService())->volcar($pdo, $base, $archivo);
      $tamano = is_file($archivo) ? filesize($archivo) : 0;
      $borradas = aplicarRetencion($destino, $prefijo, $retener);
      registrar(
        'OK ' . $entrada['id'] . ' ' . $archivo . ' (' . $tablas . ' tablas, ' . $tamano . ' bytes). Antiguas borradas: ' . $borradas,
        $raiz
      );
    } catch (Throwable $e) {
      $fallos++;
      registrar('ERROR ' . $entrada['id'] . ' (' . $base . '): ' . $e->getMessage(), $raiz);
    }
  }

  exit($fallos === 0 ? 0 : 1);
} catch (Throwable $e) {
  registrar('ERROR: ' . $e->getMessage(), $raiz);
  exit(1);
}
