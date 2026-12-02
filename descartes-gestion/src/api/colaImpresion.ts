import { api } from '@/api/client'

/**
 * Cola de impresión por puesto. El móvil / la nube deja el ticket aquí y el Electron del puesto
 * al que está asignado lo imprime en sus impresoras.
 */

export type TrabajoColaPuesto = {
  id: number
  tipo: string
  impresora: string
  texto: string
  abrirCajon: boolean
  cortar: boolean
  ancho: number
}

export type EstadoTrabajoCola = 'pendiente' | 'enviado' | 'impreso' | 'error' | 'caducado'

export async function encolarImpresionPuesto(
  puesto: string,
  payload: {
    texto: string
    impresora?: string
    tipo?: string
    abrirCajon?: boolean
    cortar?: boolean
    ancho?: number
  }
): Promise<{ id: number; puesto: string; impresora: string }> {
  const { data } = await api.post<{ id: number; puesto: string; impresora: string }>(
    `/api/ventas/puestos/${encodeURIComponent(puesto)}/cola-impresion`,
    payload
  )
  return data
}

export async function estadoTrabajoPuesto(
  puesto: string,
  id: number
): Promise<{ id: number; estado: EstadoTrabajoCola; error: string; impresora: string }> {
  const { data } = await api.get(
    `/api/ventas/puestos/${encodeURIComponent(puesto)}/cola-impresion/${id}`
  )
  return data
}

/** Trabajos que el Electron de este puesto debe imprimir (los reserva al devolverlos). */
export async function listarColaPuesto(puesto: string): Promise<TrabajoColaPuesto[]> {
  const { data } = await api.get<{ items: TrabajoColaPuesto[] }>(
    `/api/ventas/puestos/${encodeURIComponent(puesto)}/cola-impresion`
  )
  return data.items
}

export async function confirmarTrabajoPuesto(
  puesto: string,
  id: number,
  resultado: { ok: true } | { ok: false; error: string }
): Promise<void> {
  await api.post(
    `/api/ventas/puestos/${encodeURIComponent(puesto)}/cola-impresion/${id}/resultado`,
    resultado
  )
}
