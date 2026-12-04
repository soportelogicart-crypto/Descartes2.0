// Piezas comunes de la migracion de tablas completas (ventas, stock, barras, Verifactu...):
// lectura del esquema destino, de los TSV exportados de Paichi y reglas de clientes.
// Las usan generar-sql-tablas.mjs (scripts SQL) y generar.mjs (hojas del Excel).
import fs from 'node:fs'
import path from 'node:path'
import { StringDecoder } from 'node:string_decoder'
import { AQUI } from './comun.mjs'

export const ESQUEMA = path.resolve(AQUI, '..', '..', 'descartes-api', 'database', 'schema', 'mysql', '001-esquema.sql')
export const CARPETA_ORIGEN = path.join(AQUI, 'datos-sqlserver')
export const CLIENTE_GENERICO = 'ZZZZZZZZZ'

export const TIPOS_NUMERICOS = new Set(['tinyint', 'smallint', 'mediumint', 'int', 'integer', 'bigint', 'float', 'double', 'decimal', 'numeric', 'real'])
export const TIPOS_FECHA = new Set(['datetime', 'timestamp', 'date', 'time', 'year'])
export const TIPOS_BINARIOS = new Set(['blob', 'tinyblob', 'mediumblob', 'longblob', 'binary', 'varbinary'])
export const TIPOS_TEXTO = new Set(['char', 'varchar', 'tinytext', 'text', 'mediumtext', 'longtext', 'enum', 'set'])
export const NUMERO = /^-?\d+(\.\d+)?([eE][-+]?\d+)?$/

/** Orden de carga: configuracion, stock y barras, ventas, compras y traspasos, fiscal (Verifactu y TicketSI dependen de facturas). */
export function grupoDe(tabla) {
  if (/^(Verifactu_|TicketSI)/.test(tabla)) return ['5-fiscal', 5]
  if (/^(AlbaranesVentas|Facturas|Recibos|Vales|Arqueo|CliImpVentas|CopiasEtiqueta|Desconexion|LogAnulaciones|LogPuntos|Cuentas)/.test(tabla)) return ['3-ventas', 3]
  if (/^(Stock|ArtBarras)$/.test(tabla)) return ['2-stock-barras', 2]
  if (/^Albaranes(Compra|Traspaso)/.test(tabla)) return ['4-compras-traspasos', 4]
  return ['1-configuracion', 1]
}

/** Tablas exportadas de Paichi (datos-sqlserver\_export.txt), en orden de carga. */
export function tablasExportadas() {
  return fs
    .readFileSync(path.join(CARPETA_ORIGEN, '_export.txt'), 'utf8')
    .split(/\r?\n/)
    .filter(Boolean)
    .map((t) => ({ t, g: grupoDe(t) }))
    .sort((a, b) => a.g[1] - b.g[1] || a.t.localeCompare(b.t))
}

/**
 * Lee el CREATE TABLE de cada tabla del esquema MySQL: columnas (nombre, tipo base y largo) y clave primaria.
 * Los nombres van entre comillas invertidas y pueden llevar tildes o enye (Año).
 */
