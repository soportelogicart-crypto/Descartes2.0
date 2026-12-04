import { reactive } from 'vue'

/**
 * Pregunta al cajero el precio de un artículo que no lo tiene en la tarifa de la caja o la sala.
 * Es una promesa: quien llama espera la respuesta y el diálogo (montado una sola vez en App.vue)
 * la resuelve. Una pregunta nueva cancela la que siguiera abierta.
 */

export type PreguntaPrecioDatos = {
  codigo: string
  descripcion: string
  /** Tarifa (1 a 9) en la que falta el precio. */
  tarifa: number
  /** Precio de la tarifa 1 si lo tiene y la pedida no es la 1; 0 si no hay. */
  precioTarifa1: number
}

export type RespuestaPrecio = {
  precio: number
  /** Guardar el precio en la tarifa del artículo (base de datos) o usarlo solo esta vez. */
  guardar: boolean
}

type PreguntaActiva = PreguntaPrecioDatos & {
  resolver: (respuesta: RespuestaPrecio | null) => void
}

export const preguntaPrecio = reactive<{ activa: PreguntaActiva | null }>({ activa: null })

/** Abre el diálogo. Resuelve con la respuesta, o con null si el cajero cancela. */
export function preguntarPrecioArticulo(datos: PreguntaPrecioDatos): Promise<RespuestaPrecio | null> {
  preguntaPrecio.activa?.resolver(null)
  return new Promise((resolve) => {
    preguntaPrecio.activa = {
      ...datos,
      resolver: (respuesta) => {
        preguntaPrecio.activa = null
        resolve(respuesta)
      },
    }
  })
}

export function responderPreguntaPrecio(respuesta: RespuestaPrecio | null): void {
  preguntaPrecio.activa?.resolver(respuesta)
}

/** «4,5», «4.50» o « 4 » → número con dos decimales; vacío, texto o ≤ 0 → null. */
export function parsearPrecio(texto: string): number | null {
  const limpio = String(texto ?? '')
    .trim()
    .replace(/\s/g, '')
    .replace(',', '.')
  if (!/^\d+(\.\d+)?$/.test(limpio)) return null
  const n = Math.round(Number(limpio) * 100) / 100
  return n > 0 ? n : null
}
