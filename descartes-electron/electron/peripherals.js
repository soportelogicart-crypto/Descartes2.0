/**
 * Drivers / stubs de periféricos.
 * Tickets: ESC/POS RAW (Epson TM TICKETU/TICKETW, datatype RAW).
 * A4/etiquetas: GDI vía webContents.print.
 */

const { app, BrowserWindow, nativeImage, shell } = require('electron')
const { execFile } = require('child_process')
const { promisify } = require('util')
const { buildTicketBuffer, buildLogoEscPos, escOpenDrawer } = require('./escpos-encode')
const { isWindows, printRawWindows, precalentarRawPrinter, cerrarRawPrinter } = require('./raw-print-win')
const paymentTerminal = require('./payment-terminal')
const visorCliente = require('./visor-cliente')

const execFileAsync = promisify(execFile)

/** Tope de espera de `webContents.print`: sin él, un driver mudo cuelga la app. */
const PRINT_TIMEOUT_MS = 30000

/** Impresoras a las que ya se aplicó direct/BIDI en esta sesión de Electron. */
const impresorasTicketListas = new Set()

/** La enumeración de Windows es lenta si hay impresoras de red: se reutiliza unos segundos. */
const LISTA_IMPRESORAS_MS = 10000
let listaImpresorasCache = null

/**
 * Cambia atributos de una impresora con printui.dll.
 *
 * `windowsVerbatimArguments` es imprescindible: sin él Node envuelve el argumento en comillas y
 * escapa las del nombre de la impresora (`/n \"EPSON TM\"`), rundll32 no lo entiende y Windows
 * muestra el cuadro «Problema al iniciar printui.dll… No se puede encontrar el módulo
 * especificado», que además bloquea hasta que alguien pulsa Aceptar.
 */
async function printUiAtributos(printerName, atributos) {
  const nombre = String(printerName || '').trim()
  // Un nombre vacío o con comillas no se puede pasar a rundll32 sin romper la línea de comandos.
  if (!nombre || nombre.includes('"')) return
  try {
    await execFileAsync(
      'rundll32.exe',
      [`printui.dll,PrintUIEntry /Xs /n "${nombre}" attributes ${atributos}`],
      { windowsHide: true, timeout: 10000, windowsVerbatimArguments: true }
    )
  } catch {
    /* ignore */
  }
}

/** El monitor Epson ESDPRT retiene trabajos si BIDI espera estado y la cola está NotAvailable. */
async function disablePrinterBidi(printerName) {
  await printUiAtributos(printerName, '-enablebidi')
}

/** Evita que el spooler deje el ticket en «Printing, Retained» sin enviarlo al USB. */
async function enableDirectPrint(printerName) {
  await printUiAtributos(printerName, '+direct')
}

/** Una vez por impresora y sesión: el ticket no debe esperar a rundll32 en cada venta. */
async function prepararImpresoraTicket(printerName) {
  if (impresorasTicketListas.has(printerName)) return
  await Promise.all([disablePrinterBidi(printerName), enableDirectPrint(printerName)])
  impresorasTicketListas.add(printerName)
}

/**
 * Impresoras del sistema Windows/macOS/Linux detectadas por Electron.
 * Indices 1-based como en legacy (npresor).
 */
async function listPrinters() {
  if (listaImpresorasCache && Date.now() - listaImpresorasCache.en < LISTA_IMPRESORAS_MS) {
    return listaImpresorasCache.valor
  }
  const valor = await consultarImpresoras()
  if (valor.ok && Array.isArray(valor.printers) && valor.printers.length) {
    listaImpresorasCache = { en: Date.now(), valor }
  }
  return valor
}

