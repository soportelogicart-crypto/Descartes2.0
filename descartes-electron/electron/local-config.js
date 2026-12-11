/**
 * Config local del PC (equivalente al INI legacy).
 * Ruta: %APPDATA%/descartes-electron/equipo.json  (Windows)
 */
const fs = require('fs')
const path = require('path')
const os = require('os')
const { app, safeStorage } = require('electron')

function configDir() {
  return path.join(app.getPath('userData'), 'config')
}

function equipoPath() {
  return path.join(configDir(), 'equipo.json')
}

function visorPath() {
  return path.join(configDir(), 'visor.json')
}

/**
 * Parámetros opcionales del visor de cliente de este PC (visor.json):
 * { baudios, bits, paridad, paradas, columnas, protocolo: 'plano'|'cr'|'cd5220' }.
 * Sin fichero devuelve {} y el módulo del visor usa sus valores por defecto.
 */
function readVisorConfig() {
  const file = visorPath()
  if (!fs.existsSync(file)) return {}
  try {
    const raw = JSON.parse(fs.readFileSync(file, 'utf8'))
    return raw && typeof raw === 'object' ? raw : {}
  } catch {
    return {}
  }
}

function vinculoPath() {
  return path.join(configDir(), 'instalacion-vinculo.json')
}

function defaultEquipoId() {
  return (os.hostname() || 'EQUIPO').toUpperCase().replace(/[^A-Z0-9._-]/g, '-').slice(0, 50)
}

const DATAFONO_DRIVERS = {
  0: 'BS',
  1: '4B',
  2: 'BSEMV',
  3: 'DRS',
  4: 'CLEARONE',
  6: 'SERMEPA',
}

function normalizeDatafono(value, previous = {}) {
  const data = value && typeof value === 'object' ? value : {}
  const prev = previous && typeof previous === 'object' ? previous : {}
  const centroRaw = Number(data.centro)
  const centro = [0, 1, 2, 3, 4, 6].includes(centroRaw) ? centroRaw : 6
  const tipo = centro === 6 ? 'webservice' : 'dll'
  const claveNueva = String(data.clave || '').trim()
  const clave = claveNueva || String(prev.clave || '').trim()
  // El conector lo manda el protocolo: si viniera uno antiguo del formulario,
  // el cobro iría al driver equivocado.
  const driverAuto = DATAFONO_DRIVERS[centro] || ''
  return {
    activo: !!data.activo,
    proveedor: String(data.proveedor || '').trim().slice(0, 100),
    marca: String(data.marca || '').trim().slice(0, 100),
    modelo: String(data.modelo || '').trim().slice(0, 100),
    driver: String(driverAuto || data.driver || '').trim().toUpperCase().slice(0, 50),
    tipo,
    centro,
    demo: !!data.demo,
    comercio: String(data.comercio || '').trim().slice(0, 50),
    clave: clave.slice(0, 200),
    version: String(data.version || '').trim().slice(0, 20),
    terminal: String(data.terminal || '').trim().slice(0, 100),
    puerto: String(data.puerto || '').trim().slice(0, 120),
    dllPath: String(data.dllPath || '').trim().slice(0, 500),
    timeoutMs: Math.min(Math.max(Number(data.timeoutMs) || 120000, 5000), 300000),
  }
}

function publicarDatafono(data) {
  const n = normalizeDatafono(data)
  return {
    ...n,
    clave: '',
    claveConfigurada: n.clave !== '',
  }
}

function equipoVacio() {
  return {
    equipoId: defaultEquipoId(),
    empresaCodigo: null,
    puestoCodigo: null,
    datafono: normalizeDatafono(),
    configurado: false,
  }
}

function publicarEquipo(raw) {
  return {
    ...raw,
    datafono: publicarDatafono(raw.datafono),
  }
}

function readEquipoInterno() {
  const file = equipoPath()
  if (!fs.existsSync(file)) {
    return equipoVacio()
  }
  try {
    const data = JSON.parse(fs.readFileSync(file, 'utf8'))
    const equipoId = String(data.equipoId || defaultEquipoId()).trim().toUpperCase()
    const empresaCodigo = data.empresaCodigo ? String(data.empresaCodigo).trim() : null
    const puestoCodigo = data.puestoCodigo ? String(data.puestoCodigo).trim() : null
    return {
      equipoId,
      empresaCodigo,
      puestoCodigo,
      datafono: normalizeDatafono(data.datafono),
      configurado: !!(empresaCodigo && puestoCodigo),
      actualizado: data.actualizado || null,
      contadorOffline: Math.max(0, Number(data.contadorOffline) || 0),
    }
  } catch {
    return equipoVacio()
  }
}

function readEquipo() {
  return publicarEquipo(readEquipoInterno())
}

