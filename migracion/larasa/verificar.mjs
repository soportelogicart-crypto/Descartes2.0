// Comprueba las hojas de maestros del Excel generado con el mismo validador de filas que usa la API (sin base de datos):
// obligatorias, longitudes, tipos y codigos repetidos. No sustituye al "Simular" de la gestion.
// Las hojas de tablas completas (ventas, stock...) se comprueban con probar-importacion.mjs.
//
// Uso:  node verificar.mjs [ruta.xlsx]
import { execFileSync } from 'node:child_process'
import fs from 'node:fs'
import os from 'node:os'
import path from 'node:path'
import { readSheet } from 'read-excel-file/node'
import { AQUI, cargarDefinicion, carpetaSalida, normalizarCabecera } from './comun.mjs'

const ruta = process.argv.find((a, i) => i > 1 && !a.startsWith('--')) ?? path.join(carpetaSalida(), 'plantilla-importacion-larasa-relleno.xlsx')
const def = cargarDefinicion()
const maestros = def.orden.filter((e) => def.hojas[e].modo !== 'tabla')
const texto = (v) => (v === null || v === undefined ? '' : v instanceof Date ? v.toISOString() : String(v).trim())

const filasPorEntidad = {}
for (const entidad of maestros) {
  const hoja = def.hojas[entidad]
  const datos = await readSheet(fs.createReadStream(ruta), hoja.hoja)
  const cabecera = datos[0].map((c) => normalizarCabecera(texto(c)))
  const indice = hoja.columnas.map((c) => cabecera.indexOf(normalizarCabecera(c.cabecera)))
  if (indice.includes(-1)) throw new Error(`Hoja ${hoja.hoja}: faltan cabeceras`)
  filasPorEntidad[entidad] = datos.slice(1).map((fila) => Object.fromEntries(hoja.columnas.map((c, i) => [c.clave, texto(fila[indice[i]])])))
}

const tmp = path.join(os.tmpdir(), 'verificar-larasa.json')
fs.writeFileSync(tmp, JSON.stringify(filasPorEntidad))
const php = `
require ${JSON.stringify(path.resolve(AQUI, '..', '..', 'descartes-api', 'vendor', 'autoload.php').replace(/\\/g, '/'))};
use Descartes\\Api\\Services\\Importacion\\ImportacionFilaValidator as V;
$d = json_decode(file_get_contents(${JSON.stringify(tmp.replace(/\\/g, '/'))}), true);
$out = [];
foreach (V::config()['orden'] as $e) {
  $hoja = V::hoja($e);
  if (($hoja['modo'] ?? '') === 'tabla') { continue; }
  $errores = []; $vistos = [];
  foreach (($d[$e] ?? []) as $i => $fila) {
    $r = V::validar($hoja, $fila);
    foreach ($r['errores'] as $er) { $errores[] = 'Fila ' . ($i + 2) . ': ' . $er['mensaje']; }
    // Clave unica: la compuesta (teclado+nivel+posicion) si la hoja la tiene; si no, el codigo.
    $claves = $hoja['clavesCompuestas'] ?? [$hoja['claveCodigo']];
    $partes = array_map(fn($k) => trim((string)($fila[$k] ?? '')), $claves);
    if (implode('', $partes) !== '') {
      $k = implode('|', array_map(fn($p) => V::normalizarCodigo($p), $partes));
      $c = implode(' ', $partes);
      if (isset($vistos[$k])) { $errores[] = 'Fila ' . ($i + 2) . ': codigo repetido ' . $c; } $vistos[$k] = true;
    }
  }
  $out[$e] = ['filas' => count($d[$e] ?? []), 'errores' => array_slice($errores, 0, 15), 'totalErrores' => count($errores)];
}
echo json_encode($out, JSON_UNESCAPED_UNICODE);
`
const salida = JSON.parse(execFileSync('php', ['-r', php], { encoding: 'utf8', maxBuffer: 64 * 1024 * 1024 }))
let total = 0
for (const entidad of maestros) {
  const r = salida[entidad]
  total += r.totalErrores
  console.log(`${def.hojas[entidad].hoja.padEnd(20)} ${String(r.filas).padStart(6)} filas, ${r.totalErrores} errores`)
  for (const e of r.errores) console.log(`    ${e}`)
}
console.log(total === 0 ? '\nTodo correcto.' : `\nHay ${total} errores.`)
process.exit(total === 0 ? 0 : 1)
