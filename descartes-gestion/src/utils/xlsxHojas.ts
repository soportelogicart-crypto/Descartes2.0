import { strFromU8, unzipSync, zipSync } from 'fflate'

/**
 * Lector de hojas sueltas de un .xlsx grande.
 *
 * `read-excel-file` descomprime todo el libro en memoria para leer cualquier hoja (con un libro de 100 MB y 80 hojas son
 * varios GB y decenas de segundos por hoja). Aqui se extrae del zip solo la hoja pedida (mas el libro, estilos y textos
 * compartidos) y se le pasa al lector un libro de una sola hoja: leer una hoja cuesta lo que pesa esa hoja.
 */

const ENTRADAS_BASE = [
  '[Content_Types].xml',
  '_rels/.rels',
  'xl/workbook.xml',
  'xl/_rels/workbook.xml.rels',
  'xl/styles.xml',
  'xl/sharedStrings.xml',
]

function desescaparXml(t: string): string {
  return t
    .replace(/&lt;/g, '<')
    .replace(/&gt;/g, '>')
    .replace(/&quot;/g, '"')
    .replace(/&apos;/g, "'")
    .replace(/&#(\d+);/g, (_, n: string) => String.fromCodePoint(Number(n)))
    .replace(/&#x([0-9a-f]+);/gi, (_, n: string) => String.fromCodePoint(parseInt(n, 16)))
    .replace(/&amp;/g, '&')
}

function atributo(etiqueta: string, nombre: string): string | null {
  const m = etiqueta.match(new RegExp(`(?:^|\\s)${nombre}="([^"]*)"`))
  return m ? desescaparXml(m[1]) : null
}

function normalizarNombre(t: string): string {
  return t.trim().toLowerCase()
}

export class LibroXlsxLector {
  private readonly datos: Uint8Array
  private readonly rutas = new Map<string, string>() // nombre de hoja -> ruta dentro del zip

  constructor(buffer: ArrayBuffer | Uint8Array) {
    this.datos = buffer instanceof Uint8Array ? buffer : new Uint8Array(buffer)
    const base = unzipSync(this.datos, { filter: (f) => f.name === 'xl/workbook.xml' || f.name === 'xl/_rels/workbook.xml.rels' })
    if (!base['xl/workbook.xml'] || !base['xl/_rels/workbook.xml.rels']) throw new Error('El archivo no es un libro .xlsx valido')

    const destinos = new Map<string, string>()
    for (const m of strFromU8(base['xl/_rels/workbook.xml.rels']).matchAll(/<Relationship\b[^>]*>/g)) {
      const id = atributo(m[0], 'Id')
      const destino = atributo(m[0], 'Target')
      if (id && destino) destinos.set(id, destino.startsWith('/') ? destino.slice(1) : `xl/${destino}`)
    }
    for (const m of strFromU8(base['xl/workbook.xml']).matchAll(/<sheet\b[^>]*>/g)) {
      const nombre = atributo(m[0], 'name')
      const id = atributo(m[0], 'r:id')
      const ruta = id ? destinos.get(id) : undefined
      if (nombre && ruta) this.rutas.set(nombre, ruta)
    }
  }

  nombresHojas(): string[] {
    return [...this.rutas.keys()]
  }

  /** Nombre real de la hoja (sin distinguir mayusculas ni espacios de los extremos) o null. */
  buscarHoja(nombre: string): string | null {
    if (this.rutas.has(nombre)) return nombre
    const buscado = normalizarNombre(nombre)
    for (const n of this.rutas.keys()) if (normalizarNombre(n) === buscado) return n
    return null
  }

  /** Filas de una hoja (primera fila = cabeceras). Lanza si la hoja no existe. */
  async leerHoja(nombre: string): Promise<unknown[][]> {
    const real = this.buscarHoja(nombre)
    const ruta = real ? this.rutas.get(real) : undefined
    if (!real || !ruta) throw new Error(`No existe la hoja "${nombre}"`)

    const necesarias = new Set([...ENTRADAS_BASE, ruta])
    const entradas = unzipSync(this.datos, { filter: (f) => necesarias.has(f.name) })
    if (!entradas[ruta]) throw new Error(`La hoja "${nombre}" esta vacia o danada`)
    // Libro de una sola hoja: sin las demas rutas el lector no necesita nada mas.
    const minimo = zipSync(entradas, { level: 0 })
    const { readSheet } = await import('read-excel-file/universal')
    return (await readSheet(minimo.buffer.slice(minimo.byteOffset, minimo.byteOffset + minimo.byteLength) as ArrayBuffer, real)) as unknown[][]
  }
}
