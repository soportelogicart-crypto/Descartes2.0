<?php

declare(strict_types=1);

/**
 * Prueba de humo del Excel del teclado (exportar / importar).
 *
 * La importación usa su propia transacción, así que la prueba trabaja con un teclado propio («TXL»)
 * que crea desde el Excel y borra al terminar (también si falla).
 * Uso:
 *   php scripts/smoke-teclado-excel.php sqlsrv [base]   (por defecto VentasPrueba, SQL Server local)
 *   php scripts/smoke-teclado-excel.php mysql [base]    (por defecto larasa, MySQL local)
 */

use Descartes\Api\Database\MysqlCompatPdo;
use Descartes\Api\Services\Tpv\TpvTecladoService;
use Descartes\Api\Services\Utilidades\TecladoExcelService;
use Descartes\Api\Services\Utilidades\XlsxReader;
use Descartes\Api\Services\Utilidades\XlsxWriter;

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
$check = function (string $nombre, bool $ok, string $extra = '') use (&$fallos): void {
  echo ($ok ? '  ok   ' : '  FALLO ') . $nombre . ($ok || $extra === '' ? '' : ' -> ' . $extra) . PHP_EOL;
  if (!$ok) {
    $fallos[] = $nombre;
  }
};

$tecladoSrv = new TpvTecladoService($pdo);
$excel = new TecladoExcelService($pdo, $tecladoSrv);
$siempre = static fn (string $m, string $a): bool => true;
$nunca = static fn (string $m, string $a): bool => false;

const KB = 'TXL';
$limpiar = function () use ($pdo): void {
  $pdo->prepare('DELETE FROM DefPlus WHERE RTRIM(H_GENERAL) = :g')->execute(['g' => KB]);
  $pdo->prepare('DELETE FROM DefPlusC WHERE RTRIM(H_GENERAL) = :g')->execute(['g' => KB]);
};
$contar = fn (): int => (int) $pdo->query("SELECT COUNT(*) FROM DefPlus WHERE RTRIM(H_GENERAL) = '" . KB . "'")->fetchColumn();
$existeKb = fn (): bool => (int) $pdo->query("SELECT COUNT(*) FROM DefPlusC WHERE RTRIM(H_GENERAL) = '" . KB . "'")->fetchColumn() > 0;

$ruta = tempnam(sys_get_temp_dir(), 'txl') ?: sys_get_temp_dir() . '/txl.xlsx';
$escribir = function (array $teclas, ?array $teclados = null) use ($ruta): void {
  $x = new XlsxWriter();
  $x->anadirHoja('Teclas', ['Teclado', 'Nivel', 'Posición', 'Tipo', 'Valor', 'Etiqueta 1', 'Etiqueta 2', 'Etiqueta 3', 'Imagen', 'Color fondo', 'Color texto', 'Pedir precio'], $teclas);
  if ($teclados !== null) {
    $x->anadirHoja('Teclados', ['Código', 'Nombre'], $teclados);
  }
  $x->guardar($ruta);
};

