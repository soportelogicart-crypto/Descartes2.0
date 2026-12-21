const { contextBridge, ipcRenderer } = require('electron')

/**
 * API segura expuesta a la UI Vue (window.descartes).
 * No se expone Node completo: solo estas funciones.
 */
contextBridge.exposeInMainWorld('descartes', {
  isElectron: true,
  platform: process.platform,
  reenfocar: () => ipcRenderer.send('ventana:reenfocar'),

  getEquipoConfig: () => ipcRenderer.invoke('equipo:get'),
  setEquipoConfig: (payload) => ipcRenderer.invoke('equipo:set', payload),
  setDatafonoConfig: (payload) => ipcRenderer.invoke('equipo:setDatafono', payload),
  clearEquipoConfig: () => ipcRenderer.invoke('equipo:clear'),
  getVinculoInstalacion: () => ipcRenderer.invoke('instalacion:get'),
  setVinculoInstalacion: (payload) => ipcRenderer.invoke('instalacion:set', payload),
  clearVinculoInstalacion: () => ipcRenderer.invoke('instalacion:clear'),
  getUltimoLogin: () => ipcRenderer.invoke('login:get'),
  setUltimoLogin: (payload) => ipcRenderer.invoke('login:set', payload),
  getHostname: () => ipcRenderer.invoke('equipo:hostname'),
  logoEmpresa: (codigo) => ipcRenderer.invoke('logos:empresa', codigo),
  guardarLogoEmpresa: (codigo) => ipcRenderer.invoke('logos:guardar', codigo),
  abrirCarpetaLogos: () => ipcRenderer.invoke('logos:abrirCarpeta'),
  getLogosDir: () => ipcRenderer.invoke('logos:directorio'),
  carpetaCompartida: {
    probar: (ruta) => ipcRenderer.invoke('carpeta:probar', ruta),
    listar: (ruta, relativa) => ipcRenderer.invoke('carpeta:listar', ruta, relativa),
    crear: (ruta, relativa, nombre) => ipcRenderer.invoke('carpeta:crear', ruta, relativa, nombre),
    subir: (ruta, relativa) => ipcRenderer.invoke('carpeta:subir', ruta, relativa),
    abrir: (ruta, relativa, nombre) => ipcRenderer.invoke('carpeta:abrir', ruta, relativa, nombre),
    borrar: (ruta, relativa, nombre) => ipcRenderer.invoke('carpeta:borrar', ruta, relativa, nombre),
    elegirLocal: () => ipcRenderer.invoke('carpeta:elegirLocal'),
    cliente: (ruta, codigo) => ipcRenderer.invoke('carpeta:cliente', ruta, codigo),
  },
  imagenTeclado: (ruta, opciones) => ipcRenderer.invoke('teclado:imagen', ruta, opciones),
  elegirImagenTeclado: () => ipcRenderer.invoke('teclado:elegirImagen'),
  subirFotoArticulo: (codigo) => ipcRenderer.invoke('fotos-articulo:subir', codigo),

  listPrinters: () => ipcRenderer.invoke('peripheral:listPrinters'),
  printTicket: (payload) => ipcRenderer.invoke('peripheral:printTicket', payload),
  printHtml: (payload) => ipcRenderer.invoke('peripheral:printHtml', payload),
  htmlToPdf: (payload) => ipcRenderer.invoke('peripheral:htmlToPdf', payload),
  printLabel: (payload) => ipcRenderer.invoke('peripheral:printLabel', payload),
  openCashDrawer: (payload) => ipcRenderer.invoke('peripheral:openCashDrawer', payload || {}),
  readCashDrawer: (payload) => ipcRenderer.invoke('peripheral:readCashDrawer', payload || {}),
  readScale: () => ipcRenderer.invoke('peripheral:readScale'),
  displayPrice: (payload) => ipcRenderer.invoke('peripheral:displayPrice', payload),
  paymentTerminalStatus: (payload) =>
    ipcRenderer.invoke('peripheral:paymentTerminalStatus', payload || {}),
  paymentTerminalCharge: (payload) =>
    ipcRenderer.invoke('peripheral:paymentTerminalCharge', payload || {}),
  paymentTerminalCancel: (payload) =>
    ipcRenderer.invoke('peripheral:paymentTerminalCancel', payload || {}),

  /** Modo sin conexión del TPV (base local, cola de ventas). */
  offline: {
    estado: () => ipcRenderer.invoke('offline:estado'),
    peticion: (req) => ipcRenderer.invoke('offline:peticion', req),
    guardarCache: (req) => ipcRenderer.invoke('offline:guardarCache', req),
    falloRed: () => ipcRenderer.invoke('offline:falloRed'),
    recordarUsuario: (payload) => ipcRenderer.invoke('offline:recordarUsuario', payload),
    pendientes: () => ipcRenderer.invoke('offline:pendientes'),
    reintentar: (uuid) => ipcRenderer.invoke('offline:reintentar', uuid || null),
    refrescar: () => ipcRenderer.invoke('offline:refrescar'),
    comprobar: () => ipcRenderer.invoke('offline:comprobar'),
    exportar: () => ipcRenderer.invoke('offline:exportar'),
    onEstado: (cb) => {
      const h = (_e, datos) => cb(datos)
      ipcRenderer.on('offline:estado', h)
      return () => ipcRenderer.removeListener('offline:estado', h)
    },
    onEvento: (cb) => {
      const h = (_e, datos) => cb(datos)
      ipcRenderer.on('offline:evento', h)
      return () => ipcRenderer.removeListener('offline:evento', h)
    },
  },
})

ipcRenderer.on('app:navigate', (_event, path) => {
  if (typeof path !== 'string' || path === '') return
  window.dispatchEvent(new CustomEvent('descartes:navigate', { detail: path }))
})
