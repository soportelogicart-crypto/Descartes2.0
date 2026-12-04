// Genera el Excel de importacion de Descartes 2.0 a partir de la base Paichi (Descartes 1.0).
// Lee los JSON que deja exportar.ps1 en datos\ (solo lectura sobre Paichi).
//
// Uso (PowerShell):
//   npm run exportar      (lee Paichi y escribe datos\*.json)
//   npm run generar       (o: node generar.mjs --salida=C:\ruta)
import fs from 'node:fs'
import path from 'node:path'
import { AQUI, cargarDefinicion, carpetaSalida, normalizarCodigo } from './comun.mjs'
import {
  CLIENTE_GENERICO,
  NUMERO,
  TIPOS_BINARIOS,
  TIPOS_FECHA,
  TIPOS_NUMERICOS,
  TIPOS_TEXTO,
  crearReasignador,
  filasTabla,
  leerEsquemaDestino,
  prepararTabla,
  reglasClientes,
  tablasExportadas,
} from './tablas-comun.mjs'
import { LibroXlsx } from './xlsx-stream.mjs'

// ---------------------------------------------------------------- Parametros de la migracion
/** Maximo de celdas por hoja de datos historicos: el navegador lee cada hoja entera en memoria. */
const CELDAS_POR_HOJA = 1_500_000
const FILAS_MIN_POR_HOJA = 5_000
const FILAS_MAX_POR_HOJA = 50_000
/** Excel admite 32.767 caracteres por celda. */
const MAX_CHARS_CELDA = 32_000
/** Texto vacio ('') en las hojas de tablas: una celda vacia significa NULL. */
const MARCA_VACIO = "''"
/** Codigos de impuesto del Excel (hasta 2 caracteres). */
const AGRUPACION_DEFECTO = '0'
/** NIF del cliente generico del TPV cuando en el origen esta vacio (el importador exige NIF). */
const NIF_PROVISIONAL_GENERICO = 'CONTADO'
const PAISES_ESPANA = new Set(['ES', 'ESP', 'ESPANA', 'ESPANYA', 'ESAPANYA', 'SPAIN'])
const ABRIR_CAJON = new Set(['EU']) // formas de pago que abren el cajon (efectivo)

// ---------------------------------------------------------------- Utilidades
const informe = []
const contadores = { cpRellenados: 0, paisesNormalizados: 0 }

function anotar(tipo, hoja, codigo, nombre, motivo, detalle = '') {
  informe.push({ tipo, hoja, codigo: String(codigo ?? ''), nombre: String(nombre ?? ''), motivo, detalle })
}

const leer = (nombre) => JSON.parse(fs.readFileSync(path.join(AQUI, 'datos', `${nombre}.json`), 'utf8'))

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

const sinTildes = (t) => t.normalize('NFD').replace(/[\u0300-\u036f]/g, '')
const siNo = (v) => (v === true || v === 1 || v === '1' ? 'Si' : '')

function numeroATexto(n) {
  if (n === null || n === undefined || n === '') return ''
  const v = Number(n)
  if (!Number.isFinite(v)) return ''
  return String(Math.round(v * 10000) / 10000)
}

