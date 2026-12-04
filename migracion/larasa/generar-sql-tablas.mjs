// Convierte los TSV de datos-sqlserver\ (exportados de Larasa2) en scripts SQL para MySQL (Descartes 2.0).
// No se conecta a ninguna base: solo escribe ficheros en salida-sql\.
//
// Alternativa al Excel para cargar las tablas de ventas directamente en MySQL (ver cargar-en-destino.ps1).
// Por cada tabla: solo las columnas que existen en el destino (mismo nombre), en el orden del destino;
// los textos se recortan al tamano del destino (se anota); las fechas van en formato MySQL.
//
// Uso:  node generar-sql-tablas.mjs
import fs from 'node:fs'
import os from 'node:os'
import path from 'node:path'
import { AQUI } from './comun.mjs'
import {
  CARPETA_ORIGEN,
  TIPOS_BINARIOS,
  TIPOS_FECHA,
  TIPOS_NUMERICOS,
  TIPOS_TEXTO,
  NUMERO,
  crearReasignador,
  filasTabla,
  leerClientesOrigen,
  leerEsquemaDestino,
  leerInformeCsv,
  prepararTabla,
  reglasClientes,
  tablasExportadas,
} from './tablas-comun.mjs'

const CARPETA_SALIDA = path.join(AQUI, 'salida-sql')
const FILAS_POR_INSERT = 200
const MAX_CHARS_POR_INSERT = 4_000_000

