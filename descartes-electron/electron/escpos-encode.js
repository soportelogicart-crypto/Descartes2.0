/**
 * Codifica texto de ticket a bytes ESC/POS (Epson-compatible).
 * Sin dependencias npm nativas.
 */

'use strict'

/** Inicializa impresora + code page PC437 (Europa/USA básico). */
function escInit() {
  return Buffer.from([
    0x1b, 0x40, // ESC @ init
    0x1b, 0x74, 0x00, // ESC t 0 — PC437
    0x1b, 0x4d, 0x01, // ESC M 1 — Font B (más estrecha: caben las 4 columnas)
    0x1d, 0x21, 0x00, // GS ! 0 — tamaño normal
    0x1b, 0x61, 0x00, // ESC a 0 — align left
  ])
}

function escAlign(mode) {
  // 0 left, 1 center, 2 right
  const m = mode === 'center' ? 1 : mode === 'right' ? 2 : 0
  return Buffer.from([0x1b, 0x61, m])
}

function escBold(on) {
  return Buffer.from([0x1b, 0x45, on ? 1 : 0])
}

function escCut() {
  // GS V 66 0 — partial cut with feed
  return Buffer.from([0x1d, 0x56, 0x42, 0x00])
}

function escFeed(lines) {
  const n = Math.max(0, Math.min(20, Number(lines) || 3))
  return Buffer.from([0x1b, 0x64, n]) // ESC d n
}

/**
 * Pulso encolado (ESC p), no en tiempo real: se ejecuta cuando la impresora
 * llega a este punto, después del texto. 200 ms; el de 50 ms no movió el cajón.
 * Los dos pines: el cajón solo está cableado a uno.
 */
function escOpenDrawer() {
  return Buffer.from([
    0x1b, 0x70, 0x00, 0x64, 0xfa,
    0x1b, 0x70, 0x01, 0x64, 0xfa,
  ])
}

/**
 * Convierte texto UTF-8 a bytes “seguros” para térmica (ASCII + sustituciones).
 * Las térmicas legacy suelen ir en CP437/850; evitamos caracteres rotos.
 */
function toPrinterBytes(text) {
  const map = {
    Á: 'A',
    À: 'A',
    Ä: 'A',
    É: 'E',
    È: 'E',
    Í: 'I',
    Ì: 'I',
    Ó: 'O',
    Ò: 'O',
    Ö: 'O',
    Ú: 'U',
    Ù: 'U',
    Ü: 'U',
    Ñ: 'N',
    Ç: 'C',
    á: 'a',
    à: 'a',
    ä: 'a',
    é: 'e',
    è: 'e',
    í: 'i',
    ì: 'i',
    ó: 'o',
    ò: 'o',
    ö: 'o',
    ú: 'u',
    ù: 'u',
    ü: 'u',
    ñ: 'n',
    ç: 'c',
    'º': 'o',
    'ª': 'a',
    '€': 'EUR',
    '·': '-',
    '—': '-',
    '–': '-',
    '“': '"',
    '”': '"',
    '‘': "'",
    '’': "'",
  }
  let s = String(text ?? '')
  for (const [k, v] of Object.entries(map)) {
    s = s.split(k).join(v)
  }
  // Solo bytes 32-126 + CR/LF/TAB
  const out = []
  for (let i = 0; i < s.length; i++) {
    const c = s.charCodeAt(i)
    if (c === 10 || c === 13 || c === 9) {
      out.push(c)
    } else if (c >= 32 && c <= 126) {
      out.push(c)
    } else {
      out.push(63) // ?
    }
  }
  return Buffer.from(out)
}

/** Prefijos de línea que genera el frontend (ticket-texto.ts). */
const MARCA_GRANDE = '@@GRANDE@@'
const MARCA_DOBLE = '@@DOBLE@@'
const MARCA_BARRAS = '@@BARRAS@@'

function escFontB() {
  return Buffer.from([0x1b, 0x4d, 0x01, 0x1d, 0x21, 0x00, 0x1b, 0x45, 0x00])
}

/** Font A en negrita; `doble` duplica solo el alto (el ancho sigue en 48 columnas). */
function escFontGrande(doble) {
  return Buffer.from([0x1b, 0x4d, 0x00, 0x1d, 0x21, doble ? 0x01 : 0x00, 0x1b, 0x45, 0x01])
}

/**
 * GS1-128 / Code 128 centrado con el texto debajo.
 * Solo dígitos en número par → juego C (más corto); si no, juego B.
 */
function escCode128(data) {
  const limpio = String(data ?? '').replace(/\*/g, '').trim()
  if (!limpio) return Buffer.alloc(0)
  let cuerpo
  if (/^\d+$/.test(limpio) && limpio.length % 2 === 0) {
    const pares = []
    for (let i = 0; i < limpio.length; i += 2) pares.push(Number(limpio.slice(i, i + 2)))
    cuerpo = Buffer.concat([Buffer.from('{C', 'ascii'), Buffer.from(pares)])
  } else {
    cuerpo = Buffer.concat([Buffer.from('{B', 'ascii'), toPrinterBytes(limpio)])
  }
  if (cuerpo.length > 255) return toPrinterBytes(limpio + '\n')
  return Buffer.concat([
    escAlign('center'),
    Buffer.from([0x1d, 0x68, 80]), // GS h — alto en puntos
    Buffer.from([0x1d, 0x77, 2]), // GS w — ancho de módulo
    Buffer.from([0x1d, 0x48, 2]), // GS H — texto legible debajo
    Buffer.from([0x1d, 0x66, 0]), // GS f — fuente A del texto legible
    Buffer.from([0x1d, 0x6b, 73, cuerpo.length]), // GS k m=73 (Code 128)
    cuerpo,
    Buffer.from('\n'),
    escAlign('left'),
  ])
}