/** Numero entero > 0 como texto; 0 o vacio = ''. */
function enteroPositivo(n) {
  const v = Number(n)
  return Number.isFinite(v) && v > 0 ? String(Math.trunc(v)) : ''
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

const normalizarNif = (t) => limpiar(t).replace(/[\s.\-_/]/g, '').toUpperCase()

/** IBAN valido (mod 97). Descartes valida el IBAN al importar. */
function ibanValido(iban) {
  const s = iban.replace(/\s+/g, '').toUpperCase()
  if (!/^[A-Z]{2}\d{2}[A-Z0-9]{10,30}$/.test(s)) return false
  const r = (s.slice(4) + s.slice(0, 4)).replace(/[A-Z]/g, (c) => String(c.charCodeAt(0) - 55))
  let resto = 0
  for (const d of r) resto = (resto * 10 + Number(d)) % 97
  return resto === 1
}

/** Codigo de texto sin ceros a la izquierda (como compara la API) para detectar repetidos. */
/** Los codigos se comparan como lo hace MySQL: sin ceros a la izquierda, sin mayusculas y sin acentos (N = Ñ). */
const sinAcentos = (t) => String(t).normalize('NFD').replace(/[\u0300-\u036f]/g, '')
const claveCodigo = (c) => sinAcentos(normalizarCodigo(c))

// ---------------------------------------------------------------- Mapeo a las hojas
function mapearImpuestos(o) {
  return o.impuestos.map((i) => {
    const codigo = limpiar(i.Codigo)
    const iva = Number(i.PjeIVA)
    return {
      codigo,
      descripcion: recortar(limpiar(i.Descripcion), 40, { hoja: 'Impuestos', codigo, nombre: i.Descripcion, campo: 'Descripcion' }),
      porcentajeIVA: numeroATexto(iva),
      porcentajeRec: Number(i.PjeRec) > 0 ? numeroATexto(i.PjeRec) : '',
      ivaExento: iva === 0 ? 'Si' : '',
      regimenEspecialAGYP: '',
    }
  })
}

function mapearFormasPago(o) {
  return o.formaspago.map((f) => {
    const codigo = limpiar(f.Codigo)
    const abrir = ABRIR_CAJON.has(codigo)
    if (abrir) anotar('Aviso', 'Formas de pago', codigo, f.Descripcion, 'Abrir cajon = Si (efectivo): no existe ese dato en Paichi')
    return {
      codigo,
      descripcion: limpiar(f.Descripcion),
      abreviacion: '',
      cobroDeArqueo: siNo(f.CobroDeArqueo),
      abrirCajon: abrir ? 'Si' : '',
      numVtos: enteroPositivo(f.NumVtos),
      dias1erVto: enteroPositivo(f.Dias1erVto),
      diasEntreVtos: enteroPositivo(f.DiasEntreVtos),
    }
  })
}

function mapearAlmacenes(o) {
  return o.almacenes.map((a) => ({
    codigo: limpiar(a.Codigo),
    descripcion: limpiar(a.Descripcion),
    central: siNo(a.Central),
    externo: siNo(a.Externo),
    reservaDirecta: siNo(a.ReservaDirecta),
    traspasoAutomatico: siNo(a.TraspasoAutomatico),
    gastos: siNo(a.Gastos),
    consolidaStockWeb: siNo(a.ConsolidaStockWeb),
    centroCoste: limpiar(a.CentroCoste),
  }))
}

function mapearTiendas(o) {
  return o.empresas.map((e) => {
    const codigo = limpiar(e.Codigo)
    const ctx = (campo) => ({ hoja: 'Tiendas', codigo, nombre: e.Nombre, campo })
    return {
      codigo,
      nombre: recortar(limpiar(e.Nombre), 50, ctx('Nombre')),
      nombreFiscal: recortar(limpiar(e.NombreFiscal), 200, ctx('Nombre fiscal')),
      nif: recortar(limpiar(e.NIF), 16, ctx('NIF')),
      direccion: recortar(limpiar(e.Direccion), 50, ctx('Direccion')),
      codigoPostal: recortar(limpiar(e.CodigoPostal), 8, ctx('Codigo postal')),
      poblacion: recortar(limpiar(e.Poblacion), 50, ctx('Poblacion')),
      provincia: recortar(limpiar(e.Provincia), 50, ctx('Provincia')),
      pais: recortar(normalizarPais(e.Pais), 30, ctx('Pais')),
      telefono1: recortar(limpiar(e.Telefono1), 10, ctx('Telefono')),
      telefono2: recortar(limpiar(e.Telefono2), 10, ctx('Telefono 2')),
      email: recortar(limpiar(e.EMail), 50, ctx('Email')),
      almacenCodigo: limpiar(e.Almacen),
      codIvaNormal: limpiar(e.CodIvaNormal),
      codIvaReducido: limpiar(e.CodIvaReducido),
      codIvaSuperReducido: limpiar(e.CodIvaSuperReducido),
      codIvaIncrementado: limpiar(e.CodIvaIncrementado),
      recargo: siNo(e.Recargo),
      regimenCanario: siNo(e.RegimenCanario),
      serieFacturas: limpiar(e.SerieFacturas),
      serieAbonos: limpiar(e.SerieAbonos),
      tarifa: enteroPositivo(e.Tarifa) || '1',
      genClientes: siNo(e.GenClientes),
      genProveedores: siNo(e.GenProveedores),
      genArticulos: siNo(e.GenArticulos),
      genBarras: siNo(e.GenBarras),
      esCentral: siNo(e.Central),
      tipoCalculoFidelizacion: '',
      centroCoste: limpiar(e.CentroCoste),
      codigoExterno: limpiar(e.CodigoExterno),
    }
  })
}

/** Usuario de Paichi (solo consulta) que se asigna a los vendedores sin usuario: el importador lo exige. */
const USUARIO_PROVISIONAL_VENDEDOR = 'MOBIL'

function mapearVendedores(o) {
  return o.vendedores.map((v) => {
    const codigo = limpiar(v.Codigo)
    const tarjeta = limpiar(v.Tarjeta)
    const nombre = limpiar(v.Nombre)
    if (nombre === '') {
      anotar('Excluido', 'Vendedores', codigo, '', 'Sin nombre', 'Ficha vacia en el origen')
      return null
    }
    let usuarioCodigo = limpiar(v.Usuario)
    if (usuarioCodigo === '') {
      usuarioCodigo = USUARIO_PROVISIONAL_VENDEDOR
      anotar('Revisar', 'Vendedores', codigo, nombre, 'Sin usuario en el origen', `El importador exige usuario: se ha enlazado al usuario ${USUARIO_PROVISIONAL_VENDEDOR} (solo consulta)`)
    }
    return {
      codigo,
      nombre,
      usuarioCodigo,
      vendedor: siNo(v.Vendedor),
      agente: siNo(v.Agente),
      operario: siNo(v.Operario),
      tecnico: siNo(v.Tecnico),
      comision: Number(v.ComisionVenta) > 0 ? numeroATexto(v.ComisionVenta) : '',
      tarjeta: tarjeta === '0' ? '' : tarjeta,
      password: limpiar(v.PassWord),
      observaciones: limpiar(v.Comentario),
    }
  }).filter(Boolean)
}

/** El importador exige descripcion: si falta en el origen se pone una provisional y se avisa. */
function descripcionObligatoria(hoja, codigo, descripcion) {
  if (descripcion !== '') return descripcion
  const texto = `${hoja.toUpperCase()} ${codigo} (SIN DESCRIPCION)`
  anotar('Revisar', hoja, codigo, '', 'Sin descripcion en el origen', `Se ha puesto la descripcion provisional "${texto}"`)
  return texto
}

function mapearJerarquia(o) {
  const macros = o.macrofamilias.map((m) => ({ codigo: limpiar(m.Codigo), descripcion: descripcionObligatoria('MacroFamilias', limpiar(m.Codigo), limpiar(m.Descripcion)) }))
  const familias = o.familias.map((f) => ({
    codigo: limpiar(f.Codigo),
    descripcion: descripcionObligatoria('Familias', limpiar(f.Codigo), limpiar(f.Descripcion)),
    macroFamiliaCodigo: limpiar(f.MacroFamilia),
  }))
  const subfamilias = o.subfamilias.map((s) => ({
    codigo: limpiar(s.Codigo),
    descripcion: descripcionObligatoria('SubFamilias', limpiar(s.Codigo), limpiar(s.Descripcion)),
    familiaCodigo: limpiar(s.Familia),
  }))
  const macrosOk = new Set(macros.map((m) => claveCodigo(m.codigo)))
  const famOk = new Set(familias.map((f) => claveCodigo(f.codigo)))
  for (const f of familias) if (!macrosOk.has(claveCodigo(f.macroFamiliaCodigo))) throw new Error(`Familia ${f.codigo}: macrofamilia inexistente`)
  for (const s of subfamilias) if (!famOk.has(claveCodigo(s.familiaCodigo))) throw new Error(`Subfamilia ${s.codigo}: familia inexistente`)
  return { macros, familias, subfamilias }
}

function mapearProveedores(o) {
  const formasPago = new Map(o.formaspago.map((f) => [limpiar(f.Codigo).toUpperCase(), limpiar(f.Codigo)]))
  const filas = []
  const vistos = new Map()
  for (const p of o.proveedores) {
    const codigo = limpiar(p.Codigo)
    const nombre = limpiar(p.RazonSocial)
    const ctx = (campo) => ({ hoja: 'Proveedores', codigo, nombre, campo })
    if (nombre === '') {
      anotar('Excluido', 'Proveedores', codigo, '', 'Sin nombre')
      continue
    }
    if (codigo.length > 6) {
      anotar('Excluido', 'Proveedores', codigo, nombre, 'Codigo de mas de 6 caracteres')
      continue
    }
    const k = claveCodigo(codigo)
    if (vistos.has(k)) {
      anotar('Excluido', 'Proveedores', codigo, nombre, 'Codigo repetido (sin ceros a la izquierda)', `Igual que ${vistos.get(k)}`)
      continue
    }
    vistos.set(k, codigo)
    let iban = limpiar(p.IBAN).replace(/\s+/g, '').toUpperCase()
    if (iban !== '' && !ibanValido(iban)) {
      anotar('Revisar', 'Proveedores', codigo, nombre, 'IBAN no valido: se deja vacio', `IBAN en Paichi: ${iban}`)
      iban = ''
    }
    filas.push({
      codigo,
      nombre: recortar(nombre, 50, ctx('Razon social')),
      formaPago: formasPago.get(limpiar(p.FormaPago).toUpperCase()) ?? limpiar(p.FormaPago),
      nif: recortar(normalizarNif(p.NIF), 16, ctx('NIF')),
      personaContacto: recortar(limpiar(p.PersonaContacto), 50, ctx('Persona de contacto')),
      direccion: recortar(limpiar(p.Direccion), 50, ctx('Direccion')),
      poblacion: recortar(limpiar(p.Poblacion), 50, ctx('Poblacion')),
      codigoPostal: recortar(limpiar(p.CodigoPostal), 8, ctx('Codigo postal')),
      provincia: recortar(limpiar(p.Provincia), 50, ctx('Provincia')),
      pais: recortar(normalizarPais(p.Pais), 30, ctx('Pais')),
      telefono1: recortar(limpiar(p.Telefono1), 15, ctx('Telefono')),
      telefono2: recortar(limpiar(p.Telefono2), 15, ctx('Telefono 2')),
      email: recortar(limpiar(p.Email), 50, ctx('Email')),
      iban,
    })
  }
  return filas
}

/**
 * En Paichi hay articulos cuyo ultimo proveedor no tiene ficha en la tabla Proveedores. Descartes exige proveedor
 * en el articulo, asi que se crea una ficha provisional por cada codigo (con su codigo original y un nombre que
 * lo dice) para no perder los articulos. Queda en el informe para que se complete o se corrija.
 */
function completarProveedoresSinFicha(o, proveedores) {
  const existentes = new Set(proveedores.map((p) => claveCodigo(p.codigo)))
  const validas = new Set(o.formaspago.map((f) => limpiar(f.Codigo)))
  const uso = new Map()
  for (const p of proveedores) if (validas.has(p.formaPago)) uso.set(p.formaPago, (uso.get(p.formaPago) ?? 0) + 1)
  const formaPago = [...uso].sort((a, b) => b[1] - a[1])[0]?.[0] ?? limpiar(o.formaspago[0]?.Codigo)

  const articulos = new Map()
  for (const a of o.articulos) {
    const c = limpiar(a.UltProveedor)
    if (c === '' || c.length > 6 || existentes.has(claveCodigo(c)) || limpiar(a.Descripcion) === '') continue
    articulos.set(c, (articulos.get(c) ?? 0) + 1)
  }
  for (const [codigo, n] of [...articulos].sort((a, b) => a[0].localeCompare(b[0]))) {
    const nombre = `PROVEEDOR ${codigo} (SIN FICHA EN PAICHI)`
    proveedores.push({
      codigo, nombre, formaPago, nif: '', personaContacto: '', direccion: '', poblacion: '', codigoPostal: '',
      provincia: '', pais: '', telefono1: '', telefono2: '', email: '', iban: '',
    })
    anotar('Revisar', 'Proveedores', codigo, nombre, 'Proveedor sin ficha en Paichi: se crea una ficha provisional', `${n} articulos lo usan como ultimo proveedor; forma de pago ${formaPago} (la mas usada)`)
  }
}

function mapearArticulos(o, proveedores) {
  // Paichi distingue mayusculas al guardar pero no al buscar: en articulos hay "re" y "no" en minusculas.
  const impuestos = new Map(o.impuestos.map((i) => [limpiar(i.Codigo).toUpperCase(), limpiar(i.Codigo)]))
  const proveedoresOk = new Set(proveedores.map((p) => claveCodigo(p.codigo)))
  const familias = new Set(o.familias.map((f) => claveCodigo(limpiar(f.Codigo))))
  const subfamilias = new Map(o.subfamilias.map((s) => [claveCodigo(limpiar(s.Codigo)), limpiar(s.Familia)]))
  const agrupaciones = new Set(o.agrupaciones.map((a) => claveCodigo(limpiar(a.Codigo))))

  /** Codigo de impuesto de Paichi que no existe en la tabla (p. ej. "21" o "10"): se busca por porcentaje. */
  const impuestoPorPorcentaje = (codigoOrigen) => {
    if (!/^\d+(\.\d+)?$/.test(codigoOrigen)) return null
    const pct = Number(codigoOrigen)
    const candidatos = o.impuestos.filter((i) => Number(i.PjeIVA) === pct)
    return candidatos.length === 1 ? limpiar(candidatos[0].Codigo) : null
  }

  const filas = []
  const vistos = new Map()
  for (const a of o.articulos) {
    const codigo = limpiar(a.Codigo)
    const descripcion = limpiar(a.Descripcion)
    const ctx = (campo) => ({ hoja: 'Articulos', codigo, nombre: descripcion, campo })
    if (descripcion === '') {
      anotar('Excluido', 'Articulos', codigo, '', 'Sin descripcion')
      continue
    }
    if (codigo === '' || codigo.length > 18) {
      anotar('Excluido', 'Articulos', codigo, descripcion, 'Codigo vacio o de mas de 18 caracteres')
      continue
    }
    const k = claveCodigo(codigo)
    if (vistos.has(k)) {
      anotar('Excluido', 'Articulos', codigo, descripcion, 'Codigo repetido (sin ceros a la izquierda)', `Igual que ${vistos.get(k)}`)
      continue
    }
    vistos.set(k, codigo)

    const familia = limpiar(a.Familia)
    const subfamilia = limpiar(a.Subfamilia)
    if (!familias.has(claveCodigo(familia)) || !subfamilias.has(claveCodigo(subfamilia))) {
      anotar('Excluido', 'Articulos', codigo, descripcion, 'Familia o subfamilia inexistente', `Familia ${familia}, subfamilia ${subfamilia}`)
      continue
    }

    let impuesto = limpiar(a.Impuesto)
    if (impuestos.has(impuesto.toUpperCase())) {
      impuesto = impuestos.get(impuesto.toUpperCase())
    } else {
      const alternativo = impuestoPorPorcentaje(impuesto)
      if (!alternativo) {
        anotar('Excluido', 'Articulos', codigo, descripcion, 'Impuesto inexistente', `Impuesto en Paichi: ${impuesto}`)
        continue
      }
      anotar('Revisar', 'Articulos', codigo, descripcion, 'Impuesto inexistente en Paichi: se asigna el del mismo porcentaje', `Origen ${impuesto} -> ${alternativo}`)
      impuesto = alternativo
    }

    let proveedor = limpiar(a.UltProveedor)
    if (!proveedoresOk.has(claveCodigo(proveedor))) {
      anotar('Excluido', 'Articulos', codigo, descripcion, 'Proveedor inexistente', `Proveedor: ${proveedor}`)
      continue
    }

    let agrupacion = limpiar(a.Agrupacion)
    if (!agrupaciones.has(claveCodigo(agrupacion))) agrupacion = AGRUPACION_DEFECTO

    let alternativo = limpiar(a.Alternativo)
    if (/^0*$/.test(alternativo)) alternativo = ''
    const precio = Number(a.PrecioVen1)
    const coste = Number(a.PrecioUltimo)

    filas.push({
      codigo,
      descripcion: recortar(descripcion, 50, ctx('Descripcion')),
      familia,
      subfamilia,
      agrupacion,
      proveedorHabitual: proveedor,
      impuestoCodigo: impuesto,
      precioVen1: precio > 0 ? numeroATexto(precio) : '',
      precioUltimo: coste > 0 ? numeroATexto(coste) : '',
      alternativo: recortar(alternativo, 18, ctx('Codigo alternativo')),
    })
  }
  return filas
}

/** Posicion de cada tecla legacy (H_TECLA) en el nivel 000 (grupos) y en el resto de niveles (Descartes 2.0). */
const POSICION_NIVEL_000 = { 275: 0, 278: 1, 315: 2, 318: 3, 355: 4, 358: 5, 395: 6, 398: 7 }
const POSICION_OTROS_NIVELES = { 301: 0, 303: 1, 305: 2, 307: 3, 309: 4, 311: 5, 313: 6, 381: 7, 383: 8, 385: 9, 387: 10, 389: 11, 391: 12, 393: 13 }

/** Color legacy (BGR entero de Windows) -> #RRGGBB. */
function colorHex(n) {
  const v = Math.trunc(Number(n))
  if (!Number.isFinite(v) || v <= 0 || v > 0xffffff) return ''
  return '#' + [v & 0xff, (v >> 8) & 0xff, (v >> 16) & 0xff].map((x) => x.toString(16).padStart(2, '0')).join('')
}

/**
 * Botones de la venta rapida (DefPlus). Solo se convierten los botones de articulo (tipo C) con articulo existente
 * y nivel distinto de 000. Lo demas (grupos M, familias F, articulos en nivel 000...) se deja en el informe como Revisar.
 */
function mapearTeclados(o, codigosArticulo) {
  const nombres = new Map(o.defplusc.map((t) => [String(t.H_GENERAL).trim().padStart(3, '0'), limpiar(t.H_NOMBRE)]))
  const filas = []
  for (const b of o.defplus) {
    const teclado = String(b.H_GENERAL).trim().padStart(3, '0')
    const nivel = String(b.H_NIVEL).trim().padStart(3, '0')
    const tecla = Number(b.H_TECLA)
    const tipoLegacy = limpiar(b.H_M_C_MF)
    const etiquetas = [b.H_ETIQUET1, b.H_ETIQUET2, b.H_ETIQUET3].map(limpiar)
    const valor = limpiar(b.H_VALOR1)
    if (etiquetas.every((e) => e === '') && valor === '' && !(Number(b.H_VALOR2) > 0)) continue // boton vacio

    const ref = `Teclado ${teclado} nivel ${nivel} tecla ${tecla}`
    const motivo = (m, detalle = '') => anotar('Revisar', 'Teclados TPV', teclado, nombres.get(teclado) ?? '', m, `${ref}${detalle ? '; ' + detalle : ''}`)
    const posicion = nivel === '000' ? POSICION_NIVEL_000[tecla] : POSICION_OTROS_NIVELES[tecla]
    if (posicion === undefined) { motivo('Tecla no reconocida', `H_TECLA ${tecla}`); continue }
    const ctxEtiqueta = (campo) => ({ hoja: 'Teclados TPV', codigo: teclado, nombre: etiquetas[0], campo })
    const comun = {
      teclado,
      nombreTeclado: nombres.get(teclado) ?? '',
      nivel,
      posicion: String(posicion),
      etiqueta1: recortar(etiquetas[0], 12, ctxEtiqueta('Etiqueta 1')),
      etiqueta2: recortar(etiquetas[1], 12, ctxEtiqueta('Etiqueta 2')),
      etiqueta3: recortar(etiquetas[2], 12, ctxEtiqueta('Etiqueta 3')),
      icono: '',
      colorFondo: colorHex(b.H_COLOR),
      colorTexto: '',
      pedirPrecio: '',
    }

    // Grupo en la pantalla 000 (F o M con texto): abre el nivel posicion+1, como en el TPV nuevo.
    if ((tipoLegacy === 'F' || tipoLegacy === 'M') && nivel === '000') {
      if (etiquetas.every((e) => e === '')) {
        motivo('Boton de grupo sin texto: el grupo necesita texto para crearse', `valor2 ${b.H_VALOR2}`)
        continue
      }
      filas.push({ ...comun, tipo: 'grupo', articulo: '', texto: '' })
      continue
    }
    if (tipoLegacy !== 'C' || valor === '') {
      motivo(`Boton de tipo ${tipoLegacy || 'sin tipo'} no convertido`, `Etiquetas: ${etiquetas.filter(Boolean).join(' / ') || '-'}; valor ${valor || '-'}; valor2 ${b.H_VALOR2}`)
      continue
    }
    if (nivel === '000') { motivo('Un articulo no puede estar en el nivel 000 (solo grupos)', `articulo ${valor}`); continue }
    if (!codigosArticulo.has(claveCodigo(valor))) { motivo('El articulo del boton no esta en la importacion de articulos', `articulo ${valor}`); continue }

    filas.push({ ...comun, tipo: 'articulo', articulo: valor, texto: '' })
  }
  return filas
}

function mapearPuestos(o) {
  const tiendas = new Set(o.empresas.map((e) => limpiar(e.Codigo)))
  // Tienda real de cada puesto: la que figura en sus ventas (EmpresaArqueo trae valores que no existen).
  const tiendaPorVentas = new Map()
  for (const v of o.ventas_puesto) {
    const puesto = limpiar(v.Puesto)
    const actual = tiendaPorVentas.get(puesto)
    if (!actual || v.Documentos > actual.docs) tiendaPorVentas.set(puesto, { tienda: limpiar(v.Empresa), docs: v.Documentos })
  }
  const filas = []
  for (const p of o.puestos) {
    const codigo = limpiar(p.Puesto)
    const nombre = limpiar(p.Descripcion)
    const arqueo = limpiar(p.EmpresaArqueo)
    const porVentas = tiendaPorVentas.get(codigo)
    let tienda = ''
    if (porVentas && tiendas.has(porVentas.tienda)) {
      tienda = porVentas.tienda
      if (arqueo !== tienda) {
        anotar('Revisar', 'Puestos de trabajo', codigo, nombre, 'La tienda se toma de sus ventas (EmpresaArqueo no coincide)', `EmpresaArqueo en Paichi: ${arqueo}; ventas en la tienda ${tienda}`)
      }
    } else if (tiendas.has(arqueo)) {
      tienda = arqueo
    } else {
      anotar('Excluido', 'Puestos de trabajo', codigo, nombre, 'Sin ventas y con una tienda inexistente', `EmpresaArqueo en Paichi: ${arqueo}`)
      continue
    }
    const tarifa = Number(p.Tarifa)
    filas.push({
      codigo,
      descripcion: limpiar(nombre),
      tiendaCodigo: tienda,
      trabajadorCodigo: '',
      nivelBar: limpiar(p.NivelBar), // teclado tactil del puesto (en Paichi, el nivel de barra = codigo del teclado)
      usuarioCodigo: '',
      tarifa: tarifa >= 1 && tarifa <= 9 ? String(tarifa) : '',
      cajon: siNo(p.Cajon),
      copiasTicket: enteroPositivo(p.CopiasTicket),
      impresoraTickets: limpiar(p.ImpresoraTickets),
      ultSesion: enteroPositivo(p.UltSesion),
    })
  }
  return filas
}

function mapearContadores(o) {
  return o.empresas.map((e) => ({
    codigo: limpiar(e.Codigo),
    ultAlbaranVen: enteroPositivo(e.UltAlbaranVen),
    ultFactura: enteroPositivo(e.UltFactura),
    ultFacturaDiferida: enteroPositivo(e.UltFacturaDiferida),
    ultAbono: enteroPositivo(e.UltAbono),
    ultAbonoDiferido: enteroPositivo(e.UltAbonoDiferido),
    ultTicket: enteroPositivo(e.UltTicket),
    ultPedidoCli: enteroPositivo(e.UltPedidoCli),
    ultPreFactura: enteroPositivo(e.UltPreFactura),
    ultPedidoCom: enteroPositivo(e.UltPedidoCom),
    ultAlbaranCom: enteroPositivo(e.UltAlbaranCom),
    ultAlbaranDevCom: enteroPositivo(e.UltAlbaranDevCom),
    ultAlbaranTra: enteroPositivo(e.UltAlbaranTra),
    ultEnvio: enteroPositivo(e.UltEnvio),
    ultCliente: enteroPositivo(e.UltCliente),
    ultProveedor: enteroPositivo(e.UltProveedor),
    ultEan: enteroPositivo(e.UltEan),
    ultOrdenFabricacion: enteroPositivo(e.UltOrdenFabricacion),
  }))
}

function mapearClientes(o) {
  const formasPago = new Map(o.formaspago.map((f) => [limpiar(f.Codigo).toUpperCase(), limpiar(f.Codigo)]))
  const ventas = new Map(o.ventas_cliente.map((v) => [limpiar(v.Cliente), v.Documentos]))

  const candidatos = []
  const codigosVistos = new Map()
  for (const c of o.clientes) {
    const codigo = limpiar(c.Codigo)
    const nombre = limpiar(c.RazonSocial)
    const nifOriginal = limpiar(c.NIF)
    let nif = normalizarNif(c.NIF)
    // El cliente generico del TPV no tiene NIF en Paichi, pero el TPV y la contabilidad lo necesitan y el
    // importador exige NIF: entra con un NIF provisional que se ve a simple vista.
    if (nif === '' && codigo === CLIENTE_GENERICO && c.Baja !== true && nombre !== '') {
      nif = NIF_PROVISIONAL_GENERICO
      anotar('Revisar', 'Clientes', codigo, nombre, `Cliente generico sin NIF: entra con el NIF provisional ${NIF_PROVISIONAL_GENERICO} (el importador exige NIF)`)
    }
    const conVentas = ventas.get(codigo) ?? 0
    const detalleVentas = conVentas > 0 ? `Tiene ${conVentas} documentos de venta en Paichi` : ''

    if (c.Baja === true) {
      anotar('Excluido', 'Clientes', codigo, nombre, 'Cliente dado de baja')
    } else if (nombre === '') {
      anotar('Excluido', 'Clientes', codigo, '', 'Sin nombre', detalleVentas)
    } else if (nif === '') {
      anotar('Excluido', 'Clientes', codigo, nombre, 'Sin NIF (obligatorio en Descartes)', detalleVentas)
    } else if (nif.length > 16) {
      anotar('Excluido', 'Clientes', codigo, nombre, 'NIF de mas de 16 caracteres', `NIF: ${nifOriginal}`)
    } else if (codigo.length > 9) {
      anotar('Excluido', 'Clientes', codigo, nombre, 'Codigo de mas de 9 caracteres')
    } else if (!formasPago.has(limpiar(c.FormaPago).toUpperCase())) {
      anotar('Excluido', 'Clientes', codigo, nombre, 'Forma de pago inexistente', `Forma de pago: ${limpiar(c.FormaPago)}`)
    } else {
      const k = claveCodigo(codigo)
      if (codigosVistos.has(k)) {
        anotar('Excluido', 'Clientes', codigo, nombre, 'Codigo repetido (sin ceros a la izquierda)', `Igual que ${codigosVistos.get(k)}`)
        continue
      }
      codigosVistos.set(k, codigo)
      candidatos.push({ origen: c, codigo, nombre, nif, ventas: conVentas, tarjeta: limpiar(c.TarjetaFidelizacion) !== '' })
    }
  }

  // NIF repetido (la gestion no lo admite): se conserva el cliente generico, o el que mas ventas tiene,
  // o el que tiene tarjeta, o el de menor codigo; los demas quedan en el informe.
  const porNif = new Map()
  for (const c of candidatos) {
    if (!porNif.has(c.nif)) porNif.set(c.nif, [])
    porNif.get(c.nif).push(c)
  }
  const conserva = (a, b) => {
    if ((a.codigo === CLIENTE_GENERICO) !== (b.codigo === CLIENTE_GENERICO)) return a.codigo === CLIENTE_GENERICO ? -1 : 1
    if (a.ventas !== b.ventas) return b.ventas - a.ventas
    if (a.tarjeta !== b.tarjeta) return a.tarjeta ? -1 : 1
    return a.codigo.localeCompare(b.codigo, 'es', { numeric: true })
  }
  const elegidos = new Set()
  for (const grupo of porNif.values()) {
    grupo.sort(conserva)
    elegidos.add(grupo[0])
    for (const otro of grupo.slice(1)) {
      anotar('Excluido', 'Clientes', otro.codigo, otro.nombre, 'NIF repetido', `NIF: ${otro.nif}; se conserva el cliente ${grupo[0].codigo} (${grupo[0].nombre})${otro.ventas ? `; este tiene ${otro.ventas} documentos de venta` : ''}`)
    }
  }

  const filas = []
  for (const c of candidatos) {
    if (!elegidos.has(c)) continue
    const r = c.origen
    const ctx = (campo) => ({ hoja: 'Clientes', codigo: c.codigo, nombre: c.nombre, campo })
    const pais = normalizarPais(r.Pais)
    const tarjeta = recortar(limpiar(r.TarjetaFidelizacion), 20, ctx('Tarjeta fidelizacion'))
    let altaFidelizacion = ''
    if (tarjeta !== '') {
      const m = limpiar(r.FechaAltaFidelizacion).match(/^(\d{4})-(\d{2})-(\d{2})$/)
      altaFidelizacion = m ? `${m[3]}/${m[2]}/${m[1]}` : '01/01/1995'
    }
    let cp = limpiar(r.CodigoPostal)
    if (/^\d{1,4}$/.test(cp) && (pais === 'España' || pais === '')) {
      cp = cp.padStart(5, '0')
      contadores.cpRellenados++
    }
    filas.push({
      codigo: c.codigo,
      nombre: recortar(c.nombre, 50, ctx('Razon social')),
      nif: c.nif,
      formaPago: formasPago.get(limpiar(r.FormaPago).toUpperCase()),
      personaContacto: recortar(limpiar(r.PersonaContacto), 50, ctx('Persona de contacto')),
      direccion: recortar(limpiar(r.Direccion), 50, ctx('Direccion')),
      poblacion: recortar(limpiar(r.Poblacion), 50, ctx('Poblacion')),
      codigoPostal: recortar(cp, 8, ctx('Codigo postal')),
      provincia: recortar(limpiar(r.Provincia), 50, ctx('Provincia')),
      pais: recortar(pais, 50, ctx('Pais')),
      telefono1: recortar(limpiar(r.Telefono1), 15, ctx('Telefono')),
      telefono2: recortar(limpiar(r.Telefono2), 15, ctx('Telefono 2')),
      email: recortar(limpiar(r.Email), 100, ctx('Email')),
      tarjetaFidelizacion: tarjeta,
      fechaAltaFidelizacion: altaFidelizacion,
      observaciones: recortar(limpiar(r.Observaciones), 500, ctx('Observaciones')),
    })
  }
  if (!filas.some((f) => f.codigo === CLIENTE_GENERICO) && o.clientes.some((c) => limpiar(c.Codigo) === CLIENTE_GENERICO)) {
    anotar('Revisar', 'Clientes', CLIENTE_GENERICO, '', 'El cliente generico del TPV no ha entrado en el Excel: revisar')
  }
  return filas
}

// ---------------------------------------------------------------- Escritura del Excel
const cabeceraConMarca = (col) => (col.obligatoria ? `${col.cabecera} *` : col.cabecera)
const anchoColumna = (col) => Math.max(12, Math.min(Math.max(col.cabecera.length + 4, Math.min(col.max ?? 18, 40)), 45))
/** Celda de texto de las hojas de maestros: vacio = celda sin escribir. */
const celdaTexto = (valor) => (valor === undefined || valor === null || valor === '' ? null : String(valor))

function escribirInstrucciones(libro, def, hojasMaestros) {
  const filas = [
    [],
    ...def.instrucciones.map((t) => [t]),
    [],
    ['Columnas de cada hoja de maestros: Hoja', 'Columna', 'Obligatoria', 'Ejemplo', 'Ayuda'],
  ]
  for (const hoja of hojasMaestros) {
    for (const col of hoja.columnas) {
      filas.push([
        hoja.hoja,
        col.cabecera,
        col.obligatoria ? 'Sí' : col.clave === hoja.claveCodigo && hoja.codigoAutomatico ? 'Si no hay numeración automática' : 'No',
        celdaTexto(col.ejemplo),
        col.ayuda,
      ])
    }
  }
  libro.hoja('Instrucciones', ['Importación de datos — Descartes'], filas, { anchos: [40, 24, 22, 28, 70], congelarCabecera: false })
}

function escribirMaestro(libro, hoja, filas) {
  libro.hoja(
    hoja.hoja,
    hoja.columnas.map((col) => ({ texto: cabeceraConMarca(col), obligatoria: col.obligatoria })),
    filas.map((f) => hoja.columnas.map((col) => celdaTexto(f[col.clave]))),
    { anchos: hoja.columnas.map(anchoColumna) }
  )
}

// ---------------------------------------------------------------- Hojas de tablas completas (datos historicos)
/** Valor TSV (ya desescapado) -> celda del Excel segun el tipo de la columna destino. Null = celda vacia (NULL). */
function celdaHistorica(valor, d, ctx) {
  if (valor === null) return null
  const t = d.tipo
  if (TIPOS_NUMERICOS.has(t)) {
    const v = valor.trim()
    if (v === '') return null
    if (!NUMERO.test(v)) {
      ctx.avisos.add(`${d.nombre}: valor numerico no valido "${v}"`)
      return null
    }
    const n = Number(v)
    if (!Number.isFinite(n)) return null
    // Enteros que no caben en un numero de Excel sin perder cifras: se escriben como texto.
    return Number.isInteger(n) && !Number.isSafeInteger(n) ? v : n
  }
  if (TIPOS_BINARIOS.has(t)) {
    if (valor.startsWith('0x')) return valor
    if (valor === '') return MARCA_VACIO
    ctx.avisos.add(`${d.nombre}: valor binario que no es hexadecimal`)
    return null
  }
  if (TIPOS_FECHA.has(t)) return valor.trim() === '' ? null : valor
  let v = valor
  if (d.largo && [...v].length > d.largo) {
    v = [...v].slice(0, d.largo).join('')
    ctx.truncados++
    ctx.ejemplos.set(d.nombre, (ctx.ejemplos.get(d.nombre) ?? 0) + 1)
  }
  if (v.length > MAX_CHARS_CELDA) {
    v = v.slice(0, MAX_CHARS_CELDA)
    ctx.truncadosCelda++
  }
  // Un texto vacio o solo de espacios se distingue de NULL con la marca ''.
  return v.trim() === '' ? MARCA_VACIO : v
}

/** Escribe cada tabla exportada como una o varias hojas (maximo CELDAS_POR_HOJA celdas por hoja). */
function escribirHistorico(libro, def, esquemaDestino, reglas) {
  const entidades = def.orden.map((e) => def.hojas[e]).filter((h) => h.modo === 'tabla')
  const configuradas = new Set(entidades.map((h) => h.tabla))
  const exportadas = tablasExportadas().map((x) => x.t)
  const sinHoja = exportadas.filter((t) => !configuradas.has(t))
  if (sinHoja.length > 0) throw new Error(`Tablas exportadas que no estan en Config/importacion-tablas.php: ${sinHoja.join(', ')}`)

  const resumen = []
  for (const hoja of entidades) {
    const tabla = hoja.tabla
    if (!exportadas.includes(tabla)) {
      anotar('Revisar', tabla, '', '', 'Tabla sin exportar: no hay hoja en el Excel', 'Ejecute "npm run exportar-tablas"')
      continue
    }
    const prep = prepararTabla(tabla, esquemaDestino)
    const cols = prep.usadas
    const claves = new Set(prep.pk.map((c) => c.toLowerCase()))
    const cabecera = cols.map((c) => ({ texto: claves.has(c.nombre.toLowerCase()) ? `${c.nombre} *` : c.nombre, obligatoria: claves.has(c.nombre.toLowerCase()) }))
    const anchos = cols.map((c) => Math.max(10, Math.min(c.nombre.length + 4, 30)))
    const filasPorHoja = Math.max(FILAS_MIN_POR_HOJA, Math.min(FILAS_MAX_POR_HOJA, Math.floor(CELDAS_POR_HOJA / cols.length)))

    const ctx = { truncados: 0, truncadosCelda: 0, ejemplos: new Map(), avisos: new Set(), reasignados: 0, huerfanos: new Map() }
    const clienteDestino = crearReasignador(reglas, ctx)
    const posCliente = cols.findIndex((d) => d.nombre === 'Cliente')
    // Si la clave primaria tiene texto, MySQL no distingue acentos (N = Ñ): las filas que chocan se omiten y se informan.
    const posPk = prep.pk.map((k) => cols.findIndex((d) => d.nombre.toLowerCase() === k.toLowerCase()))
    const clavesVistas = posPk.some((i) => i >= 0 && TIPOS_TEXTO.has(cols[i].tipo)) ? new Set() : null
    const colisiones = []
    const convertidas = (function* () {
      for (const valores of filasTabla(tabla, prep.indices)) {
        if (posCliente >= 0 && valores[posCliente] !== null) valores[posCliente] = clienteDestino(valores[posCliente])
        if (clavesVistas) {
          const k = posPk.map((i) => (i >= 0 ? sinAcentos(String(valores[i] ?? '')).toLowerCase().replace(/\s+$/, '') : '')).join('\x1f')
          if (clavesVistas.has(k)) {
            colisiones.push(posPk.map((i) => valores[i]).join(' / '))
            continue
          }
          clavesVistas.add(k)
        }
        yield cols.map((d, i) => celdaHistorica(valores[i], d, ctx))
      }
    })()

    let filas = 0
    let hojas = 0
    for (;;) {
      const primera = convertidas.next()
      if (primera.done && hojas > 0) break
      hojas++
      const trozo = (function* () {
        if (primera.done) return
        yield primera.value
        for (let i = 1; i < filasPorHoja; i++) {
          const x = convertidas.next()
          if (x.done) return
          yield x.value
        }
      })()
      filas += libro.hoja(hojas === 1 ? tabla : `${tabla} ${hojas}`, cabecera, trozo, { anchos })
      if (primera.done) break
    }
    resumen.push({ tabla, filas, hojas, columnas: cols.length })

    if (colisiones.length > 0) {
      anotar('Excluido', tabla, '', '', `${colisiones.length} filas omitidas: su clave solo se diferencia de otra fila por acentos o Ñ (MySQL las trata como iguales)`, colisiones.slice(0, 30).join(' ; '))
    }
    if (ctx.truncados > 0) {
      anotar('Ajustado', tabla, '', '', `${ctx.truncados} textos recortados al tamano de la columna del destino`, [...ctx.ejemplos].map(([c, n]) => `${c} (${n})`).join(', '))
    }
    if (ctx.truncadosCelda > 0) anotar('Ajustado', tabla, '', '', `${ctx.truncadosCelda} textos recortados al maximo de una celda de Excel`)
    if (ctx.reasignados > 0) anotar('Aviso', tabla, '', '', `${ctx.reasignados} documentos con cliente reasignado (cliente repetido o sin NIF)`, `Pasan al cliente que si entra o al generico ${CLIENTE_GENERICO}`)
    if (ctx.huerfanos.size > 0) {
      const lista = [...ctx.huerfanos].slice(0, 30).map(([c, n]) => `${c || '(vacio)'} (${n})`).join(' ')
      anotar('Revisar', tabla, '', '', `${ctx.huerfanos.size} codigos de cliente que no existen en el nuevo programa (se dejan tal cual)`, lista)
    }
    for (const a of ctx.avisos) anotar('Aviso', tabla, '', '', a)
    if (prep.noUsadas.length > 0) anotar('Aviso', tabla, '', '', `Columnas de Paichi que no existen en Descartes 2.0 (no se migran): ${prep.noUsadas.join(', ')}`)
  }
  return resumen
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
  const nombres = [
    'impuestos', 'formaspago', 'almacenes', 'empresas', 'vendedores', 'puestos', 'ventas_puesto', 'macrofamilias',
    'familias', 'subfamilias', 'agrupaciones', 'proveedores', 'articulos', 'clientes', 'ventas_cliente',
    'defplus', 'defplusc',
  ]
  const origen = {}
  for (const n of nombres) {
    if (!fs.existsSync(path.join(AQUI, 'datos', `${n}.json`))) throw new Error(`Falta datos\\${n}.json: ejecute antes "npm run exportar".`)
    origen[n] = leer(n)
  }

  const { macros, familias, subfamilias } = mapearJerarquia(origen)
  const proveedores = mapearProveedores(origen)
  completarProveedoresSinFicha(origen, proveedores)
  const articulos = mapearArticulos(origen, proveedores)
  const codigosArticulo = new Set(articulos.map((a) => claveCodigo(a.codigo)))
  const datos = {
    impuestos: mapearImpuestos(origen),
    'formas-pago': mapearFormasPago(origen),
    almacenes: mapearAlmacenes(origen),
    tiendas: mapearTiendas(origen),
    trabajadores: mapearVendedores(origen),
    macrofamilias: macros,
    familias,
    subfamilias,
    proveedores,
    articulos,
    'teclados-tpv': mapearTeclados(origen, codigosArticulo),
    'puestos-trabajo': mapearPuestos(origen),
    clientes: mapearClientes(origen),
    contadores: mapearContadores(origen),
  }

  const hojasMaestros = def.orden.map((e) => ({ entidad: e, ...def.hojas[e] })).filter((h) => h.modo !== 'tabla')
  const carpeta = carpetaSalida()
  fs.mkdirSync(carpeta, { recursive: true })
  // Libro en streaming: los maestros primero y despues las tablas completas (ventas, stock, barras, Verifactu...).
  const sinHistorico = process.argv.includes('--sin-historico')
  const rutaXlsx = path.join(carpeta, sinHistorico ? 'migracion-paichi-maestros.xlsx' : 'migracion-paichi-relleno.xlsx')
  const rutaInforme = path.join(carpeta, 'paichi-revision.csv')

  const libro = new LibroXlsx(rutaXlsx)
  escribirInstrucciones(libro, def, hojasMaestros)
  for (const h of hojasMaestros) escribirMaestro(libro, h, datos[h.entidad] ?? [])
  let historico = []
  if (!sinHistorico) {
    if (!fs.existsSync(path.join(AQUI, 'datos-sqlserver', '_export.txt'))) {
      throw new Error('Faltan las tablas de ventas (datos-sqlserver\\): ejecute antes "exportar-tablas.ps1" o use --sin-historico.')
    }
    historico = escribirHistorico(libro, def, leerEsquemaDestino(), reglasClientes(informe, origen.clientes))
  }
  await libro.cerrar()
  escribirInforme(rutaInforme)

  const excluidos = (hoja) => informe.filter((i) => i.hoja === hoja && i.tipo === 'Excluido').length
  console.log('Filas generadas (maestros):')
  for (const h of hojasMaestros) console.log(`  ${h.hoja.padEnd(20)} ${String((datos[h.entidad] ?? []).length).padStart(6)}`)
  if (historico.length > 0) {
    console.log('\nFilas generadas (tablas completas):')
    for (const r of historico) console.log(`  ${r.tabla.padEnd(32)} ${String(r.filas).padStart(7)} filas  ${String(r.columnas).padStart(3)} columnas  ${r.hojas} hoja(s)`)
    console.log(`  ${'TOTAL'.padEnd(32)} ${String(historico.reduce((a, r) => a + r.filas, 0)).padStart(7)} filas  ${historico.reduce((a, r) => a + r.hojas, 0)} hojas`)
  }
  console.log('')
  for (const [hoja, total] of [['Proveedores', origen.proveedores.length], ['Articulos', origen.articulos.length], ['Clientes', origen.clientes.length], ['Puestos de trabajo', origen.puestos.length]]) {
    console.log(`${hoja} excluidos: ${excluidos(hoja)} de ${total}`)
  }
  const motivosClientes = new Map()
  for (const i of informe.filter((x) => x.hoja === 'Clientes' && x.tipo === 'Excluido')) motivosClientes.set(i.motivo, (motivosClientes.get(i.motivo) ?? 0) + 1)
  for (const [m, n] of motivosClientes) console.log(`   Clientes - ${m}: ${n}`)
  console.log(`Codigos postales rellenados a 5 digitos: ${contadores.cpRellenados}; paises normalizados: ${contadores.paisesNormalizados}`)
  for (const tipo of ['Revisar', 'Ajustado', 'Aviso']) console.log(`${tipo}: ${informe.filter((i) => i.tipo === tipo).length}`)
  console.log('')
  console.log(`Excel:   ${rutaXlsx}`)
  console.log(`Informe: ${rutaInforme}`)
}

main().catch((e) => {
  console.error('ERROR:', e.message)
  process.exit(1)
})
