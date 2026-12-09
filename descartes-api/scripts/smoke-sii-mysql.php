<?php

declare(strict_types=1);

/**
 * Prueba de humo del SII (generación y validación de XML de facturas emitidas) contra una base MySQL
 * de prueba (copia local). NO envía nada a la AEAT.
 *
 * Crea clientes ZZSMKC* y facturas con número 9999xxxx en marzo de 2020 (periodo que no usan los datos
 * reales) y lo borra todo al terminar.
 * Uso: php scripts/smoke-sii-mysql.php [base]
 *   Variables: SMOKE_MYSQL_HOST, SMOKE_MYSQL_USER, SMOKE_MYSQL_PASS.
 */

use Descartes\Api\Database\MysqlCompatPdo;
use Descartes\Api\Services\EmpresaDocumentoService;
use Descartes\Api\Services\Facturacion\SiiXmlService;
use Descartes\Api\Services\Instalacion\MejorasGestionSchema;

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
$svc = new SiiXmlService($pdo, new EmpresaDocumentoService($pdo));
$xsd = dirname(__DIR__) . '/resources/sii/SuministroLR.xsd';

$empresas = $pdo->query('SELECT RTRIM(Codigo) AS c FROM Empresas_Ges ORDER BY Codigo')->fetchAll(PDO::FETCH_COLUMN);
if (count($empresas) < 2) {
  fwrite(STDERR, "Hacen falta al menos dos empresas en la base\n");
  exit(1);
}
[$empA, $empB] = [(string) $empresas[0], (string) $empresas[1]];
$nifOriginal = [];
$declaraOriginal = [];
foreach ([$empA, $empB] as $e) {
  $nifOriginal[$e] = (string) $pdo->query("SELECT NIF FROM Empresas_Ges WHERE RTRIM(Codigo) = '{$e}'")->fetchColumn();
  $declaraOriginal[$e] = $pdo->query("SELECT DeclaraSii FROM Empresas_Ges WHERE RTRIM(Codigo) = '{$e}'")->fetchColumn();
}

$limpiar = function () use ($pdo, $nifOriginal, $declaraOriginal): void {
  $pdo->exec("DELETE FROM SiiRegistros WHERE Ejercicio = 2020 AND Factura >= 99990000");
  $pdo->exec("DELETE FROM Facturas WHERE Factura >= 99990000 AND Factura < 99999999");
  $pdo->exec("DELETE FROM Clientes WHERE Codigo LIKE 'ZZSMKC%'");
  foreach ($nifOriginal as $e => $nif) {
    $pdo->prepare('UPDATE Empresas_Ges SET NIF = :n WHERE RTRIM(Codigo) = :e')->execute(['n' => $nif, 'e' => $e]);
  }
  foreach ($declaraOriginal as $e => $declara) {
    $pdo->prepare('UPDATE Empresas_Ges SET DeclaraSii = :d WHERE RTRIM(Codigo) = :e')->execute(['d' => $declara, 'e' => $e]);
  }
};
$limpiar();

/** Valida un XML contra el XSD oficial de la AEAT. */
$validaXsd = function (string $xml) use ($xsd): bool {
  $dom = new DOMDocument();
  $dom->loadXML($xml);
  libxml_use_internal_errors(true);
  $ok = $dom->schemaValidate($xsd);
  libxml_clear_errors();
  return $ok;
};

