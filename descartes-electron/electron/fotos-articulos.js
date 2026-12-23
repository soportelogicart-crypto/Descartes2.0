/**
 * Fotos de artículo. Al elegir una imagen se copia a la unidad de red W: (compartida por todos
 * los PCs) con el código del artículo como nombre, y en Articulos.Imagen se guarda esa ruta
 * (varchar(100)), p. ej. W:\12345.jpg.
 *
 * DESCARTES_CARPETA_FOTOS permite usar otra carpeta en un PC que no tenga la unidad W: (pruebas).
 */
const fs = require('fs')
const path = require('path')

/** Unidad de red donde van todas las fotos de artículos. */
const CARPETA_FOTOS = process.env.DESCARTES_CARPETA_FOTOS || 'W:\\'

const EXTENSIONES = ['.png', '.jpg', '.jpeg', '.gif', '.webp', '.bmp']
/** Articulos.Imagen es varchar(100). */
const LONGITUD_MAXIMA_RUTA = 100
/** Límite del fichero original antes de reducirlo (las fotos de móvil pueden superar 5 MB). */
const TAMANO_MAXIMO = 15 * 1024 * 1024
/** Medidas máximas en W: (como las fotos actuales de Descartes). */
const ANCHO_MAX = 250
const ALTO_MAX = 320
const CALIDAD_JPEG = 82

function error(message, extra = {}) {
  return { ok: false, message, ...extra }
}