/**
 * Margen izquierdo de los tiquetes de venta y de cocina, en columnas de letra B (≈ 5 mm).
 * Se consigue con espacios delante de cada línea: el texto que llega ya viene calculado para
 * `ancho - margen` columnas, así que ninguna línea se sale del papel.
 */
const MARGEN_COLUMNAS = 4
const MARGEN_POR_TIPO = { ticket: MARGEN_COLUMNAS, comanda: MARGEN_COLUMNAS, mensaje: MARGEN_COLUMNAS }

/** @param {number} anchoTotal columnas del papel (64 en Font B) */
function pushLineaTexto(parts, line, anchoTotal, margen = 0) {
  const pre = ' '.repeat(margen)
  const w = Math.max(1, anchoTotal - margen)
  let l = line
  while (l.length > w) {
    parts.push(toPrinterBytes(pre + l.slice(0, w) + '\n'))
    l = l.slice(w)
  }
  parts.push(toPrinterBytes(pre + l + '\n'))
}

/**
 * @param {object} opts
 * @param {string} opts.texto
 * @param {boolean} [opts.cortar]
 * @param {boolean} [opts.abrirCajon]
 * @param {number} [opts.feed]
 * @param {number} [opts.ancho] caracteres por línea (default 64, Font B en 80 mm)
 * @param {string} [opts.tipo] tipo de trabajo; ticket, comanda y mensaje llevan margen izquierdo
 */
function buildTicketBuffer(opts = {}) {
  const texto = String(opts.texto ?? '')
  const ancho = Math.max(24, Math.min(64, Number(opts.ancho) || 64))
  const parts = [escInit()]

  // Margen izquierdo según el tipo de trabajo (tiquet de venta, comanda, mensaje de mesa).
  const margen = MARGEN_POR_TIPO[String(opts.tipo || '')] || 0
  const margenGrande = Math.round((margen * 48) / 64)

  const lines = texto.replace(/\r\n/g, '\n').replace(/\r/g, '\n').split('\n')
  // Font A tiene 48 columnas en 80 mm (también a doble alto); Font B, 64.
  const anchoGrande = Math.round((ancho * 48) / 64)
  for (const line of lines) {
    if (line.startsWith(MARCA_BARRAS)) {
      parts.push(escCode128(line.slice(MARCA_BARRAS.length)))
    } else if (line.startsWith(MARCA_DOBLE)) {
      parts.push(escFontGrande(true))
      pushLineaTexto(parts, line.slice(MARCA_DOBLE.length), anchoGrande, margenGrande)
      parts.push(escFontB())
    } else if (line.startsWith(MARCA_GRANDE)) {
      parts.push(escFontGrande(false))
      pushLineaTexto(parts, line.slice(MARCA_GRANDE.length), anchoGrande, margenGrande)
      parts.push(escFontB())
    } else {
      pushLineaTexto(parts, line, ancho, margen)
    }
  }

  parts.push(escFeed(opts.feed != null ? opts.feed : 4))
  if (opts.cortar !== false) {
    parts.push(escCut())
  }
  if (opts.abrirCajon) {
    parts.push(escOpenDrawer())
  }

  return Buffer.concat(parts)
}

/**
 * Logo centrado (PNG/JPEG data URL) como raster ESC/POS.
 * @param {string} dataUrl
 * @param {typeof import('electron').nativeImage} nativeImage
 */
function buildLogoEscPos(dataUrl, nativeImage) {
  if (!dataUrl || !nativeImage) return Buffer.alloc(0)
  try {
    const img = nativeImage.createFromDataURL(String(dataUrl))
    if (!img.isEmpty()) {
      const maxW = 320
      const size = img.getSize()
      if (size.width < 8 || size.height < 8) return Buffer.alloc(0)
      const nw = Math.min(maxW, size.width)
      const nh = Math.max(1, Math.round((size.height * nw) / size.width))
      const resized = img.resize({ width: nw, height: nh, quality: 'good' })
      const bmp = resized.toBitmap()
      const bytesPerRow = Math.ceil(nw / 8)
      const raster = Buffer.alloc(bytesPerRow * nh)
      for (let y = 0; y < nh; y++) {
        for (let x = 0; x < nw; x++) {
          const i = (y * nw + x) * 4
          // Los píxeles transparentes del PNG no se imprimen (si no, salen como fondo negro).
          if (bmp[i + 3] < 128) continue
          const lum = (bmp[i + 2] + bmp[i + 1] + bmp[i]) / 3
          if (lum < 210) {
            raster[y * bytesPerRow + Math.floor(x / 8)] |= 0x80 >> (x % 8)
          }
        }
      }
      const header = Buffer.from([
        0x1d, 0x76, 0x30, 0x00,
        bytesPerRow & 0xff,
        (bytesPerRow >> 8) & 0xff,
        nh & 0xff,
        (nh >> 8) & 0xff,
      ])
      return Buffer.concat([escAlign('center'), header, raster, escAlign('left'), Buffer.from('\n')])
    }
  } catch {
    /* sin logo */
  }
  return Buffer.alloc(0)
}

module.exports = {
  buildTicketBuffer,
  buildLogoEscPos,
  escInit,
  escCut,
  escOpenDrawer,
  escFeed,
  escAlign,
  escBold,
  toPrinterBytes,
}
