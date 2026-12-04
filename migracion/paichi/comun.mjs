// Utilidades compartidas por generar.mjs y verificar.mjs.
import { execFileSync } from 'node:child_process'
import os from 'node:os'
import path from 'node:path'
import { fileURLToPath } from 'node:url'

export const AQUI = path.dirname(fileURLToPath(import.meta.url))
export const CONFIG_PHP = path.resolve(AQUI, '..', '..', 'descartes-api', 'src', 'Config', 'importacion.php')

/** Definicion de hojas y columnas: la misma que usa la plantilla y la validacion de la API. */
export function cargarDefinicion() {
  const php = `echo json_encode(require ${JSON.stringify(CONFIG_PHP.replace(/\\/g, '/'))}, JSON_UNESCAPED_UNICODE);`
  const salida = execFileSync('php', ['-r', php], { encoding: 'utf8', maxBuffer: 10 * 1024 * 1024 })
  return JSON.parse(salida)
}

/** Carpeta de salida: --salida=<carpeta> o Descargas del usuario. */
export function carpetaSalida() {
  const arg = process.argv.find((a) => a.startsWith('--salida='))
  return arg ? path.resolve(arg.slice('--salida='.length)) : path.join(os.homedir(), 'Downloads')
}

/** Igual que la gestion: sin tildes, sin asterisco, minusculas. */
export function normalizarCabecera(texto) {
  return String(texto)
    .normalize('NFD')
    .replace(/[\u0300-\u036f]/g, '')
    .replace(/[*]/g, '')
    .replace(/\s+/g, ' ')
    .trim()
    .toLowerCase()
}

/** Igual que la API: sin ceros a la izquierda si es numerico, minusculas si no. */
export function normalizarCodigo(codigo) {
  const c = String(codigo ?? '').trim()
  if (c !== '' && /^\d+$/.test(c)) {
    const sin = c.replace(/^0+/, '')
    return sin === '' ? '0' : sin
  }
  return c.toLowerCase()
}
