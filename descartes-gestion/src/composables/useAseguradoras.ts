import { ref } from 'vue'
import { api } from '@/api/client'

export type AseguradoraItem = {
  codigo: string
  nombre: string
  activo: boolean
}

export type AseguradoraOpcion = {
  value: string
  label: string
  inactiva: boolean
}

const lista = ref<AseguradoraItem[]>([])
let cargando: Promise<void> | null = null

function normalizar(item: Record<string, unknown>): AseguradoraItem {
  return {
    codigo: String(item.codigo ?? '').trim(),
    nombre: String(item.nombre ?? '').trim(),
    activo: item.activo !== false && item.activo !== 0,
  }
}

/** Carga el catálogo completo (activas e inactivas) una vez; `forzar` lo vuelve a pedir. */
export async function cargarAseguradoras(forzar = false): Promise<void> {
  if (!forzar && cargando) return cargando
  cargando = (async () => {
    try {
      const { data } = await api.get('/api/mantenimiento/aseguradoras', { params: { pageSize: 500 } })
      lista.value = ((data.items ?? []) as Record<string, unknown>[]).map(normalizar)
    } catch {
      lista.value = []
      cargando = null
    }
  })()
  return cargando
}

function etiqueta(a: AseguradoraItem): string {
  return a.nombre ? `${a.codigo} - ${a.nombre}` : a.codigo
}

/**
 * Opciones de un selector: solo las activas; si el valor actual es de una aseguradora inactiva
 * (documento histórico) o ya no existe, se conserva para no perderla al mostrar o guardar.
 */
export function opcionesAseguradoras(valorActual: string | null | undefined): AseguradoraOpcion[] {
  const actual = String(valorActual ?? '').trim()
  const opciones: AseguradoraOpcion[] = lista.value
    .filter((a) => a.activo || a.codigo === actual)
    .map((a) => ({ value: a.codigo, label: etiqueta(a) + (a.activo ? '' : ' (inactiva)'), inactiva: !a.activo }))
  if (actual && !opciones.some((o) => o.value === actual)) {
    opciones.push({ value: actual, label: `${actual} (no encontrada)`, inactiva: true })
  }
  return opciones
}

export function nombreAseguradora(codigo: string | null | undefined): string {
  const c = String(codigo ?? '').trim()
  if (!c) return ''
  const a = lista.value.find((x) => x.codigo === c)
  return a ? etiqueta(a) : c
}

export function useAseguradoras() {
  return { lista, cargarAseguradoras, opcionesAseguradoras, nombreAseguradora }
}