async function consultarImpresoras() {
  let win = BrowserWindow.getFocusedWindow() || BrowserWindow.getAllWindows()[0]
  let tempWin = null

  // El agente HTTP puede llamarse sin ventana enfocada: crear una oculta solo para enumerar.
  if (!win) {
    try {
      tempWin = new BrowserWindow({
        show: false,
        width: 100,
        height: 100,
        webPreferences: { sandbox: true },
      })
      win = tempWin
    } catch (err) {
      return {
        ok: false,
        stub: false,
        printers: [],
        message: 'No hay ventana Electron para enumerar impresoras',
      }
    }
  }

  try {
    const raw = await win.webContents.getPrintersAsync()
    const printers = (Array.isArray(raw) ? raw : [])
      .map((p, i) => {
        const name = String((p && (p.name || p.displayName)) || '').trim()
        return {
          id: i + 1,
          name,
          displayName: String((p && (p.displayName || p.name)) || name).trim(),
          description: String((p && p.description) || '').trim(),
          isDefault: !!(p && p.isDefault),
          status: p && p.status != null ? p.status : null,
        }
      })
      .filter((p) => p.name !== '')

    return {
      ok: true,
      stub: false,
      printers,
      message: printers.length ? `${printers.length} impresora(s) detectada(s)` : 'No se detectaron impresoras',
    }
  } catch (err) {
    console.error('[peripherals] listPrinters', err)
    return {
      ok: false,
      stub: false,
      printers: [],
      message: String(err && err.message ? err.message : err),
    }
  } finally {
    if (tempWin && !tempWin.isDestroyed()) {
      try {
        tempWin.destroy()
      } catch {
        /* ignore */
      }
    }
  }
}

/**
 * @param {object} payload
 * @param {Array<{id:number,name:string,displayName?:string,isDefault?:boolean}>} printers
 * @returns {{ name: string } | { error: string }}
 */
function resolvePrinterName(payload, printers) {
  const byName = String(
    (payload && (payload.impresora || payload.printerName || payload.deviceName)) || ''
  ).trim()

  const matchName = (wanted) => {
    const w = wanted.toLowerCase()
    const exact = printers.find(
      (p) => p.name.toLowerCase() === w || String(p.displayName || '').toLowerCase() === w
    )
    if (exact) return exact.name
    // Prefijo / contiene (nombres cortados en BD legacy nvarchar(8))
    const partial = printers.find((p) => {
      const n = p.name.toLowerCase()
      const d = String(p.displayName || '').toLowerCase()
      return n.includes(w) || d.includes(w) || (w.length >= 3 && (n.startsWith(w) || w.startsWith(n.slice(0, 8))))
    })
    return partial ? partial.name : null
  }

  if (byName) {
    const matched = matchName(byName)
    if (matched) return { name: matched }
    const disponibles = printers
      .slice(0, 8)
      .map((p) => p.displayName || p.name)
      .join(', ')
    return {
      error:
        `La impresora «${byName}» no existe en Windows (error típico si el puesto tiene el nombre lógico legacy «TICKETS»). ` +
        `En Puestos → Datos Generales → Tickets (impresora Windows) elija una impresora real (p. ej. TICKETW / TICKETU). Disponibles: ${disponibles || '(ninguna)'}`,
    }
  }

  const byId = payload && payload.impresoraId != null ? Number(payload.impresoraId) : NaN
  if (Number.isFinite(byId) && byId > 0) {
    const found = printers.find((p) => p.id === byId)
    if (found) return { name: found.name }
  }

  const def = printers.find((p) => p.isDefault)
  if (def) return { name: def.name }
  if (printers[0]) return { name: printers[0].name }
  return { error: 'No hay impresoras detectadas' }
}

/** Impresoras que no son hardware: no sirven para tickets RAW. */
function esImpresoraVirtual(nombre) {
  return /pdf|onenote|xps|fax|send to/i.test(String(nombre || ''))
}

/**
 * Impresora de red ESC/POS (Epson TM con tarjeta de red, puerto RAW 9100) indicada como
 * «tcp://192.168.1.113:9100», «tcp://192.168.1.113» o «192.168.1.113[:9100]». No necesita driver
 * ni estar dada de alta en Windows.
 * @returns {{ host: string, port: number } | null}
 */