try {
  $limpiar();

  // Datos reales para asignar.
  $art = trim((string) $pdo->query('SELECT TOP 1 RTRIM(Codigo) FROM Articulos ORDER BY Codigo')->fetchColumn());
  $fam = trim((string) $pdo->query('SELECT TOP 1 RTRIM(Codigo) FROM Familias ORDER BY Codigo')->fetchColumn());
  $sub = trim((string) $pdo->query('SELECT TOP 1 RTRIM(Subfamilia) FROM Subfamilias ORDER BY Subfamilia')->fetchColumn());
  $check('hay artículo, familia y subfamilia para probar', $art !== '' && $fam !== '' && $sub !== '', "{$art}/{$fam}/{$sub}");
  echo "  usando artículo {$art}, familia {$fam}, subfamilia {$sub}\n";

  $teclas = [
    [KB, '000', 1, 'Grupo', null, 'BEBIDAS', null, null, null, '#336699', '#ffffff', null],
    [KB, '000', 2, 'Grupo', null, 'COMIDAS', null, null, null, null, null, null],
    [KB, '001', 1, 'Artículo', $art, null, null, null, null, null, null, 'SI'],
    [KB, '001', 2, 'Texto', 'SIN HIELO', null, null, null, null, null, null, null],
    [KB, '001', 3, 'Familia', $fam, null, null, null, null, null, null, null],
    [KB, '001', 4, 'Subfamilia', $sub, 'MI SUBFAM', null, null, null, null, null, null],
    [KB, '001', 5, 'Grupo', null, 'MAS', null, null, null, null, null, null],
    [KB, '001309', 1, 'Artículo', $art, 'DENTRO', null, null, null, null, null, 'NO'],
    [KB, '2', 1, 'Texto', 'PLATO', null, null, null, null, null, null, null],
  ];
  $escribir($teclas, [[KB, 'Prueba Excel']]);

  // 1. Simular no guarda nada.
  $r = $excel->importar($ruta, true, $siempre);
  $check('simular: sin errores', $r['errores'] === 0, json_encode($r['hojas'], JSON_UNESCAPED_UNICODE));
  $check('simular: no crea teclado ni teclas', !$existeKb() && $contar() === 0);
  $porHoja = array_column($r['hojas'], null, 'entidad');
  $check('simular: informa 1 teclado y 9 teclas por crear', ($porHoja['teclados']['creados'] ?? 0) === 1 && ($porHoja['teclas']['creados'] ?? 0) === 9);

  // 2. Aplicar.
  $r = $excel->importar($ruta, false, $siempre);
  $check('aplicar: aplicado y sin errores', $r['aplicado'] === true && $r['errores'] === 0, json_encode($r['hojas'], JSON_UNESCAPED_UNICODE));
  $check('aplicar: 9 teclas guardadas', $contar() === 9, (string) $contar());
  $check('aplicar: teclado creado', $existeKb());

  $n1 = $tecladoSrv->obtenerNivel(KB, '001');
  $botones = array_column($n1['botones'] ?? [], null, 'posicion');
  $check('nivel 001 tiene 5 botones', count($botones) === 5, (string) count($botones));
  $check('artículo con pedir precio', ($botones[0]['tipo'] ?? '') === 'articulo' && ($botones[0]['articulo'] ?? '') === $art && ($botones[0]['pedirPrecio'] ?? false) === true);
  $check('texto', ($botones[1]['tipo'] ?? '') === 'texto' && ($botones[1]['texto'] ?? '') === 'SIN HIELO');
  $check('familia asignada', ($botones[2]['asignacion'] ?? '') === 'familia' && ($botones[2]['codigoAsignado'] ?? '') === $fam && ($botones[2]['nivelDestino'] ?? '') === 'F:' . $fam);
  $check('subfamilia asignada con etiqueta propia', ($botones[3]['asignacion'] ?? '') === 'subfamilia' && ($botones[3]['etiqueta1'] ?? '') === 'MI SUBFAM');
  $check('grupo abre 001309', ($botones[4]['tipo'] ?? '') === 'grupoVuelta' || ($botones[4]['tipo'] ?? '') === 'grupo');
  $check('grupo: nivel destino 001309', ($botones[4]['nivelDestino'] ?? '') === '001309', (string) ($botones[4]['nivelDestino'] ?? ''));
  $n309 = $tecladoSrv->obtenerNivel(KB, '001309');
  $check('botón dentro del grupo', count($n309['botones'] ?? []) === 1 && ($n309['botones'][0]['etiqueta1'] ?? '') === 'DENTRO');
  $n000 = $tecladoSrv->obtenerNivel(KB, '000');
  $g0 = $n000['grupos'][0] ?? [];
  $check('grupo raíz con colores', ($g0['etiqueta1'] ?? '') === 'BEBIDAS' && ($g0['colorFondo'] ?? '') === '#336699' && ($g0['colorTexto'] ?? '') === '#ffffff', json_encode($g0));
  $n2 = $tecladoSrv->obtenerNivel(KB, '002');
  $check('nivel escrito como «2» se guarda como 002', count($n2['botones'] ?? []) === 1 && ($n2['botones'][0]['texto'] ?? '') === 'PLATO');

  // 3. Exportar.
  $exportada = tempnam(sys_get_temp_dir(), 'txe') ?: sys_get_temp_dir() . '/txe.xlsx';
  $cuenta = $excel->exportar($exportada, KB);
  $check('exportar: 1 teclado y 9 teclas', $cuenta['teclados'] === 1 && $cuenta['teclas'] === 9, json_encode($cuenta));
  $libro = (new XlsxReader())->leer($exportada);
  $check('exportar: hojas Teclas, Teclados e Instrucciones', isset($libro['Teclas'], $libro['Teclados'], $libro['Instrucciones']), implode(',', array_keys($libro)));
  $filas = $libro['Teclas'] ?? [];
  $cab = array_shift($filas) ?: [];
  $check('exportar: cabecera con Tipo y Valor', in_array('Tipo', $cab, true) && in_array('Valor', $cab, true));
  $tipos = array_map(fn (array $f): string => $f[array_search('Tipo', $cab, true)] ?? '', $filas);
  $check('exportar: tipos esperados', count(array_filter($tipos, fn ($t) => $t === 'Familia')) === 1 && count(array_filter($tipos, fn ($t) => $t === 'Subfamilia')) === 1 && count(array_filter($tipos, fn ($t) => $t === 'Grupo')) === 3, implode(',', $tipos));

  // 4. Ida y vuelta: reimportar lo exportado no cambia nada ni da errores.
  $r = $excel->importar($exportada, false, $siempre);
  $porHoja = array_column($r['hojas'], null, 'entidad');
  $check('ida y vuelta sin errores', $r['errores'] === 0, json_encode($r['hojas'], JSON_UNESCAPED_UNICODE));
  $check('ida y vuelta: todo son actualizaciones', ($porHoja['teclas']['creados'] ?? -1) === 0 && ($porHoja['teclas']['actualizados'] ?? 0) === 9);
  $check('ida y vuelta: mismas teclas', $contar() === 9);
  $n1b = $tecladoSrv->obtenerNivel(KB, '001');
  $check('ida y vuelta: nivel 001 igual', json_encode($n1b['botones']) === json_encode($n1['botones']));

  // 5. Errores: no se guarda nada.
  $errores = [
    [KB, '001', 6, 'Artículo', 'NOEXISTE-XYZ', null, null, null, null, null, null, null],
    [KB, '001', 15, 'Texto', 'X', null, null, null, null, null, null, null],
    [KB, '001', 7, 'Familia', 'NOEXISTE-FAM', null, null, null, null, null, null, null],
    [KB, '000', 3, 'Texto', 'X', null, null, null, null, null, null, null],
    [KB, '001', 8, 'Texto', 'ESTA ETIQUETA ES DEMASIADO LARGA', null, null, null, null, null, null, null],
    [KB, '001', 9, 'Cosa', 'X', null, null, null, null, null, null, null],
    [KB, '001', 10, 'Texto', 'X', null, null, null, null, 'rojo', null, null],
    [KB, '005', 1, 'Texto', 'X', null, null, null, null, null, null, null],
    [KB, '001999', 1, 'Texto', 'X', null, null, null, null, null, null, null],
    ['ZZ9', '001', 1, 'Texto', 'X', null, null, null, null, null, null, null],
    [KB, '001', 11, 'Texto', 'OK', null, null, null, null, null, null, null],
  ];
  $escribir($errores);
  $r = $excel->importar($ruta, false, $siempre);
  $check('errores: 10 filas con error', $r['errores'] === 10, (string) $r['errores']);
  $check('errores: no se aplica', $r['aplicado'] === false && $contar() === 9);
  foreach ($r['hojas'] as $h) {
    foreach ($h['detalle'] as $d) {
      echo '       fila ' . $d['fila'] . ' [' . $d['codigo'] . '] ' . $d['mensaje'] . PHP_EOL;
    }
  }

  // 6. Sin permiso.
  $sinPermiso = false;
  try {
    $excel->importar($ruta, false, $nunca);
  } catch (\InvalidArgumentException $e) {
    $sinPermiso = true;
  }
  $check('sin permiso se rechaza', $sinPermiso);

  // 7. Borrar un grupo borra sus botones.
  $escribir([[KB, '000', 2, 'Borrar', null, null, null, null, null, null, null, null]]);
  $r = $excel->importar($ruta, false, $siempre);
  $porHoja = array_column($r['hojas'], null, 'entidad');
  $check('borrar: sin errores', $r['errores'] === 0 && ($porHoja['teclas']['borrados'] ?? 0) === 1, json_encode($r['hojas'], JSON_UNESCAPED_UNICODE));
  $check('borrar: se va el grupo y su nivel 002', $contar() === 7, (string) $contar());

  // 8. Exportar todos los teclados no falla.
  $todos = $excel->exportar($exportada, null);
  $check('exportar todos: incluye el teclado de prueba', $todos['teclados'] >= 1 && $todos['teclas'] >= 7, json_encode($todos));
} finally {
  $limpiar();
  @unlink($ruta);
  if (isset($exportada)) {
    @unlink($exportada);
  }
  $check('limpieza: teclado de prueba eliminado', !$existeKb() && $contar() === 0);
}

echo $fallos === [] ? "\nTODO OK\n" : "\nFALLOS: " . count($fallos) . "\n";
exit($fallos === [] ? 0 : 1);
