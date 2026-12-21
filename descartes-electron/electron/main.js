const { app, BrowserWindow, ipcMain, screen, shell } = require('electron')
const path = require('path')

// Perfil aparte (config, logos, vínculo de instalación) para tener varios accesos
// directos con distintas bases de datos. Debe fijarse antes de leer cualquier ruta.
if (process.env.DESCARTES_USER_DATA) {
  app.setPath('userData', process.env.DESCARTES_USER_DATA)
}

// Una sola ventana por perfil. El bloqueo de Electron va ligado a userData, así que
// cada perfil (cada acceso directo) tiene su instancia y no se pisan la base local
// ni la cola de ventas pendientes. Un segundo arranque enfoca la ventana abierta y sale.
if (!app.requestSingleInstanceLock()) {
  app.exit(0)
} else {
  app.on('second-instance', () => {
    const win = BrowserWindow.getAllWindows().find((w) => !w.isDestroyed())
    if (!win) return
    if (win.isMinimized()) win.restore()
    win.focus()
  })
}

const fs = require('fs')
const localConfig = require('./local-config')
const logos = require('./logos')
const tecladoImagenes = require('./teclado-imagenes')
const fotosArticulos = require('./fotos-articulos')
const carpetaCompartida = require('./carpeta-compartida')
const peripherals = require('./peripherals')
const dispositivoAgente = require('./dispositivo-agente')
const { bindWindowMenu, clearMenu } = require('./app-menu')
const { startViteDevServer, stopViteDevServer, waitForUrl } = require('./dev-server')
const uiLocal = require('./offline/ui-local')
const offline = require('./offline')

// Solo --dev arranca Vite. Sin ese flag se usa config.json (hosting / producción),
// también al ejecutar `electron .` sin empaquetar.
const isDev = process.argv.includes('--dev')
const openDevTools = process.argv.includes('--devtools')
const DEV_URL = 'http://127.0.0.1:5173'
// El renderer usa el proxy de Vite, pero el monitor no debe hacerlo: al parar
// Apache Vite escribe un error ruidoso en CMD por cada ping.
// DESCARTES_DEV_API_BASE permite usar la API de `php -S` (p. ej. http://127.0.0.1:8080) en vez de Apache.
const DEV_API_BASE = process.env.DESCARTES_DEV_API_BASE || 'http://127.0.0.1/descartes-api-dev/public'

uiLocal.registrarEsquema()

function appIconPath() {
  const candidates = [
    path.join(process.resourcesPath || '', 'icono', 'icon.png'),
    path.join(__dirname, '..', 'icono', 'icon.png'),
  ]
  return candidates.find((file) => fs.existsSync(file))
}

function parseWindowFeatures(features) {
  const out = { width: 940, height: 800 }
  if (!features || typeof features !== 'string') return out
  for (const part of features.split(',')) {
    const [key, raw] = part.split('=').map((s) => String(s || '').trim())
    const n = Number(raw)
    if (key === 'width' && n > 200) out.width = Math.round(n)
    if (key === 'height' && n > 200) out.height = Math.round(n)
  }
  return out
}

function loadShellConfig() {
  const candidates = [
    path.join(process.resourcesPath || '', 'config.json'),
    path.join(app.getAppPath(), 'config.json'),
    path.join(__dirname, '..', 'config.json'),
  ]
  for (const file of candidates) {
    try {
      if (fs.existsSync(file)) {
        console.log(`[descartes-electron] Config UI: ${file}`)
        return JSON.parse(fs.readFileSync(file, 'utf8'))
      }
    } catch {
      // ignore
    }
  }
  return {
    appUrl: 'http://127.0.0.1:5173',
    window: { width: 1280, height: 800, maximized: true, fullscreen: false },
  }
}

/** Base real a la que van las llamadas /api del proceso principal. */
function apiBaseDe(cfg) {
  if (isDev) return DEV_API_BASE
  try {
    // La UI vive en /descartes/ y el proxy de /api cuelga de esa carpeta.
    // El origen solo (sin la ruta) apunta a la raíz, que no es la API.
    const u = new URL(cfg.appUrl || DEV_URL)
    return u.origin + u.pathname.replace(/\/+$/, '')
  } catch {
    return DEV_URL
  }
}

