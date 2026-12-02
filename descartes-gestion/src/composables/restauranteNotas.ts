/**
 * Notas de cocina de un producto. Un producto puede llevar varios mensajes («sin cebolla», «poco hecho»),
 * pero se guardan en un solo texto (AlbaranesVentasLin.Anotacion, 80 caracteres) separados por «; ».
 * Cada mensaje sale en su propia línea en la comanda y en la pantalla de cocina.
 */
export const SEPARADOR_NOTAS = '; '
export const MAX_NOTAS = 80

/** Separa el texto guardado en mensajes sueltos (sin vacíos). */
export function dividirNotas(texto: string | null | undefined): string[] {
  return String(texto ?? '')
    .split(';')
    .map((t) => t.trim())
    .filter(Boolean)
}

/** Junta los mensajes en el texto que se guarda. */
export function unirNotas(lista: string[]): string {
  return lista.join(SEPARADOR_NOTAS)
}

/**
 * Mensajes del ticket («ENTRANTES», «PRIMEROS»…): se guardan como una línea de comentario (artículo «NO»,
 * sin importe ni stock). Al enviar a cocina encabezan los productos que van detrás.
 */
export const ARTICULO_MENSAJE = 'NO'
/** Caben en AlbaranesVentasLin.Descripcion (50 caracteres). */
export const MAX_MENSAJE_TICKET = 50
/** Apartados habituales. Se usan si la tienda aún no ha configurado los suyos (Configuración › Restaurante). */
export const APARTADOS_RAPIDOS = ['ENTRANTES', 'PRIMEROS', 'SEGUNDOS', 'POSTRES', 'BEBIDAS'] as const

export function esLineaMensaje(l: { articulo?: string | null } | null | undefined): boolean {
  return String(l?.articulo ?? '').trim().toUpperCase() === ARTICULO_MENSAJE
}
