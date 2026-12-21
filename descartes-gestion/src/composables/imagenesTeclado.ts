import { reactive } from 'vue'
import { obtenerImagenBoton } from '@/api/tpv'

/**
 * Imágenes de los botones del teclado táctil. DefPlus.H_ICON guarda la ruta del fichero
 * en el disco del PC de caja (como legacy). Electron la lee directamente; en un navegador
 * (móvil, tablet) la lee la API, que solo sirve rutas asignadas a un botón o artículo.
 */
const imagenes = reactive(new Map<string, string>())
const pendientes = new Set<string>()

/** Solo Electron puede abrir el selector de ficheros y asignar imágenes. */
export function puedeUsarImagenesTeclado(): boolean {
  return typeof window !== 'undefined' && typeof window.descartes?.imagenTeclado === 'function'
}

/** Data URL ya cargada, o '' mientras se lee (al terminar el Map reactivo repinta). */
export function imagenTeclado(ruta: string | null | undefined): string {
  const r = String(ruta ?? '').trim()
  if (!r || typeof window === 'undefined') return ''
  const cache = imagenes.get(r)
  if (cache !== undefined) return cache
  if (!pendientes.has(r)) {
    pendientes.add(r)
    const lectura = puedeUsarImagenesTeclado()
      ? window.descartes!.imagenTeclado!(r).then((res) =>
          res.ok && res.dataUrl ? res : obtenerImagenBoton(r)
        )
      : obtenerImagenBoton(r)
    void Promise.resolve(lectura)
      .then((res) => imagenes.set(r, res.ok ? res.dataUrl || '' : ''))
      .catch(() => imagenes.set(r, ''))
      .finally(() => pendientes.delete(r))
  }
  return ''
}

export function recordarImagenTeclado(ruta: string, dataUrl: string) {
  if (!ruta) return
  imagenes.set(ruta.trim(), dataUrl)
  // Si la foto se ha cambiado, la miniatura guardada ya no vale.
  miniaturas.delete(ruta.trim())
}

/** Lado máximo (px) de las miniaturas de los listados. */
const LADO_MINIATURA = 96
const miniaturas = reactive(new Map<string, string>())
const miniaturasPendientes = new Set<string>()

/**
 * Miniatura de una imagen para listados (p. ej. la foto del artículo en la búsqueda del TPV).
 * Devuelve '' mientras se lee, si la ruta está vacía o si el fichero no existe: en ese caso no
 * se pinta nada. Al terminar la lectura el Map reactivo repinta.
 */
export function miniaturaImagen(ruta: string | null | undefined): string {
  const r = String(ruta ?? '').trim()
  if (!r || typeof window === 'undefined') return ''
  const cache = miniaturas.get(r)
  if (cache !== undefined) return cache
  if (!miniaturasPendientes.has(r)) {
    miniaturasPendientes.add(r)
    const lectura = puedeUsarImagenesTeclado()
      ? window.descartes!.imagenTeclado!(r, { miniatura: LADO_MINIATURA }).then((res) =>
          res.ok && res.dataUrl ? res : obtenerImagenBoton(r)
        )
      : obtenerImagenBoton(r)
    void Promise.resolve(lectura)
      .then((res) => miniaturas.set(r, res.ok ? res.dataUrl || '' : ''))
      .catch(() => miniaturas.set(r, ''))
      .finally(() => miniaturasPendientes.delete(r))
  }
  return ''
}