function crearProgreso() {
  let win = null
  let listo = false
  let ultimo = null

  const pintar = () => {
    if (!listo || !ultimo || !win || win.isDestroyed()) return
    const hecho = Number(ultimo.hecho) || 0
    const total = Number(ultimo.total) || 0
    const nombre = JSON.stringify(String(ultimo.nombre || ''))
    win.webContents.executeJavaScript(`window.ponerProgreso(${hecho}, ${total}, ${nombre})`).catch(() => {})
  }

  return {
    actualizar(info) {
      ultimo = info
      if (!win) {
        const icon = appIconPath()
        win = new BrowserWindow({
          width: 460,
          height: 196,
          resizable: false,
          minimizable: false,
          maximizable: false,
          fullscreenable: false,
          autoHideMenuBar: true,
          center: true,
          show: false,
          alwaysOnTop: true,
          title: 'Descartes 2.0',
          backgroundColor: '#f7f5f2',
          ...(icon ? { icon } : {}),
          webPreferences: {
            contextIsolation: true,
            nodeIntegration: false,
            sandbox: true,
          },
        })
        win.once('ready-to-show', () => {
          if (win && !win.isDestroyed()) win.show()
        })
        win.webContents.once('did-finish-load', () => {
          listo = true
          pintar()
        })
        win.loadFile(path.join(__dirname, 'progreso-ui.html'))
      }
      pintar()
    },
    cerrar() {
      if (win && !win.isDestroyed()) win.destroy()
      win = null
      listo = false
    },
  }
}

async function resolveAppUrl(cfg, onProgreso) {
  if (isDev) {
    try {
      await waitForUrl(DEV_URL, { timeoutMs: 1500 })
      console.log('[descartes-electron] UI ya estaba en marcha')
    } catch {
      await startViteDevServer()
    }
    return { url: DEV_URL, local: false }
  }
  const appUrl = cfg.appUrl || DEV_URL
  if (cfg.uiLocal === false) {
    return { url: appUrl, local: false }
  }
  const res = await uiLocal.actualizar(appUrl, { onProgreso })
  if (res.actualizado) {
    console.log(`[descartes-electron] UI local actualizada a ${res.version}`)
  } else if (res.motivo) {
    console.log(`[descartes-electron] UI local sin actualizar: ${res.motivo}`)
  }
  if (uiLocal.disponible()) {
    return { url: uiLocal.URL_LOCAL, local: true }
  }
  // Sin copia local todavía (hosting sin ui-manifest.json): como antes.
  return { url: appUrl, local: false }
}

async function createWindow() {
  const cfg = loadShellConfig()
  const winCfg = cfg.window || {}
  const progreso = crearProgreso()
  let url
  let local
  try {
    ;({ url, local } = await resolveAppUrl(cfg, (info) => progreso.actualizar(info)))
  } catch (err) {
    progreso.cerrar()
    throw err
  }
  const fullscreen = !!winCfg.fullscreen
  // Por defecto ventana maximizada (completa). Solo se desactiva si maximized: false.
  const maximized = winCfg.maximized !== false && !fullscreen

  const icon = appIconPath()
  const win = new BrowserWindow({
    width: winCfg.width || 1280,
    height: winCfg.height || 800,
    fullscreen,
    show: false,
    title: 'Descartes 2.0',
    icon,
    webPreferences: {
      preload: path.join(__dirname, 'preload.js'),
      contextIsolation: true,
      nodeIntegration: false,
      sandbox: false,
      // Sin esto Chromium frena los temporizadores cuando la ventana queda tapada: la cola de
      // impresión (que sondea cada pocos segundos) se retrasaba hasta un minuto.
      backgroundThrottling: false,
    },
  })

  win.once('ready-to-show', () => {
    if (maximized) win.maximize()
    win.show()
    progreso.cerrar()
    // Windows solo actualiza el cursor al mover el ratón: si el ratón está quieto al aparecer
    // la ventana, el cursor de espera (del index.html) no se ve hasta el primer movimiento.
    // Un movimiento sintético en la posición actual lo fuerza.
    setTimeout(() => {
      if (win.isDestroyed()) return
      const punto = screen.getCursorScreenPoint()
      const bounds = win.getBounds()
      win.webContents.sendInputEvent({
        type: 'mouseMove',
        x: punto.x - bounds.x,
        y: punto.y - bounds.y,
      })
    }, 50)
  })
  win.webContents.on('did-fail-load', (_e, _code, _desc, _validatedURL, isMainFrame) => {
    if (isMainFrame !== false) progreso.cerrar()
  })
  bindWindowMenu(win)

  win.webContents.setWindowOpenHandler(({ url: target, features }) => {
    // window.open('about:blank') → ventana propia (previsualización).
    // Sin parent la ventana nueva queda detrás de la principal maximizada.
    const esBlank = !target || target === 'about:blank' || String(target).startsWith('about:blank')
    if (esBlank) {
      const parsed = parseWindowFeatures(features)
      return {
        action: 'allow',
        overrideBrowserWindowOptions: {
          parent: win,
          modal: false,
          show: true,
          autoHideMenuBar: true,
          title: 'Descartes 2.0',
          width: parsed.width,
          height: parsed.height,
        },
      }
    }
    shell.openExternal(target)
    return { action: 'deny' }
  })

  console.log(`[descartes-electron] Cargando UI en la ventana Electron: ${url}`)
  console.log(`[descartes-electron] Config equipo: ${localConfig.equipoPath()}`)

  offline.adjuntarVentana(win)

  try {
    if (!isDev && !local) {
      // Sin esto Chromium reutiliza un index.html viejo y no ve el JS nuevo del hosting.
      try {
        await win.webContents.session.clearCache()
      } catch {
        // ignore
      }
      await win.loadURL(url, {
        extraHeaders: 'Cache-Control: no-cache\nPragma: no-cache\n',
      })
    } else {
      await win.loadURL(url)
    }
  } catch (err) {
    progreso.cerrar()
    throw err
  }

  if (openDevTools) {
    win.webContents.openDevTools({ mode: 'detach' })
  }
}

