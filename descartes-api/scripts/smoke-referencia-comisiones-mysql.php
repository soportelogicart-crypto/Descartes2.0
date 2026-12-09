<?php

declare(strict_types=1);

/**
 * Prueba de humo de referencia del cliente, líneas de albarán, pedidos pendientes de entrega,
 * comisionistas y comisiones (pedido → albarán → factura), marca de etiqueta e IBAN de la empresa
 * en la factura electrónica, contra una base MySQL de prueba (copia local).
 *
 * Todo lo que crea lleva el prefijo ZZSMK y se borra al terminar.
 * Uso: php scripts/smoke-referencia-comisiones-mysql.php [base]
 *   Variables: SMOKE_MYSQL_HOST, SMOKE_MYSQL_USER, SMOKE_MYSQL_PASS.
 */

use Descartes\Api\Database\MysqlCompatPdo;
use Descartes\Api\Repositories\ArtPreciosRepository;
use Descartes\Api\Repositories\ArticuloStockRepository;
use Descartes\Api\Services\ArticuloService;
use Descartes\Api\Services\DependencyCheckService;
use Descartes\Api\Services\Facturacion\FacturaeXmlService;
use Descartes\Api\Services\Facturacion\GeneracionFacturasManualService;
use Descartes\Api\Services\Facturacion\ImpresionFacturasService;
use Descartes\Api\Services\Facturacion\RecibosFacturaService;
use Descartes\Api\Services\Instalacion\MejorasGestionSchema;
use Descartes\Api\Services\Listados\ComisionesAlbaranListadoService;
use Descartes\Api\Services\Listados\PedidosPendientesEntregaService;
use Descartes\Api\Services\MantenimientoService;
use Descartes\Api\Services\TiendaAlmacenService;
use Descartes\Api\Services\Ventas\PedidoClienteService;
use Descartes\Api\Services\Ventas\VentaConsultaService;
use Descartes\Api\Services\Ventas\VentaEscrituraService;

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
$lanza = function (callable $fn, string $clase = \InvalidArgumentException::class): bool {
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
$consulta = new VentaConsultaService($pdo);
$ventas = new VentaEscrituraService($pdo, $consulta);
$pedidosSvc = new PedidoClienteService($pdo, $ventas);
$pendientes = new PedidosPendientesEntregaService($pdo);
$informe = new ComisionesAlbaranListadoService($pdo);

$emp = trim((string) $pdo->query('SELECT Codigo FROM Empresas_Ges ORDER BY Codigo LIMIT 1')->fetchColumn());
$clientes = $pdo->query("SELECT Codigo FROM Clientes WHERE RTRIM(Codigo) <> '' ORDER BY Codigo LIMIT 2")->fetchAll(PDO::FETCH_COLUMN);
$cliA = trim((string) $clientes[0]);
$cliB = trim((string) $clientes[1]);
$arts = $pdo->query('SELECT RTRIM(Codigo) FROM Articulos WHERE FechaBaja IS NULL ORDER BY Codigo LIMIT 3')->fetchAll(PDO::FETCH_COLUMN);
[$artX, $artY, $artZ] = [trim((string) $arts[0]), trim((string) $arts[1]), trim((string) $arts[2])];
$trabA = '1';
$trabB = '2';
$trabC = '3';
$prov = trim((string) $pdo->query('SELECT Codigo FROM Proveedores ORDER BY Codigo LIMIT 1')->fetchColumn());
$hoy = date('Y-m-d');

$cont = $pdo->query("SELECT UltPedidoCli, UltAlbaranVen, UltFactura FROM Empresas_Ges WHERE RTRIM(Codigo) = '{$emp}'")->fetch(PDO::FETCH_ASSOC);
$antesCli = [];
foreach ([$cliA, $cliB] as $c) {
  $antesCli[$c] = $pdo->query("SELECT TrabajadorComision1, PjeComision1, TrabajadorComision2, PjeComision2, FacturaE, OficinaContable, OrganoGestor, UnidadTramitadora FROM Clientes WHERE RTRIM(Codigo) = '{$c}'")->fetch(PDO::FETCH_ASSOC);
}
$antesEmp = $pdo->query("SELECT IbanFacturae FROM Empresas_Ges WHERE RTRIM(Codigo) = '{$emp}'")->fetchColumn() ?: null;
$colsForma = ['FACTEFPCodigo', 'FACTETransferencia', 'FACTEReciboDom', 'FACTEIban', 'FACTEBanco', 'FACTESucursal', 'FACTEBanDir', 'FACTEBanCodPos', 'FACTEBanPob', 'FACTEBanPrv', 'FACTEBanPai'];
$antesForma = $pdo->query('SELECT ' . implode(', ', $colsForma) . " FROM FormasPago WHERE Codigo = 'EU'")->fetch(PDO::FETCH_ASSOC);
$antesIbanCli = $pdo->query("SELECT IBAN FROM Clientes WHERE RTRIM(Codigo) = '{$cliA}'")->fetchColumn();
$pedidos = [];
$albaranes = [];
$facturas = [];

try {
  echo "Esquema\n";
  $cols = fn (string $tabla): array => array_map('strtolower', $pdo->query("SHOW COLUMNS FROM {$tabla}")->fetchAll(PDO::FETCH_COLUMN));
  foreach (['PedidosClientes', 'AlbaranesVentasCab', 'Facturas'] as $t) {
    $c = $cols($t);
    $check("{$t} tiene las seis columnas de comisión", count(array_intersect(['proveedorcomision', 'importecomisionproveedor', 'trabajadorcomision1', 'pjecomision1', 'trabajadorcomision2', 'pjecomision2'], $c)) === 6);
  }
  $check('el pedido tiene MarcaEtiqueta', in_array('marcaetiqueta', $cols('PedidosClientes'), true));
  $check('la línea de albarán tiene Zona', in_array('zona', $cols('AlbaranesVentasLin'), true));
  $check('la empresa tiene IbanFacturae', in_array('ibanfacturae', $cols('Empresas_Ges'), true));

  echo "1. Referencia del cliente\n";
  $lin = [
    ['articulo' => $artX, 'cantidadPedida' => 4, 'precio' => 10, 'pjeDto' => 0, 'zona' => 'B2'],
    ['articulo' => $artY, 'cantidadPedida' => 6, 'precio' => 10, 'pjeDto' => 0, 'zona' => 'A1'],
  ];
  $p = $pedidosSvc->crear(['empresa' => $emp, 'cliente' => $cliA, 'suPedido' => 'ZZSMK-REF-0001', 'lineas' => $lin]);
  $pedidos[] = (int) $p['pedido'];
  $check('el pedido guarda la referencia del cliente', ($p['suPedido'] ?? '') === 'ZZSMK-REF-0001');
  $l = $pedidosSvc->listar(['referencia' => 'REF-000', 'empresa' => $emp, 'pageSize' => 50]);
  $check('se busca por parte de la referencia', in_array((int) $p['pedido'], array_map(fn ($i) => (int) $i['pedido'], $l['items']), true));
  $l = $pedidosSvc->listar(['referencia' => 'NO-EXISTE-ZZ', 'empresa' => $emp, 'pageSize' => 50]);
  $check('una referencia inexistente no devuelve el pedido', !in_array((int) $p['pedido'], array_map(fn ($i) => (int) $i['pedido'], $l['items']), true));
  $m = $pedidosSvc->actualizar($emp, (int) $p['pedido'], ['observaciones' => 'otro dato']);
  $check('modificar otros datos conserva la referencia', ($m['suPedido'] ?? '') === 'ZZSMK-REF-0001');
  $m = $pedidosSvc->actualizar($emp, (int) $p['pedido'], ['suPedido' => 'ZZSMK-REF-0002']);
  $check('la referencia se puede editar', ($m['suPedido'] ?? '') === 'ZZSMK-REF-0002');
  $pedidosSvc->actualizar($emp, (int) $p['pedido'], ['suPedido' => 'ZZSMK-REF-0001']);

  echo "8. Marca de etiqueta\n";
  $m = $pedidosSvc->actualizar($emp, (int) $p['pedido'], ['marcaEtiqueta' => 'ZZSMK-MARCA']);
  $check('la marca de etiqueta se guarda', ($m['marcaEtiqueta'] ?? '') === 'ZZSMK-MARCA');
  $m = $pedidosSvc->obtener($emp, (int) $p['pedido']);
  $check('la marca de etiqueta se recupera al reabrir', ($m['marcaEtiqueta'] ?? '') === 'ZZSMK-MARCA');
  $m = $pedidosSvc->actualizar($emp, (int) $p['pedido'], ['observaciones' => 'x']);
  $check('guardar otros datos no borra la marca', ($m['marcaEtiqueta'] ?? '') === 'ZZSMK-MARCA');
  $m = $pedidosSvc->actualizar($emp, (int) $p['pedido'], ['marcaEtiqueta' => '']);
  $check('la marca se puede dejar vacía', ($m['marcaEtiqueta'] ?? 'x') === '');
  $pn = $pedidosSvc->crear(['empresa' => $emp, 'cliente' => $cliA, 'marcaEtiqueta' => 'ZZSMK-ALTA', 'lineas' => $lin]);
  $pedidos[] = (int) $pn['pedido'];
  $check('la marca se puede indicar en el alta', ($pn['marcaEtiqueta'] ?? '') === 'ZZSMK-ALTA');

  echo "4. Comisionistas del cliente\n";
  $c = $mant->update('clientes', $cliA, ['trabajadorComision1' => $trabA, 'pjeComision1' => 5, 'trabajadorComision2' => $trabB, 'pjeComision2' => 3]);
  $check('el cliente guarda dos comisionistas con su porcentaje', ($c['trabajadorComision1'] ?? '') === $trabA && (float) ($c['pjeComision1'] ?? 0) === 5.0 && ($c['trabajadorComision2'] ?? '') === $trabB && (float) ($c['pjeComision2'] ?? 0) === 3.0);
  $check('el comisionista necesita porcentaje', $lanza(fn () => $mant->update('clientes', $cliB, ['trabajadorComision1' => $trabA, 'pjeComision1' => 0])));
  $check('el trabajador del comisionista debe existir', $lanza(fn () => $mant->update('clientes', $cliB, ['trabajadorComision1' => 'ZZZZ', 'pjeComision1' => 4])));
  $check('no se repite el mismo trabajador en los dos comisionistas', $lanza(fn () => $mant->update('clientes', $cliB, ['trabajadorComision1' => $trabA, 'pjeComision1' => 4, 'trabajadorComision2' => $trabA, 'pjeComision2' => 2])));
  $c = $mant->update('clientes', $cliB, ['trabajadorComision1' => $trabC, 'pjeComision1' => 2]);
  $check('se puede tener solo un comisionista', ($c['trabajadorComision1'] ?? '') === $trabC && ($c['trabajadorComision2'] ?? '') === '');
  $c = $mant->update('clientes', $cliB, ['trabajadorComision1' => '', 'pjeComision1' => 0]);
  $check('el cliente se guarda sin comisionistas', trim((string) ($c['trabajadorComision1'] ?? '')) === '');

  echo "5. Comisiones del pedido\n";
  $pc = $pedidosSvc->crear(['empresa' => $emp, 'cliente' => $cliA, 'lineas' => $lin]);
  $pedidos[] = (int) $pc['pedido'];
  $check('un pedido nuevo toma los comisionistas de la ficha del cliente',
    ($pc['trabajadorComision1'] ?? '') === $trabA && (float) $pc['pjeComision1'] === 5.0 && ($pc['trabajadorComision2'] ?? '') === $trabB && (float) $pc['pjeComision2'] === 3.0);
  $mant->update('clientes', $cliA, ['trabajadorComision1' => $trabC, 'pjeComision1' => 9]);
  $pc = $pedidosSvc->obtener($emp, (int) $pc['pedido']);
  $check('cambiar el cliente después no cambia el pedido ya creado', ($pc['trabajadorComision1'] ?? '') === $trabA && (float) $pc['pjeComision1'] === 5.0);
  $pc = $pedidosSvc->actualizar($emp, (int) $pc['pedido'], ['pjeComision1' => 7, 'proveedorComision' => $prov, 'importeComisionProveedor' => 25.5]);
  $check('se cambia la comisión en el pedido sin tocar la del cliente', (float) $pc['pjeComision1'] === 7.0
    && (float) $pdo->query("SELECT PjeComision1 FROM Clientes WHERE RTRIM(Codigo) = '{$cliA}'")->fetchColumn() === 9.0);
  $check('se añade la comisión de proveedor al pedido', ($pc['proveedorComision'] ?? '') === $prov && (float) $pc['importeComisionProveedor'] === 25.5);
  $pc = $pedidosSvc->actualizar($emp, (int) $pc['pedido'], ['cliente' => $cliB]);
  $check('cambiar el cliente del pedido no recalcula las comisiones', ($pc['trabajadorComision1'] ?? '') === $trabA && (float) $pc['pjeComision1'] === 7.0);
  $pc = $pedidosSvc->actualizar($emp, (int) $pc['pedido'], ['trabajadorComision2' => '', 'pjeComision2' => 0]);
  $check('una comisión del pedido puede quedar vacía', ($pc['trabajadorComision2'] ?? 'x') === '' && (float) $pc['pjeComision2'] === 0.0);
  $mant->update('clientes', $cliA, ['trabajadorComision1' => $trabA, 'pjeComision1' => 5]);

  echo "3. Pedidos pendientes de entrega\n";
  $pp = $pedidosSvc->crear(['empresa' => $emp, 'cliente' => $cliA, 'suPedido' => 'ZZSMK-PEND-1', 'lineas' => [
    ['articulo' => $artX, 'cantidadPedida' => 4, 'cantidadAServir' => 1, 'precio' => 10, 'pjeDto' => 0, 'zona' => 'B2'],
    ['articulo' => $artY, 'cantidadPedida' => 6, 'precio' => 10, 'pjeDto' => 0, 'zona' => 'A1'],
  ]]);
  $pedidos[] = (int) $pp['pedido'];
  $r = $pendientes->listar(['tienda' => $emp, 'referencia' => 'ZZSMK-PEND']);
  $f = $r['items'][0] ?? [];
  $check('un pedido sin albarán sale como pendiente', count($r['items']) === 1 && (int) $f['pedido'] === (int) $pp['pedido'] && $f['situacion'] === 'sinAlbaran');
  $check('muestra referencia, empresa creadora, cantidades e importe pendiente', ($f['referencia'] ?? '') === 'ZZSMK-PEND-1' && ($f['empresa'] ?? '') === $emp
    && (float) $f['cantidadPendiente'] === 10.0 && (float) $f['importePendiente'] === 100.0 && (float) $f['importe'] === 100.0);
  $conv = $pedidosSvc->convertirAVenta($emp, (int) $pp['pedido'], []);
  foreach (($conv['ventas'] ?? []) as $v) {
    $albaranes[] = [trim((string) $v['empresa']), (string) $v['tipo'], (int) $v['albaran']];
  }
  $r = $pendientes->listar(['tienda' => $emp, 'referencia' => 'ZZSMK-PEND', 'situacion' => 'parcial']);
  $f = $r['items'][0] ?? [];
  $check('un pedido servido en parte sigue pendiente y figura como parcial', count($r['items']) === 1 && $f['situacion'] === 'parcial'
    && (float) $f['cantidadEntregada'] === 1.0 && (float) $f['cantidadPendiente'] === 9.0 && (float) $f['importePendiente'] === 90.0 && (int) $f['albaranes'] === 1);
  $check('el filtro «sin albarán» no lo incluye', count($pendientes->listar(['tienda' => $emp, 'referencia' => 'ZZSMK-PEND', 'situacion' => 'sinAlbaran'])['items']) === 0);
  $d = $pendientes->detalle($emp, (int) $pp['pedido']);
  $lx = array_values(array_filter($d['lineas'], fn ($x) => $x['articulo'] === $artX))[0] ?? [];
  $check('el detalle da pedido, entregado, pendiente y zona por línea', (float) $lx['cantidadPedida'] === 4.0 && (float) $lx['cantidadEntregada'] === 1.0 && (float) $lx['cantidadPendiente'] === 3.0 && $lx['zona'] === 'B2' && count($d['lineas']) === 2);
  $conv2 = $pedidosSvc->convertirAVenta($emp, (int) $pp['pedido'], ['servirPendiente' => true]);
  foreach (($conv2['ventas'] ?? []) as $v) {
    $albaranes[] = [trim((string) $v['empresa']), (string) $v['tipo'], (int) $v['albaran']];
  }
  $check('un pedido totalmente entregado desaparece de pendientes', count($pendientes->listar(['tienda' => $emp, 'referencia' => 'ZZSMK-PEND'])['items']) === 0);

  echo "1b. Referencia y zona heredadas por el albarán\n";
  $v1 = $conv['venta'];
  $check('el albarán generado hereda la referencia del cliente', ($v1['suPedido'] ?? '') === 'ZZSMK-PEND-1');
  $zonas = array_map(fn ($l) => $l['zona'] ?? '', $v1['lineas']);
  $check('las líneas del albarán heredan la zona de las del pedido', in_array('B2', $zonas, true));

  echo "6. Comisiones repartidas entre varios albaranes\n";
  $pm = $pedidosSvc->crear(['empresa' => $emp, 'cliente' => $cliA, 'suPedido' => 'ZZSMK-COM-1',
    'proveedorComision' => $prov, 'importeComisionProveedor' => 50.01,
    'trabajadorComision1' => $trabA, 'pjeComision1' => 5, 'trabajadorComision2' => $trabB, 'pjeComision2' => 3,
    'lineas' => [
      ['articulo' => $artX, 'cantidadPedida' => 4, 'cantidadAServir' => 4, 'precio' => 10, 'pjeDto' => 0],
      ['articulo' => $artY, 'cantidadPedida' => 6, 'cantidadAServir' => 1, 'precio' => 10, 'pjeDto' => 0],
    ]]);
  $pedidos[] = (int) $pm['pedido'];
  $a1 = $pedidosSvc->convertirAVenta($emp, (int) $pm['pedido'], [])['venta'];
  $albaranes[] = [trim((string) $a1['empresa']), (string) $a1['tipo'], (int) $a1['albaran']];
  $r2 = $pedidosSvc->convertirAVenta($emp, (int) $pm['pedido'], ['servirPendiente' => true]);
  $a2 = $r2['venta'];
  $albaranes[] = [trim((string) $a2['empresa']), (string) $a2['tipo'], (int) $a2['albaran']];
  $a1 = $consulta->obtenerFicha($emp, (string) $a1['tipo'], (int) $a1['albaran']);
  $a2 = $consulta->obtenerFicha($emp, (string) $a2['tipo'], (int) $a2['albaran']);
  $check('el albarán 1 lleva proveedor, comisionistas y su parte del importe fijo', ($a1['proveedorComision'] ?? '') === $prov
    && $a1['trabajadorComision1'] === $trabA && (float) $a1['pjeComision1'] === 5.0 && $a1['trabajadorComision2'] === $trabB && (float) $a1['pjeComision2'] === 3.0
    && (float) $a1['importeComisionProveedor'] > 0.0);
  $check('el importe fijo del proveedor se reparte y suma exactamente lo pactado',
    round((float) $a1['importeComisionProveedor'] + (float) $a2['importeComisionProveedor'], 2) === 50.01);
  $check('el reparto es proporcional a lo servido', (float) $a1['importeComisionProveedor'] > 24.0 && (float) $a1['importeComisionProveedor'] < 26.5
    || abs((float) $a1['importeComisionProveedor'] - round(50.01 * 50 / 100, 2)) < 0.02);
  $check('los porcentajes se copian en cada albarán sin dividirlos', (float) $a2['pjeComision1'] === 5.0 && (float) $a2['pjeComision2'] === 3.0);
  $check('el pedido no cambia por repartir el importe', (float) $pedidosSvc->obtener($emp, (int) $pm['pedido'])['importeComisionProveedor'] === 50.01);

  $aE = $ventas->actualizar($emp, (string) $a1['tipo'], (int) $a1['albaran'], ['proveedorComision' => $prov, 'importeComisionProveedor' => 10, 'pjeComision1' => 6]);
  $check('se editan las comisiones del albarán', (float) $aE['importeComisionProveedor'] === 10.0 && (float) $aE['pjeComision1'] === 6.0);
  $check('editar el albarán no cambia el pedido ni el otro albarán',
    (float) $pedidosSvc->obtener($emp, (int) $pm['pedido'])['pjeComision1'] === 5.0
    && (float) $consulta->obtenerFicha($emp, (string) $a2['tipo'], (int) $a2['albaran'])['pjeComision1'] === 5.0);
  $aE = $ventas->actualizar($emp, (string) $a1['tipo'], (int) $a1['albaran'], ['observaciones' => 'sin tocar comisiones']);
  $check('guardar el albarán sin mandar comisiones las conserva', (float) $aE['importeComisionProveedor'] === 10.0);
  $check('una comisión de albarán con trabajador inexistente se rechaza', $lanza(fn () => $ventas->actualizar($emp, (string) $a1['tipo'], (int) $a1['albaran'], ['trabajadorComision1' => 'ZZZZ', 'pjeComision1' => 1])));
  $ventas->actualizar($emp, (string) $a1['tipo'], (int) $a1['albaran'], ['importeComisionProveedor' => (float) round(50.01 - (float) $a2['importeComisionProveedor'], 2), 'pjeComision1' => 5]);

  echo "7. Informe de comisiones por albarán\n";
  $filtros = ['tienda' => $emp, 'fechaDesde' => $hoy, 'fechaHasta' => $hoy, 'clienteDesde' => $cliA, 'clienteHasta' => $cliA];
  $rp = $informe->generar($filtros + ['proveedorDesde' => $prov, 'proveedorHasta' => $prov]);
  $propios = array_values(array_filter($rp['items'], fn ($i) => in_array((int) $i['albaran'], [(int) $a1['albaran'], (int) $a2['albaran']], true)));
  $check('por proveedor sale una fila por albarán y solo del proveedor', count($propios) === 2 && count(array_filter($rp['items'], fn ($i) => $i['tipoComision'] !== 'proveedor')) === 0);
  $check('los albaranes del mismo pedido no duplican el importe fijo', round(array_sum(array_map(fn ($i) => $i['comision'], $propios)), 2) === 50.01);
  $rt = $informe->generar($filtros + ['trabajadorDesde' => $trabA, 'trabajadorHasta' => $trabA]);
  $propiosT = array_values(array_filter($rt['items'], fn ($i) => (int) $i['albaran'] === (int) $a2['albaran']));
  $check('por trabajador solo salen sus comisiones, calculadas sobre la base de cada albarán', count($propiosT) === 1 && $propiosT[0]['tipoComision'] === 'trabajador1'
    && $propiosT[0]['beneficiario'] === $trabA && abs($propiosT[0]['comision'] - round($propiosT[0]['importeAlbaran'] * 5 / 100, 2)) < 0.005);
  $rtodo = $informe->generar($filtros);
  $t = $rtodo['totales'];
  $check('los totales separan proveedor, comisionista 1, comisionista 2 y total',
    abs($t['comisionTotal'] - ($t['comisionProveedor'] + $t['comisionTrabajador1'] + $t['comisionTrabajador2'])) < 0.005 && $t['comisionProveedor'] > 0 && $t['comisionTrabajador1'] > 0 && $t['comisionTrabajador2'] > 0);
  $check('cuenta cada albarán una sola vez en el total de importes', $t['albaranes'] === count(array_unique(array_map(fn ($i) => $i['empresa'] . $i['albaran'], $rtodo['items']))));
  $check('las filas llevan clave estable para liquidar', ($rtodo['items'][0]['clave'] ?? '') !== '');
  $rfuera = $informe->generar(['tienda' => $emp, 'fechaDesde' => '2001-01-01', 'fechaHasta' => '2001-01-02', 'clienteDesde' => $cliA, 'clienteHasta' => $cliA]);
  $check('el rango de fechas filtra', count($rfuera['items']) === 0);
  $check('el rango de fechas debe ser válido', $lanza(fn () => $informe->generar(['fechaDesde' => '2020-02-01', 'fechaHasta' => '2020-01-01'])));

  echo "2. Líneas de albarán: insertar, mover y conservar\n";
  $al = $ventas->crear(['empresa' => $emp, 'cliente' => $cliB, 'lineas' => [
    ['articulo' => $artX, 'cantidad' => 1, 'precio' => 10, 'pjeDto' => 0, 'pjeIva' => 21, 'zona' => 'C3'],
    ['articulo' => $artY, 'cantidad' => 2, 'precio' => 20, 'pjeDto' => 0, 'pjeIva' => 21, 'zona' => 'A1'],
  ]]);
  $albaranes[] = [$emp, (string) $al['tipo'], (int) $al['albaran']];
  $arts = fn (array $f): array => array_map(fn ($l) => trim((string) $l['articulo']), $f['lineas']);
  $check('las líneas se guardan en el orden de entrada con su zona', $arts($al) === [$artX, $artY] && ($al['lineas'][0]['zona'] ?? '') === 'C3');
  $nuevas = $al['lineas'];
  array_splice($nuevas, 1, 0, [['articulo' => $artZ, 'cantidad' => 3, 'precio' => 5, 'pjeDto' => 0, 'pjeIva' => 21, 'zona' => 'B2']]);
  foreach ($nuevas as $i => &$nl) {
    $nl['nroLin'] = $i + 1;
  }
  unset($nl);
  $ed = $ventas->actualizar($emp, (string) $al['tipo'], (int) $al['albaran'], ['lineas' => $nuevas]);
  $check('se inserta una línea entre otras dos y queda persistida', $arts($ed) === [$artX, $artZ, $artY]);
  $ed2 = $consulta->obtenerFicha($emp, (string) $al['tipo'], (int) $al['albaran']);
  $check('el orden se mantiene al reabrir con la numeración de línea creciente', $arts($ed2) === [$artX, $artZ, $artY] && (function () use ($ed2): bool { $n = array_map(fn ($l) => $l['nroLin'], $ed2['lineas']); return $n[0] < $n[1] && $n[1] < $n[2]; })());
  $check('precios, cantidades e importes de las líneas no cambian al reordenar',
    (float) $ed2['lineas'][1]['precio'] === 5.0 && (float) $ed2['lineas'][1]['cantidad'] === 3.0 && (float) $ed2['lineas'][2]['importe'] === 40.0
    && round((float) $ed2['importe'], 2) === round((10 + 15 + 40) * 1.21, 2));
  $mov = $ed2['lineas'];
  [$mov[1], $mov[2]] = [$mov[2], $mov[1]];
  foreach ($mov as $i => &$ml) {
    $ml['nroLin'] = $i + 1;
  }
  unset($ml);
  $ed3 = $ventas->actualizar($emp, (string) $al['tipo'], (int) $al['albaran'], ['lineas' => $mov]);
  $check('se mueve una línea hacia arriba/abajo y se conserva', $arts($consulta->obtenerFicha($emp, (string) $al['tipo'], (int) $al['albaran'])) === [$artX, $artY, $artZ]);
  $check('la zona de cada línea se conserva al guardar', array_map(fn ($l) => $l['zona'], $ed3['lineas']) === ['C3', 'A1', 'B2']);

  echo "Factura: referencia y comisiones heredadas\n";
  $pdo->exec("UPDATE AlbaranesVentasCab SET Estado = NULL, FacturaTipo = NULL WHERE Empresa = '{$emp}' AND Tipo = '" . $a2['tipo'] . "' AND Albaran = " . (int) $a2['albaran']);
  $gen = new GeneracionFacturasManualService($pdo, new RecibosFacturaService($pdo));
  $fac = $gen->generar([
    'fechaFacturacion' => $hoy,
    'empresa' => $emp,
    'albaranes' => [['empresa' => $emp, 'tipo' => (string) $a2['tipo'], 'albaran' => (int) $a2['albaran']]],
  ]);
  $f = $fac['facturas'][0] ?? [];
  $facturas[] = [trim((string) ($f['empresa'] ?? '')), (string) ($f['facturaTipo'] ?? ''), (int) ($f['factura'] ?? 0)];
  $fr = $pdo->query("SELECT * FROM Facturas WHERE Empresa = '{$emp}' AND FacturaTipo = '" . $f['facturaTipo'] . "' AND Factura = " . (int) $f['factura'])->fetch(PDO::FETCH_ASSOC);
  $check('la factura lleva las comisiones del albarán', trim((string) $fr['ProveedorComision']) === $prov
    && abs((float) $fr['ImporteComisionProveedor'] - (float) $a2['importeComisionProveedor']) < 0.005
    && trim((string) $fr['TrabajadorComision1']) === $trabA && (float) $fr['PjeComision1'] === 5.0);
  try {
    $doc = (new ImpresionFacturasService($pdo))->documento($emp, (string) $f['facturaTipo'], (int) $f['factura']);
    $check('la factura impresa muestra la referencia del cliente', str_contains(json_encode($doc, JSON_UNESCAPED_UNICODE) ?: '', 'ZZSMK-COM-1'));
  } catch (\Throwable $e) {
    $check('la factura impresa muestra la referencia del cliente (' . $e->getMessage() . ')', false);
  }

  echo "9. Cuenta bancaria de la factura electrónica (forma de pago)\n";
  $check('el IBAN de la forma de pago se valida', $lanza(fn () => $mant->update('formas-pago', 'EU', ['facteIban' => 'ES00 0000'])));
  $check('el C.P. de la sucursal debe tener 5 cifras', $lanza(fn () => $mant->update('formas-pago', 'EU', ['facteBanCodPos' => '123'])));
  $pdo->exec("UPDATE Clientes SET FacturaE = 1, OficinaContable = 'L01', OrganoGestor = 'L01', UnidadTramitadora = 'L01', IBAN = '' WHERE RTRIM(Codigo) = '{$cliA}'");
  $pdo->exec("UPDATE Facturas SET Fpago = 'EU' WHERE Empresa = '{$emp}' AND FacturaTipo = '" . $f['facturaTipo'] . "' AND Factura = " . (int) $f['factura']);
  $facturae = new FacturaeXmlService(new ImpresionFacturasService($pdo));
  $setForma = function (int $codigo, string $iban, string $dir, string $cp) use ($pdo): void {
    $pdo->prepare("UPDATE FormasPago SET FACTEFPCodigo = :c, FACTETransferencia = 0, FACTEReciboDom = 0, FACTEIban = :i, FACTEBanco = '0081', FACTESucursal = '0028', FACTEBanDir = :d, FACTEBanCodPos = :p, FACTEBanPob = 'SABADELL', FACTEBanPrv = 'BARCELONA', FACTEBanPai = 'ESP' WHERE Codigo = 'EU'")
      ->execute(['c' => $codigo, 'i' => $iban, 'd' => $dir, 'p' => $cp]);
  };
  $generar = fn (): string => $facturae->generar($emp, (string) $f['facturaTipo'], (int) $f['factura'])['xml'];

  // 04 transferencia: cuenta completa de la forma de pago.
  $setForma(4, 'ES7921000813610123456789', 'Passeig Major 15', '08202');
  try {
    $xml = $generar();
    $check('04: usa el IBAN de la forma de pago', str_contains($xml, '<AccountToBeCredited>') && str_contains($xml, 'ES7921000813610123456789'));
    $check('04: incluye entidad y oficina', str_contains($xml, '<BankCode>0081</BankCode>') && str_contains($xml, '<BranchCode>0028</BranchCode>'));
    $check('04: incluye la dirección de la sucursal', str_contains($xml, '<BranchInSpainAddress>') && str_contains($xml, '<PostCode>08202</PostCode>') && str_contains($xml, '<Town>SABADELL</Town>'));
  } catch (\Throwable $e) {
    $check('04: genera la factura electrónica (' . $e->getMessage() . ')', false);
  }
  $setForma(4, 'ES7921000813610123456789', '', '08202');
  $check('04: sin dirección de la sucursal se avisa', $lanza($generar));
  try {
    $generar();
  } catch (\Throwable $e) {
    $check('04: el aviso indica el campo que falta', str_contains($e->getMessage(), 'Direccion'));
  }
  $setForma(4, '', 'Passeig Major 15', '08202');
  $check('04: sin IBAN en la forma de pago se avisa (la tienda ya no se usa)', $lanza($generar));
  try {
    $generar();
  } catch (\Throwable $e) {
    $check('04: el aviso habla de la forma de pago', str_contains($e->getMessage(), 'forma de pago'));
  }

  // 02 domiciliación: cuenta de la forma de pago; si no, la del cliente; si no, aviso.
  $setForma(2, 'ES7921000813610123456789', 'Passeig Major 15', '08202');
  try {
    $xml = $generar();
    $check('02: usa AccountToBeDebited con el IBAN de la forma de pago', str_contains($xml, '<AccountToBeDebited>') && str_contains($xml, 'ES7921000813610123456789'));
  } catch (\Throwable $e) {
    $check('02: genera la factura electrónica (' . $e->getMessage() . ')', false);
  }
  $setForma(2, '', '', '');
  $check('02: sin IBAN en la forma de pago ni en el cliente se avisa', $lanza($generar));
  $pdo->exec("UPDATE Clientes SET IBAN = 'ES9121000418450200051332' WHERE RTRIM(Codigo) = '{$cliA}'");
  try {
    $xml = $generar();
    $check('02: sin IBAN en la forma de pago usa el del cliente (solo IBAN)', str_contains($xml, 'ES9121000418450200051332') && !str_contains($xml, '<BranchInSpainAddress>'));
  } catch (\Throwable $e) {
    $check('02: respaldo con el IBAN del cliente (' . $e->getMessage() . ')', false);
  }
} finally {
  foreach ($facturas as [$e, $ft, $n]) {
    foreach (['Recibos', 'FacturasRecibos'] as $t) {
      try {
        $pdo->exec("DELETE FROM {$t} WHERE Empresa = '{$e}' AND FacturaTipo = '{$ft}' AND Factura = {$n}");
      } catch (\Throwable) {
      }
    }
    $pdo->exec("DELETE FROM Facturas WHERE Empresa = '{$e}' AND FacturaTipo = '{$ft}' AND Factura = {$n}");
  }
  foreach ($albaranes as [$e, $t, $n]) {
    $pdo->exec("DELETE FROM PagosACuentaAlbaran WHERE Empresa = '{$e}' AND Tipo = '{$t}' AND Albaran = {$n}");
    $pdo->exec("DELETE FROM AlbaranesVentasLin WHERE Empresa = '{$e}' AND Tipo = '{$t}' AND Albaran = {$n}");
    $pdo->exec("DELETE FROM AlbaranesVentasCab WHERE Empresa = '{$e}' AND Tipo = '{$t}' AND Albaran = {$n}");
  }
  foreach ($pedidos as $n) {
    $pdo->exec("DELETE FROM PagosACuentaPedido WHERE Empresa = '{$emp}' AND Pedido = {$n}");
    $pdo->exec("DELETE FROM PedidosClientesLin WHERE Empresa = '{$emp}' AND Pedido = {$n}");
    $pdo->exec("DELETE FROM PedidosClientes WHERE Empresa = '{$emp}' AND Pedido = {$n}");
  }
  foreach ($antesCli as $c => $v) {
    $pdo->prepare('UPDATE Clientes SET TrabajadorComision1 = :a, PjeComision1 = :b, TrabajadorComision2 = :c, PjeComision2 = :d, FacturaE = :e, OficinaContable = :f, OrganoGestor = :g, UnidadTramitadora = :h WHERE RTRIM(Codigo) = :k')
      ->execute(['a' => $v['TrabajadorComision1'], 'b' => $v['PjeComision1'], 'c' => $v['TrabajadorComision2'], 'd' => $v['PjeComision2'],
        'e' => $v['FacturaE'], 'f' => $v['OficinaContable'], 'g' => $v['OrganoGestor'], 'h' => $v['UnidadTramitadora'], 'k' => $c]);
  }
  $pdo->prepare('UPDATE Empresas_Ges SET IbanFacturae = :i, UltPedidoCli = :p, UltAlbaranVen = :a, UltFactura = :f WHERE RTRIM(Codigo) = :e')
    ->execute(['i' => $antesEmp, 'p' => $cont['UltPedidoCli'], 'a' => $cont['UltAlbaranVen'], 'f' => $cont['UltFactura'], 'e' => $emp]);
  $sets = implode(', ', array_map(fn (string $c): string => "{$c} = :{$c}", $colsForma));
  $pdo->prepare("UPDATE FormasPago SET {$sets} WHERE Codigo = 'EU'")->execute($antesForma);
  $pdo->prepare('UPDATE Clientes SET IBAN = :i WHERE RTRIM(Codigo) = :c')->execute(['i' => $antesIbanCli, 'c' => $cliA]);
  echo "Datos de prueba eliminados.\n";
}

if ($fallos !== []) {
  echo 'FALLOS: ' . count($fallos) . PHP_EOL;
  exit(1);
}
echo "OK\n";
exit(0);
