<?php

declare(strict_types=1);

/**
 * Prueba de humo de la fase 2 de restaurante (cocinas, comandas, mensajes y cola de impresión).
 *
 * Crea cocinas, un artículo asignado, un ticket con líneas y comandas de prueba y lo deshace todo.
 * El artículo de prueba recupera sus cocinas originales al terminar.
 * Uso: php scripts/smoke-restaurante-cocina-mysql.php [base] [tienda] [puesto]
 *   base por defecto: loxarel. Variables: SMOKE_MYSQL_HOST, SMOKE_MYSQL_USER, SMOKE_MYSQL_PASS.
 */

use Descartes\Api\Services\Restaurante\RestauranteSchema;
use Descartes\Api\Services\Restaurante\RestauranteService;

require dirname(__DIR__) . '/vendor/autoload.php';

$base = $argv[1] ?? 'loxarel';
$tienda = $argv[2] ?? '1';
$puesto = $argv[3] ?? '01';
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
$lanza = function (callable $fn, int $codigo) use (&$fallos): bool {
  try {
    $fn();
    return false;
  } catch (\Throwable $e) {
    return $e->getCode() === $codigo || ($codigo === 0 && $e instanceof \InvalidArgumentException);
  }
};
$q = fn (string $s): string => $pdo->quote($s);

const COCINA_A = 990;
const COCINA_B = 991;
const COCINA_INEXISTENTE = 999;
$albaran = 9999991;
$articuloSinCocina = 'ZZSMOKESINCOCINA';
$tablaCab = 'tmp_smoke_cocina_cab';
$tablaLin = 'tmp_smoke_cocina_lin';

RestauranteSchema::asegurar($pdo);
echo "Esquema restaurante aplicado.\n";

$previo = $pdo->query("SELECT IFNULL(Restaurante, 0) FROM Empresas_Ges WHERE Codigo = " . $q($tienda))->fetchColumn();
$svc = new RestauranteService($pdo);
$comandaIds = [];
$mensajeIds = [];
$articuloOriginal = null;
$salaSmoke = null;

