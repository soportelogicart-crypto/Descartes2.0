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
  if (ruta) imagenes.set(ruta.trim(), dataUrl)
}