function parseDireccionRed(nombre) {
  const t = String(nombre || '').trim()
  const m =
    /^(?:tcp|raw|red|ip):\/\/([a-z0-9._-]+)(?::(\d{1,5}))?\/?$/i.exec(t) ||
    /^(\d{1,3}(?:\.\d{1,3}){3})(?::(\d{1,5}))?$/.exec(t)
  if (!m) return null
  const port = m[2] ? Number(m[2]) : 9100
  if (!(port > 0 && port < 65536)) return null
  return { host: m[1], port }
}

/** Envía los bytes ESC/POS por TCP y espera a que la impresora cierre/acepte la conexión. */
function enviarPorRed({ host, port }, buffer, timeoutMs = 6000) {
  const net = require('net')
  return new Promise((resolve) => {
    let terminado = false
    const fin = (res) => {
      if (terminado) return
      terminado = true
      try {
        socket.destroy()
      } catch {
        /* ignore */
      }
      resolve(res)
    }
    const destino = `${host}:${port}`
    const socket = net.createConnection({ host, port })
    socket.setTimeout(timeoutMs)
    socket.on('connect', () => {
      // end() vacía el buffer antes de cerrar: el ticket completo llega a la impresora.
      socket.end(buffer, () => {})
    })
    socket.on('close', (hadError) => {
      if (!hadError) fin({ ok: true, message: `Enviado a la impresora de red ${destino}` })
    })
    socket.on('timeout', () =>
      fin({
        ok: false,
        message: `La impresora de red ${destino} no responde. Compruebe que está encendida y en la misma red.`,
      })
    )
    socket.on('error', (err) =>
      fin({
        ok: false,
        message:
          `No se pudo conectar con la impresora de red ${destino}` +
          (err && err.code ? ` (${err.code})` : '') +
          '. Compruebe la IP, que esté encendida y que ningún otro equipo la esté usando.',
      })
    )
  })
}

const ESC_HTML = { '&': '&amp;', '<': '&lt;', '>': '&gt;' }

/**
 * Texto de ticket (con las marcas @@GRANDE@@, @@DOBLE@@, @@BARRAS@@) → HTML de 80 mm para el PDF.
 * @returns {{ html: string, altoMm: number }}
 */
function ticketTextoAHtml(texto, ancho) {
  const columnas = Math.max(24, Math.min(64, Number(ancho) || 64))
  // Contenido de 72 mm (272 px): la fuente se ajusta para que quepan todas las columnas.
  const px = Math.max(7, Math.min(12, Math.floor(272 / (columnas * 0.6))))
  const esc = (s) => String(s).replace(/[&<>]/g, (c) => ESC_HTML[c])
  let altoPx = 0
  const filas = String(texto)
    .replace(/\r\n/g, '\n')
    .replace(/\r/g, '\n')
    .replace(/@@EMBLEMA@@\n?/g, '')
    .split('\n')
    .map((linea) => {
      if (linea.startsWith('@@BARRAS@@')) {
        altoPx += px * 3.2
        return `<div class="b">||||| ${esc(linea.slice(10).trim())} |||||</div>`
      }
      if (linea.startsWith('@@DOBLE@@')) {
        altoPx += px * 2.6
        return `<div class="l d"><span>${esc(linea.slice(9))}</span></div>`
      }
      if (linea.startsWith('@@GRANDE@@')) {
        altoPx += px * 1.7
        return `<div class="l g">${esc(linea.slice(10))}</div>`
      }
      altoPx += px * 1.25
      return `<div class="l">${esc(linea)}</div>`
    })
  const altoMm = Math.max(60, Math.ceil(((altoPx + 56) * 25.4) / 96))
  const html =
    '<!doctype html><html><head><meta charset="utf-8"><style>' +
    `@page{size:80mm ${altoMm}mm;margin:0}` +
    'html,body{margin:0;padding:0;background:#fff;color:#000}' +
    `body{width:80mm;box-sizing:border-box;padding:4mm 4mm 6mm;font-family:"Courier New",Consolas,monospace;font-size:${px}px;line-height:1.25}` +
    '.l{white-space:pre;min-height:1.25em}' +
    // Mismo ancho de columna que el texto normal (si no, la línea se sale del papel); «doble» solo estira en altura.
    '.g{font-weight:700;line-height:1.5}' +
    '.d{font-weight:700;height:2.3em}' +
    '.d span{display:inline-block;transform:scaleY(1.9);transform-origin:0 0}' +
    '.b{text-align:center;margin:1.2em 0;letter-spacing:.05em}' +
    `</style></head><body>${filas.join('')}</body></html>`
  return { html, altoMm }
}

