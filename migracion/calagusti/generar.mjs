// Genera el Excel de importacion de Descartes a partir de la base CalAgusti (TPV).
// Solo lectura sobre CalAgusti: unicamente SELECT.
//
// Uso (PowerShell):
//   $env:CALAGUSTI_PASSWORD = '...'
//   npm run generar            (o: node generar.mjs --salida=C:\ruta)
//
// Variables opcionales: CALAGUSTI_SERVER (localhost), CALAGUSTI_USER (sa), CALAGUSTI_DB (CalAgusti).
import fs from 'node:fs'
import path from 'node:path'
import sql from 'mssql'
import writeExcelFile from 'write-excel-file/node'
import { cargarDefinicion, carpetaSalida } from './comun.mjs'

// ---------------------------------------------------------------- Parametros de la migracion
const PROVEEDOR_DEFECTO = { codigo: '1', nombre: 'PROVEEDOR POR DEFECTO' }
const FORMA_PAGO = 'EU' // proveedor por defecto y todos los clientes
const AGRUPACION = '0' // SIN ASIGNAR
/** IVA del TPV (Vat.VatNo) -> codigo de impuesto estandar de Descartes. */
const IMPUESTOS = { 1: 'NO', 2: 'RE', 3: 'SR', 4: 'EX' }
/** Articulos genericos del TPV (Varios Barra, Varios Cocina, Comida y Bebida, Varios Peso). */
const ARTICULOS_GENERICOS = new Set(['1', '2', '3', '4'])
/** Tipo de codigo de cliente que NO es un NIF (numeros internos, "NO SE USA"...). */
const CODIGO_CLIENTE_NO_NIF = 4
const PAISES_ESPANA = new Set(['ES', 'ESP', 'ESPANA', 'ESPANYA', 'ESAPANYA', 'SPAIN'])
/** Ancho con ceros de delante de cada codigo de jerarquia (Excel: 01, 001...). */
const ANCHO = { macro: 2, familia: 3, subfamilia: 3 }

// ---------------------------------------------------------------- Utilidades
const informe = []
const contadores = { cpRellenados: 0, paisesNormalizados: 0 }

function anotar(tipo, hoja, codigo, nombre, motivo, detalle = '') {
  informe.push({ tipo, hoja, codigo: String(codigo ?? ''), nombre: String(nombre ?? ''), motivo, detalle })
}

const pad = (n, ancho) => String(n).padStart(ancho, '0')

function limpiar(valor) {
  if (valor === null || valor === undefined) return ''
  return String(valor)
    .replace(/[\u0000-\u001f\u007f]+/g, ' ')
    .replace(/\s+/g, ' ')
    .trim()
}

/** Recorta al maximo permitido y lo deja anotado en el informe. */
function recortar(texto, max, ctx) {
  if (texto.length <= max) return texto
  const recortado = texto.slice(0, max).trim()
  anotar('Ajustado', ctx.hoja, ctx.codigo, ctx.nombre, `${ctx.campo} recortado a ${max} caracteres`, `Original: ${texto}`)
  return recortado
}

function sinTildes(texto) {
  return texto.normalize('NFD').replace(/[\u0300-\u036f]/g, '')
}

function numeroATexto(n) {
  if (n === null || n === undefined) return ''
  const v = Number(n)
  if (!Number.isFinite(v)) return ''
  return String(Math.round(v * 10000) / 10000)
}

function normalizarPais(pais) {
  const p = limpiar(pais)
  if (p === '') return ''
  if (PAISES_ESPANA.has(sinTildes(p).toUpperCase())) {
    if (p !== 'España') contadores.paisesNormalizados++
    return 'España'
  }
  return p.charAt(0).toUpperCase() + p.slice(1).toLowerCase()
}

function normalizarNif(texto) {
  return limpiar(texto).replace(/[\s.\-_/]/g, '').toUpperCase()
}