/** Código de artículo válido como nombre de fichero de Windows ('' si no vale). */
function nombreFoto(codigo) {
  return String(codigo ?? '')
    .trim()
    .replace(/[\\/:*?"<>|\x00-\x1f]/g, '_')
    .replace(/[. ]+$/, '')
}

function mensajeDeFs(carpeta, err) {
  const codigo = err && err.code
  if (codigo === 'ENOENT' || codigo === 'UNKNOWN') {
    return `No se puede acceder a la unidad de fotos (${carpeta}). Compruebe que la unidad de red W: está conectada.`
  }
  if (codigo === 'EACCES' || codigo === 'EPERM') {
    return `Sin permiso para escribir en la unidad de fotos (${carpeta}).`
  }
  return (err && err.message) || 'No se pudo guardar la foto'
}

/**
 * Calcula las medidas finales dentro de `maxAncho x maxAlto` manteniendo la proporción
 * (sin deformar la foto). Si ya cabe, conserva sus dimensiones.
 */
function calcularTamano(width, height, maxAncho = ANCHO_MAX, maxAlto = ALTO_MAX) {
  if (!width || !height || width <= 0 || height <= 0) return null
  if (width <= maxAncho && height <= maxAlto) return { width, height }
  const escala = Math.min(maxAncho / width, maxAlto / height)
  return {
    width: Math.max(1, Math.round(width * escala)),
    height: Math.max(1, Math.round(height * escala)),
  }
}

/**
 * Reduce la imagen a como máximo 250x320 px y la comprime en JPEG para bajar el peso.
 * Si Electron no está disponible o el formato no lo admite `nativeImage`, devuelve null
 * y se copia el fichero original tal cual.
 */
function optimizarFoto(origen) {
  try {
    const { nativeImage } = require('electron')
    if (!nativeImage || typeof nativeImage.createFromBuffer !== 'function') return null
    const img = nativeImage.createFromBuffer(fs.readFileSync(origen))
    if (img.isEmpty()) return null
    const { width, height } = img.getSize()
    const tam = calcularTamano(width, height)
    if (!tam) return null
    const finalImg =
      tam.width === width && tam.height === height
        ? img
        : img.resize({ width: tam.width, height: tam.height, quality: 'best' })
    const buffer = finalImg.toJPEG(CALIDAD_JPEG)
    if (!buffer || buffer.length === 0) return null
    return { buffer, ext: '.jpg' }
  } catch {
    return null
  }
}

/**
 * Copia `origen` a `carpeta` con el nombre `{codigo}{extensión}` (por defecto reducida a
 * 250x320 px en JPEG; sustituye la foto anterior del artículo, incluida la de otra extensión)
 * y devuelve la ruta resultante.
 */
function copiarFoto({ origen, carpeta, codigo, optimizar = optimizarFoto }) {
  const nombre = nombreFoto(codigo)
  if (!nombre) return error('Indique el código del artículo: la foto se guarda con ese nombre.')
  const dir = String(carpeta ?? '').trim()
  if (!dir) return error('Falta la carpeta de fotos.')

  const extOrigen = path.extname(String(origen ?? '')).toLowerCase()
  if (!EXTENSIONES.includes(extOrigen)) return error('Formato de imagen no admitido (png, jpg, gif, webp o bmp).')

  try {
    const st = fs.statSync(origen)
    if (!st.isFile() || st.size === 0 || st.size > TAMANO_MAXIMO) {
      return error('La imagen no es válida o supera 15 MB.')
    }
  } catch (err) {
    return error((err && err.message) || 'No se puede leer la imagen elegida.')
  }

  try {
    if (!fs.statSync(dir).isDirectory()) return error(`La unidad de fotos no es una carpeta (${dir}).`)
  } catch (err) {
    return error(mensajeDeFs(dir, err))
  }

  const optimizada = typeof optimizar === 'function' ? optimizar(origen) : null
  const ext = optimizada ? optimizada.ext : extOrigen
  const destino = path.join(dir, nombre + ext)
  if (destino.length > LONGITUD_MAXIMA_RUTA) {
    return error(
      `La ruta de la foto (${destino.length} caracteres) supera el máximo de ${LONGITUD_MAXIMA_RUTA}. ` +
        'Acorte el código del artículo.'
    )
  }

  try {
    if (optimizada) {
      fs.writeFileSync(destino, optimizada.buffer)
    } else if (path.resolve(origen).toLowerCase() !== path.resolve(destino).toLowerCase()) {
      fs.copyFileSync(origen, destino)
    }
    // La foto anterior del mismo artículo con otra extensión ya no vale.
    for (const otra of EXTENSIONES) {
      if (otra === ext) continue
      const vieja = path.join(dir, nombre + otra)
      try {
        if (fs.existsSync(vieja) && fs.statSync(vieja).isFile()) fs.unlinkSync(vieja)
      } catch {
        /* una foto vieja que no se puede borrar no impide guardar la nueva */
      }
    }
    return { ok: true, ruta: destino }
  } catch (err) {
    return error(mensajeDeFs(dir, err))
  }
}

/**
 * Elige una imagen y la copia a la unidad W: con el código del artículo como nombre.
 * Si la unidad no está disponible lo dice antes de abrir el selector de imagen.
 * @param {string} codigo
 * @param {import('electron').BrowserWindow | null | undefined} parentWin
 */
async function subir(codigo, parentWin) {
  const { dialog } = require('electron')
  try {
    if (!nombreFoto(codigo)) return error('Indique el código del artículo: la foto se guarda con ese nombre.')
    const dir = CARPETA_FOTOS
    try {
      if (!fs.statSync(dir).isDirectory()) return error(`La unidad de fotos no es una carpeta (${dir}).`)
    } catch (err) {
      return error(mensajeDeFs(dir, err))
    }

    const { canceled, filePaths } = await dialog.showOpenDialog(parentWin ?? undefined, {
      title: `Foto del artículo ${String(codigo).trim()}`,
      filters: [{ name: 'Imagen', extensions: EXTENSIONES.map((e) => e.slice(1)) }],
      properties: ['openFile'],
    })
    if (canceled || !filePaths?.[0]) return { ok: true, cancelado: true }

    const res = copiarFoto({ origen: filePaths[0], carpeta: dir, codigo })
    if (!res.ok) return res
    const leida = require('./teclado-imagenes').leerImagen(res.ruta)
    return { ok: true, ruta: res.ruta, dataUrl: leida.ok ? leida.dataUrl : '' }
  } catch (err) {
    return error(err instanceof Error ? err.message : String(err))
  }
}

module.exports = { CARPETA_FOTOS, ANCHO_MAX, ALTO_MAX, nombreFoto, calcularTamano, copiarFoto, subir }
