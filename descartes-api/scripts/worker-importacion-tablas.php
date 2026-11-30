<?php

declare(strict_types=1);

/**
 * Proceso auxiliar de la prueba de extremo a extremo (migracion/larasa/probar-importacion.mjs).
 * Lee de la entrada estandar una peticion JSON por linea y responde otra linea JSON:
 *   {"cmd":"vaciar","tablas":[...]}                     -> {"ok":true}
 *   {"cmd":"contar","tabla":"Vales"}                    -> {"filas":123}
 *   {"cmd":"importar","entidad":"tabla-vales","simulacro":true,"inicio":true,"columnas":[...],"filas":[{fila,datos}]}
 *
 * Uso:  php scripts/worker-importacion-tablas.php <base> [usuario] [clave]   (solo bases de PRUEBA)
 */

use Descartes\Api\Database\MysqlCompatPdo;
use Descartes\Api\Services\Importacion\ImportacionFilaValidator;
use Descartes\Api\Services\Importacion\ImportacionTablaService;

require __DIR__ . '/../vendor/autoload.php';
ini_set('memory_limit', '-1');

$base = $argv[1] ?? throw new RuntimeException('Indique la base de pruebas');
$pdo = new MysqlCompatPdo(
  "mysql:host=127.0.0.1;dbname={$base};charset=utf8mb4",
  $argv[2] ?? 'root',
  $argv[3] ?? '',
  [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
);
$servicio = new ImportacionTablaService($pdo);

while (($linea = fgets(STDIN)) !== false) {
  $linea = trim($linea);
  if ($linea === '') {
    continue;
  }
  try {
    $p = json_decode($linea, true, 512, JSON_THROW_ON_ERROR);
    switch ($p['cmd']) {
      case 'vaciar':
        $pdo->exec('SET FOREIGN_KEY_CHECKS=0');
        foreach ($p['tablas'] as $t) {
          $pdo->exec('DELETE FROM `' . str_replace('`', '', (string) $t) . '`');
        }
        $pdo->exec('SET FOREIGN_KEY_CHECKS=1');
        $res = ['ok' => true];
        break;
      case 'contar':
        $res = ['filas' => (int) $pdo->query('SELECT COUNT(*) FROM `' . str_replace('`', '', (string) $p['tabla']) . '`')->fetchColumn()];
        break;
      case 'suma':
        $res = ['valor' => (string) $pdo->query('SELECT SUM(`' . str_replace('`', '', (string) $p['columna']) . '`) FROM `' . str_replace('`', '', (string) $p['tabla']) . '`')->fetchColumn()];
        break;
      case 'importar':
        $hoja = ImportacionFilaValidator::hoja((string) $p['entidad']) ?? throw new RuntimeException('Entidad desconocida');
        $res = $servicio->importar(
          (string) $p['entidad'],
          $hoja,
          $p['filas'],
          (bool) $p['simulacro'],
          ['columnas' => $p['columnas'] ?? [], 'inicio' => (bool) ($p['inicio'] ?? false)]
        );
        break;
      default:
        $res = ['error' => 'Orden desconocida'];
    }
  } catch (Throwable $e) {
    $res = ['error' => $e->getMessage()];
  }
  fwrite(STDOUT, json_encode($res, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE) . "\n");
  fflush(STDOUT);
}
