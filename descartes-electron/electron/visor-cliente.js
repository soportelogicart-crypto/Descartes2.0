/**
 * Visor de cliente (display de 2 líneas) por puerto serie.
 *
 * El puerto (COM1…) es el parámetro «Visor cliente» del puesto y llega en el payload.
 * Los parámetros de línea y el protocolo del equipo se leen de `visor.json`
 * (carpeta de config de Electron); sin fichero se usan los valores por defecto.
 *
 * payload: { puerto, lineas: [linea1, linea2], limpiar? }
 * Cada línea es un texto o { izq, der } (texto a la izquierda, importe a la derecha).
 */
const fs = require('fs')
const { execFile } = require('child_process')
const { promisify } = require('util')
const { readVisorConfig } = require('./local-config')

const execFileAsync = promisify(execFile)

/** Un visor sin respuesta no debe bloquear la venta. */
const ESCRITURA_TIMEOUT_MS = 3000

const PROTOCOLOS = ['plano', 'cr', 'cd5220']

/** Valores probados en el visor del TPV (COM1): CD5220 a 9600 8N1. */
const DEFECTO = {
  baudios: 9600,
  bits: 8,
  paridad: 'N',
  paradas: 1,
  columnas: 20,
  protocolo: 'cd5220',
  configurarPuerto: true,
}

/** Puertos ya configurados en esta sesión (clave puerto + parámetros). */
const puertosListos = new Set()
/** Las escrituras se encadenan: a 1200 baudios dos mensajes seguidos se pisarían. */
let cola = Promise.resolve()

function configVisor() {
  let raw = {}
  try {
    raw = readVisorConfig() || {}
  } catch {
    raw = {}
  }
  const entero = (v, def, min, max) => {
    const n = Number(v)
    return Number.isInteger(n) && n >= min && n <= max ? n : def
  }
  const paridad = String(raw.paridad ?? DEFECTO.paridad).trim().toUpperCase().charAt(0)
  const protocolo = String(raw.protocolo ?? DEFECTO.protocolo).trim().toLowerCase()
  return {
    baudios: entero(raw.baudios, DEFECTO.baudios, 300, 115200),
    bits: entero(raw.bits, DEFECTO.bits, 5, 8),
    paridad: ['N', 'E', 'O'].includes(paridad) ? paridad : DEFECTO.paridad,
    paradas: entero(raw.paradas, DEFECTO.paradas, 1, 2),
    columnas: entero(raw.columnas, DEFECTO.columnas, 8, 80),
    protocolo: PROTOCOLOS.includes(protocolo) ? protocolo : DEFECTO.protocolo,
    configurarPuerto: raw.configurarPuerto !== false,
  }
}

function normalizarPuerto(valor) {
  const m = /^COM(\d{1,3})\s*:?$/i.exec(String(valor || '').trim())
  return m ? `COM${Number(m[1])}` : ''
}

/** Display de 7 bits: sin tildes, ñ ni €. */
function aAscii(texto) {
  return String(texto ?? '')
    .replace(/€/g, 'E')
    .normalize('NFD')
    .replace(/[\u0300-\u036f]/g, '')
    .replace(/[^\x20-\x7e]/g, '?')
}

function ajustar(texto, columnas) {
  return aAscii(texto).slice(0, columnas).padEnd(columnas, ' ')
}

/**
 * Una línea es un texto o { izq, der }: el texto a la izquierda y el importe pegado a la derecha.
 * Si no caben, se recorta el de la izquierda y el importe se conserva entero.
 */
function componerLinea(linea, columnas) {
  if (linea && typeof linea === 'object') {
    const der = aAscii(linea.der).slice(0, columnas)
    const izq = aAscii(linea.izq).slice(0, Math.max(0, columnas - der.length - (der ? 1 : 0)))
    return izq.padEnd(columnas - der.length, ' ') + der
  }
  return ajustar(linea, columnas)
}

