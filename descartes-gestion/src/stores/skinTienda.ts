import { defineStore } from 'pinia'
import { computed, ref } from 'vue'
import { skinPorId, type SkinRestaurante } from '@/config/restaurante-skins'
import { usePuestoContextoStore } from '@/stores/puestoContexto'

const CLAVE = 'descartes.restSkin'

function leerCache(): Record<string, string> {
  try {
    const bruto = localStorage.getItem(CLAVE)
    const datos = bruto ? JSON.parse(bruto) : {}
    return datos && typeof datos === 'object' ? (datos as Record<string, string>) : {}
  } catch {
    return {}
  }
}

/**
 * Skin de la tienda activa. Lo informan el mapa del restaurante y el contexto del TPV; se recuerda por tienda
 * para que la barra superior ya salga con el aspecto correcto antes de que cargue la pantalla.
 */
export const useSkinTiendaStore = defineStore('skinTienda', () => {
  const puesto = usePuestoContextoStore()
  const porEmpresa = ref<Record<string, string>>(leerCache())

  const skin = computed<SkinRestaurante>(() => skinPorId(porEmpresa.value[puesto.empresaCodigo?.trim() ?? '']))

  /** Recuerda el skin de una tienda (lo que devuelve la API; vacío o desconocido = clásico). */
  function fijar(empresa: string, id: unknown) {
    const codigo = String(empresa ?? '').trim()
    if (!codigo) return
    const valido = skinPorId(String(id ?? '')).id
    if (porEmpresa.value[codigo] === valido) return
    porEmpresa.value = { ...porEmpresa.value, [codigo]: valido }
    try {
      localStorage.setItem(CLAVE, JSON.stringify(porEmpresa.value))
    } catch {
      // Sin almacenamiento local: se aplica en esta sesión.
    }
  }

  return { skin, fijar }
})
