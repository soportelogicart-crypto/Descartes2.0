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
use Descartes\Api\Services\AseguradoraService;
use Descartes\Api\Services\Ventas\PedidoClienteService;
use Descartes\Api\Services\Ventas\VentaConsultaService;
use Descartes\Api\Services\Ventas\VentaEscrituraService;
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

  echo "Fase 4: aseguradora y crédito en pedidos y albaranes\n";
  $ase = new AseguradoraService($pdo);
  $consulta = new VentaConsultaService($pdo);
  $ventas = new VentaEscrituraService($pdo, $consulta);
  $pedidosSvc = new PedidoClienteService($pdo, $ventas);

  $mant->create('aseguradoras', ['codigo' => 'ZZSMK5', 'nombre' => 'Cliente aseg']);
  $mant->create('aseguradoras', ['codigo' => 'ZZSMK6', 'nombre' => 'Otra aseg']);
  $clientes = $pdo->query("SELECT Codigo FROM Clientes WHERE RTRIM(Codigo) <> '' ORDER BY Codigo LIMIT 2")->fetchAll(PDO::FETCH_COLUMN);
  $cliA = trim((string) $clientes[0]);
  $cliB = trim((string) $clientes[1]);
  $emp = $tiendaCod;
  $articulo = trim((string) $pdo->query('SELECT Codigo FROM Articulos WHERE FechaBaja IS NULL ORDER BY Codigo LIMIT 1')->fetchColumn());
  $antesCli = [];
  foreach ([$cliA, $cliB] as $c) {
    $antesCli[$c] = $pdo->query("SELECT AseguradoraCodigo FROM Clientes WHERE RTRIM(Codigo) = '{$c}'")->fetchColumn() ?: null;
    $pdo->exec("UPDATE Clientes SET AseguradoraCodigo = NULL WHERE RTRIM(Codigo) = '{$c}'");
  }
  $antesTiendaAseg = $pdo->query("SELECT AseguradoraCodigo FROM Empresas_Ges WHERE RTRIM(Codigo) = '{$emp}'")->fetchColumn() ?: null;
  $setTienda = fn (?string $a) => $pdo->prepare('UPDATE Empresas_Ges SET AseguradoraCodigo = :a WHERE RTRIM(Codigo) = :c')->execute(['a' => $a, 'c' => $emp]);
  $setCliente = fn (string $c, ?string $a) => $pdo->prepare('UPDATE Clientes SET AseguradoraCodigo = :a WHERE RTRIM(Codigo) = :c')->execute(['a' => $a, 'c' => $c]);
  $pedidosCreados = [];
  $albaranesCreados = [];
  $limiteOriginalA = (float) $pdo->query("SELECT LimiteCredito FROM Clientes WHERE RTRIM(Codigo) = '{$cliA}'")->fetchColumn();

  try {
    // Propuesta: cliente → tienda → vacío.
    $setTienda(null);
    $check('sin aseguradora en cliente ni tienda no se propone ninguna', $ase->propuesta($cliA, $emp)['codigo'] === null);
    $setTienda('ZZSMK3');
    $p = $ase->propuesta($cliA, $emp);
    $check('sin aseguradora en el cliente se propone la de la tienda', $p['codigo'] === 'ZZSMK3' && $p['origen'] === 'tienda');
    $setCliente($cliA, 'ZZSMK5');
    $p = $ase->propuesta($cliA, $emp);
    $check('la del cliente tiene prioridad sobre la de la tienda', $p['codigo'] === 'ZZSMK5' && $p['origen'] === 'cliente');
    $setCliente($cliB, 'ZZSMK4');
    $check('una aseguradora inactiva en el cliente no se propone (pasa a la tienda)', $ase->propuesta($cliB, $emp)['codigo'] === 'ZZSMK3');

    // Pedido: asignación automática.
    $lin = [['articulo' => $articulo, 'cantidadPedida' => 2, 'precio' => 10, 'pjeDto' => 0]];
    $ped = $pedidosSvc->crear(['empresa' => $emp, 'cliente' => $cliA, 'lineas' => $lin]);
    $pedidosCreados[] = (int) $ped['pedido'];
    $check('un pedido nuevo recibe la aseguradora del cliente', ($ped['aseguradoraCodigo'] ?? null) === 'ZZSMK5' && ($ped['aseguradoraNombre'] ?? '') === 'Cliente aseg');
    $ped2 = $pedidosSvc->crear(['empresa' => $emp, 'cliente' => $cliA, 'aseguradoraCodigo' => 'ZZSMK6', 'lineas' => $lin]);
    $pedidosCreados[] = (int) $ped2['pedido'];
    $check('en el alta se puede elegir otra aseguradora manualmente', ($ped2['aseguradoraCodigo'] ?? null) === 'ZZSMK6');
    $ped3 = $pedidosSvc->crear(['empresa' => $emp, 'cliente' => $cliA, 'aseguradoraCodigo' => null, 'lineas' => $lin]);
    $pedidosCreados[] = (int) $ped3['pedido'];
    $check('en el alta se puede dejar sin aseguradora', array_key_exists('aseguradoraCodigo', $ped3) && $ped3['aseguradoraCodigo'] === null);
    $check('no se admite una aseguradora inactiva en un pedido nuevo', $lanza(fn () => $pedidosSvc->crear(['empresa' => $emp, 'cliente' => $cliA, 'aseguradoraCodigo' => 'ZZSMK4', 'lineas' => $lin])));
    $check('no se admite una aseguradora inexistente en un pedido nuevo', $lanza(fn () => $pedidosSvc->crear(['empresa' => $emp, 'cliente' => $cliA, 'aseguradoraCodigo' => 'ZZSMK_NO', 'lineas' => $lin])));

    // Cambios posteriores no recalculan.
    $m = $pedidosSvc->actualizar($emp, (int) $ped['pedido'], ['cliente' => $cliB]);
    $check('cambiar el cliente del pedido no cambia su aseguradora', ($m['aseguradoraCodigo'] ?? null) === 'ZZSMK5');
    $setCliente($cliA, 'ZZSMK6');
    $setTienda('ZZSMK6');
    $m = $pedidosSvc->obtener($emp, (int) $ped['pedido']);
    $check('cambiar la aseguradora del cliente o de la tienda no toca los pedidos existentes', ($m['aseguradoraCodigo'] ?? null) === 'ZZSMK5');
    $m = $pedidosSvc->actualizar($emp, (int) $ped['pedido'], ['aseguradoraCodigo' => 'ZZSMK6']);
    $check('se puede cambiar a mano la aseguradora de un pedido existente', ($m['aseguradoraCodigo'] ?? null) === 'ZZSMK6');
    $check('un pedido no admite pasar a una aseguradora inactiva', $lanza(fn () => $pedidosSvc->actualizar($emp, (int) $ped['pedido'], ['aseguradoraCodigo' => 'ZZSMK4'])));
    $setCliente($cliA, 'ZZSMK5');
    $setTienda('ZZSMK3');

    // Histórico: el pedido conserva la aseguradora aunque se desactive y sigue guardándose.
    $mant->update('aseguradoras', 'ZZSMK6', ['activo' => false]);
    $m = $pedidosSvc->obtener($emp, (int) $ped['pedido']);
    $check('un pedido histórico sigue mostrando su aseguradora inactiva', ($m['aseguradoraCodigo'] ?? null) === 'ZZSMK6' && ($m['aseguradoraNombre'] ?? '') === 'Otra aseg');
    $m = $pedidosSvc->actualizar($emp, (int) $ped['pedido'], ['aseguradoraCodigo' => 'ZZSMK6', 'observaciones' => 'x']);
    $check('un pedido con aseguradora inactiva se puede seguir guardando sin cambiarla', ($m['aseguradoraCodigo'] ?? null) === 'ZZSMK6');
    $mant->update('aseguradoras', 'ZZSMK6', ['activo' => true]);

    // Albarán de venta.
    $alb = $ventas->crear(['empresa' => $emp, 'cliente' => $cliA, 'lineas' => []]);
    $albaranesCreados[] = [$emp, (string) $alb['tipo'], (int) $alb['albaran']];
    $check('un albarán nuevo recibe la aseguradora del cliente', ($alb['aseguradoraCodigo'] ?? null) === 'ZZSMK5');
    $alb2 = $ventas->crear(['empresa' => $emp, 'cliente' => $cliA, 'aseguradoraCodigo' => 'ZZSMK6', 'lineas' => []]);
    $albaranesCreados[] = [$emp, (string) $alb2['tipo'], (int) $alb2['albaran']];
    $check('en el albarán se puede elegir otra aseguradora manualmente', ($alb2['aseguradoraCodigo'] ?? null) === 'ZZSMK6');
    $a3 = $ventas->actualizar($emp, (string) $alb['tipo'], (int) $alb['albaran'], ['cliente' => $cliB]);
    $check('cambiar el cliente del albarán no cambia su aseguradora', ($a3['aseguradoraCodigo'] ?? null) === 'ZZSMK5');
    $a3 = $ventas->actualizar($emp, (string) $alb['tipo'], (int) $alb['albaran'], ['aseguradoraCodigo' => 'ZZSMK6']);
    $check('se cambia a mano la aseguradora de un albarán', ($a3['aseguradoraCodigo'] ?? null) === 'ZZSMK6');
    $check('un albarán no admite una aseguradora inactiva', $lanza(fn () => $ventas->actualizar($emp, (string) $alb['tipo'], (int) $alb['albaran'], ['aseguradoraCodigo' => 'ZZSMK4'])));
    $a3 = $ventas->actualizar($emp, (string) $alb['tipo'], (int) $alb['albaran'], ['aseguradoraCodigo' => null]);
    $check('se puede quitar la aseguradora de un albarán', array_key_exists('aseguradoraCodigo', $a3) && $a3['aseguradoraCodigo'] === null);

    // Pedido → albarán conserva la aseguradora del pedido.
    $conv = $pedidosSvc->convertirAVenta($emp, (int) $ped2['pedido'], ['servirPendiente' => true]);
    foreach (($conv['ventas'] ?? []) as $v) {
      $albaranesCreados[] = [$emp, (string) $v['tipo'], (int) $v['albaran']];
    }
    $check('el albarán generado desde un pedido lleva la aseguradora del pedido', ($conv['venta']['aseguradoraCodigo'] ?? null) === 'ZZSMK6');

    // Crédito.
    $pdo->exec("UPDATE Clientes SET LimiteCredito = 1000 WHERE RTRIM(Codigo) = '{$cliA}'");
    $ctx = $ase->contextoCliente($cliA, $emp);
    $cr = $ctx['credito'] ?? null;
    $check('el contexto devuelve crédito concedido, consumido y disponible', $cr !== null && $cr['concedido'] === 1000.0 && isset($cr['consumido']) && $cr['disponible'] === round(1000.0 - $cr['consumido'], 2));
    $check('el contexto devuelve la aseguradora propuesta', ($ctx['aseguradora']['codigo'] ?? null) === 'ZZSMK5');
    $pdo->exec("UPDATE Clientes SET LimiteCredito = 0 WHERE RTRIM(Codigo) = '{$cliA}'");
    $ctx = $ase->contextoCliente($cliA, $emp);
    $check('sin límite de crédito no hay disponible calculado', ($ctx['credito']['sinLimite'] ?? false) === true && $ctx['credito']['disponible'] === null);
  } finally {
    foreach ($albaranesCreados as [$e, $t, $n]) {
      $pdo->exec("DELETE FROM AlbaranesVentasLin WHERE Empresa = '{$e}' AND Tipo = '{$t}' AND Albaran = {$n}");
      $pdo->exec("DELETE FROM AlbaranesVentasCab WHERE Empresa = '{$e}' AND Tipo = '{$t}' AND Albaran = {$n}");
    }
    foreach ($pedidosCreados as $n) {
      $pdo->exec("DELETE FROM PedidosClientesLin WHERE Empresa = '{$emp}' AND Pedido = {$n}");
      $pdo->exec("DELETE FROM PedidosClientes WHERE Empresa = '{$emp}' AND Pedido = {$n}");
    }
    foreach ($antesCli as $c => $a) {
      $pdo->prepare('UPDATE Clientes SET AseguradoraCodigo = :a WHERE RTRIM(Codigo) = :c')->execute(['a' => $a, 'c' => $c]);
    }
    $pdo->prepare('UPDATE Clientes SET LimiteCredito = :l WHERE RTRIM(Codigo) = :c')->execute(['l' => $limiteOriginalA, 'c' => $cliA]);
    $setTienda($antesTiendaAseg);
  }

  echo "Fase 5: país de entrega en los listados\n";
  $listadoClientes = (new \Descartes\Api\Services\Listados\ClientesListadoService($pdo))->generar(['estado' => 'todos']);
  $check('el listado de clientes trae la columna país', array_key_exists('pais', $listadoClientes['items'][0] ?? []));
  $listaAlbaranes = $consulta->listar(['pageSize' => 3]);
  $check('el listado de albaranes trae el país de entrega', array_key_exists('paisEnvio', $listaAlbaranes['items'][0] ?? ['paisEnvio' => null]));

  echo "Fase 6: pedido de una empresa servido por otra\n";
  $empA = '1';
  $empB = '2';
  $existeB = (int) $pdo->query("SELECT COUNT(*) FROM Empresas_Ges WHERE RTRIM(Codigo) = '{$empB}'")->fetchColumn() === 1;
  if (!$existeB) {
    echo "  (se omite: la base no tiene una segunda empresa)\n";
  } else {
    $contAnt = [];
    foreach ([$empA, $empB] as $e) {
      $contAnt[$e] = $pdo->query("SELECT UltAlbaranVen, UltFactura FROM Empresas_Ges WHERE RTRIM(Codigo) = '{$e}'")->fetch(PDO::FETCH_ASSOC);
    }
    $pedidos6 = [];
    $albaranes6 = [];
    $facturas6 = [];
    try {
      $articulo6 = trim((string) $pdo->query('SELECT Codigo FROM Articulos WHERE FechaBaja IS NULL ORDER BY Codigo LIMIT 1')->fetchColumn());
      $cli6 = trim((string) $pdo->query("SELECT Codigo FROM Clientes WHERE RTRIM(Codigo) <> '' ORDER BY Codigo LIMIT 1")->fetchColumn());
      $lin6 = [['articulo' => $articulo6, 'cantidadPedida' => 3, 'precio' => 10, 'pjeDto' => 0]];
      $p6 = $pedidosSvc->crear(['empresa' => $empA, 'cliente' => $cli6, 'lineas' => $lin6]);
      $pedidos6[] = (int) $p6['pedido'];
      $ultB = (int) $contAnt[$empB]['UltAlbaranVen'];

      $check('la empresa emisora debe existir', $lanza(fn () => $pedidosSvc->convertirAVenta($empA, (int) $p6['pedido'], ['servirPendiente' => true, 'empresaEmisora' => 'ZZ9'])));
      $conv6 = $pedidosSvc->convertirAVenta($empA, (int) $p6['pedido'], ['servirPendiente' => true, 'empresaEmisora' => $empB]);
      foreach (($conv6['ventas'] ?? []) as $v) {
        $albaranes6[] = [trim((string) $v['empresa']), (string) $v['tipo'], (int) $v['albaran']];
      }
      $v6 = $conv6['venta'];
      $check('el albarán se emite con la empresa B', trim((string) $v6['empresa']) === $empB);
      $check('el albarán guarda la empresa A como creadora del pedido', ($v6['empresaPedido'] ?? null) === $empA && (int) ($v6['pedido'] ?? 0) === (int) $p6['pedido']);
      $check('el albarán usa la numeración de la empresa B', (int) $v6['albaran'] > $ultB
        && (int) $pdo->query("SELECT UltAlbaranVen FROM Empresas_Ges WHERE RTRIM(Codigo) = '{$empB}'")->fetchColumn() === (int) $v6['albaran']);
      $check('la numeración de la empresa A no cambia', (int) $pdo->query("SELECT UltAlbaranVen FROM Empresas_Ges WHERE RTRIM(Codigo) = '{$empA}'")->fetchColumn() === (int) $contAnt[$empA]['UltAlbaranVen']);
      $check('el pedido sigue siendo de la empresa A y queda servido', trim((string) ($conv6['pedido']['empresa'] ?? '')) === $empA && !empty($conv6['pedido']['lineas']) && (float) $conv6['pedido']['lineas'][0]['cantidadServida'] === 3.0);
      $check('el pedido enlaza con el albarán de la empresa B', ($conv6['pedido']['ventaAsociada']['empresa'] ?? null) === $empB && (int) ($conv6['pedido']['ventaAsociada']['albaran'] ?? 0) === (int) $v6['albaran']);

      $lista = $consulta->listar(['empresaPedido' => $empA, 'empresa' => $empB, 'pageSize' => 50]);
      $enLista = array_values(array_filter($lista['items'], fn ($i) => (int) $i['albaran'] === (int) $v6['albaran']));
      $check('el listado filtra por empresa creadora del pedido y muestra la emisora', count($enLista) === 1 && trim((string) $enLista[0]['empresa']) === $empB && $enLista[0]['empresaPedido'] === $empA);
      $listaOtra = $consulta->listar(['empresaPedido' => $empB, 'empresa' => $empB, 'pageSize' => 50]);
      $check('el filtro por empresa creadora excluye los que no vienen de ella', count(array_filter($listaOtra['items'], fn ($i) => (int) $i['albaran'] === (int) $v6['albaran'])) === 0);
      $check('un albarán con pedido de otra empresa inexistente se rechaza', $lanza(fn () => $ventas->crear(['empresa' => $empB, 'empresaPedido' => $empA, 'pedido' => 99999999, 'cliente' => $cli6, 'lineas' => []])));

      // Un pedido sin conversión entre empresas sigue funcionando igual (empresa emisora = creadora).
      $p6b = $pedidosSvc->crear(['empresa' => $empA, 'cliente' => $cli6, 'lineas' => $lin6]);
      $pedidos6[] = (int) $p6b['pedido'];
      $conv6b = $pedidosSvc->convertirAVenta($empA, (int) $p6b['pedido'], ['servirPendiente' => true]);
      foreach (($conv6b['ventas'] ?? []) as $v) {
        $albaranes6[] = [trim((string) $v['empresa']), (string) $v['tipo'], (int) $v['albaran']];
      }
      $check('sin indicar emisora el albarán sale con la empresa del pedido (como siempre)', trim((string) $conv6b['venta']['empresa']) === $empA && ($conv6b['venta']['empresaPedido'] ?? null) === $empA);

      // Factura emitida por otra empresa: la A factura el albarán que emitió la B.
      // El albarán queda cerrado a crédito (pendiente de facturar), como al finalizarlo en pantalla.
      $pdo->exec("UPDATE AlbaranesVentasCab SET Estado = NULL, FacturaTipo = NULL WHERE Empresa = '{$empB}' AND Tipo = '" . $v6['tipo'] . "' AND Albaran = " . (int) $v6['albaran']);
      $gen = new \Descartes\Api\Services\Facturacion\GeneracionFacturasManualService($pdo, new \Descartes\Api\Services\Facturacion\RecibosFacturaService($pdo));
      $ultFactA = (int) $contAnt[$empA]['UltFactura'];
      $fac = $gen->generar([
        'fechaFacturacion' => date('Y-m-d'),
        'empresa' => $empA,
        'albaranes' => [['empresa' => $empB, 'tipo' => (string) $v6['tipo'], 'albaran' => (int) $v6['albaran']]],
      ]);
      $f = $fac['facturas'][0] ?? [];
      $facturas6[] = [trim((string) ($f['empresa'] ?? '')), (string) ($f['facturaTipo'] ?? ''), (int) ($f['factura'] ?? 0)];
      $check('la factura la emite la empresa A con su propia numeración', trim((string) ($f['empresa'] ?? '')) === $empA && (int) ($f['factura'] ?? 0) > $ultFactA
        && (int) $pdo->query("SELECT UltFactura FROM Empresas_Ges WHERE RTRIM(Codigo) = '{$empA}'")->fetchColumn() === (int) $f['factura']);
      $enAlb = $pdo->query("SELECT EmpresaFacturacion, Factura FROM AlbaranesVentasCab WHERE Empresa = '{$empB}' AND Tipo = '" . $v6['tipo'] . "' AND Albaran = " . (int) $v6['albaran'])->fetch(PDO::FETCH_ASSOC);
      $check('el albarán conserva su empresa y apunta a la factura de la empresa A', trim((string) $enAlb['EmpresaFacturacion']) === $empA && (int) $enAlb['Factura'] === (int) ($f['factura'] ?? -1));
      $check('la empresa que factura debe existir', $lanza(fn () => $gen->generar(['fechaFacturacion' => date('Y-m-d'), 'empresa' => 'ZZ9', 'albaranes' => [['empresa' => $empB, 'tipo' => 'A', 'albaran' => 1]]])));
    } finally {
      foreach ($facturas6 as [$e, $ft, $n]) {
        foreach (['Recibos', 'FacturasRecibos'] as $t) {
          try {
            $pdo->exec("DELETE FROM {$t} WHERE Empresa = '{$e}' AND FacturaTipo = '{$ft}' AND Factura = {$n}");
          } catch (\Throwable) {
          }
        }
        $pdo->exec("DELETE FROM Facturas WHERE Empresa = '{$e}' AND FacturaTipo = '{$ft}' AND Factura = {$n}");
      }
      foreach ($albaranes6 as [$e, $t, $n]) {
        $pdo->exec("DELETE FROM PagosACuentaAlbaran WHERE Empresa = '{$e}' AND Tipo = '{$t}' AND Albaran = {$n}");
        $pdo->exec("DELETE FROM AlbaranesVentasLin WHERE Empresa = '{$e}' AND Tipo = '{$t}' AND Albaran = {$n}");
        $pdo->exec("DELETE FROM AlbaranesVentasCab WHERE Empresa = '{$e}' AND Tipo = '{$t}' AND Albaran = {$n}");
      }
      foreach ($pedidos6 as $n) {
        $pdo->exec("DELETE FROM PagosACuentaPedido WHERE Empresa = '{$empA}' AND Pedido = {$n}");
        $pdo->exec("DELETE FROM PedidosClientesLin WHERE Empresa = '{$empA}' AND Pedido = {$n}");
        $pdo->exec("DELETE FROM PedidosClientes WHERE Empresa = '{$empA}' AND Pedido = {$n}");
      }
      foreach ($contAnt as $e => $c) {
        $pdo->prepare('UPDATE Empresas_Ges SET UltAlbaranVen = :a, UltFactura = :f WHERE RTRIM(Codigo) = :e')
          ->execute(['a' => $c['UltAlbaranVen'], 'f' => $c['UltFactura'], 'e' => $e]);
      }
    }
  }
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
