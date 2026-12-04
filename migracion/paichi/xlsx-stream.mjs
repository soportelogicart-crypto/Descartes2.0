// Escritor minimo de .xlsx en streaming (hoja a hoja, fila a fila): la memoria no depende del tamano del libro.
// Pensado para volcados grandes (cientos de miles de filas). Los textos van como cadenas en linea y los numeros
// como numeros; una celda null/undefined no se escribe (celda vacia) y un texto '' se escribe como cadena vacia
// (asi se distingue NULL de '' al importar).
import fs from 'node:fs'
import { Zip, ZipDeflate, strToU8 } from 'fflate'

const XML = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>\n'

/** Letra de columna: 0 -> A, 25 -> Z, 26 -> AA ... */
export function letraColumna(i) {
  let n = i + 1
  let s = ''
  while (n > 0) {
    const r = (n - 1) % 26
    s = String.fromCharCode(65 + r) + s
    n = Math.floor((n - 1) / 26)
  }
  return s
}

/** Escapa un texto para XML; quita los caracteres de control que XML no admite. */
export function escaparXml(texto) {
  return String(texto)
    .replace(/[\u0000-\u0008\u000b\u000c\u000e-\u001f\ufffe\uffff]/g, '')
    .replace(/&/g, '&amp;')
    .replace(/</g, '&lt;')
    .replace(/>/g, '&gt;')
    .replace(/\r/g, '&#13;')
    .replace(/\t/g, '&#9;')
}

function celdaXml(ref, valor, estilo) {
  const s = estilo ? ` s="${estilo}"` : ''
  if (valor === null || valor === undefined) return ''
  if (typeof valor === 'number') {
    if (!Number.isFinite(valor)) return ''
    return `<c r="${ref}"${s}><v>${valor}</v></c>`
  }
  if (typeof valor === 'boolean') return `<c r="${ref}"${s} t="b"><v>${valor ? 1 : 0}</v></c>`
  // Cadena compartida 0 = texto vacio: una celda t="s" con v=0 es un '' distinto de una celda sin escribir (NULL).
  if (valor === '') return `<c r="${ref}"${s} t="s"><v>0</v></c>`
  const t = escaparXml(valor)
  const conservar = /^\s|\s$|\n|&#13;|&#9;/.test(t) ? ' xml:space="preserve"' : ''
  return `<c r="${ref}"${s} t="inlineStr"><is><t${conservar}>${t}</t></is></c>`
}

export class LibroXlsx {
  /** @param {string} ruta */
  constructor(ruta) {
    this.fd = fs.openSync(ruta, 'w')
    this.hojas = []
    this.terminado = new Promise((resolver, rechazar) => {
      this.zip = new Zip((err, chunk, final) => {
        if (err) return rechazar(err)
        fs.writeSync(this.fd, chunk)
        if (final) {
          fs.closeSync(this.fd)
          resolver()
        }
      })
    })
    this.cerrado = false
  }