/**
 * «Imprime» el ticket en una impresora virtual: genera un PDF de 80 mm en Documentos\DescartesTickets
 * y lo abre (menos las comandas de cocina, que se guardan sin abrirse).
 */
async function guardarTicketComoPdf({ texto, tipo, ancho, impresora }) {
  const fs = require('fs')
  const path = require('path')
  const { html, altoMm } = ticketTextoAHtml(texto, ancho)
  const pdf = await htmlToPdf({ html, pageWidthMm: 80, pageHeightMm: altoMm })
  if (!pdf.ok || !pdf.pdfBase64) {
    return {
      ok: false,
      stub: false,
      impresora,
      message: `No se pudo generar el PDF del ticket: ${pdf.message || 'error desconocido'}`,
    }
  }
  const tipoSeguro = String(tipo || 'ticket').replace(/[^a-z0-9_-]/gi, '') || 'ticket'
  const d = new Date()
  const p2 = (n) => String(n).padStart(2, '0')
  const marca = `${d.getFullYear()}${p2(d.getMonth() + 1)}${p2(d.getDate())}-${p2(d.getHours())}${p2(d.getMinutes())}${p2(d.getSeconds())}`
  const carpeta = path.join(app.getPath('documents'), 'DescartesTickets')
  fs.mkdirSync(carpeta, { recursive: true })
  let ruta = path.join(carpeta, `Ticket-${marca}-${tipoSeguro}.pdf`)
  for (let n = 2; fs.existsSync(ruta); n += 1) {
    ruta = path.join(carpeta, `Ticket-${marca}-${tipoSeguro}-${n}.pdf`)
  }
  fs.writeFileSync(ruta, Buffer.from(pdf.pdfBase64, 'base64'))
  if (!/^(comanda|mensaje)/i.test(tipoSeguro)) {
    void shell.openPath(ruta)
  }
  return {
    ok: true,
    stub: false,
    impresora,
    archivo: ruta,
    message: `Ticket guardado como PDF (impresora virtual «${impresora}»): ${ruta}`,
  }
}

/** Bytes ESC/POS del ticket (logo opcional + texto con marcas + corte / cajón). */
function construirBufferTicket(payload, texto, emblemaUrl) {
  const parts = []
  if (emblemaUrl) {
    const logo = buildLogoEscPos(emblemaUrl, nativeImage)
    if (logo.length) parts.push(logo)
  }
  parts.push(
    buildTicketBuffer({
      texto,
      tipo: payload && payload.tipo,
      cortar: payload && payload.cortar !== false,
      abrirCajon: !!(payload && payload.abrirCajon),
      ancho: payload && payload.ancho != null ? Number(payload.ancho) : 64,
      feed: payload && payload.feed != null ? Number(payload.feed) : 4,
    })
  )
  return Buffer.concat(parts)
}

/**
 * Ticket ESC/POS RAW. TICKETU/TICKETW (Epson TM Receipt) tienen datatype RAW;
 * un HTML/GDI (EMF) se queda detrás o retenido en ESDPRT.
 */