function registerIpc() {
  ipcMain.handle('equipo:get', () => localConfig.readEquipo())
  ipcMain.handle('equipo:hostname', () => localConfig.defaultEquipoId())
  ipcMain.handle('equipo:set', (_event, payload) => localConfig.writeEquipo(payload || {}))
  ipcMain.handle('equipo:setDatafono', (_event, payload) => localConfig.writeDatafono(payload || {}))
  ipcMain.handle('equipo:clear', () => localConfig.clearEquipo())
  ipcMain.handle('instalacion:get', () => localConfig.readVinculo())
  ipcMain.handle('instalacion:set', (_event, payload) => localConfig.writeVinculo(payload || {}))
  ipcMain.handle('instalacion:clear', () => localConfig.clearVinculo())
  ipcMain.handle('login:get', () => localConfig.readUltimoLogin())
  ipcMain.handle('login:set', (_event, payload) => localConfig.writeUltimoLogin(payload || {}))
  ipcMain.handle('logos:empresa', (_event, codigo) => logos.resolveEmpresa(codigo))
  ipcMain.handle('logos:guardar', (event, codigo) => {
    const win = BrowserWindow.fromWebContents(event.sender)
    return logos.saveEmpresaFromDialog(codigo, win)
  })
  ipcMain.handle('logos:abrirCarpeta', () => logos.openLogosFolder())
  ipcMain.handle('logos:directorio', () => logos.getLogosDirectory())
  ipcMain.handle('teclado:imagen', (_event, ruta, opciones) => tecladoImagenes.leerImagen(ruta, opciones))
  ipcMain.handle('teclado:elegirImagen', (event) => {
    const win = BrowserWindow.fromWebContents(event.sender)
    return tecladoImagenes.elegirImagen(win)
  })
  // Foto del artículo: se copia a la unidad de red W: con el código como nombre.
  ipcMain.handle('fotos-articulo:subir', (event, codigo) => {
    const win = BrowserWindow.fromWebContents(event.sender)
    return fotosArticulos.subir(codigo, win)
  })
  ipcMain.handle('carpeta:probar', (_event, ruta) => carpetaCompartida.probar(ruta))
  ipcMain.handle('carpeta:listar', (_event, ruta, relativa) => carpetaCompartida.listar(ruta, relativa))
  ipcMain.handle('carpeta:crear', (_event, ruta, relativa, nombre) =>
    carpetaCompartida.crearCarpeta(ruta, relativa, nombre)
  )
  ipcMain.handle('carpeta:subir', (event, ruta, relativa) => {
    const win = BrowserWindow.fromWebContents(event.sender)
    return carpetaCompartida.subirArchivos(ruta, relativa, win)
  })
  ipcMain.handle('carpeta:abrir', (_event, ruta, relativa, nombre) =>
    carpetaCompartida.abrir(ruta, relativa, nombre)
  )
  ipcMain.handle('carpeta:borrar', (_event, ruta, relativa, nombre) =>
    carpetaCompartida.borrar(ruta, relativa, nombre)
  )
  ipcMain.handle('carpeta:cliente', (_event, ruta, codigo) => carpetaCompartida.carpetaCliente(ruta, codigo))
  ipcMain.handle('carpeta:elegirLocal', (event) => {
    const win = BrowserWindow.fromWebContents(event.sender)
    return carpetaCompartida.elegirCarpetaLocal(win)
  })
  // En Windows, tras alert/confirm nativo la página no recupera el teclado hasta cambiar de ventana.
  ipcMain.on('ventana:reenfocar', (event) => {
    const win = BrowserWindow.fromWebContents(event.sender)
    if (!win || win.isDestroyed()) return
    win.blur()
    win.focus()
    win.webContents.focus()
  })

  ipcMain.handle('peripheral:listPrinters', () => peripherals.listPrinters())
  ipcMain.handle('peripheral:printTicket', (_event, payload) => peripherals.printTicket(payload))
  ipcMain.handle('peripheral:printHtml', (_event, payload) => peripherals.printHtml(payload))
  ipcMain.handle('peripheral:htmlToPdf', (_event, payload) => peripherals.htmlToPdf(payload || {}))
  ipcMain.handle('peripheral:printLabel', (_event, payload) => peripherals.printLabel(payload))
  ipcMain.handle('peripheral:openCashDrawer', (_event, payload) =>
    peripherals.openCashDrawer(payload || {})
  )
  ipcMain.handle('peripheral:readCashDrawer', (_event, payload) => peripherals.readCashDrawer(payload || {}))
  ipcMain.handle('peripheral:readScale', () => peripherals.readScale())
  ipcMain.handle('peripheral:displayPrice', (_event, payload) => peripherals.displayPrice(payload))
  ipcMain.handle('peripheral:paymentTerminalStatus', (_event, payload) =>
    peripherals.paymentTerminalStatus(payload || {})
  )
  ipcMain.handle('peripheral:paymentTerminalCharge', (_event, payload) =>
    peripherals.paymentTerminalCharge(payload || {})
  )
  ipcMain.handle('peripheral:paymentTerminalCancel', (_event, payload) =>
    peripherals.paymentTerminalCancel(payload || {})
  )
}

