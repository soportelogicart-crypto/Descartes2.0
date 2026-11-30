import type {
  ImportacionColumna,
  ImportacionDefinicion,
  ImportacionEntidad,
  ImportacionFila,
  ImportacionHoja,
  ImportacionMensaje,
} from '@/api/importacion'
import { markRaw } from 'vue'
import { LibroXlsxLector } from '@/utils/xlsxHojas'

/** Filas con formato texto ya preparadas en la plantilla (los códigos conservan los ceros). */
const FILAS_PREFORMATEADAS = 500

const COLOR_OBLIGATORIA = '#FDE68A'
const COLOR_OPCIONAL = '#E2E8F0'

/** Quita tildes, asterisco y mayúsculas para comparar cabeceras ("Razón social *" = "razon social"). */
export function normalizarCabecera(texto: string): string {
  return texto
    .normalize('NFD')
    .replace(/[\u0300-\u036f]/g, '')
    .replace(/[*]/g, '')
    .replace(/\s+/g, ' ')
    .trim()
    .toLowerCase()
}

/** Igual que en la API: sin espacios, sin ceros a la izquierda si es numérico, sin mayúsculas. */
export function normalizarCodigo(codigo: string): string {
  const c = codigo.trim()
  if (c !== '' && /^\d+$/.test(c)) {
    const sin = c.replace(/^0+/, '')
    return sin === '' ? '0' : sin
  }
  return c.toLowerCase()
}

function textoCelda(valor: unknown): string {
  if (valor === null || valor === undefined) return ''
  if (valor instanceof Date) {
    const y = valor.getFullYear()
    const m = String(valor.getMonth() + 1).padStart(2, '0')
    const d = String(valor.getDate()).padStart(2, '0')
    return `${y}-${m}-${d}`
  }
  return String(valor).trim()
}

function cabeceraConMarca(col: ImportacionColumna): string {
  return col.obligatoria ? `${col.cabecera} *` : col.cabecera
}

function anchoColumna(col: ImportacionColumna): number {
  const base = Math.max(col.cabecera.length + 4, Math.min(col.max ?? 18, 40))
  return Math.max(12, Math.min(base, 45))
}

/**
 * 'nueva': solo los maestros (empresa que empieza de cero). 'migracion': ademas las tablas completas
 * (ventas, stock, codigos de barras...) para quien viene de otro programa con su base de datos.
 */
export type TipoPlantilla = 'nueva' | 'migracion'

/** Libro .xlsx vacío: hoja "Instrucciones" y una hoja por entidad con las cabeceras. */
export async function generarPlantillaXlsx(definicion: ImportacionDefinicion, tipo: TipoPlantilla = 'nueva'): Promise<Blob> {
  const { default: writeExcelFile } = await import('write-excel-file/universal')
  const def = {
    ...definicion,
    hojas: definicion.hojas.filter((h) => tipo === 'migracion' || h.enPlantilla !== false),
  }

  const negrita = { fontWeight: 'bold' } as const

  const instrucciones: unknown[][] = [
    [{ value: 'Importación de datos — Descartes', ...negrita }],
    [],
    ...def.instrucciones.map((t) => [t]),
    [],
    [{ value: 'Columnas de cada hoja', ...negrita }],
    [
      { value: 'Hoja', ...negrita, backgroundColor: COLOR_OPCIONAL },
      { value: 'Columna', ...negrita, backgroundColor: COLOR_OPCIONAL },
      { value: 'Obligatoria', ...negrita, backgroundColor: COLOR_OPCIONAL },
      { value: 'Ejemplo', ...negrita, backgroundColor: COLOR_OPCIONAL },
      { value: 'Ayuda', ...negrita, backgroundColor: COLOR_OPCIONAL },
    ],
  ]
  for (const hoja of def.hojas) {
    // Las tablas completas tienen decenas de columnas: en Instrucciones basta con una linea.
    if (hoja.modo === 'tabla') {
      instrucciones.push([
        hoja.hoja,
        'Todas las columnas de la tabla',
        'Según la clave',
        '',
        'Las cabeceras de la hoja son las columnas de la base de datos (* = clave primaria). Una fila = una fila de la tabla.',
      ])
      continue
    }
    for (const col of hoja.columnas) {
      instrucciones.push([
        hoja.hoja,
        col.cabecera,
        col.obligatoria ? 'Sí' : col.clave === hoja.claveCodigo && hoja.codigoAutomatico ? 'Si no hay numeración automática' : 'No',
        { value: col.ejemplo, type: String, format: '@' },
        col.ayuda,
      ])
    }
  }

  const hojas: unknown[] = [
    {
      sheet: 'Instrucciones',
      data: instrucciones,
      columns: [{ width: 16 }, { width: 24 }, { width: 22 }, { width: 28 }, { width: 70 }],
    },
  ]

  for (const hoja of def.hojas) {
    const cabecera = hoja.columnas.map((col) => ({
      value: cabeceraConMarca(col),
      fontWeight: 'bold',
      backgroundColor: col.obligatoria ? COLOR_OBLIGATORIA : COLOR_OPCIONAL,
    }))
    const data: unknown[][] = [cabecera]
    // Hojas de tablas: solo cabeceras (son para volcar datos, no para rellenar a mano en la plantilla).
    if (hoja.modo !== 'tabla') {
      const vacia = hoja.columnas.map(() => ({ value: '', type: String, format: '@' }))
      for (let i = 0; i < FILAS_PREFORMATEADAS; i++) data.push(vacia)
    }
    hojas.push({
      sheet: hoja.hoja,
      data,
      columns: hoja.columnas.map((c) => ({ width: anchoColumna(c) })),
      stickyRowsCount: 1,
    })
  }

  // eslint-disable-next-line @typescript-eslint/no-explicit-any
  return (writeExcelFile as any)(hojas).toBlob() as Promise<Blob>
}