// ---------------------------------------------------------------- Lectura de CalAgusti
async function leerOrigen() {
  const password = process.env.CALAGUSTI_PASSWORD
  if (!password) {
    throw new Error('Falta la variable de entorno CALAGUSTI_PASSWORD (contrasena del usuario SQL).')
  }
  const pool = await new sql.ConnectionPool({
    server: process.env.CALAGUSTI_SERVER || 'localhost',
    user: process.env.CALAGUSTI_USER || 'sa',
    password,
    database: process.env.CALAGUSTI_DB || 'CalAgusti',
    options: { encrypt: false, trustServerCertificate: true, readOnlyIntent: true },
    requestTimeout: 120000,
  }).connect()
  try {
    const q = async (consulta) => (await pool.request().query(consulta)).recordset
    return {
      grupos: await q('SELECT GroupNo, Description FROM FamilyGroup ORDER BY GroupNo'),
      familias: await q('SELECT FamNo, Description, GroupNo FROM Family ORDER BY FamNo'),
      departamentos: await q('SELECT DeptNo, Description, FamNo, VatNo FROM Department ORDER BY DeptNo'),
      articulos: await q('SELECT ItemNo, Description, DeptNo, VatNo FROM Article ORDER BY ItemNo'),
      precios: await q('SELECT ItemNo, ListNo, Price FROM PriceItem ORDER BY ItemNo, ListNo'),
      clientes: await q(
        'SELECT CustNo, Code, CodeType, Name, Address, City, ZipCode, Country, Telephone, Email, CardNumber, LastCardDate FROM Customer ORDER BY CustNo'
      ),
    }
  } finally {
    await pool.close()
  }
}

// ---------------------------------------------------------------- Mapeo a las hojas
function mapearJerarquia(origen) {
  const macros = []
  const codigosMacro = new Set()
  for (const g of origen.grupos) {
    const codigo = pad(g.GroupNo, ANCHO.macro)
    codigosMacro.add(codigo)
    macros.push({ codigo, descripcion: limpiar(g.Description) })
  }

  const familias = []
  for (const f of origen.familias) {
    let macro
    if (f.GroupNo === null || f.GroupNo === undefined) {
      // La familia no tiene grupo: se crea una macrofamilia con su mismo codigo y nombre.
      macro = pad(f.FamNo, ANCHO.macro)
      if (codigosMacro.has(macro)) {
        throw new Error(`La macrofamilia ${macro} para la familia ${f.FamNo} ya existe: revise el mapeo.`)
      }
      codigosMacro.add(macro)
      macros.push({ codigo: macro, descripcion: limpiar(f.Description) })
      anotar('Aviso', 'MacroFamilias', macro, f.Description, 'Macrofamilia creada: la familia no tenia grupo en el TPV')
    } else {
      macro = pad(f.GroupNo, ANCHO.macro)
      if (!codigosMacro.has(macro)) throw new Error(`La familia ${f.FamNo} apunta a un grupo inexistente (${f.GroupNo}).`)
    }
    familias.push({ codigo: pad(f.FamNo, ANCHO.familia), descripcion: limpiar(f.Description), macroFamiliaCodigo: macro })
  }

  const codigosFamilia = new Set(familias.map((f) => f.codigo))
  const subfamilias = origen.departamentos.map((d) => {
    const familia = pad(d.FamNo, ANCHO.familia)
    if (!codigosFamilia.has(familia)) throw new Error(`El departamento ${d.DeptNo} apunta a una familia inexistente (${d.FamNo}).`)
    return { codigo: pad(d.DeptNo, ANCHO.subfamilia), descripcion: limpiar(d.Description), familiaCodigo: familia }
  })

  return { macros, familias, subfamilias }
}