/** Escapa un texto para un literal MySQL entre comillas simples. */
function literal(texto) {
  const limpio = texto
    .replace(/[\u0000\u001a]/g, '')
    .replace(/[\u0001-\u0008\u000b\u000c\u000e-\u001f\u007f]/g, '')
  return "'" + limpio.replace(/\\/g, '\\\\').replace(/'/g, "\\'").replace(/\n/g, '\\n').replace(/\r/g, '\\r') + "'"
}

/** Valor TSV (ya desescapado) -> literal SQL segun el tipo de destino. */
function valorSql(valor, destino, ctx) {
  if (valor === null) return 'NULL'
  const t = destino.tipo
  if (TIPOS_NUMERICOS.has(t)) {
    const v = valor.trim()
    if (v === '') return 'NULL'
    if (!NUMERO.test(v)) {
      ctx.avisos.add(`${destino.nombre}: valor numerico no valido "${v}"`)
      return 'NULL'
    }
    return v
  }
  if (TIPOS_BINARIOS.has(t)) return valor.startsWith('0x') ? valor : literal(valor)
  if (TIPOS_FECHA.has(t)) return literal(valor)
  if (TIPOS_TEXTO.has(t)) {
    let v = valor
    if (destino.largo && [...v].length > destino.largo) {
      v = [...v].slice(0, destino.largo).join('')
      ctx.truncados++
      ctx.ejemplos.set(destino.nombre, (ctx.ejemplos.get(destino.nombre) ?? 0) + 1)
    }
    return literal(v)
  }
  return literal(valor)
}

function escribirTabla(tabla, esquemaDestino, grupo, orden, reglas) {
  const prep = prepararTabla(tabla, esquemaDestino)
  const { usadas } = prep
  const ctx = { truncados: 0, ejemplos: new Map(), avisos: new Set(), reasignados: 0, huerfanos: new Map() }
  const clienteDestino = crearReasignador(reglas, ctx)
  const posCliente = usadas.findIndex((d) => d.nombre === 'Cliente')

  const nombreSalida = `${grupo[0]}-${orden}-${tabla}.sql`
  const salida = fs.openSync(path.join(CARPETA_SALIDA, nombreSalida), 'w')
  const write = (s) => fs.writeSync(salida, s)
  write(`-- Tabla ${tabla} (Larasa2 -> Descartes 2.0). Generado el ${new Date().toISOString()}.\n`)
  write('SET FOREIGN_KEY_CHECKS=0;\nSET UNIQUE_CHECKS=0;\nSTART TRANSACTION;\n')

  const lista = `(${usadas.map((c) => '`' + c.nombre + '`').join(',')})`
  let filas = 0
  let lote = []
  let chars = 0
  const volcar = () => {
    if (lote.length === 0) return
    write(`INSERT INTO \`${tabla}\` ${lista} VALUES\n${lote.join(',\n')};\n`)
    lote = []
    chars = 0
  }
  for (const valores of filasTabla(tabla, prep.indices)) {
    if (posCliente >= 0 && valores[posCliente] !== null) valores[posCliente] = clienteDestino(valores[posCliente])
    const fila = `(${usadas.map((d, i) => valorSql(valores[i], d, ctx)).join(',')})`
    lote.push(fila)
    chars += fila.length
    filas++
    if (lote.length >= FILAS_POR_INSERT || chars >= MAX_CHARS_POR_INSERT) volcar()
  }
  volcar()
  write('COMMIT;\nSET UNIQUE_CHECKS=1;\nSET FOREIGN_KEY_CHECKS=1;\n')
  fs.closeSync(salida)

  return {
    tabla,
    grupo: grupo[0],
    nombreSalida,
    filas,
    columnasUsadas: usadas.length,
    noUsadas: prep.noUsadas,
    sinDato: prep.sinDato,
    truncados: ctx.truncados,
    avisos: [...ctx.avisos].slice(0, 5),
    reasignados: ctx.reasignados,
    huerfanos: ctx.huerfanos,
  }
}

function main() {
  fs.mkdirSync(CARPETA_SALIDA, { recursive: true })
  for (const f of fs.readdirSync(CARPETA_SALIDA)) fs.unlinkSync(path.join(CARPETA_SALIDA, f))
  const esquemaDestino = leerEsquemaDestino()
  const reglas = reglasClientes(leerInformeCsv(path.join(os.homedir(), 'Downloads', 'larasa-revision.csv')), leerClientesOrigen())

  const informe = []
  tablasExportadas().forEach(({ t, g }, i) => {
    const orden = String(i + 1).padStart(2, '0')
    informe.push(escribirTabla(t, esquemaDestino, g, orden, reglas))
    const r = informe[informe.length - 1]
    const extra = r.reasignados || r.huerfanos.size ? `  reasignados ${r.reasignados}  clientes no existentes ${r.huerfanos.size}` : ''
    console.log(`${r.nombreSalida.padEnd(44)} ${String(r.filas).padStart(7)} filas  cols ${r.columnasUsadas}  truncados ${r.truncados}${extra}`)
  })

  const csv = ['grupo;tabla;filas;columnas usadas;columnas origen no usadas;columnas destino sin dato;truncados;reasignados;clientes no existentes;avisos;archivo']
  for (const r of informe) {
    const huerf = [...r.huerfanos.entries()].slice(0, 50).map(([c, n]) => `${c}(${n})`).join(' ')
    csv.push([r.grupo, r.tabla, r.filas, r.columnasUsadas, r.noUsadas.join(' '), r.sinDato.join(' '), r.truncados, r.reasignados, `${r.huerfanos.size} ${huerf}`, r.avisos.join(' | '), r.nombreSalida]
      .map((v) => `"${String(v).replace(/"/g, '""')}"`).join(';'))
  }
  fs.writeFileSync(path.join(CARPETA_SALIDA, 'informe-tablas.csv'), '\ufeff' + csv.join('\r\n') + '\r\n', 'utf8')
  fs.writeFileSync(path.join(CARPETA_SALIDA, 'manifiesto.json'), JSON.stringify(informe.map((r) => r.nombreSalida), null, 2))
  console.log(`\nTotal filas: ${informe.reduce((a, r) => a + r.filas, 0)}`)
  console.log(`Informe: ${path.join(CARPETA_SALIDA, 'informe-tablas.csv')}`)
}

main()