try {
  $pdo->exec("UPDATE Empresas_Ges SET Restaurante = 1 WHERE Codigo = " . $q($tienda));

  // Artículo de prueba: se guarda su cocina actual para restaurarla al final.
  $articulo = $pdo->query("SELECT Codigo, Cocina, Cocina2 FROM Articulos WHERE Codigo <> '' ORDER BY Codigo LIMIT 1")->fetch();
  if (!$articulo) {
    throw new \RuntimeException('No hay artículos en la base de prueba');
  }
  $articuloCodigo = trim((string) $articulo['Codigo']);
  $articuloOriginal = ['Cocina' => $articulo['Cocina'], 'Cocina2' => $articulo['Cocina2']];

  // Cocinas de prueba.
  $svc->guardarCocina($tienda, COCINA_A, ['descripcion' => 'SMOKE COCINA A', 'impresora' => 'SMOKE_IMPRESORA_A', 'lineasSalto' => 1]);
  $svc->guardarCocina($tienda, COCINA_B, ['descripcion' => 'SMOKE COCINA B', 'impresora' => '']);
  $check('crear cocinas de prueba', count(array_filter($svc->listarCocinas($tienda), fn ($c) => in_array($c['codigo'], [COCINA_A, COCINA_B], true))) === 2);

  // Asignación de cocinas a artículo.
  $svc->guardarCocinasArticulo($tienda, $articuloCodigo, COCINA_A, COCINA_B);
  $encontrado = $svc->buscarArticulosCocina($tienda, $articuloCodigo);
  $check('artículo asignado a cocina principal y secundaria', count($encontrado) >= 1 && $encontrado[0]['cocina'] === COCINA_A && $encontrado[0]['cocina2'] === COCINA_B);
  $check('cocina secundaria igual a la principal se rechaza', $lanza(fn () => $svc->guardarCocinasArticulo($tienda, $articuloCodigo, COCINA_A, COCINA_A), 0));
  $check('cocina inexistente se rechaza', $lanza(fn () => $svc->guardarCocinasArticulo($tienda, $articuloCodigo, COCINA_INEXISTENTE, 0), 0));
  $check('artículo inexistente devuelve 404', $lanza(fn () => $svc->guardarCocinasArticulo($tienda, 'ZZNOEXISTE999', 0, 0), 404));

  // Impresoras por puesto: cocina A con impresora en el puesto de prueba; B sin impresora.
  $svc->guardarImpresorasCocinaPuesto($tienda, $puesto, COCINA_A, ['impresora' => 'SMOKE_PUESTO_A', 'impresora2' => '']);
  $filasPuesto = $svc->impresorasCocinaPuesto($tienda, $puesto);
  $fA = array_values(array_filter($filasPuesto, fn ($f) => $f['cocina'] === COCINA_A))[0] ?? null;
  $check('impresora de cocina por puesto se guarda', $fA !== null && $fA['impresora'] === 'SMOKE_PUESTO_A');

  // Ticket de prueba con dos líneas del artículo asignado y una sin cocina.
  $plantillaCab = $pdo->query("SELECT Puesto FROM AlbaranesVentasCab WHERE Empresa = " . $q($tienda) . " AND Tipo = 'A' AND Puesto IS NOT NULL AND Puesto <> '' LIMIT 1")->fetchColumn();
  $pdo->exec("DROP TABLE IF EXISTS `$tablaCab`");
  $pdo->exec("CREATE TABLE `$tablaCab` LIKE AlbaranesVentasCab");
  $pdo->exec("INSERT INTO `$tablaCab` SELECT * FROM AlbaranesVentasCab WHERE Empresa = " . $q($tienda) . " AND Tipo = 'A' LIMIT 1");
  $pdo->exec("UPDATE `$tablaCab` SET Albaran = $albaran, Estado = 'B', FacturaTipo = 'R', Factura = 0, Sesion = 0, Mesa = 0, RebajeStock = 0, Puesto = " . $q($puesto) . ", Empresa = " . $q($tienda) . ", Tipo = 'A'");
  $pdo->exec("INSERT INTO AlbaranesVentasCab SELECT * FROM `$tablaCab`");
  $pdo->exec("DROP TABLE `$tablaCab`");

  $pdo->exec("DROP TABLE IF EXISTS `$tablaLin`");
  $pdo->exec("CREATE TABLE `$tablaLin` LIKE AlbaranesVentasLin");
  $pdo->exec("INSERT INTO `$tablaLin` SELECT * FROM AlbaranesVentasLin LIMIT 1");
  $pdo->exec("UPDATE `$tablaLin` SET Empresa = " . $q($tienda) . ", Tipo = 'A', Albaran = $albaran, NroLin = 1, Articulo = " . $q($articuloCodigo) . ", Descripcion = 'SMOKE ART CON COCINA', Cantidad = 2, Cocina = 0, Cocina2 = 0, ImpresaCocina = 0, Anotacion = 'SMOKE sin cebolla'");
  $pdo->exec("INSERT INTO AlbaranesVentasLin SELECT * FROM `$tablaLin`");
  $pdo->exec("UPDATE `$tablaLin` SET NroLin = 2, Articulo = " . $q($articuloSinCocina) . ", Descripcion = 'SMOKE SIN COCINA', Cantidad = 1");
  $pdo->exec("INSERT INTO AlbaranesVentasLin SELECT * FROM `$tablaLin`");
  $pdo->exec("DROP TABLE `$tablaLin`");

  // Envío a cocina: dos comandas (A con impresora, B sin impresora) y una línea sin cocina.
  $envio = $svc->enviarComanda($tienda, 'A', $albaran, $puesto);
  $comandaIds = array_map(fn ($c) => (int) $c['id'], $envio['comandas']);
  $check('envío genera una comanda por cocina asignada', count($envio['comandas']) === 2);
  $check('la línea sin cocina no se envía y se informa', count($envio['sinCocina']) === 1 && $envio['sinCocina'][0]['nroLin'] === 2);
  $check('cocina sin impresora se informa', in_array('SMOKE COCINA B', $envio['sinImpresora'], true));
  $check('se encola un trabajo para la impresora de cocina A', $envio['impresiones'] === 1);

  $marcadas = (int) $pdo->query("SELECT COUNT(*) FROM AlbaranesVentasLin WHERE Empresa = " . $q($tienda) . " AND Tipo = 'A' AND Albaran = $albaran AND ImpresaCocina = 1")->fetchColumn();
  $sinMarcar = (int) $pdo->query("SELECT COUNT(*) FROM AlbaranesVentasLin WHERE Empresa = " . $q($tienda) . " AND Tipo = 'A' AND Albaran = $albaran AND ImpresaCocina = 0")->fetchColumn();
  $check('las líneas enviadas quedan marcadas como impresas en cocina', $marcadas === 1 && $sinMarcar === 1);

  // Anular todo: las líneas ya enviadas se anulan con UN ticket por cocina, no uno por línea.
  // La línea 2 se manda temporalmente a la cocina A (como ya enviada) para tener dos líneas en la misma cocina.
  $pdo->exec("UPDATE AlbaranesVentasLin SET Cocina = " . COCINA_A . ", ImpresaCocina = 1 WHERE Empresa = " . $q($tienda) . " AND Tipo = 'A' AND Albaran = $albaran AND NroLin = 2");
  $anul = $svc->anularLineasEnCocina($tienda, 'A', $albaran, $puesto, [
    ['nroLin' => 1, 'cantidad' => 2],
    ['nroLin' => 2, 'cantidad' => 1],
    ['nroLin' => 2, 'cantidad' => 1],
  ]);
  $anulIds = array_map(fn ($c) => (int) $c['id'], $anul['comandas']);
  $lineasAnul = [];
  foreach ($anul['comandas'] as $c) {
    $lineasAnul[$c['cocina']] = $c['lineas'];
  }
  $check('anular todo genera un solo ticket por cocina', count($anul['comandas']) === 2 && ($lineasAnul[COCINA_A] ?? 0) === 2 && ($lineasAnul[COCINA_B] ?? 0) === 1);
  $textoAnul = (string) $pdo->query("SELECT GROUP_CONCAT(Texto SEPARATOR '|') FROM RestColaImpresion WHERE ComandaId IN (" . implode(',', $anulIds) . ')')->fetchColumn();
  $check('el ticket de la cocina A recoge todas sus líneas anuladas', str_contains($textoAnul, 'SMOKE ART CON COCINA') && str_contains($textoAnul, 'SMOKE SIN COCINA') && substr_count($textoAnul, 'ANULACION') === 1);
  $check('anular una línea que ya no está en la cuenta se rechaza (409)', $lanza(fn () => $svc->anularLineasEnCocina($tienda, 'A', $albaran, $puesto, [['nroLin' => 99, 'cantidad' => 1]]), 409));
  $listaAnul = implode(',', $anulIds);
  $pdo->exec("DELETE FROM RestColaImpresion WHERE Empresa = " . $q($tienda) . " AND ComandaId IN ($listaAnul)");
  $pdo->exec("DELETE FROM RestComandaLineas WHERE ComandaId IN ($listaAnul)");
  $pdo->exec("DELETE FROM RestComandas WHERE Id IN ($listaAnul)");
  $pdo->exec("UPDATE AlbaranesVentasLin SET Cocina = 0, ImpresaCocina = 0 WHERE Empresa = " . $q($tienda) . " AND Tipo = 'A' AND Albaran = $albaran AND NroLin = 2");

  // Nota por producto: viaja a la línea de la comanda, a la impresión y a la pantalla de cocina.
  $notaGuardada = $pdo->query('SELECT Anotacion FROM RestComandaLineas WHERE ComandaId IN (' . implode(',', $comandaIds) . ') AND NroLin = 1')->fetchColumn();
  $check('la nota del producto se copia a la línea de la comanda', $notaGuardada === 'SMOKE sin cebolla');
  $textoCola = (string) $pdo->query("SELECT GROUP_CONCAT(Texto SEPARATOR '|') FROM RestColaImpresion WHERE ComandaId IN (" . implode(',', $comandaIds) . ')')->fetchColumn();
  $check('la nota sale impresa bajo el producto', str_contains($textoCola, ">> SMOKE SIN CEBOLLA"));
  $enPantalla = array_merge(...array_map(fn ($c) => $svc->comandasCocina($tienda, $c), [COCINA_A, COCINA_B]));
  $notasPantalla = array_column(array_merge(...array_column($enPantalla, 'lineas')), 'anotacion');
  $check('la pantalla de cocina recibe la nota', in_array('SMOKE sin cebolla', $notasPantalla, true));

  // Mensajes rápidos por tipo: «mesa» (general) y «producto» (nota de línea) no se mezclan.
  $mMesa = $svc->crearMensaje($tienda, 'SMOKE marchen segundos', 'mesa');
  $mProd = $svc->crearMensaje($tienda, 'SMOKE sin sal', 'producto');
  $mensajeIds[] = $mMesa['id'];
  $mensajeIds[] = $mProd['id'];
  $soloMesa = array_column($svc->listarMensajes($tienda, 'mesa'), 'texto');
  $soloProd = array_column($svc->listarMensajes($tienda, 'producto'), 'texto');
  $check('los mensajes de mesa no aparecen como notas de producto', in_array('SMOKE marchen segundos', $soloMesa, true) && !in_array('SMOKE marchen segundos', $soloProd, true));
  $check('las notas de producto no aparecen como mensajes de mesa', in_array('SMOKE sin sal', $soloProd, true) && !in_array('SMOKE sin sal', $soloMesa, true));
  $check('tipo de mensaje inválido se rechaza', $lanza(fn () => $svc->crearMensaje($tienda, 'x', 'otro'), 0));
  $check('la nota de producto no puede pasar de 80 caracteres', $lanza(fn () => $svc->crearMensaje($tienda, str_repeat('a', 81), 'producto'), 0));

  // Uso exclusivo de la cuenta: un solo terminal a la vez.
  $s1 = 'smoke-terminal-1';
  $s2 = 'smoke-terminal-2';
  $svc->bloquearCuenta($tienda, 'A', $albaran, $s1, '01', 'Ana');
  $check('el primer terminal reserva la cuenta', true);
  $svc->bloquearCuenta($tienda, 'A', $albaran, $s1, '01', 'Ana');
  $check('el mismo terminal puede renovar la reserva', true);
  $check('otro terminal no puede trabajar a la vez (aunque sea el mismo puesto)', $lanza(fn () => $svc->bloquearCuenta($tienda, 'A', $albaran, $s2, '01', 'Luis'), 409));
  try {
    $svc->bloquearCuenta($tienda, 'A', $albaran, $s2, '01', 'Luis');
  } catch (\RuntimeException $e) {
    $check('el aviso dice quién la tiene', str_contains($e->getMessage(), 'Ana') && str_contains($e->getMessage(), '01'));
  }
  $check('enviar a cocina con otra sesión se rechaza', $lanza(fn () => $svc->exigirBloqueo($tienda, 'A', $albaran, $s2), 409));
  $svc->exigirBloqueo($tienda, 'A', $albaran, '');
  $check('sin sesión (clientes antiguos) no se comprueba', true);
  $svc->exigirBloqueo($tienda, 'A', $albaran, $s1);
  $dueno = $pdo->query('SELECT CONCAT(Puesto, "/", Usuario) FROM RestCuentaBloqueos WHERE Albaran = ' . $albaran)->fetchColumn();
  $check('renovar desde el envío conserva puesto y usuario', $dueno === '01/Ana');
  $svc->liberarCuenta($tienda, 'A', $albaran, $s2);
  $check('quien no es dueño no puede soltar la cuenta', $lanza(fn () => $svc->bloquearCuenta($tienda, 'A', $albaran, $s2, '01', 'Luis'), 409));
  $svc->bloquearCuenta($tienda, 'A', $albaran, $s2, '01', 'Luis', true);
  $check('se puede tomar el control forzando', true);
  $check('el terminal desplazado ya no puede seguir', $lanza(fn () => $svc->bloquearCuenta($tienda, 'A', $albaran, $s1, '01', 'Ana'), 409));
  $svc->liberarCuenta($tienda, 'A', $albaran, $s2);
  $svc->bloquearCuenta($tienda, 'A', $albaran, $s1, '01', 'Ana');
  $check('al liberar, otro terminal puede entrar', true);
  $pdo->exec('UPDATE RestCuentaBloqueos SET Latido = NOW() - INTERVAL 2 MINUTE WHERE Albaran = ' . $albaran);
  $svc->bloquearCuenta($tienda, 'A', $albaran, $s2, '01', 'Luis');
  $check('una reserva caducada (terminal caído) se libera sola', true);

  // Marca «en uso» en el mapa: la cuenta de prueba se pone en una mesa libre (nunca en una ocupada).
  $mesaLibre = $pdo->query("SELECT m.Mesa FROM RestMesas m WHERE m.Empresa = " . $q($tienda) . " AND m.Baja = 0
    AND m.Mesa NOT IN (SELECT Mesa FROM AlbaranesVentasCab WHERE Empresa = " . $q($tienda) . " AND Mesa > 0)
    ORDER BY m.Mesa LIMIT 1")->fetchColumn();
  if ($mesaLibre !== false) {
    $pdo->exec("UPDATE AlbaranesVentasCab SET Mesa = " . (int) $mesaLibre . " WHERE Empresa = " . $q($tienda) . " AND Tipo = 'A' AND Albaran = $albaran");
    // Ahora la usa s2 (la última reserva): s1 debe ver la marca, s2 no.
    $vista = function (string $sesion) use ($svc, $tienda, $albaran): array {
      foreach ($svc->mapa($tienda, $sesion)['mesas'] as $m) {
        if ($m['cuenta'] !== null && (int) $m['cuenta']['albaran'] === $albaran) {
          return ['encontrada' => true, 'enUso' => $m['cuenta']['enUso']];
        }
      }
      return ['encontrada' => false, 'enUso' => null];
    };
    $paraOtro = $vista($s1);
    $check('el mapa de otro terminal marca la cuenta en uso', $paraOtro['encontrada'] && $paraOtro['enUso'] === ['puesto' => '01', 'usuario' => 'Luis']);
    $paraDueno = $vista($s2);
    $check('el terminal que la usa no se marca a sí mismo', $paraDueno['encontrada'] && $paraDueno['enUso'] === null);
    $svc->liberarCuenta($tienda, 'A', $albaran, $s2);
    $libre = $vista($s1);
    $check('una cuenta sin reserva no aparece en uso', $libre['encontrada'] && $libre['enUso'] === null);
  }

  // Solo queda la línea sin cocina: no hay nada que enviar y se rechaza sin tocar la base.
  $check('reenviar sin cocina asignada se rechaza', $lanza(fn () => $svc->enviarComanda($tienda, 'A', $albaran, $puesto), 0));

  $cola = $svc->colaPendiente($tienda, $puesto);
  $trabajo = null;
  foreach ($cola as $t) {
    if (str_contains($t['texto'], 'SMOKE COCINA A')) {
      $trabajo = $t;
    }
  }
  $check('la cola del puesto contiene la comanda con su texto', $trabajo !== null && str_contains($trabajo['texto'], 'SMOKE ART CON COCINA') && $trabajo['impresora'] === 'SMOKE_PUESTO_A');

  if ($trabajo !== null) {
    $tras = $svc->resultadoCola($tienda, $trabajo['id'], false, 'Impresora apagada');
    $check('un fallo deja el trabajo pendiente para reintentar', $tras['estado'] === 'pendiente');
    $svc->resultadoCola($tienda, $trabajo['id'], false, 'Impresora apagada');
    $tras3 = $svc->resultadoCola($tienda, $trabajo['id'], false, 'Impresora apagada');
    $check('tras 3 fallos el trabajo queda en error', $tras3['estado'] === 'error');
    $ok = $svc->resultadoCola($tienda, $trabajo['id'], true, '');
    $check('confirmar impresión marca el trabajo como impreso', $ok['estado'] === 'impreso');
    $check('un trabajo impreso sale de la cola', !in_array($trabajo['id'], array_column($svc->colaPendiente($tienda, $puesto), 'id'), true));
  }

  // Pantalla de cocina: estados.
  $cocinaA = $svc->comandasCocina($tienda, COCINA_A);
  $comandaA = null;
  foreach ($cocinaA as $c) {
    if (in_array($c['id'], $comandaIds, true)) {
      $comandaA = $c;
    }
  }
  $check('la pantalla de la cocina A muestra su comanda con líneas', $comandaA !== null && count($comandaA['lineas']) === 1 && $comandaA['estado'] === 'pendiente');
  if ($comandaA !== null) {
    $svc->cambiarEstadoComanda($tienda, $comandaA['id'], 'preparando');
    $svc->cambiarEstadoComanda($tienda, $comandaA['id'], 'listo');
    $svc->cambiarEstadoComanda($tienda, $comandaA['id'], 'servido');
    $ver = array_values(array_filter($svc->comandasCocina($tienda, COCINA_A), fn ($c) => $c['id'] === $comandaA['id']))[0] ?? null;
    $check('los estados avanzan hasta servido', $ver !== null && $ver['estado'] === 'servido');
    $check('estado no válido se rechaza', $lanza(fn () => $svc->cambiarEstadoComanda($tienda, $comandaA['id'], 'cocinando'), 0));
  }
  $check('comanda inexistente devuelve 404', $lanza(fn () => $svc->cambiarEstadoComanda($tienda, 99999999, 'listo'), 404));

  // Mensajes: a una cocina concreta y predefinidos reutilizables.
  $msg = $svc->enviarMensaje($tienda, 'A', $albaran, $puesto, COCINA_A, 'SMOKE sin sal');
  foreach ($msg['envios'] as $e) {
    $mensajeIds[] = $e['id'];
  }
  $check('mensaje a una cocina genera un envío', count($msg['envios']) === 1 && $msg['envios'][0]['cocina'] === COCINA_A);
  $varias = $svc->enviarMensaje($tienda, 'A', $albaran, $puesto, [COCINA_A, COCINA_B, COCINA_A], 'SMOKE varias');
  foreach ($varias['envios'] as $e) {
    $mensajeIds[] = $e['id'];
  }
  $check('mensaje a varias cocinas elegidas genera un envío por cocina', count($varias['envios']) === 2 && array_column($varias['envios'], 'cocina') === [COCINA_A, COCINA_B]);
  $check('mensaje con una cocina inexistente entre las elegidas se rechaza', $lanza(fn () => $svc->enviarMensaje($tienda, 'A', $albaran, $puesto, [COCINA_A, COCINA_INEXISTENTE], 'x'), 0));
  $check('mensaje a cocina inexistente se rechaza', $lanza(fn () => $svc->enviarMensaje($tienda, 'A', $albaran, $puesto, COCINA_INEXISTENTE, 'x'), 0));
  $check('mensaje vacío se rechaza', $lanza(fn () => $svc->enviarMensaje($tienda, 'A', $albaran, $puesto, COCINA_A, '   '), 0));
  $check('mensaje a cuenta inexistente se rechaza (409)', $lanza(fn () => $svc->enviarMensaje($tienda, 'A', 9999999, $puesto, COCINA_A, 'x'), 409));

  $pre = $svc->crearMensaje($tienda, 'SMOKE predefinido');
  $check('crear mensaje predefinido', in_array('SMOKE predefinido', array_column($svc->listarMensajes($tienda), 'texto'), true));
  $svc->eliminarMensaje($tienda, $pre['id']);
  $check('eliminar mensaje predefinido lo oculta', !in_array('SMOKE predefinido', array_column($svc->listarMensajes($tienda), 'texto'), true));

  // Mensajes del ticket (líneas «NO»): separan los productos por apartados en la comanda.
  $pdo->exec("DROP TABLE IF EXISTS `$tablaLin`");
  $pdo->exec("CREATE TABLE `$tablaLin` LIKE AlbaranesVentasLin");
  $pdo->exec("INSERT INTO `$tablaLin` SELECT * FROM AlbaranesVentasLin LIMIT 1");
  $nuevaLinea = function (int $nro, string $articulo, string $descripcion, float $cantidad) use ($pdo, $tablaLin, $tienda, $albaran, $q): void {
    $pdo->exec("UPDATE `$tablaLin` SET Empresa = " . $q($tienda) . ", Tipo = 'A', Albaran = $albaran, NroLin = $nro, Articulo = " . $q($articulo)
      . ", Descripcion = " . $q($descripcion) . ", Cantidad = $cantidad, Precio = 0, Importe = 0, Cocina = 0, Cocina2 = 0, ImpresaCocina = 0, Anotacion = ''");
    $pdo->exec("INSERT INTO AlbaranesVentasLin SELECT * FROM `$tablaLin`");
  };
  $nuevaLinea(3, 'NO', 'SMOKE ENTRANTES', 0);
  $nuevaLinea(4, $articuloCodigo, 'SMOKE ART ENTRANTE', 1);
  $nuevaLinea(5, 'NO', 'SMOKE SEGUNDOS', 0);
  $nuevaLinea(6, $articuloCodigo, 'SMOKE ART SEGUNDO', 3);
  $nuevaLinea(7, 'NO', 'SMOKE POSTRES', 0);
  // Apartado repetido: sus productos se agrupan bajo la misma cabecera (no sale ENTRANTES dos veces).
  $nuevaLinea(8, 'NO', 'SMOKE ENTRANTES', 0);
  $nuevaLinea(9, $articuloCodigo, 'SMOKE ART EXTRA', 2);
  $pdo->exec("DROP TABLE `$tablaLin`");

  $envioAp = $svc->enviarComanda($tienda, 'A', $albaran, $puesto);
  $idsAp = array_map(fn ($c) => (int) $c['id'], $envioAp['comandas']);
  $check('con apartados se genera una comanda por cocina', count($envioAp['comandas']) === 2);
  $check('las líneas informadas son solo los productos (sin mensajes)', ($envioAp['comandas'][0]['lineas'] ?? 0) === 3);
  // Se leen las filas enteras: GROUP_CONCAT se corta por group_concat_max_len y perdería la segunda cocina.
  $textoAp = implode("\n", $pdo->query("SELECT Texto FROM RestColaImpresion WHERE ComandaId IN (" . implode(',', $idsAp) . ') ORDER BY Id')->fetchAll(PDO::FETCH_COLUMN));
  $pEntrantes = strpos($textoAp, 'SMOKE ENTRANTES');
  $pArt1 = strpos($textoAp, 'SMOKE ART ENTRANTE');
  $pSegundos = strpos($textoAp, 'SMOKE SEGUNDOS');
  $pArt2 = strpos($textoAp, 'SMOKE ART SEGUNDO');
  $check('el apartado sale impreso encima de sus productos y en orden',
    $pEntrantes !== false && $pArt1 !== false && $pSegundos !== false && $pArt2 !== false
    && $pEntrantes < $pArt1 && $pArt1 < $pSegundos && $pSegundos < $pArt2);
  $check('un apartado sin productos detrás no se imprime', !str_contains($textoAp, 'SMOKE POSTRES'));
  $pExtra = strpos($textoAp, 'SMOKE ART EXTRA');
  $check('un apartado repetido agrupa sus productos bajo la misma cabecera',
    substr_count($textoAp, 'SMOKE ENTRANTES') === 1 && $pExtra !== false && $pEntrantes < $pExtra && $pExtra < $pSegundos);
  $mensajesEnviados = (int) $pdo->query("SELECT COUNT(*) FROM AlbaranesVentasLin WHERE Empresa = " . $q($tienda) . " AND Tipo = 'A' AND Albaran = $albaran AND Articulo = 'NO' AND ImpresaCocina = 1")->fetchColumn();
  $mensajePendiente = (int) $pdo->query("SELECT COUNT(*) FROM AlbaranesVentasLin WHERE Empresa = " . $q($tienda) . " AND Tipo = 'A' AND Albaran = $albaran AND Articulo = 'NO' AND ImpresaCocina = 0 AND Descripcion = 'SMOKE POSTRES'")->fetchColumn();
  $check('los mensajes enviados se marcan y el último sin productos queda pendiente', $mensajesEnviados === 3 && $mensajePendiente === 1);
  $pantallaAp = array_merge(...array_map(fn ($c) => $svc->comandasCocina($tienda, $c), [COCINA_A, COCINA_B]));
  $lineasAp = array_merge(...array_map(fn ($c) => in_array($c['id'], $idsAp, true) ? $c['lineas'] : [], $pantallaAp));
  $check('la pantalla de cocina recibe los mensajes como líneas', in_array('NO', array_column($lineasAp, 'articulo'), true));
  $soloMensajes = $svc->enviarComanda($tienda, 'A', $albaran, $puesto, true);
  $check('un mensaje pendiente solo no genera comanda', $soloMensajes['comandas'] === []);

  // Adornos del plano: se crean en una sala de prueba y el mapa los devuelve.
  $salaSmoke = $svc->guardarSala($tienda, null, ['nombre' => 'SMOKE SALA', 'orden' => 99, 'ancho' => 400, 'alto' => 300]);
  $adorno = $svc->crearAdorno($tienda, ['sala' => $salaSmoke['sala'], 'tipo' => 'planta', 'x' => 10, 'y' => 20, 'ancho' => 50, 'alto' => 50]);
  $enMapa = $svc->mapa($tienda)['adornos'];
  $check('el mapa incluye el adorno de la sala', in_array($adorno['id'], array_column($enMapa, 'id'), true));
  $check('un tipo de adorno desconocido se rechaza', $lanza(fn () => $svc->crearAdorno($tienda, ['sala' => $salaSmoke['sala'], 'tipo' => 'lampara', 'x' => 0, 'y' => 0, 'ancho' => 40, 'alto' => 40]), 0));
  $svc->eliminarAdorno($tienda, $adorno['id']);
  $check('al eliminar el adorno desaparece del mapa', !in_array($adorno['id'], array_column($svc->mapa($tienda)['adornos'], 'id'), true));

  // Skin de la tienda: columna creada y valor siempre válido en el mapa.
  $check('la tienda tiene la columna RestSkin', (int) $pdo->query("SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'Empresas_Ges' AND COLUMN_NAME = 'RestSkin'")->fetchColumn() === 1);
  $check('el mapa devuelve un skin válido', in_array($svc->mapa($tienda)['skin'], \Descartes\Api\Services\Restaurante\RestauranteSkin::VALIDOS, true));
} finally {
  $todas = $pdo->query("SELECT Id FROM RestComandas WHERE Empresa = " . $q($tienda) . " AND Albaran = $albaran")->fetchAll(PDO::FETCH_COLUMN);
  if ($todas !== []) {
    $lista = implode(',', array_map('intval', $todas));
    $pdo->exec("DELETE FROM RestColaImpresion WHERE Empresa = " . $q($tienda) . " AND ComandaId IN ($lista)");
    $pdo->exec("DELETE FROM RestComandaLineas WHERE ComandaId IN ($lista)");
    $pdo->exec("DELETE FROM RestComandas WHERE Id IN ($lista)");
  }
  $pdo->exec("DELETE FROM RestMensajes WHERE Empresa = " . $q($tienda) . " AND Texto LIKE 'SMOKE%'");
  $pdo->exec("DELETE FROM RestCuentaBloqueos WHERE Empresa = " . $q($tienda) . " AND Albaran = $albaran");
  $pdo->exec("DELETE FROM AlbaranesVentasLin WHERE Empresa = " . $q($tienda) . " AND Tipo = 'A' AND Albaran = $albaran");
  $pdo->exec("DELETE FROM AlbaranesVentasCab WHERE Empresa = " . $q($tienda) . " AND Tipo = 'A' AND Albaran = $albaran");
  $pdo->exec("DELETE FROM impresorascocinapuesto WHERE Cocina IN (" . COCINA_A . ", " . COCINA_B . ") AND Puesto = " . $q($puesto));
  if ($articuloOriginal !== null) {
    $st = $pdo->prepare('UPDATE Articulos SET Cocina = :c1, Cocina2 = :c2 WHERE Codigo = :codigo');
    $st->execute(['c1' => $articuloOriginal['Cocina'], 'c2' => $articuloOriginal['Cocina2'], 'codigo' => $articuloCodigo ?? '']);
  }
  $pdo->exec("DELETE FROM cocinas WHERE Codigo IN (" . COCINA_A . ", " . COCINA_B . ")");
  if ($salaSmoke !== null) {
    $pdo->exec("DELETE FROM RestAdornos WHERE Empresa = " . $q($tienda) . " AND Sala = " . (int) $salaSmoke['sala']);
    $pdo->exec("DELETE FROM RestSalas WHERE Empresa = " . $q($tienda) . " AND Sala = " . (int) $salaSmoke['sala']);
  }
  $pdo->exec("UPDATE Empresas_Ges SET Restaurante = " . (int) $previo . " WHERE Codigo = " . $q($tienda));
  echo "Datos de prueba eliminados y parámetros restaurados.\n";
}

if ($fallos !== []) {
  echo 'FALLOS: ' . count($fallos) . PHP_EOL;
  exit(1);
}
echo "OK\n";
exit(0);