try {
  echo "Interruptor «Declara SII» por tienda\n";
  $setDeclara = fn (string $e, int $v) => $pdo->prepare('UPDATE Empresas_Ges SET DeclaraSii = :d WHERE RTRIM(Codigo) = :e')->execute(['d' => $v, 'e' => $e]);
  $setDeclara($empA, 0);
  $check('tienda sin «Declara SII»: no lista, no genera y no descarga', $lanza(fn () => $svc->listar(['empresa' => $empA, 'ejercicio' => 2020, 'periodo' => '03']), \RuntimeException::class)
    && $lanza(fn () => $svc->generar(['empresa' => $empA, 'ejercicio' => 2020, 'periodo' => '03']), \RuntimeException::class)
    && $lanza(fn () => $svc->xmlRegistro($empA, 'F', 99990001), \RuntimeException::class));
  $setDeclara($empA, 1);
  $setDeclara($empB, 1);
  $check('tienda con «Declara SII»: el listado funciona', is_array($svc->listar(['empresa' => $empA, 'ejercicio' => 2020, 'periodo' => '03'])));

  echo "Esquema y validaciones básicas\n";
  $check('existen los XSD oficiales de la AEAT', is_file($xsd) && is_file(dirname($xsd) . '/SuministroInformacion.xsd'));
  $check('existe la tabla SiiRegistros', (int) $pdo->query("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = 'SiiRegistros'")->fetchColumn() === 1);
  $check('la empresa es obligatoria', $lanza(fn () => $svc->listar(['ejercicio' => 2020, 'periodo' => '03'])));
  $check('la empresa debe existir', $lanza(fn () => $svc->listar(['empresa' => 'ZZ9', 'ejercicio' => 2020])));
  $check('el ejercicio debe ser válido', $lanza(fn () => $svc->listar(['empresa' => $empA, 'ejercicio' => 1])));
  $check('el periodo debe ser un mes', $lanza(fn () => $svc->listar(['empresa' => $empA, 'ejercicio' => 2020, 'periodo' => '13'])));
  $check('el XML de lote exige mes', $lanza(fn () => $svc->xmlLote(['empresa' => $empA, 'ejercicio' => 2020])));
  $check('generar exige empresa', $lanza(fn () => $svc->generar(['ejercicio' => 2020, 'periodo' => '03'])));

  // ---- Datos sintéticos -------------------------------------------------------------------
  $cli = $pdo->prepare('INSERT INTO Clientes (Codigo, RazonSocial, NIF, Pais) VALUES (:c, :r, :n, :p)');
  foreach ([
    ['ZZSMKC1', 'Cliente España & Cía', 'A12345674', 'España'],
    ['ZZSMKC2', 'Client France', 'FR12345678901', 'France'],
    ['ZZSMKC3', 'Klant Holland', 'XY123456', 'Netherlands'],
    ['ZZSMKC4', 'Cliente sin NIF', '', 'España'],
    ['ZZSMKC5', 'Cliente país raro', 'A12345674', 'Atlantis'],
    ['ZZSMKC6', 'Cliente NIF malo', 'ABC', 'España'],
  ] as [$c, $r, $n, $p]) {
    $cli->execute(['c' => $c, 'r' => $r, 'n' => $n, 'p' => $p]);
  }
  $fac = $pdo->prepare(
    'INSERT INTO Facturas (Empresa, FacturaTipo, Factura, Cliente, Fecha, ImporteBase1, PjeIva1, ImporteIva1, PjeRec1, ImporteRec1,
                           ImporteBase2, PjeIva2, ImporteIva2, Importe, FirmaFacturaAnterior)
     VALUES (:e, :t, :n, :c, :f, :b1, :p1, :i1, :pr1, :r1, :b2, :p2, :i2, :imp, :firma)'
  );
  $alta = function (string $e, string $t, int $n, string $c, string $f, array $v, ?string $firma = null) use ($fac): void {
    $fac->execute($v + [
      'e' => $e, 't' => $t, 'n' => $n, 'c' => $c, 'f' => $f, 'firma' => $firma,
    ] + ['b1' => 0, 'p1' => 0, 'i1' => 0, 'pr1' => 0, 'r1' => 0, 'b2' => 0, 'p2' => 0, 'i2' => 0, 'imp' => 0]);
  };
  $f10 = '2020-03-10 10:00:00';
  $f20 = '2020-03-20 10:00:00';
  // Empresa A
  $alta($empA, 'F', 99990001, 'ZZSMKC1', $f10, ['b1' => 100, 'p1' => 10, 'i1' => 10, 'b2' => 50, 'p2' => 21, 'i2' => 10.5, 'imp' => 170.5]);
  $alta($empA, 'F', 99990002, 'ZZSMKC1', $f10, ['b1' => 100, 'p1' => 21, 'i1' => 21, 'pr1' => 5.2, 'r1' => 5.2, 'imp' => 126.2]);
  $alta($empA, 'F', 99990003, 'ZZSMKC2', $f10, ['b1' => 200, 'imp' => 200]);
  $alta($empA, 'F', 99990004, 'ZZSMKC3', $f10, ['b1' => 50, 'p1' => 21, 'i1' => 10.5, 'imp' => 60.5]);
  $alta($empA, 'F', 99990005, 'ZZSMKC4', $f10, ['b1' => 100, 'p1' => 21, 'i1' => 21, 'imp' => 121]);
  $alta($empA, 'F', 99990006, 'ZZSMKC5', $f10, ['b1' => 100, 'p1' => 21, 'i1' => 21, 'imp' => 121]);
  $alta($empA, 'F', 99990007, 'ZZSMKC6', $f10, ['b1' => 100, 'p1' => 21, 'i1' => 21, 'imp' => 121]);
  $alta($empA, 'F', 99990008, 'ZZSMKC1', $f10, ['b1' => 100, 'p1' => 21, 'i1' => 21, 'imp' => 150]);
  $alta($empA, 'A', 99990001, 'ZZSMKC1', $f20, ['b1' => -100, 'p1' => 21, 'i1' => -21, 'imp' => -121], 'RECT:F/99990002');
  $alta($empA, 'A', 99990002, 'ZZSMKC1', $f20, ['b1' => -10, 'p1' => 21, 'i1' => -2.1, 'imp' => -12.1], 'RECT:F/12345');
  // Empresa B: mismo número de factura que una de la A (cada empresa tiene su numeración)
  $alta($empB, 'F', 99990001, 'ZZSMKC1', $f10, ['b1' => 10, 'p1' => 21, 'i1' => 2.1, 'imp' => 12.1]);

  echo "Listado de pendientes\n";
  $a = $svc->listar(['empresa' => $empA, 'ejercicio' => 2020, 'periodo' => '03']);
  $b = $svc->listar(['empresa' => $empB, 'ejercicio' => 2020, 'periodo' => '03']);
  $check('empresa A: 10 facturas pendientes', count($a['pendientes']) === 10);
  $check('empresa B: 1 factura pendiente (no se mezcla con A)', count($b['pendientes']) === 1);
  $check('el titular sale de la empresa elegida', $a['titular']['nif'] !== '' && $a['titular']['errores'] === []);
  $porNum = [];
  foreach ($a['pendientes'] as $p) {
    $porNum[$p['facturaTipo'] . $p['factura']] = $p['errores'];
  }
  $check('factura correcta sin errores', $porNum['F99990001'] === [] && $porNum['F99990002'] === [] && $porNum['F99990003'] === [] && $porNum['F99990004'] === []);
  $check('cliente sin NIF → error', $porNum['F99990005'] !== []);
  $check('país desconocido → error', $porNum['F99990006'] !== []);
  $check('NIF español con formato inválido → error', $porNum['F99990007'] !== []);
  $check('totales que no cuadran → error', $porNum['F99990008'] !== []);
  $check('abono de factura existente sin errores', $porNum['A99990001'] === []);
  $check('abono que rectifica una factura inexistente → error', $porNum['A99990002'] !== []);
  $check('otro mes no tiene pendientes', count($svc->listar(['empresa' => $empA, 'ejercicio' => 2020, 'periodo' => '04'])['pendientes']) === 0);
  $check('todo el año incluye el mes', count($svc->listar(['empresa' => $empA, 'ejercicio' => 2020])['pendientes']) === 10);

  echo "Generación, duplicados y registro\n";
  $g = $svc->generar(['empresa' => $empA, 'ejercicio' => 2020, 'periodo' => '03']);
  $check('empresa A: 5 facturas generadas', $g['generados'] === 5);
  $check('empresa A: 5 con errores y no registradas', $g['conErrores'] === 5);
  $check('el mensaje aclara que no se envía a la AEAT', str_contains($g['mensaje'], 'No se ha enviado'));
  $filas = $pdo->query("SELECT * FROM SiiRegistros WHERE Ejercicio = 2020 AND Factura >= 99990000")->fetchAll();
  $check('5 filas en el registro, todas en estado generado', count($filas) === 5 && count(array_filter($filas, fn ($r) => trim((string) $r['Estado']) === 'generado')) === 5);
  $check('cada fila guarda su huella y su XML', count(array_filter($filas, fn ($r) => strlen((string) $r['Huella']) === 64 && str_contains((string) $r['Xml'], 'RegistroLRFacturasEmitidas'))) === 5);
  $check('cada XML individual es válido contra el XSD', count(array_filter($filas, fn ($r) => $validaXsd((string) $r['Xml']))) === 5);
  $check('ya no quedan pendientes válidos (solo las 5 con errores)', count($svc->listar(['empresa' => $empA, 'ejercicio' => 2020, 'periodo' => '03'])['pendientes']) === 5);
  $g2 = $svc->generar(['empresa' => $empA, 'ejercicio' => 2020, 'periodo' => '03']);
  $check('volver a generar no duplica registros', $g2['generados'] === 0 && (int) $pdo->query("SELECT COUNT(*) FROM SiiRegistros WHERE Ejercicio = 2020 AND Factura >= 99990000")->fetchColumn() === 5);
  $g3 = $svc->generar(['empresa' => $empA, 'ejercicio' => 2020, 'periodo' => '03', 'regenerar' => true]);
  $check('regenerar rehace los generados sin duplicarlos', $g3['regenerados'] === 5 && (int) $pdo->query("SELECT COUNT(*) FROM SiiRegistros WHERE Ejercicio = 2020 AND Factura >= 99990000")->fetchColumn() === 5);
  $pdo->exec("UPDATE SiiRegistros SET Estado = 'enviado' WHERE Empresa = '{$empA}' AND FacturaTipo = 'F' AND Factura = 99990003 AND Ejercicio = 2020");
  $g4 = $svc->generar(['empresa' => $empA, 'ejercicio' => 2020, 'periodo' => '03', 'regenerar' => true]);
  $check('un registro ya enviado no se toca al regenerar', $g4['regenerados'] === 4);
  $pdo->exec("UPDATE SiiRegistros SET Estado = 'generado' WHERE Empresa = '{$empA}' AND FacturaTipo = 'F' AND Factura = 99990003 AND Ejercicio = 2020");
  $gSel = $svc->generar(['empresa' => $empA, 'ejercicio' => 2020, 'periodo' => '03', 'facturas' => [['facturaTipo' => 'F', 'factura' => 99990005]]]);
  $check('se puede generar una selección (esta sigue con error)', $gSel['generados'] === 0 && $gSel['conErrores'] === 1);

  $gB = $svc->generar(['empresa' => $empB, 'ejercicio' => 2020, 'periodo' => '03']);
  $check('empresa B: 1 factura generada, con su propia numeración', $gB['generados'] === 1);
  $check('el mismo número en dos empresas son dos registros distintos', (int) $pdo->query("SELECT COUNT(*) FROM SiiRegistros WHERE Ejercicio = 2020 AND FacturaTipo = 'F' AND Factura = 99990001")->fetchColumn() === 2);

  echo "XML de lote (SuministroLRFacturasEmitidas)\n";
  $loteA = $svc->xmlLote(['empresa' => $empA, 'ejercicio' => 2020, 'periodo' => '03']);
  $loteB = $svc->xmlLote(['empresa' => $empB, 'ejercicio' => 2020, 'periodo' => '03']);
  $check('lote A: 5 registros', $loteA['registros'] === 5);
  $check('lote B: 1 registro (no mezcla empresas)', $loteB['registros'] === 1);
  $check('lote A válido contra el XSD oficial', $validaXsd($loteA['xml']));
  $check('lote B válido contra el XSD oficial', $validaXsd($loteB['xml']));
  $sx = simplexml_load_string($loteA['xml']);
  $ns = $sx->getNamespaces(true);
  $sii = $sx->children($ns['sii']);
  $lr = $sx->children($ns['siiLR']);
  $nifA = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $nifOriginal[$empA]));
  $check('cabecera: versión 1.1, alta A0 y NIF de la empresa', (string) $sii->Cabecera->IDVersionSii === '1.1' && (string) $sii->Cabecera->TipoComunicacion === 'A0' && (string) $sii->Cabecera->Titular->NIF === $nifA);
  $check('el nombre con & queda bien escapado', str_contains($loteA['xml'], 'Cliente España &amp; Cía'));
  $registros = [];
  foreach ($lr->RegistroLRFacturasEmitidas as $r) {
    $rs = $r->children($ns['sii']);
    $rl = $r->children($ns['siiLR']);
    $id = $rl->IDFactura->children($ns['sii']);
    $fe = $rl->FacturaExpedida->children($ns['sii']);
    $registros[(string) $id->NumSerieFacturaEmisor] = [$rs, $id, $fe];
  }
  $check('todos los registros del lote son de la empresa titular', count(array_filter($registros, fn ($r) => (string) $r[1]->IDEmisorFactura->NIF === $nifA)) === 5);
  $check('periodo de liquidación 2020/03', (string) $lr->RegistroLRFacturasEmitidas[0]->children($ns['sii'])->PeriodoLiquidacion->Ejercicio === '2020' && (string) $lr->RegistroLRFacturasEmitidas[0]->children($ns['sii'])->PeriodoLiquidacion->Periodo === '03');
  $f1 = $registros['99990001'][2];
  $check('factura normal: F1, régimen 01, total 170.50', (string) $f1->TipoFactura === 'F1' && (string) $f1->ClaveRegimenEspecialOTrascendencia === '01' && (string) $f1->ImporteTotal === '170.50');
  $det = $f1->TipoDesglose->DesgloseFactura->Sujeta->NoExenta->DesgloseIVA->DetalleIVA;
  $check('desglose por tipos: 2 tramos con base, tipo y cuota', count($det) === 2 && (string) $det[0]->TipoImpositivo === '10.00' && (string) $det[0]->CuotaRepercutida === '10.00' && (string) $det[1]->BaseImponible === '50.00');
  $f2 = $registros['99990002'][2];
  $check('recargo de equivalencia en el desglose', (string) $f2->TipoDesglose->DesgloseFactura->Sujeta->NoExenta->DesgloseIVA->DetalleIVA->TipoRecargoEquivalencia === '5.20' && (string) $f2->TipoDesglose->DesgloseFactura->Sujeta->NoExenta->DesgloseIVA->DetalleIVA->CuotaRecargoEquivalencia === '5.20');
  $f3 = $registros['99990003'][2];
  $check('cliente de la UE sin IVA: exenta E5 e IDOtro NIF-IVA (02, FR)', (string) $f3->TipoDesglose->DesgloseFactura->Sujeta->Exenta->DetalleExenta->CausaExencion === 'E5' && (string) $f3->Contraparte->IDOtro->IDType === '02' && (string) $f3->Contraparte->IDOtro->CodigoPais === 'FR');
  $f4 = $registros['99990004'][2];
  $check('cliente extranjero con otro identificador: IDType 04 (NL)', (string) $f4->Contraparte->IDOtro->IDType === '04' && (string) $f4->Contraparte->IDOtro->CodigoPais === 'NL');
  $check('cliente español: NIF normal', (string) $f1->Contraparte->NIF === 'A12345674');
  $ab = $registros['A-99990001'][2];
  $check('abono: rectificativa R1 por diferencias (I) con importes negativos', (string) $ab->TipoFactura === 'R1' && (string) $ab->TipoRectificativa === 'I' && (string) $ab->ImporteTotal === '-121.00');
  $check('abono: identifica la factura rectificada', (string) $ab->FacturasRectificadas->IDFacturaRectificada->NumSerieFacturaEmisor === '99990002' && (string) $ab->FacturasRectificadas->IDFacturaRectificada->FechaExpedicionFacturaEmisor === '10-03-2020');
  $b1 = simplexml_load_string($loteB['xml']);
  $check('lote B: solo su factura y su NIF de titular', (string) $b1->children($ns['siiLR'])->RegistroLRFacturasEmitidas->children($ns['siiLR'])->IDFactura->children($ns['sii'])->NumSerieFacturaEmisor === '99990001');
  $uno = $svc->xmlRegistro($empA, 'F', 99990001);
  $check('XML de un registro suelto es válido', $validaXsd($uno['xml']) && str_ends_with($uno['filename'], '.xml'));
  $check('registro inexistente → 404', $lanza(fn () => $svc->xmlRegistro($empA, 'F', 99990005), \RuntimeException::class));
  $check('mes sin registros → 404', $lanza(fn () => $svc->xmlLote(['empresa' => $empA, 'ejercicio' => 2020, 'periodo' => '04']), \RuntimeException::class));

  echo "Datos de la empresa y XML corrupto\n";
  $pdo->prepare("UPDATE Empresas_Ges SET NIF = '' WHERE RTRIM(Codigo) = :e")->execute(['e' => $empB]);
  $tb = $svc->listar(['empresa' => $empB, 'ejercicio' => 2020, 'periodo' => '03']);
  $check('empresa sin NIF: se avisa en el listado', $tb['titular']['errores'] !== []);
  $check('empresa sin NIF: no se puede generar', $lanza(fn () => $svc->generar(['empresa' => $empB, 'ejercicio' => 2020, 'periodo' => '03'])));
  $pdo->prepare("UPDATE Empresas_Ges SET NIF = 'B99999990' WHERE RTRIM(Codigo) = :e")->execute(['e' => $empB]);
  $check('si cambia el NIF de la empresa, el lote pide regenerar (409)', $lanza(fn () => $svc->xmlLote(['empresa' => $empB, 'ejercicio' => 2020, 'periodo' => '03']), \RuntimeException::class));
  $pdo->prepare('UPDATE Empresas_Ges SET NIF = :n WHERE RTRIM(Codigo) = :e')->execute(['n' => $nifOriginal[$empB], 'e' => $empB]);
  $pdo->exec("UPDATE SiiRegistros SET Xml = REPLACE(Xml, '<sii:TipoFactura>F1</sii:TipoFactura>', '<sii:TipoFactura>ZZ</sii:TipoFactura>') WHERE Empresa = '{$empA}' AND FacturaTipo = 'F' AND Factura = 99990001 AND Ejercicio = 2020");
  $check('un XML guardado que ya no cumple el XSD no se entrega', $lanza(fn () => $svc->xmlLote(['empresa' => $empA, 'ejercicio' => 2020, 'periodo' => '03']), \RuntimeException::class));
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