export function leerEsquemaDestino() {
  const lineas = fs.readFileSync(ESQUEMA, 'utf8').split(/\r?\n/)
  const tablas = new Map()
  for (let i = 0; i < lineas.length; i++) {
    const m = lineas[i].match(/^CREATE TABLE IF NOT EXISTS `([^`]+)`/)
    if (!m) continue
    const columnas = []
    let pk = []
    for (let j = i + 1; j < lineas.length && !/^\)/.test(lineas[j]); j++) {
      const c = lineas[j].match(/^\s+`([^`]+)`\s+(\w+)(?:\(([\d,]+)\))?/)
      if (c) columnas.push({ nombre: c[1], tipo: c[2].toLowerCase(), largo: c[3] ? Number(c[3].split(',')[0]) : null })
      const p = lineas[j].match(/^\s+PRIMARY KEY \(([^)]+)\)/)
      if (p) pk = [...p[1].matchAll(/`([^`]+)`/g)].map((x) => x[1])
    }
    tablas.set(m[1], { columnas, pk })
  }
  return tablas
}

/** Deshace el escapado TSV (\N = NULL, \\ \t \n \r). */
export function desescapar(valor) {
  if (valor === '\\N') return null
  return valor.replace(/\\(.)/g, (_, c) => (c === 'n' ? '\n' : c === 'r' ? '\r' : c === 't' ? '\t' : c))
}

export function leerMeta(tabla) {
  const crudo = JSON.parse(fs.readFileSync(path.join(CARPETA_ORIGEN, `${tabla}.meta.json`), 'utf8').replace(/^\uFEFF/, ''))
  return Array.isArray(crudo) ? crudo : [crudo]
}

/**
 * Clientes de Paichi que no entran en la importacion de maestros y a donde pasan sus documentos:
 * - NIF repetido / codigo repetido: el cliente que si entra (el que indica el informe de la importacion).
 * - Sin NIF o sin nombre: el cliente generico ZZZZZZZZZ.
 * `entradas` = filas del informe ({ tipo, hoja, codigo, motivo, detalle }); `clientesOrigen` = clientes de Paichi.
 * Devuelve { mapa (codigo origen -> codigo destino), entran (codigos que existen tal cual en el destino) }.
 */
export function reglasClientes(entradas, clientesOrigen) {
  const mapa = new Map()
  const excluidos = new Set()
  for (const e of entradas) {
    if (e.tipo !== 'Excluido' || e.hoja !== 'Clientes') continue
    const codigo = String(e.codigo).trim()
    excluidos.add(codigo)
    if (e.motivo.startsWith('NIF repetido')) {
      const m = e.detalle.match(/se conserva el cliente (\S+)/)
      if (m) mapa.set(codigo, m[1])
    } else if (e.motivo.startsWith('Codigo repetido')) {
      const m = e.detalle.match(/Igual que (\S+)/)
      if (m) mapa.set(codigo, m[1])
    } else {
      mapa.set(codigo, CLIENTE_GENERICO)
    }
  }
  const entran = new Set(clientesOrigen.map((c) => String(c.Codigo).trim()).filter((c) => !excluidos.has(c)))
  return { mapa, entran }
}

/** Lee paichi-revision.csv (informe de generar.mjs) como entradas para reglasClientes(). */
export function leerInformeCsv(ruta) {
  const entradas = []
  for (const linea of fs.readFileSync(ruta, 'utf8').split(/\r?\n/).slice(1)) {
    const campos = [...linea.matchAll(/"((?:[^"]|"")*)"/g)].map((m) => m[1].replace(/""/g, '"'))
    if (campos.length < 6) continue
    entradas.push({ tipo: campos[0], hoja: campos[1], codigo: campos[2], nombre: campos[3], motivo: campos[4], detalle: campos[5] })
  }
  return entradas
}

export function leerClientesOrigen() {
  return JSON.parse(fs.readFileSync(path.join(AQUI, 'datos', 'clientes.json'), 'utf8').replace(/^\uFEFF/, ''))
}

/**
 * Prepara la lectura de una tabla exportada: columnas del destino que tienen dato en el origen (mismo nombre,
 * sin distinguir mayusculas), columnas de origen sin destino y viceversa.
 */
export function prepararTabla(tabla, esquemaDestino) {
  const destino = esquemaDestino.get(tabla)
  if (!destino) throw new Error(`La tabla ${tabla} no existe en el esquema destino`)
  const origenMeta = leerMeta(tabla)
  const origenPorNombre = new Map(origenMeta.map((c, i) => [c.nombre.toLowerCase(), { ...c, indice: i }]))
  const usadas = destino.columnas.filter((d) => origenPorNombre.has(d.nombre.toLowerCase()))
  return {
    tabla,
    pk: destino.pk,
    usadas,
    indices: usadas.map((d) => origenPorNombre.get(d.nombre.toLowerCase()).indice),
    noUsadas: origenMeta.filter((c) => !destino.columnas.some((d) => d.nombre.toLowerCase() === c.nombre.toLowerCase())).map((c) => c.nombre),
    sinDato: destino.columnas.filter((d) => !origenPorNombre.has(d.nombre.toLowerCase())).map((d) => d.nombre),
  }
}

/** Filas del TSV de una tabla como arrays de valores ya desescapados (null = NULL), solo de las columnas usadas. */
export function* filasTabla(tabla, indices) {
  // Lectura por bloques: las tablas grandes (millones de filas) no caben en una sola cadena.
  const fd = fs.openSync(path.join(CARPETA_ORIGEN, `${tabla}.tsv`), 'r')
  const decodificador = new StringDecoder('utf8')
  const buffer = Buffer.allocUnsafe(8 * 1024 * 1024)
  let resto = ''
  try {
    for (;;) {
      const leidos = fs.readSync(fd, buffer, 0, buffer.length, null)
      if (leidos === 0) break
      const lineas = (resto + decodificador.write(buffer.subarray(0, leidos))).split('\n')
      resto = lineas.pop() ?? ''
      for (const linea of lineas) {
        if (linea === '') continue
        const campos = linea.split('\t')
        yield indices.map((i) => desescapar(campos[i] ?? '\\N'))
      }
    }
    resto += decodificador.end()
    if (resto !== '') {
      const campos = resto.split('\t')
      yield indices.map((i) => desescapar(campos[i] ?? '\\N'))
    }
  } finally {
    fs.closeSync(fd)
  }
}

/** Reasigna el cliente de un documento al cliente que existe en el destino (informa en `ctx`). */
export function crearReasignador(reglas, ctx) {
  return (codigo) => {
    const c = codigo.trim()
    if (reglas.entran.has(c)) return codigo
    if (reglas.mapa.has(c)) {
      ctx.reasignados++
      return reglas.mapa.get(c)
    }
    ctx.huerfanos.set(c, (ctx.huerfanos.get(c) ?? 0) + 1)
    return codigo
  }
}