export interface HojaLeida {
  entidad: ImportacionEntidad
  hoja: string
  filas: ImportacionFila[]
}

/** Tabla completa (ventas, stock...) que trae el archivo: se lee hoja a hoja al simular/importar, no de golpe. */
export interface HojaTabla {
  entidad: ImportacionEntidad
  hoja: string
  /** Hojas del Excel que forman la tabla, en orden ("Tabla", "Tabla 2"...). */
  hojasExcel: string[]
}

export interface LecturaLibro {
  /** Hojas de maestros y contadores, leidas enteras (son pocas filas). */
  hojas: HojaLeida[]
  tablas: HojaTabla[]
  /** Acceso al libro para leer las tablas por trozos. */
  lector: LibroXlsxLector
  /** Problemas del archivo en sí (hoja o columna obligatoria que falta, cabeceras desconocidas). */
  avisos: string[]
}

/** Hojas del Excel de una tabla grande: "Tabla", "Tabla 2", "Tabla 3"... mientras existan. */
function hojasExcelDeTabla(lector: LibroXlsxLector, nombre: string): string[] {
  const hojas: string[] = []
  for (let n = 1; ; n++) {
    const real = lector.buscarHoja(n === 1 ? nombre : `${nombre} ${n}`)
    if (!real) break
    hojas.push(real)
  }
  return hojas
}

/**
 * Lee el libro .xlsx y lo traduce a filas por entidad (claves de campo de la API).
 * Solo carga entera la hoja de maestros; las tablas completas se leen luego con `leerFilasTabla`.
 */
export async function leerLibroXlsx(archivo: File, def: ImportacionDefinicion): Promise<LecturaLibro> {
  const buffer = await archivo.arrayBuffer()
  // markRaw: el libro es un Uint8Array de cientos de MB; Vue no debe envolverlo en un proxy reactivo.
  const lector = markRaw(new LibroXlsxLector(buffer))

  const avisos: string[] = []
  const hojas: HojaLeida[] = []
  const tablas: HojaTabla[] = []

  const algunaHoja = def.hojas.some((h) => lector.buscarHoja(h.hoja) !== null)
  if (!algunaHoja) {
    avisos.push(
      'El archivo no tiene ninguna de las hojas esperadas (' +
        def.hojas
          .filter((h) => h.enPlantilla !== false)
          .map((h) => h.hoja)
          .join(', ') +
        '). Use la plantilla descargada.'
    )
  }

  for (const hoja of def.hojas) {
    if (hoja.modo === 'tabla') {
      const hojasExcel = hojasExcelDeTabla(lector, hoja.hoja)
      if (hojasExcel.length > 0) tablas.push({ entidad: hoja.entidad, hoja: hoja.hoja, hojasExcel })
      continue
    }
    const real = lector.buscarHoja(hoja.hoja)
    if (!real) continue
    const lectura = leerHoja(hoja, await lector.leerHoja(real), avisos)
    if (lectura) hojas.push(lectura)
  }

  return { hojas, tablas, lector, avisos }
}

function textoCeldaTabla(valor: unknown): string {
  if (valor instanceof Date) {
    const p = (n: number) => String(n).padStart(2, '0')
    return `${valor.getFullYear()}-${p(valor.getMonth() + 1)}-${p(valor.getDate())} ${p(valor.getHours())}:${p(valor.getMinutes())}:${p(valor.getSeconds())}`
  }
  return textoCelda(valor)
}