function mapearArticulos(origen) {
  const departamentos = new Map(origen.departamentos.map((d) => [Number(d.DeptNo), d]))
  const precios = new Map()
  for (const p of origen.precios) {
    const clave = String(p.ItemNo)
    if (!precios.has(clave)) precios.set(clave, p.Price)
  }

  const filas = []
  for (const a of origen.articulos) {
    const codigo = String(a.ItemNo)
    const descripcionOrigen = limpiar(a.Description)
    const ctx = { hoja: 'Articulos', codigo, nombre: descripcionOrigen, campo: 'Descripcion' }

    if (ARTICULOS_GENERICOS.has(codigo)) {
      anotar('Excluido', 'Articulos', codigo, descripcionOrigen, 'Articulo generico del TPV')
      continue
    }
    if (descripcionOrigen === '') {
      anotar('Excluido', 'Articulos', codigo, '', 'Sin descripcion')
      continue
    }
    if (codigo.length > 18) {
      anotar('Excluido', 'Articulos', codigo, descripcionOrigen, 'Codigo de mas de 18 caracteres')
      continue
    }
    const dept = departamentos.get(Number(a.DeptNo))
    if (!dept) {
      anotar('Excluido', 'Articulos', codigo, descripcionOrigen, `Departamento inexistente (${a.DeptNo})`)
      continue
    }

    let impuesto = IMPUESTOS[a.VatNo]
    if (!impuesto) {
      impuesto = IMPUESTOS[dept.VatNo] ?? 'NO'
      anotar(
        'Revisar',
        'Articulos',
        codigo,
        descripcionOrigen,
        'IVA sin codigo estandar: se ha usado el IVA del departamento',
        `IVA en el TPV: ${a.VatNo ?? 'sin IVA'}; departamento ${dept.DeptNo} (${limpiar(dept.Description)}); impuesto asignado: ${impuesto}`
      )
    }

    const precio = precios.get(codigo)
    if (precio === undefined || precio === null) {
      anotar('Aviso', 'Articulos', codigo, descripcionOrigen, 'Sin precio de venta en el TPV: se deja vacio')
    }

    filas.push({
      codigo,
      descripcion: recortar(descripcionOrigen, 50, ctx),
      familia: pad(dept.FamNo, ANCHO.familia),
      subfamilia: pad(dept.DeptNo, ANCHO.subfamilia),
      agrupacion: AGRUPACION,
      proveedorHabitual: PROVEEDOR_DEFECTO.codigo,
      impuestoCodigo: impuesto,
      precioVen1: numeroATexto(precio),
      precioUltimo: '',
      alternativo: '',
    })
  }
  return filas
}