function writeEquipo({ empresaCodigo, puestoCodigo, equipoId, datafono }) {
  const dir = configDir()
  if (!fs.existsSync(dir)) {
    fs.mkdirSync(dir, { recursive: true })
  }
  const current = readEquipoInterno()
  const payload = {
    equipoId: String(equipoId || defaultEquipoId()).trim().toUpperCase().slice(0, 50),
    empresaCodigo: String(empresaCodigo || '').trim(),
    puestoCodigo: String(puestoCodigo || '').trim(),
    datafono: normalizeDatafono(
      datafono === undefined ? current.datafono : datafono,
      current.datafono
    ),
    actualizado: new Date().toISOString(),
    contadorOffline: current.contadorOffline || 0,
  }
  if (!payload.empresaCodigo || !payload.puestoCodigo) {
    throw new Error('empresaCodigo y puestoCodigo son obligatorios')
  }
  fs.writeFileSync(equipoPath(), JSON.stringify(payload, null, 2), 'utf8')
  return publicarEquipo({
    ...payload,
    configurado: true,
  })
}

function writeDatafono(datafono) {
  const current = readEquipoInterno()
  if (!current.configurado || !current.empresaCodigo || !current.puestoCodigo) {
    throw new Error('Configure primero la empresa y el puesto de este equipo')
  }
  return writeEquipo({ ...current, datafono })
}

function readDatafonoInterno() {
  return readEquipoInterno().datafono
}

/** Último número de la serie de tickets sin conexión del puesto (nunca se reutiliza). */
function readContadorOffline() {
  return readEquipoInterno().contadorOffline || 0
}

function writeContadorOffline(n) {
  const file = equipoPath()
  if (!fs.existsSync(file)) return
  const data = JSON.parse(fs.readFileSync(file, 'utf8'))
  data.contadorOffline = Math.max(Number(data.contadorOffline) || 0, Number(n) || 0)
  fs.writeFileSync(file, JSON.stringify(data, null, 2), 'utf8')
}

function readVinculo() {
  const file = vinculoPath()
  if (!fs.existsSync(file)) {
    return { id: '', clave: '' }
  }
  try {
    const data = JSON.parse(fs.readFileSync(file, 'utf8'))
    return {
      id: String(data.id || '').trim().toLowerCase(),
      clave: String(data.clave || '').trim(),
    }
  } catch {
    return { id: '', clave: '' }
  }
}

function writeVinculo({ id, clave }) {
  const limpio = {
    id: String(id || '').trim().toLowerCase(),
    clave: String(clave || '').trim(),
  }
  if (!/^[a-z0-9][a-z0-9-]{0,39}$/.test(limpio.id) || limpio.id === 'default') {
    throw new Error('Identificador de instalación no válido')
  }
  if (!limpio.clave) {
    throw new Error('Indique la clave de la instalación')
  }
  const dir = configDir()
  if (!fs.existsSync(dir)) {
    fs.mkdirSync(dir, { recursive: true })
  }
  fs.writeFileSync(vinculoPath(), JSON.stringify(limpio, null, 2), 'utf8')
  return { id: limpio.id, unido: true }
}

function ultimoLoginPath() {
  return path.join(configDir(), 'ultimo-login.json')
}

/**
 * Último login correcto de este PC, para proponerlo en el formulario.
 * La contraseña se guarda cifrada con safeStorage (DPAPI en Windows). Si no hay
 * cifrado disponible solo se recuerda el usuario, nunca la contraseña.
 */
function readUltimoLogin() {
  const vacio = { instalacion: '', usuario: '', password: '' }
  const file = ultimoLoginPath()
  if (!fs.existsSync(file)) return vacio
  try {
    const data = JSON.parse(fs.readFileSync(file, 'utf8'))
    let password = ''
    if (data.password && safeStorage.isEncryptionAvailable()) {
      try {
        password = safeStorage.decryptString(Buffer.from(String(data.password), 'base64'))
      } catch {
        password = ''
      }
    }
    return {
      instalacion: String(data.instalacion || '').trim().toLowerCase(),
      usuario: String(data.usuario || '').trim(),
      password,
    }
  } catch {
    return vacio
  }
}

function writeUltimoLogin({ instalacion, usuario, password }) {
  const limpio = String(usuario || '').trim()
  if (!limpio) {
    throw new Error('Indique el usuario')
  }
  const dir = configDir()
  if (!fs.existsSync(dir)) {
    fs.mkdirSync(dir, { recursive: true })
  }
  const clave = String(password || '')
  const cifrar = clave !== '' && safeStorage.isEncryptionAvailable()
  const payload = {
    instalacion: String(instalacion || '').trim().toLowerCase(),
    usuario: limpio,
    password: cifrar ? safeStorage.encryptString(clave).toString('base64') : '',
  }
  fs.writeFileSync(ultimoLoginPath(), JSON.stringify(payload, null, 2), 'utf8')
  return { guardado: true, conPassword: cifrar }
}

function clearVinculo() {
  const file = vinculoPath()
  if (fs.existsSync(file)) {
    fs.unlinkSync(file)
  }
  return { id: '', clave: '', unido: false }
}

function clearEquipo() {
  const file = equipoPath()
  if (fs.existsSync(file)) {
    fs.unlinkSync(file)
  }
  return readEquipo()
}

module.exports = {
  defaultEquipoId,
  readEquipo,
  writeEquipo,
  writeDatafono,
  readDatafonoInterno,
  readContadorOffline,
  writeContadorOffline,
  clearEquipo,
  equipoPath,
  readVisorConfig,
  visorPath,
  readVinculo,
  writeVinculo,
  clearVinculo,
  readUltimoLogin,
  writeUltimoLogin,
}