export interface FilasTabla {
  /** Columnas de la hoja que existen en la tabla (claves de la API). */
  columnas: string[]
  filas: ImportacionFila[]
  /** Cabeceras que no existen en la tabla (no se importan). */
  desconocidas: string[]
}

/**
 * Lee una hoja de tabla completa. Las celdas vacias se envian como '' (NULL en la base de datos) y el texto "''" es
 * una cadena vacia de verdad. `fila` es el numero de fila del Excel.
 */
export async function leerFilasTabla(lector: LibroXlsxLector, hojaExcel: string, def: ImportacionHoja): Promise<FilasTabla> {
  const data = await lector.leerHoja(hojaExcel)
  if (data.length === 0) return { columnas: [], filas: [], desconocidas: [] }

  const porCabecera = new Map(def.columnas.map((c) => [normalizarCabecera(c.cabecera), c.clave]))
  const cabeceras = (data[0] ?? []).map((c) => textoCelda(c))
  const claves: (string | null)[] = cabeceras.map((c) => porCabecera.get(normalizarCabecera(c)) ?? null)
  const desconocidas = cabeceras.filter((c, i) => c !== '' && claves[i] === null)
  const columnas = claves.filter((c): c is string => c !== null)

  const filas: ImportacionFila[] = []
  for (let i = 1; i < data.length; i++) {
    const fila = data[i] ?? []
    const datos: Record<string, unknown> = {}
    let alguno = false
    claves.forEach((clave, j) => {
      if (clave === null) return
      const t = textoCeldaTabla(fila[j])
      datos[clave] = t
      if (t !== '') alguno = true
    })
    if (alguno) filas.push({ fila: i + 1, datos })
  }
  return { columnas, filas, desconocidas }
}

function leerHoja(hoja: ImportacionHoja, data: unknown[][], avisos: string[]): HojaLeida | null {
  if (data.length === 0) return null

  const cabeceras = (data[0] ?? []).map((c) => normalizarCabecera(textoCelda(c)))
  const indicePorClave = new Map<string, number>()
  for (const col of hoja.columnas) {
    const idx = cabeceras.indexOf(normalizarCabecera(col.cabecera))
    if (idx >= 0) indicePorClave.set(col.clave, idx)
  }

  const conocidas = new Set(hoja.columnas.map((c) => normalizarCabecera(c.cabecera)))
  const desconocidas = (data[0] ?? [])
    .map((c) => textoCelda(c))
    .filter((t) => t !== '' && !conocidas.has(normalizarCabecera(t)))
  if (desconocidas.length > 0) {
    avisos.push(`Hoja ${hoja.hoja}: columnas que no se importan (no reconocidas): ${desconocidas.join(', ')}.`)
  }

  const filas: ImportacionFila[] = []
  for (let i = 1; i < data.length; i++) {
    const fila = data[i] ?? []
    const datos: Record<string, unknown> = {}
    let alguno = false
    for (const [clave, idx] of indicePorClave) {
      const t = textoCelda(fila[idx])
      if (t !== '') {
        datos[clave] = t
        alguno = true
      }
    }
    if (alguno) filas.push({ fila: i + 1, datos })
  }

  if (filas.length > 0) {
    const faltan = hoja.columnas.filter((c) => c.obligatoria && !indicePorClave.has(c.clave))
    if (faltan.length > 0) {
      avisos.push(
        `Hoja ${hoja.hoja}: falta la columna obligatoria ${faltan.map((c) => `"${c.cabecera}"`).join(', ')}. ` +
          'Las filas darán error hasta que la añada.'
      )
    }
  }

  return { entidad: hoja.entidad, hoja: hoja.hoja, filas }
}

/** Descarga un Blob como archivo (Chrome, Edge y Electron). */
export function descargarBlob(nombre: string, blob: Blob): void {
  const url = URL.createObjectURL(blob)
  const a = document.createElement('a')
  a.href = url
  a.download = nombre
  a.rel = 'noopener'
  document.body.appendChild(a)
  a.click()
  a.remove()
  window.setTimeout(() => URL.revokeObjectURL(url), 2000)
}

/** Líneas CSV (separador ;) del informe de errores. */
export function lineasInformeErrores(errores: ImportacionMensaje[], avisos: ImportacionMensaje[]): string[] {
  const esc = (v: string | number) => {
    const s = String(v)
    return /[;"\n\r]/.test(s) ? `"${s.replace(/"/g, '""')}"` : s
  }
  const lineas = ['Tipo;Hoja;Fila;Campo;Mensaje']
  for (const e of errores) lineas.push(['Error', e.hoja, e.fila, e.campo, e.mensaje].map(esc).join(';'))
  for (const a of avisos) lineas.push(['Aviso', a.hoja, a.fila, a.campo, a.mensaje].map(esc).join(';'))
  return lineas
}