async function printTicket(payload) {
  let texto = payload && typeof payload.texto === 'string' ? payload.texto : ''
  if (!texto.trim()) {
    return { ok: false, stub: false, message: 'texto es obligatorio' }
  }
  const emblemaUrl =
    payload && typeof payload.emblemaDataUrl === 'string' ? payload.emblemaDataUrl.trim() : ''
  // La marca nunca se imprime como texto: con logo se añade la imagen y sin logo se quita.
  texto = texto.replace(/@@EMBLEMA@@\n?/g, '')

  // Impresora de red (Epson TM con tarjeta de red): ESC/POS directo por TCP, sin driver de Windows.
  const red = parseDireccionRed(payload && (payload.impresora || payload.printerName))
  if (red) {
    const bufferRed = construirBufferTicket(payload, texto, emblemaUrl)
    console.log('[peripherals] printTicket RED', { ...red, bytes: bufferRed.length, tipo: payload && payload.tipo })
    const res = await enviarPorRed(red, bufferRed)
    return { ...res, stub: false, impresora: `${red.host}:${red.port}` }
  }

  if (!isWindows()) {
    return {
      ok: false,
      stub: false,
      message: 'Impresión RAW ESC/POS solo implementada en Windows por ahora',
    }
  }

  const listed = await listPrinters()
  const printers = listed.printers || []
  if (!printers.length) {
    return {
      ok: false,
      stub: false,
      message: listed.message || 'No hay impresoras detectadas en este equipo',
    }
  }

  const resolved = resolvePrinterName(payload || {}, printers)
  if (resolved.error) {
    return { ok: false, stub: false, message: resolved.error }
  }
  const printerName = resolved.name

  // Impresora virtual (PDF, OneNote, fax, XPS): no entiende ESC/POS y guardaría un archivo vacío.
  // Para pruebas se genera un PDF real del ticket.
  if (esImpresoraVirtual(printerName)) {
    return guardarTicketComoPdf({
      texto,
      tipo: payload && payload.tipo,
      ancho: payload && payload.ancho != null ? Number(payload.ancho) : 64,
      impresora: printerName,
    })
  }

  await prepararImpresoraTicket(printerName)

  const buffer = construirBufferTicket(payload, texto, emblemaUrl)

  console.log('[peripherals] printTicket RAW', {
    printerName,
    bytes: buffer.length,
    tipo: payload && payload.tipo,
  })

  const result = await printRawWindows(printerName, buffer)
  if (!result.ok && /1801/.test(result.message || '')) {
    return {
      ok: false,
      stub: false,
      impresora: printerName,
      message:
        `OpenPrinter 1801: nombre de impresora no válido («${printerName}»). ` +
        'En el puesto, campo Tickets, elija el nombre exacto de Windows (TICKETU / TICKETW).',
    }
  }
  if (!result.ok && result.stuck) {
    return {
      ok: false,
      stub: false,
      impresora: printerName,
      message:
        `El ticket sigue en la cola de «${printerName}» sin imprimirse (Windows: ${result.status || '?'}). ` +
        'Abra esa impresora en Windows, cancele todos los documentos, apague y encienda la TM-T88IV ' +
        'y vuelva a probar. El reinicio de la cola ya no hace falta.',
    }
  }
  if (!result.ok) {
    return { ok: false, stub: false, impresora: printerName, message: result.message }
  }

  return {
    ok: true,
    stub: false,
    impresora: printerName,
    message: result.message,
  }
}

async function openCashDrawer(payload = {}) {
  const red = parseDireccionRed(payload && (payload.impresora || payload.printerName))
  if (red) {
    const res = await enviarPorRed(red, escOpenDrawer())
    return {
      ...res,
      stub: false,
      impresora: `${red.host}:${red.port}`,
      message: res.ok ? `Cajón abierto mediante la impresora de red ${red.host}:${red.port}` : res.message,
    }
  }
  if (!isWindows()) {
    return { ok: false, stub: false, message: 'Apertura de cajón solo implementada en Windows' }
  }

  const listed = await listPrinters()
  const printers = listed.printers || []
  if (!printers.length) {
    return {
      ok: false,
      stub: false,
      message: listed.message || 'No hay impresoras detectadas en este equipo',
    }
  }

  const resolved = resolvePrinterName(payload, printers)
  if (resolved.error) {
    return { ok: false, stub: false, message: resolved.error }
  }
  const printerName = resolved.name
  await prepararImpresoraTicket(printerName)

  // Una impresora virtual no tiene cajón: enviarle bytes RAW solo crearía un PDF vacío.
  if (esImpresoraVirtual(printerName)) {
    return {
      ok: true,
      stub: true,
      impresora: printerName,
      message: `«${printerName}» es una impresora virtual: no hay cajón que abrir`,
    }
  }

  const result = await printRawWindows(printerName, escOpenDrawer())
  if (result.stuck) {
    return {
      ok: true,
      stub: false,
      impresora: printerName,
      message: `Orden de apertura enviada a «${printerName}»`,
    }
  }
  return {
    ...result,
    stub: false,
    impresora: printerName,
    message: result.ok ? `Cajón abierto mediante «${printerName}»` : result.message,
  }
}