function mapearClientes(origen) {
  const candidatos = []
  for (const c of origen.clientes) {
    const codigo = String(c.CustNo)
    const nombre = limpiar(c.Name)
    const nifOriginal = limpiar(c.Code)
    const nif = normalizarNif(c.Code)

    if (nombre === '') {
      anotar('Excluido', 'Clientes', codigo, '', 'Sin nombre', `NIF: ${nifOriginal}`)
    } else if (Number(c.CodeType) === CODIGO_CLIENTE_NO_NIF) {
      anotar('Excluido', 'Clientes', codigo, nombre, 'El codigo es interno (tipo 4), no un NIF', `Codigo: ${nifOriginal}`)
    } else if (nif === '') {
      anotar('Excluido', 'Clientes', codigo, nombre, 'Sin NIF')
    } else if (nif.length > 16) {
      anotar('Excluido', 'Clientes', codigo, nombre, 'NIF de mas de 16 caracteres', `NIF: ${nifOriginal}`)
    } else {
      candidatos.push({ origen: c, codigo, nombre, nif })
    }
  }

  const porNif = new Map()
  for (const c of candidatos) {
    if (!porNif.has(c.nif)) porNif.set(c.nif, [])
    porNif.get(c.nif).push(c)
  }

  const filas = []
  for (const c of candidatos) {
    const grupo = porNif.get(c.nif)
    if (grupo.length > 1) {
      const otros = grupo.filter((x) => x !== c).map((x) => x.codigo).join(', ')
      anotar('Excluido', 'Clientes', c.codigo, c.nombre, 'NIF repetido', `NIF: ${c.nif}; tambien en los clientes ${otros}`)
      continue
    }

    const o = c.origen
    const ctx = (campo) => ({ hoja: 'Clientes', codigo: c.codigo, nombre: c.nombre, campo })
    const pais = normalizarPais(o.Country)
    const tarjeta = recortar(limpiar(o.CardNumber), 20, ctx('Tarjeta fidelizacion'))
    let altaFidelizacion = ''
    if (tarjeta !== '') {
      const iso = o.LastCardDate instanceof Date && !Number.isNaN(o.LastCardDate.getTime())
        ? `${o.LastCardDate.getFullYear()}-${pad(o.LastCardDate.getMonth() + 1, 2)}-${pad(o.LastCardDate.getDate(), 2)}`
        : limpiar(o.LastCardDate).slice(0, 10)
      const m = iso.match(/^(\d{4})-(\d{2})-(\d{2})$/)
      altaFidelizacion = m ? `${m[3]}/${m[2]}/${m[1]}` : '01/01/1995'
    }
    let cp = limpiar(o.ZipCode)
    if (/^\d{1,4}$/.test(cp) && (pais === 'España' || pais === '')) {
      cp = pad(cp, 5)
      contadores.cpRellenados++
    }

    filas.push({
      codigo: c.codigo,
      nombre: recortar(c.nombre, 50, ctx('Razon social')),
      nif: c.nif,
      formaPago: FORMA_PAGO,
      personaContacto: '',
      direccion: recortar(limpiar(o.Address), 50, ctx('Direccion')),
      poblacion: recortar(limpiar(o.City), 50, ctx('Poblacion')),
      codigoPostal: recortar(cp, 8, ctx('Codigo postal')),
      provincia: '',
      pais: recortar(pais, 50, ctx('Pais')),
      telefono1: recortar(limpiar(o.Telephone), 15, ctx('Telefono')),
      telefono2: '',
      email: recortar(limpiar(o.Email), 100, ctx('Email')),
      tarjetaFidelizacion: tarjeta,
      fechaAltaFidelizacion: altaFidelizacion,
      observaciones: '',
    })
  }
  return filas
}

// ---------------------------------------------------------------- Escritura del Excel
const COLOR_OBLIGATORIA = '#FDE68A'
const COLOR_OPCIONAL = '#E2E8F0'
const negrita = { fontWeight: 'bold' }

const cabeceraConMarca = (col) => (col.obligatoria ? `${col.cabecera} *` : col.cabecera)
const anchoColumna = (col) => Math.max(12, Math.min(Math.max(col.cabecera.length + 4, Math.min(col.max ?? 18, 40)), 45))
const celdaTexto = (valor) => ({ value: valor === undefined || valor === null ? '' : String(valor), type: String, format: '@' })

function hojaInstrucciones(def) {
  const datos = [
    [{ value: 'Importación de datos — Descartes', ...negrita }],
    [],
    ...def.instrucciones.map((t) => [t]),
    [],
    [{ value: 'Columnas de cada hoja', ...negrita }],
    ['Hoja', 'Columna', 'Obligatoria', 'Ejemplo', 'Ayuda'].map((v) => ({ value: v, ...negrita, backgroundColor: COLOR_OPCIONAL })),
  ]
  for (const entidad of def.orden) {
    const hoja = def.hojas[entidad]
    for (const col of hoja.columnas) {
      datos.push([
        hoja.hoja,
        col.cabecera,
        col.obligatoria ? 'Sí' : col.clave === hoja.claveCodigo && hoja.codigoAutomatico ? 'Si no hay numeración automática' : 'No',
        celdaTexto(col.ejemplo),
        col.ayuda,
      ])
    }
  }
  return {
    sheet: 'Instrucciones',
    data: datos,
    columns: [{ width: 16 }, { width: 24 }, { width: 22 }, { width: 28 }, { width: 70 }],
  }
}

