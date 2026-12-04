// Prueba de extremo a extremo de las hojas de tablas completas del Excel: lee el .xlsx hoja a hoja (como la gestion),
// simula e importa por lotes con ImportacionTablaService en una base MySQL de PRUEBAS y compara con los TSV de origen.
//
// Uso:  node probar-importacion.mjs [ruta.xlsx] [--base=migracion_excel_prueba] [--tabla=Vales,Facturas]
// La base se VACIA antes de empezar (solo las tablas de la prueba). No usar contra una base con datos reales.
import { spawn } from 'node:child_process'
import fs from 'node:fs'
import path from 'node:path'
import readline from 'node:readline'
import { LibroXlsxLector } from '../../descartes-gestion/src/utils/xlsxHojas.ts'
import { AQUI, cargarDefinicion, carpetaSalida } from './comun.mjs'
import { CARPETA_ORIGEN } from './tablas-comun.mjs'

const arg = (n) => process.argv.find((a) => a.startsWith(`--${n}=`))?.slice(n.length + 3)
const ruta = process.argv.find((a, i) => i > 1 && !a.startsWith('--')) ?? path.join(carpetaSalida(), 'migracion-paichi-relleno.xlsx')
const base = arg('base') ?? 'migracion_excel_prueba'
const soloTablas = arg('tabla')?.split(',').map((t) => t.trim().toLowerCase())
const LOTE = 500

const def = cargarDefinicion()
const entidades = def.orden
  .map((e) => ({ entidad: e, ...def.hojas[e] }))
  .filter((h) => h.modo === 'tabla' && (!soloTablas || soloTablas.includes(h.tabla.toLowerCase())))
  .filter((h) => fs.existsSync(path.join(CARPETA_ORIGEN, `${h.tabla}.tsv`))) // tablas sin exportar (p. ej. Cuentas) no tienen hoja

// ---- Proceso PHP
const worker = spawn('php', [path.resolve(AQUI, '..', '..', 'descartes-api', 'scripts', 'worker-importacion-tablas.php'), base], { stdio: ['pipe', 'pipe', 'inherit'] })
const respuestas = readline.createInterface({ input: worker.stdout })
const cola = []
respuestas.on('line', (l) => cola.shift()?.(JSON.parse(l)))
const pedir = (obj) => new Promise((resolve) => {
  cola.push(resolve)
  worker.stdin.write(JSON.stringify(obj) + '\n')
})

const texto = (v) => (v === null || v === undefined ? '' : v instanceof Date ? v.toISOString() : String(v).trim())
const lineasTsv = (t) => fs.readFileSync(path.join(CARPETA_ORIGEN, `${t}.tsv`), 'utf8').split('\n').filter((l) => l !== '').length

const lector = new LibroXlsxLector(fs.readFileSync(ruta).buffer)

async function* hojasDeTabla(tabla) {
  for (let n = 1; ; n++) {
    const nombre = n === 1 ? tabla : `${tabla} ${n}`
    if (!lector.buscarHoja(nombre)) {
      if (n === 1) throw new Error(`Falta la hoja ${nombre}`)
      return
    }
    yield { nombre, datos: await lector.leerHoja(nombre) }
  }
}

async function pasada(h, simulacro) {
  const r = { creadas: 0, omitidas: 0, errores: [], total: 0, hojas: 0, tablaOmitida: false }
  let inicio = true
  for await (const { datos } of hojasDeTabla(h.tabla)) {
    r.hojas++
    const columnas = datos[0].map((c) => texto(c).replace(/\s*\*$/, ''))
    for (let i = 1; i < datos.length && !r.tablaOmitida; i += LOTE) {
      const filas = datos.slice(i, i + LOTE).map((fila, k) => ({ fila: i + k + 1, datos: Object.fromEntries(columnas.map((c, j) => [c, texto(fila[j])])) }))
      const x = await pedir({ cmd: 'importar', entidad: h.entidad, simulacro, inicio, columnas, filas })
      inicio = false
      if (x.error) throw new Error(`${h.tabla}: ${x.error}`)
      r.total += x.total
      r.creadas += x.creadas
      r.omitidas += x.omitidas
      r.errores.push(...x.errores)
      if (x.tablaOmitida) r.tablaOmitida = true
    }
  }
  return r
}

await pedir({ cmd: 'vaciar', tablas: entidades.map((h) => h.tabla) })
console.log(`Archivo: ${ruta}\nBase de pruebas: ${base}\n`)
const t0 = Date.now()
let fallos = 0
for (const h of entidades) {
  const t1 = Date.now()
  const origen = lineasTsv(h.tabla)
  const sim = await pasada(h, true)
  const antes = (await pedir({ cmd: 'contar', tabla: h.tabla })).filas
  const imp = await pasada(h, false)
  const despues = (await pedir({ cmd: 'contar', tabla: h.tabla })).filas
  const ok = antes === 0 && sim.errores.length === 0 && imp.errores.length === 0 && despues === origen && imp.creadas === origen
  if (!ok) fallos++
  console.log(
    `${ok ? '[ok]   ' : '[FALLO]'} ${h.tabla.padEnd(32)} origen ${String(origen).padStart(7)}  simulacro ${String(sim.creadas).padStart(7)}  importadas ${String(imp.creadas).padStart(7)}  en BD ${String(despues).padStart(7)}  ` +
      `errores ${sim.errores.length}/${imp.errores.length}  ${((Date.now() - t1) / 1000).toFixed(1)}s`
  )
  if (!ok) {
    for (const e of [...sim.errores, ...imp.errores].slice(0, 8)) console.log(`          fila ${e.fila} ${e.campo}: ${e.mensaje}`)
    if (imp.tablaOmitida) console.log('          (tabla omitida: ya tenia datos)')
  }
}
console.log(`\n${fallos === 0 ? 'Todo correcto' : `${fallos} tablas con diferencias`} (${((Date.now() - t0) / 1000).toFixed(0)} s)`)
worker.stdin.end()
process.exit(fallos === 0 ? 0 : 1)