async function readCashDrawer(payload = {}) {
  console.log('[peripherals] readCashDrawer', payload)
  const formaPago = (payload && payload.formaPago) || 'EU'
  return {
    ok: true,
    stub: true,
    formaPago,
    importe: 0,
    monedas: Array(20).fill(0),
    message:
      'Lectura de cajon no implementada (stub). Conecte driver Cashlogy/PayDesk/OPOS.',
  }
}

async function readScale() {
  console.log('[peripherals] readScale')
  return {
    ok: true,
    stub: true,
    weight: null,
    unit: 'kg',
    message: 'Lectura de balanza no implementada (stub)',
  }
}

/** Visor de cliente por puerto serie (ver visor-cliente.js). payload: { puerto, lineas, limpiar? } */
function displayPrice(payload) {
  return visorCliente.displayPrice(payload)
}

function paymentTerminalStatus(payload = {}) {
  return paymentTerminal.status(payload)
}

function paymentTerminalCharge(payload = {}) {
  return paymentTerminal.charge(payload)
}

function paymentTerminalCancel(payload = {}) {
  return paymentTerminal.cancel(payload)
}

/**
 * Imprime HTML A4 en una impresora concreta (silent si hay deviceName).
 * payload: { html, impresora?, impresoraId?, silent? }
 */
async function printHtml(payload) {
  const landscape = Boolean(payload && payload.landscape)
  return printHtmlSized(payload || {}, {
    widthMm: 210,
    heightMm: 297,
    landscape,
    copies: 1,
    tmpPrefix: 'descartes-a4',
    errorLabel: 'A4',
  })
}

/**
 * Imprime etiqueta HTML con tamaño de página en mm (misma ruta que printHtml).
 * payload: {
 *   html,
 *   impresora?, impresoraId?, silent?,
 *   pageWidthMm|widthMm?, pageHeightMm|heightMm?,
 *   copies?, landscape?
 * }
 */
async function printLabel(payload) {
  const p = payload && typeof payload === 'object' ? payload : {}
  const widthMm = Number(p.pageWidthMm ?? p.widthMm)
  const heightMm = Number(p.pageHeightMm ?? p.heightMm)
  if (!Number.isFinite(widthMm) || widthMm < 5 || !Number.isFinite(heightMm) || heightMm < 5) {
    return {
      ok: false,
      stub: false,
      message: 'pageWidthMm y pageHeightMm son obligatorios (mm, ≥ 5)',
    }
  }
  let copies = Math.trunc(Number(p.copies ?? 1))
  if (!Number.isFinite(copies) || copies < 1) copies = 1
  if (copies > 500) copies = 500

  return printHtmlSized(p, {
    widthMm,
    heightMm,
    landscape: Boolean(p.landscape),
    copies,
    tmpPrefix: 'descartes-label',
    errorLabel: 'etiqueta',
  })
}

/**
 * Núcleo compartido: HTML → BrowserWindow → webContents.print con pageSize en micrones.
 * @param {object} payload
 * @param {{ widthMm: number, heightMm: number, landscape: boolean, copies: number, tmpPrefix: string, errorLabel: string }} opts
 */
