import { onBeforeUnmount, ref, watch, type Ref } from 'vue'
import { api } from '@/api/client'

export type CreditoCliente = {
  concedido: number
  consumido: number
  consumidoComercial: number
  /** null = el cliente no tiene límite de crédito. */
  disponible: number | null
  sinLimite: boolean
}

export type ContextoClienteDocumento = {
  cliente: string
  empresa: string
  aseguradora: { codigo: string | null; nombre: string | null; origen: 'cliente' | 'tienda' | null }
  credito: CreditoCliente | null
}

/**
 * Aseguradora propuesta y crédito (concedido, consumido, disponible) del cliente elegido en un
 * pedido o albarán. Se vuelve a pedir al cambiar de cliente o de empresa.
 */
export function useClienteContextoDocumento(
  empresa: Ref<string | null | undefined>,
  cliente: Ref<string | null | undefined>,
  onContexto?: (ctx: ContextoClienteDocumento) => void
) {
  const contexto = ref<ContextoClienteDocumento | null>(null)
  const cargando = ref(false)
  let temporizador: ReturnType<typeof setTimeout> | null = null
  let peticion = 0

  async function cargar() {
    const cli = String(cliente.value ?? '').trim()
    const emp = String(empresa.value ?? '').trim()
    if (!cli) {
      contexto.value = null
      return
    }
    const mia = ++peticion
    cargando.value = true
    try {
      const { data } = await api.get('/api/ventas/contexto-cliente', {
        params: { cliente: cli, empresa: emp },
      })
      if (mia !== peticion) return
      contexto.value = data as ContextoClienteDocumento
      onContexto?.(contexto.value)
    } catch {
      if (mia === peticion) contexto.value = null
    } finally {
      if (mia === peticion) cargando.value = false
    }
  }

  watch(
    [empresa, cliente],
    () => {
      if (temporizador) clearTimeout(temporizador)
      temporizador = setTimeout(() => {
        temporizador = null
        void cargar()
      }, 300)
    },
    { immediate: true }
  )

  onBeforeUnmount(() => {
    if (temporizador) clearTimeout(temporizador)
    peticion++
  })

  return { contexto, cargando, recargar: cargar }
}
