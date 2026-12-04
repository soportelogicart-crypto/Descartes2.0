// Verifica el Excel generado leyendolo igual que la gestion (read-excel-file) y
// comprobando las reglas de importacion.php: cabeceras, obligatorios, longitudes,
// codigos unicos y referencias entre hojas. Si hay CALAGUSTI_PASSWORD, tambien
// compara los recuentos con la base (solo SELECT COUNT).
import fs from 'node:fs'
import path from 'node:path'
import readExcelFile from 'read-excel-file/node'
import sql from 'mssql'
import { cargarDefinicion, carpetaSalida, normalizarCabecera, normalizarCodigo } from './comun.mjs'

const IMPUESTOS_VALIDOS = new Set(['NO', 'RE', 'SR', 'EX'])
const errores = []
const err = (m) => errores.push(m)

const texto = (v) => (v === null || v === undefined ? '' : String(v).trim())

async function main() {
  const def = cargarDefinicion()
  const carpeta = carpetaSalida()
  const rutaXlsx = path.join(carpeta, 'calagusti-relleno.xlsx')
  const rutaInforme = path.join(carpeta, 'calagusti-revision.csv')
  const libro = await readExcelFile(fs.readFileSync(rutaXlsx))
  const porNombre = new Map(libro.map((s) => [normalizarCabecera(s.sheet), s.data]))

  if (!porNombre.has('instrucciones')) err('Falta la hoja Instrucciones')

  // ---- Lectura por hoja, igual que leerHoja() de la gestion
  const filasPorEntidad = {}
  for (const entidad of def.orden) {
    const hoja = def.hojas[entidad]
    const data = porNombre.get(normalizarCabecera(hoja.hoja))
    if (!data) {
      err(`Falta la hoja ${hoja.hoja}`)
      filasPorEntidad[entidad] = []
      continue
    }
    const cabeceras = (data[0] ?? []).map((c) => normalizarCabecera(texto(c)))
    const indice = new Map()
    for (const col of hoja.columnas) {
      const i = cabeceras.indexOf(normalizarCabecera(col.cabecera))
      if (i < 0) err(`${hoja.hoja}: falta la cabecera "${col.cabecera}"`)
      else indice.set(col.clave, i)
    }
    const desconocidas = cabeceras.filter((c) => c !== '' && !hoja.columnas.some((col) => normalizarCabecera(col.cabecera) === c))
    if (desconocidas.length) err(`${hoja.hoja}: cabeceras no reconocidas: ${desconocidas.join(', ')}`)

    const filas = []
    for (let i = 1; i < data.length; i++) {
      const fila = data[i] ?? []
      const datos = {}
      let alguno = false
      for (const [clave, idx] of indice) {
        const t = texto(fila[idx])
        if (t !== '') {
          datos[clave] = t
          alguno = true
        }
      }
      if (alguno) filas.push({ fila: i + 1, datos })
    }
    filasPorEntidad[entidad] = filas
  }

  // ---- Reglas por columna: obligatorios, longitudes, numericos, codigos unicos
  const codigos = {}
  for (const entidad of def.orden) {
    const hoja = def.hojas[entidad]
    const vistos = new Set()
    const nifs = new Set()
    for (const { fila, datos } of filasPorEntidad[entidad]) {
      for (const col of hoja.columnas) {
        const v = datos[col.clave] ?? ''
        if (col.obligatoria && v === '') err(`${hoja.hoja} fila ${fila}: "${col.cabecera}" vacio`)
        if (col.max && v.length > col.max) err(`${hoja.hoja} fila ${fila}: "${col.cabecera}" tiene ${v.length} caracteres (max ${col.max})`)
        if (col.tipo === 'decimal' && v !== '' && !/^-?\d+([.,]\d+)?$/.test(v)) err(`${hoja.hoja} fila ${fila}: "${col.cabecera}" no es un numero (${v})`)
      }
      const cod = normalizarCodigo(datos[hoja.claveCodigo] ?? '')
      if (cod === '' && !hoja.codigoAutomatico) err(`${hoja.hoja} fila ${fila}: sin codigo`)
      if (cod !== '') {
        if (vistos.has(cod)) err(`${hoja.hoja} fila ${fila}: codigo repetido (${datos[hoja.claveCodigo]})`)
        vistos.add(cod)
      }
      for (const u of hoja.unicos ?? []) {
        const v = (datos[u] ?? '').toUpperCase()
        if (v !== '') {
          const k = `${u}:${v}`
          if (nifs.has(k)) err(`${hoja.hoja} fila ${fila}: ${u} repetido (${v})`)
          nifs.add(k)
        }
      }
    }
    codigos[entidad] = vistos
  }

  // ---- Referencias entre hojas
  const existe = (entidad, valor) => codigos[entidad].has(normalizarCodigo(valor))
  const familiaDeSub = new Map(filasPorEntidad.subfamilias.map(({ datos }) => [normalizarCodigo(datos.codigo), normalizarCodigo(datos.familiaCodigo)]))
  for (const { fila, datos } of filasPorEntidad.familias) {
    if (!existe('macrofamilias', datos.macroFamiliaCodigo)) err(`Familias fila ${fila}: macrofamilia ${datos.macroFamiliaCodigo} inexistente`)
  }
  for (const { fila, datos } of filasPorEntidad.subfamilias) {
    if (!existe('familias', datos.familiaCodigo)) err(`SubFamilias fila ${fila}: familia ${datos.familiaCodigo} inexistente`)
  }
  for (const { fila, datos } of filasPorEntidad.articulos) {
    if (!existe('familias', datos.familia)) err(`Articulos fila ${fila}: familia ${datos.familia} inexistente`)
    if (!existe('subfamilias', datos.subfamilia)) err(`Articulos fila ${fila}: subfamilia ${datos.subfamilia} inexistente`)
    else if (familiaDeSub.get(normalizarCodigo(datos.subfamilia)) !== normalizarCodigo(datos.familia)) {
      err(`Articulos fila ${fila}: la subfamilia ${datos.subfamilia} no pertenece a la familia ${datos.familia}`)
    }
    if (!existe('proveedores', datos.proveedorHabitual)) err(`Articulos fila ${fila}: proveedor ${datos.proveedorHabitual} inexistente`)
    if (!IMPUESTOS_VALIDOS.has(datos.impuestoCodigo)) err(`Articulos fila ${fila}: impuesto ${datos.impuestoCodigo} no estandar`)
    if (datos.agrupacion !== '0') err(`Articulos fila ${fila}: agrupacion ${datos.agrupacion}`)
  }

  // ---- Recuentos frente a la base y al informe
  const informe = fs.readFileSync(rutaInforme, 'utf8').split(/\r?\n/).filter(Boolean).slice(1)
  const excluidosInforme = (hoja) => informe.filter((l) => l.startsWith(`"Excluido";"${hoja}"`)).length
  const cuenta = (entidad) => filasPorEntidad[entidad].length

  if (process.env.CALAGUSTI_PASSWORD) {
    const pool = await new sql.ConnectionPool({
      server: process.env.CALAGUSTI_SERVER || 'localhost',
      user: process.env.CALAGUSTI_USER || 'sa',
      password: process.env.CALAGUSTI_PASSWORD,
      database: process.env.CALAGUSTI_DB || 'CalAgusti',
      options: { encrypt: false, trustServerCertificate: true, readOnlyIntent: true },
    }).connect()
    try {
      const n = async (consulta) => Number((await pool.request().query(consulta)).recordset[0].n)
      const esperado = {
        subfamilias: await n('SELECT COUNT(*) n FROM Department'),
        familias: await n('SELECT COUNT(*) n FROM Family'),
        articulos: (await n('SELECT COUNT(*) n FROM Article')) - excluidosInforme('Articulos'),
        clientes: (await n('SELECT COUNT(*) n FROM Customer')) - excluidosInforme('Clientes'),
      }
      for (const [entidad, valor] of Object.entries(esperado)) {
        if (cuenta(entidad) !== valor) err(`Recuento de ${entidad}: Excel ${cuenta(entidad)} y base/informe ${valor}`)
      }
      // Macrofamilias: grupos + familias sin grupo
      const macros = (await n('SELECT COUNT(*) n FROM FamilyGroup')) + (await n('SELECT COUNT(*) n FROM Family WHERE GroupNo IS NULL'))
      if (cuenta('macrofamilias') !== macros) err(`Recuento de macrofamilias: Excel ${cuenta('macrofamilias')} y base ${macros}`)
    } finally {
      await pool.close()
    }
  } else {
    console.log('(Sin CALAGUSTI_PASSWORD: se omite la comparacion de recuentos con la base)')
  }

  console.log('Filas leidas del Excel:')
  for (const entidad of def.orden) console.log(`  ${def.hojas[entidad].hoja.padEnd(14)} ${String(cuenta(entidad)).padStart(5)}`)
  if (errores.length) {
    console.log(`\n${errores.length} PROBLEMAS:`)
    for (const e of errores.slice(0, 50)) console.log('  - ' + e)
    process.exit(1)
  }
  console.log('\nOK: cabeceras, obligatorios, longitudes, codigos unicos, referencias y recuentos correctos.')
}

main().catch((e) => {
  console.error('ERROR:', e.message)
  process.exit(1)
})