async function printHtmlSized(payload, opts) {
  const fs = require('fs')
  const os = require('os')
  const path = require('path')
  const { BrowserWindow: BW } = require('electron')

  const html = payload && typeof payload.html === 'string' ? payload.html : ''
  if (!html.trim()) {
    return { ok: false, stub: false, message: 'html es obligatorio' }
  }

  const listed = await listPrinters()
  const printers = listed.printers || []
  const resolved = resolvePrinterName(payload || {}, printers)
  if (resolved.error) {
    return { ok: false, stub: false, message: resolved.error }
  }

  // 0x80 = PRINTER_STATUS_OFFLINE. Windows acepta el trabajo y lo deja en cola sin papel.
  const elegida = printers.find((p) => p.name === resolved.name)
  const status = elegida && elegida.status != null ? Number(elegida.status) : 0
  if (opts.errorLabel === 'etiqueta' && (status & 0x80) !== 0) {
    return {
      ok: false,
      stub: false,
      impresora: resolved.name,
      message:
        `«${resolved.name}» está desconectada. Enciéndala o compruebe la red. No se ha enviado la etiqueta.`,
    }
  }

  const silent = payload && Object.prototype.hasOwnProperty.call(payload, 'silent')
    ? Boolean(payload.silent)
    : true

  // Electron pageSize: micrones (1 mm = 1000 micrones).
  const pageSize = {
    width: Math.round(opts.widthMm * 1000),
    height: Math.round(opts.heightMm * 1000),
  }

  const pxPerMm = 96 / 25.4
  const winW = Math.max(80, Math.round(opts.widthMm * pxPerMm))
  const winH = Math.max(80, Math.round(opts.heightMm * pxPerMm))

  const tmpPath = path.join(
    os.tmpdir(),
    `${opts.tmpPrefix}-${Date.now()}-${Math.random().toString(36).slice(2, 8)}.html`
  )
  fs.writeFileSync(tmpPath, html, 'utf8')

  // Sin silent, Chromium abre su diálogo dentro de la ventana: si está oculta
  // no se ve y la llamada nunca vuelve. Y si el driver no responde, tampoco.
  const printOnce = (win, useSilent) =>
    new Promise((resolvePrint) => {
      let atendido = false
      const terminar = (res) => {
        if (atendido) return
        atendido = true
        resolvePrint(res)
      }
      const temporizador = setTimeout(() => {
        terminar({
          success: false,
          failureReason: useSilent
            ? `«${resolved.name}» no respondió en ${PRINT_TIMEOUT_MS / 1000} s (¿apagada o sin conexión?)`
            : 'El diálogo de impresión no se completó',
        })
      }, PRINT_TIMEOUT_MS)

      if (!useSilent && !win.isDestroyed()) {
        win.show()
        win.focus()
      }

      win.webContents.print(
        {
          silent: useSilent,
          printBackground: true,
          deviceName: resolved.name,
          pageSize,
          landscape: opts.landscape,
          copies: opts.copies,
          scaleFactor: 100,
          margins: {
            marginType: 'custom',
            top: 0,
            bottom: 0,
            left: 0,
            right: 0,
          },
        },
        (success, failureReason) => {
          clearTimeout(temporizador)
          terminar({ success: !!success, failureReason: failureReason || '' })
        }
      )
    })

  try {
    const win = new BW({
      show: false,
      width: winW,
      height: winH,
      webPreferences: { sandbox: true, offscreen: false },
    })

    try {
      await win.loadFile(tmpPath)
      await win.webContents.executeJavaScript(
        `Promise.resolve(document.fonts ? document.fonts.ready : null).then(function () {
          var b = document.body;
          return b ? { w: b.scrollWidth, h: b.scrollHeight } : { w: 0, h: 0 };
        })`
      )
      await new Promise((r) => setTimeout(r, 350))

      let result = await printOnce(win, silent)
      if (!result.success && silent) {
        result = await printOnce(win, false)
      }

      if (!result.success) {
        return {
          ok: false,
          stub: false,
          impresora: resolved.name,
          pageWidthMm: opts.widthMm,
          pageHeightMm: opts.heightMm,
          copies: opts.copies,
          message: result.failureReason || `Error al imprimir ${opts.errorLabel}`,
        }
      }
      return {
        ok: true,
        stub: false,
        impresora: resolved.name,
        pageWidthMm: opts.widthMm,
        pageHeightMm: opts.heightMm,
        copies: opts.copies,
        message:
          opts.copies > 1
            ? `Enviado a ${resolved.name} (${opts.copies} copias, ${opts.widthMm}×${opts.heightMm} mm)`
            : `Enviado a ${resolved.name} (${opts.widthMm}×${opts.heightMm} mm)`,
      }
    } finally {
      try {
        if (!win.isDestroyed()) win.destroy()
      } catch {
        /* ignore */
      }
    }
  } catch (err) {
    return {
      ok: false,
      stub: false,
      message: String(err && err.message ? err.message : err),
    }
  } finally {
    try {
      fs.unlinkSync(tmpPath)
    } catch {
      /* ignore */
    }
  }
}