  #fichero(nombre, nivel = 1) {
    const f = new ZipDeflate(nombre, { level: nivel })
    this.zip.add(f)
    return f
  }

  #texto(nombre, contenido) {
    const f = this.#fichero(nombre, 6)
    f.push(strToU8(contenido), true)
  }

  /**
   * Escribe una hoja. `filas` es un iterable de arrays (una celda por columna). La primera fila es la cabecera
   * (estilo negrita). `anchos` opcional (caracteres por columna).
   */
  hoja(nombre, cabecera, filas, { anchos, congelarCabecera = true } = {}) {
    if (this.cerrado) throw new Error('El libro ya esta cerrado')
    if (nombre.length > 31 || /[\\/?*[\]:]/.test(nombre)) throw new Error(`Nombre de hoja no valido: ${nombre}`)
    const indice = this.hojas.length + 1
    const fichero = this.#fichero(`xl/worksheets/sheet${indice}.xml`)
    let buffer = XML + '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
    if (congelarCabecera) {
      buffer += '<sheetViews><sheetView workbookViewId="0"><pane ySplit="1" topLeftCell="A2" activePane="bottomLeft" state="frozen"/></sheetView></sheetViews>'
    }
    if (anchos) {
      buffer += '<cols>' + anchos.map((w, i) => `<col min="${i + 1}" max="${i + 1}" width="${w}" customWidth="1"/>`).join('') + '</cols>'
    }
    buffer += '<sheetData>'

    let numFila = 0
    const empujar = (final = false) => {
      fichero.push(strToU8(buffer), final)
      buffer = ''
    }
    // `estilo` puede ser un numero (todas las celdas) o un array con el estilo de cada celda.
    const escribirFila = (celdas, estilo) => {
      numFila++
      let fila = `<row r="${numFila}">`
      for (let c = 0; c < celdas.length; c++) {
        fila += celdaXml(letraColumna(c) + numFila, celdas[c], Array.isArray(estilo) ? estilo[c] : estilo)
      }
      buffer += fila + '</row>'
      if (buffer.length > 1_000_000) empujar()
    }

    escribirFila(
      cabecera.map((c) => (typeof c === 'string' ? c : c.texto)),
      cabecera.map((c) => (typeof c !== 'string' && c.obligatoria ? 2 : 1))
    )
    let total = 0
    for (const celdas of filas) {
      escribirFila(celdas, 0)
      total++
    }
    buffer += '</sheetData></worksheet>'
    empujar(true)
    this.hojas.push({ nombre, indice })
    return total
  }

  /** Termina el libro; la promesa se cumple cuando el fichero esta completo en disco. */
  cerrar() {
    if (this.cerrado) return this.terminado
    this.cerrado = true
    this.#texto(
      '[Content_Types].xml',
      XML +
        '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">' +
        '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>' +
        '<Default Extension="xml" ContentType="application/xml"/>' +
        '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>' +
        '<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>' +
        '<Override PartName="/xl/sharedStrings.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sharedStrings+xml"/>' +
        this.hojas.map((h) => `<Override PartName="/xl/worksheets/sheet${h.indice}.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>`).join('') +
        '</Types>'
    )
    this.#texto(
      '_rels/.rels',
      XML +
        '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">' +
        '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>' +
        '</Relationships>'
    )
    this.#texto(
      'xl/workbook.xml',
      XML +
        '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets>' +
        this.hojas.map((h) => `<sheet name="${escaparXml(h.nombre)}" sheetId="${h.indice}" r:id="rId${h.indice}"/>`).join('') +
        '</sheets></workbook>'
    )
    this.#texto(
      'xl/_rels/workbook.xml.rels',
      XML +
        '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">' +
        this.hojas.map((h) => `<Relationship Id="rId${h.indice}" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet${h.indice}.xml"/>`).join('') +
        `<Relationship Id="rId${this.hojas.length + 1}" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>` +
        `<Relationship Id="rId${this.hojas.length + 2}" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/sharedStrings" Target="sharedStrings.xml"/>` +
        '</Relationships>'
    )
    this.#texto(
      'xl/sharedStrings.xml',
      XML + '<sst xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" count="1" uniqueCount="1"><si><t></t></si></sst>'
    )
    // Estilo 0 = normal; 1 = cabecera en negrita con fondo gris; 2 = cabecera obligatoria (fondo amarillo).
    this.#texto(
      'xl/styles.xml',
      XML +
        '<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">' +
        '<fonts count="2"><font><sz val="11"/><name val="Calibri"/></font><font><b/><sz val="11"/><name val="Calibri"/></font></fonts>' +
        '<fills count="4"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill>' +
        '<fill><patternFill patternType="solid"><fgColor rgb="FFE2E8F0"/><bgColor indexed="64"/></patternFill></fill>' +
        '<fill><patternFill patternType="solid"><fgColor rgb="FFFDE68A"/><bgColor indexed="64"/></patternFill></fill></fills>' +
        '<borders count="1"><border><left/><right/><top/><bottom/><diagonal/></border></borders>' +
        '<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>' +
        '<cellXfs count="3"><xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>' +
        '<xf numFmtId="0" fontId="1" fillId="2" borderId="0" xfId="0" applyFont="1" applyFill="1"/>' +
        '<xf numFmtId="0" fontId="1" fillId="3" borderId="0" xfId="0" applyFont="1" applyFill="1"/></cellXfs>' +
        '</styleSheet>'
    )
    this.zip.end()
    return this.terminado
  }
}
