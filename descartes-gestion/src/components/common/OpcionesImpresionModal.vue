<script setup lang="ts">
import { traducir } from '@/i18n/traducir'
import type { ModoImpresionPrecios } from '@/composables/impresionDocumentoA4Shared'

export type { ModoImpresionPrecios }

withDefaults(
  defineProps<{
    open: boolean
    /** «Sin valorar» solo existe para albaranes (copia para el transportista). */
    permitirSinValorar?: boolean
    /**
     * El documento tiene precios distintos del PVP (tarifa, precio cambiado o descuento).
     * Si no, no se ofrecen las versiones con/sin tarifa: serían idénticas.
     */
    conTarifa?: boolean
  }>(),
  { permitirSinValorar: false, conTarifa: true }
)

const emit = defineEmits<{
  elegir: [modo: ModoImpresionPrecios]
  cancelar: []
}>()
</script>

<template>
  <Teleport to="body">
    <div
      v-if="open"
      class="overlay"
      role="dialog"
      aria-modal="true"
      :aria-label="traducir('Opciones de impresión')"
      @click.self="emit('cancelar')"
    >
      <div class="modal">
        <h3>{{ traducir('Opciones de impresión') }}</h3>
        <p v-if="conTarifa">{{ traducir('¿Con qué precios quiere imprimir? Los importes guardados no cambian.') }}</p>
        <p v-else>{{ traducir('Este documento no tiene precios de tarifa. ¿Cómo quiere imprimirlo?') }}</p>
        <div class="opciones">
          <template v-if="conTarifa">
            <button type="button" class="btn primary" @click="emit('elegir', 'cliente')">
              {{ traducir('Con tarifa del cliente') }}
            </button>
            <button type="button" class="btn" @click="emit('elegir', 'pvp')">
              {{ traducir('Sin tarifa (precio de venta al público)') }}
            </button>
            <button type="button" class="btn" @click="emit('elegir', 'ambas')">
              {{ traducir('Ambas versiones (con tarifa y después sin tarifa)') }}
            </button>
          </template>
          <button v-else type="button" class="btn primary" @click="emit('elegir', 'cliente')">
            {{ traducir('Imprimir con precios') }}
          </button>
          <button
            v-if="permitirSinValorar"
            type="button"
            class="btn"
            @click="emit('elegir', 'sin-valorar')"
          >
            {{ traducir('Albarán sin valorar (transportista)') }}
          </button>
        </div>
        <div class="acciones">
          <button type="button" class="btn" @click="emit('cancelar')">{{ traducir('Cancelar') }}</button>
        </div>
      </div>
    </div>
  </Teleport>
</template>

<style scoped>
.overlay {
  position: fixed;
  inset: 0;
  z-index: 1400;
  display: flex;
  align-items: center;
  justify-content: center;
  padding: 1rem;
  background: rgba(15, 23, 42, 0.45);
}
.modal {
  width: min(24rem, 100%);
  display: flex;
  flex-direction: column;
  gap: 0.65rem;
  padding: 1rem 1.1rem;
  background: #fff;
  border: 1px solid #94a3b8;
  border-radius: 8px;
  box-shadow: 0 12px 32px rgba(15, 23, 42, 0.2);
}
h3 {
  margin: 0;
  font-size: 1rem;
  color: #0f172a;
}
p {
  margin: 0;
  font-size: 0.88rem;
  color: #334155;
}
.opciones {
  display: flex;
  flex-direction: column;
  gap: 0.4rem;
}
.acciones {
  display: flex;
  justify-content: flex-end;
}
.btn {
  padding: 0.45rem 0.75rem;
  border: 1px solid #94a3b8;
  border-radius: 4px;
  background: #fff;
  font: inherit;
  font-size: 0.85rem;
  text-align: left;
  cursor: pointer;
}
.btn.primary {
  background: #0f172a;
  color: #fff;
  border-color: #0f172a;
}
</style>