/**
 * HTML A4 → PDF en base64, con el mismo aspecto que la impresión.
 * @param {{ html?: string, landscape?: boolean, pageWidthMm?: number, pageHeightMm?: number }} payload
 */
async function htmlToPdf(payload) {
  const fs = require('fs')
  const os = require('os')
  const path = require('path')
  const { BrowserWindow: BW } = require('electron')

  const html = payload && typeof payload.html === 'string' ? payload.html : ''
  if (!html.trim()) {
    return { ok: false, message: 'html es obligatorio' }
  }
  const landscape = Boolean(payload && payload.landscape)
  const anchoCustom = Number(payload && payload.pageWidthMm)
  const altoCustom = Number(payload && payload.pageHeightMm)
  const paginaCustom = anchoCustom > 0 && altoCustom > 0
  const widthMm = paginaCustom ? anchoCustom : landscape ? 297 : 210
  const heightMm = paginaCustom ? altoCustom : landscape ? 210 : 297
  const pxPerMm = 96 / 25.4
  const tmpPath = path.join(
    os.tmpdir(),
    `descartes-pdf-${Date.now()}-${Math.random().toString(36).slice(2, 8)}.html`
  )
  fs.writeFileSync(tmpPath, html, 'utf8')

  let win = null
  try {
    win = new BW({
      show: false,
      width: Math.round(widthMm * pxPerMm),
      height: Math.round(heightMm * pxPerMm),
      webPreferences: { sandbox: true, offscreen: false },
    })
    await win.loadFile(tmpPath)
    await win.webContents.executeJavaScript(
      'Promise.resolve(document.fonts ? document.fonts.ready : null).then(function () { return true })'
    )
    await new Promise((r) => setTimeout(r, 350))
    const buffer = await win.webContents.printToPDF({
      pageSize: paginaCustom
        ? { width: Math.round(widthMm * 1000), height: Math.round(heightMm * 1000) }
        : 'A4',
      landscape: paginaCustom ? false : landscape,
      printBackground: true,
      margins: { top: 0, bottom: 0, left: 0, right: 0 },
    })
    return { ok: true, pdfBase64: Buffer.from(buffer).toString('base64') }
  } catch (err) {
    return { ok: false, message: String(err && err.message ? err.message : err) }
  } finally {
    try {
      if (win && !win.isDestroyed()) win.destroy()
    } catch {
      /* ignore */
    }
    try {
      fs.unlinkSync(tmpPath)
    } catch {
      /* ignore */
    }
  }
}

function precalentarImpresionTicket() {
  if (!isWindows()) return
  precalentarRawPrinter().catch((err) => {
    console.error('[peripherals] precalentar ticket', err)
  })
}

function cerrarImpresionTicket() {
  cerrarRawPrinter()
}

module.exports = {
  listPrinters,
  precalentarImpresionTicket,
  cerrarImpresionTicket,
  printTicket,
  printHtml,
  htmlToPdf,
  printLabel,
  openCashDrawer,
  readCashDrawer,
  readScale,
  displayPrice,
  paymentTerminalStatus,
  paymentTerminalCharge,
  paymentTerminalCancel,
}