/**
 * Actualización automática (solo la app instalada, nunca --dev). Busca la versión nueva
 * en la carpeta de publicación de package.json (build.publish), la descarga y la instala
 * al cerrar. Si no hay conexión o no existe latest.yml, solo se registra y la app sigue.
 */
const INTERVALO_ACTUALIZACION_MS = 4 * 60 * 60 * 1000

function iniciarActualizacion() {
  if (isDev || !app.isPackaged) return
  let autoUpdater
  try {
    ;({ autoUpdater } = require('electron-updater'))
  } catch (err) {
    console.error('[actualizacion] electron-updater no disponible:', err)
    return
  }
  autoUpdater.autoDownload = true
  autoUpdater.autoInstallOnAppQuit = true
  autoUpdater.logger = console
  autoUpdater.on('error', (err) => console.error('[actualizacion] Error:', err?.message || err))
  autoUpdater.on('update-available', (info) => console.log('[actualizacion] Disponible', info.version))
  autoUpdater.on('update-downloaded', (info) =>
    console.log('[actualizacion] Descargada', info.version, '(se instalará al cerrar la app)')
  )
  const comprobar = () => {
    autoUpdater.checkForUpdates().catch(() => {})
  }
  comprobar()
  setInterval(comprobar, INTERVALO_ACTUALIZACION_MS).unref()
}

app.whenReady().then(async () => {
  // Quitar el menu por defecto de Electron cuanto antes.
  clearMenu()
  logos.getLogosDirectory()
  registerIpc()
  dispositivoAgente.start()
  peripherals.precalentarImpresionTicket()
  const shellCfg = loadShellConfig()
  uiLocal.registrarManejador(apiBaseDe(shellCfg))
  try {
    await offline.iniciar({
      apiBase: apiBaseDe(shellCfg),
      // DESCARTES_SIN_OFFLINE=1: pruebas en local, sin modo sin conexión.
      desactivado: process.env.DESCARTES_SIN_OFFLINE === '1',
    })
  } catch (err) {
    console.error('[descartes-electron] Modo local no disponible:', err)
  }
  try {
    await createWindow()
  } catch (err) {
    console.error('[descartes-electron] No se pudo iniciar la UI:', err)
    app.quit()
    return
  }
  iniciarActualizacion()

  app.on('activate', () => {
    if (BrowserWindow.getAllWindows().length === 0) {
      createWindow()
    }
  })
})

app.on('before-quit', () => {
  offline.detener()
  peripherals.cerrarImpresionTicket()
  dispositivoAgente.stop()
  stopViteDevServer()
})

app.on('window-all-closed', () => {
  dispositivoAgente.stop()
  stopViteDevServer()
  if (process.platform !== 'darwin') {
    app.quit()
  }
})