function construirBuffer(lineas, cfg) {
  const l1 = componerLinea(lineas[0], cfg.columnas)
  const l2 = componerLinea(lineas[1], cfg.columnas)
  const FF = Buffer.from([0x0c])
  if (cfg.protocolo === 'cd5220') {
    // ESC @ reinicia el visor; FF borra; ESC Q A / ESC Q B escriben cada línea.
    return Buffer.concat([
      Buffer.from('\x1b@', 'latin1'),
      FF,
      Buffer.from(`\x1bQA${l1}\r\x1bQB${l2}\r`, 'latin1'),
    ])
  }
  if (cfg.protocolo === 'cr') {
    return Buffer.concat([FF, Buffer.from(`${l1}\r\n${l2}`, 'latin1')])
  }
  // plano: borrar y escribir las dos líneas seguidas (el visor salta de línea al llenar la primera).
  return Buffer.concat([FF, Buffer.from(`${l1}${l2}`, 'latin1')])
}

async function prepararPuerto(puerto, cfg) {
  if (!cfg.configurarPuerto) return
  const clave = `${puerto}|${cfg.baudios}|${cfg.bits}|${cfg.paridad}|${cfg.paradas}`
  if (puertosListos.has(clave)) return
  try {
    await execFileAsync(
      'mode.com',
      [
        puerto,
        `BAUD=${cfg.baudios}`,
        `PARITY=${cfg.paridad}`,
        `DATA=${cfg.bits}`,
        `STOP=${cfg.paradas}`,
        'xon=off',
        'odsr=off',
        'octs=off',
        'dtr=on',
        'rts=on',
      ],
      { windowsHide: true, timeout: 5000 }
    )
    puertosListos.add(clave)
  } catch (e) {
    console.warn('[visor] no se pudo configurar', puerto, e && e.message ? e.message : e)
  }
}

function escribirPuerto(puerto, buffer) {
  return new Promise((resolve, reject) => {
    let terminado = false
    const fin = (err) => {
      if (terminado) return
      terminado = true
      clearTimeout(timer)
      err ? reject(err) : resolve()
    }
    const timer = setTimeout(
      () => fin(new Error(`El visor en ${puerto} no responde`)),
      ESCRITURA_TIMEOUT_MS
    )
    fs.open(`\\\\.\\${puerto}`, 'w', (errOpen, fd) => {
      if (errOpen) return fin(errOpen)
      fs.write(fd, buffer, 0, buffer.length, null, (errWrite) => {
        fs.close(fd, () => fin(errWrite || undefined))
      })
    })
  })
}

async function enviar(payload) {
  const puerto = normalizarPuerto(payload && payload.puerto)
  if (!puerto) {
    return { ok: false, stub: false, message: 'Puerto del visor no válido (use COM1, COM2…)' }
  }
  if (process.platform !== 'win32') {
    return { ok: false, stub: false, message: 'Visor de cliente solo implementado en Windows' }
  }
  const cfg = configVisor()
  const lineas = Array.isArray(payload.lineas) ? payload.lineas : []
  const buffer = construirBuffer(payload.limpiar ? ['', ''] : lineas, cfg)
  await prepararPuerto(puerto, cfg)
  await escribirPuerto(puerto, buffer)
  return { ok: true, stub: false, puerto, message: `Visor actualizado en ${puerto}` }
}

/** Serializa las escrituras y nunca lanza: un fallo del visor no puede romper la venta. */
function displayPrice(payload) {
  const trabajo = cola.then(() =>
    enviar(payload || {}).catch((e) => ({
      ok: false,
      stub: false,
      message: e && e.message ? e.message : String(e),
    }))
  )
  cola = trabajo.then(
    () => undefined,
    () => undefined
  )
  return trabajo
}

module.exports = { displayPrice, construirBuffer, componerLinea, aAscii, ajustar, normalizarPuerto }