function hojaDatos(hoja, filas) {
  const cabecera = hoja.columnas.map((col) => ({
    value: cabeceraConMarca(col),
    ...negrita,
    backgroundColor: col.obligatoria ? COLOR_OBLIGATORIA : COLOR_OPCIONAL,
  }))
  const data = [cabecera, ...filas.map((f) => hoja.columnas.map((col) => celdaTexto(f[col.clave])))]
  return { sheet: hoja.hoja, data, columns: hoja.columnas.map((c) => ({ width: anchoColumna(c) })), stickyRowsCount: 1 }
}

function escribirInforme(ruta) {
  const esc = (v) => `"${String(v ?? '').replace(/"/g, '""')}"`
  const orden = { Excluido: 0, Revisar: 1, Ajustado: 2, Aviso: 3 }
  const filas = [...informe].sort((a, b) => (orden[a.tipo] ?? 9) - (orden[b.tipo] ?? 9) || a.hoja.localeCompare(b.hoja))
  const lineas = ['Tipo;Hoja;Codigo origen;Nombre;Motivo;Detalle']
  for (const f of filas) lineas.push([f.tipo, f.hoja, f.codigo, f.nombre, f.motivo, f.detalle].map(esc).join(';'))
  fs.writeFileSync(ruta, '\ufeff' + lineas.join('\r\n') + '\r\n', 'utf8')
}

// ---------------------------------------------------------------- Principal
async function main() {
  const def = cargarDefinicion()
  console.log('Leyendo CalAgusti (solo lectura)...')
  const origen = await leerOrigen()

  const { macros, familias, subfamilias } = mapearJerarquia(origen)
  const proveedores = [{ codigo: PROVEEDOR_DEFECTO.codigo, nombre: PROVEEDOR_DEFECTO.nombre, formaPago: FORMA_PAGO }]
  const articulos = mapearArticulos(origen)
  const clientes = mapearClientes(origen)

  const datos = {
    macrofamilias: macros,
    familias,
    subfamilias,
    proveedores,
    articulos,
    clientes,
  }

  const hojas = [hojaInstrucciones(def)]
  for (const entidad of def.orden) hojas.push(hojaDatos(def.hojas[entidad], datos[entidad] ?? []))

  const carpeta = carpetaSalida()
  fs.mkdirSync(carpeta, { recursive: true })
  const rutaXlsx = path.join(carpeta, 'calagusti-relleno.xlsx')
  const rutaInforme = path.join(carpeta, 'calagusti-revision.csv')
  await writeExcelFile(hojas).toFile(rutaXlsx)
  escribirInforme(rutaInforme)

  const excluidos = (hoja) => informe.filter((i) => i.hoja === hoja && i.tipo === 'Excluido').length
  console.log('')
  console.log('Filas generadas:')
  for (const entidad of def.orden) console.log(`  ${def.hojas[entidad].hoja.padEnd(14)} ${String((datos[entidad] ?? []).length).padStart(5)}`)
  console.log('')
  console.log(`Articulos excluidos: ${excluidos('Articulos')} de ${origen.articulos.length}`)
  console.log(`Clientes excluidos:  ${excluidos('Clientes')} de ${origen.clientes.length}`)
  console.log(`Codigos postales rellenados a 5 digitos: ${contadores.cpRellenados}; paises normalizados: ${contadores.paisesNormalizados}`)
  for (const tipo of ['Revisar', 'Ajustado', 'Aviso']) {
    console.log(`${tipo}: ${informe.filter((i) => i.tipo === tipo).length}`)
  }
  console.log('')
  console.log(`Excel:   ${rutaXlsx}`)
  console.log(`Informe: ${rutaInforme}`)
}

main().catch((e) => {
  console.error('ERROR:', e.message)
  process.exit(1)
})
