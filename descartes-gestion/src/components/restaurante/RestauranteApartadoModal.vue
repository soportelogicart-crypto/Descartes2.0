<script setup lang="ts">
import { traducir } from '@/i18n/traducir'
import { nextTick, ref, watch } from 'vue'
import { MAX_MENSAJE_TICKET } from '@/composables/restauranteNotas'

/**
 * Mensaje del ticket («ENTRANTES», «PRIMEROS»…). Se guarda como una línea más de la cuenta y, al enviar a
 * cocina, encabeza los productos que se añadan detrás de él. Los botones son los apartados configurados.
 */
const props = defineProps<{ open: boolean; apartados: readonly string[] }>()

const emit = defineEmits<{
  cerrar: []
  anadir: [texto: string]
}>()

const texto = ref('')
const textoInput = ref<HTMLInputElement | null>(null)

watch(
  () => props.open,
  async (abierto) => {
    if (!abierto) return
    texto.value = ''
    await nextTick()
    textoInput.value?.focus()
  },
)

function anadir(t: string) {
  const limpio = t.trim()
  if (limpio) emit('anadir', limpio)
}
</script>

<template>
  <div v-if="open" class="overlay" @click.self="emit('cerrar')">
    <form class="panel" @submit.prevent="anadir(texto)">
      <header>
        <h2>{{ traducir('Mensaje en el ticket') }}</h2>
        <button type="button" class="cerrar" @click="emit('cerrar')">{{ traducir('Cerrar') }}</button>
      </header>
      <p class="nota">
        {{ traducir('Separa los productos por apartados: sale en la comanda encima de los productos que añada después.') }}
      </p>

      <div class="chips" :aria-label="traducir('Apartados habituales')">
        <button v-for="a in apartados" :key="a" type="button" class="chip" @click="anadir(a)">
          {{ a }}
        </button>
      </div>

      <label>
        {{ traducir('Otro mensaje') }}
        <input
          ref="textoInput"
          v-model="texto"
          type="text"
          :maxlength="MAX_MENSAJE_TICKET"
          :placeholder="traducir('Ej.: MENÚ INFANTIL')"
        />
      </label>

      <footer>
        <button type="button" @click="emit('cerrar')">{{ traducir('Cancelar') }}</button>
        <button type="submit" class="primary" :disabled="!texto.trim()">{{ traducir('Añadir al ticket') }}</button>
      </footer>
    </form>
  </div>
</template>

<style scoped>
.overlay {
  position: fixed;
  inset: 0;
  z-index: 5200;
  display: flex;
  align-items: center;
  justify-content: center;
  background: rgba(15, 23, 42, 0.45);
  padding: 1rem;
}
.panel {
  width: min(32rem, 100%);
  max-height: 94vh;
  overflow: auto;
  background: #fff;
  color: #0f172a;
  border-radius: 12px;
  padding: 1rem 1.1rem;
  display: flex;
  flex-direction: column;
  gap: 0.75rem;
  box-sizing: border-box;
}
header {
  display: flex;
  justify-content: space-between;
  align-items: center;
  gap: 0.5rem;
}
h2 {
  margin: 0;
  font-size: 1.1rem;
}
.cerrar,
footer button {
  min-height: 44px;
  border: 1px solid #64748b;
  background: #fff;
  border-radius: 6px;
  padding: 0.35rem 0.8rem;
  cursor: pointer;
}
.primary {
  border-color: #1d4ed8;
  background: #2563eb;
  color: #fff;
  font-weight: 600;
}
.primary:disabled {
  opacity: 0.5;
}
.nota {
  margin: 0;
  color: #334155;
  font-size: 0.9rem;
}
.chips {
  display: flex;
  flex-wrap: wrap;
  gap: 0.4rem;
}
.chip {
  min-height: 48px;
  padding: 0 0.9rem;
  border: 1px solid #93c5fd;
  background: #eff6ff;
  color: #1e3a8a;
  border-radius: 999px;
  font-weight: 700;
  cursor: pointer;
}
label {
  display: flex;
  flex-direction: column;
  gap: 0.2rem;
  font-size: 0.85rem;
}
input {
  min-height: 44px;
  border: 1px solid #cbd5e1;
  border-radius: 6px;
  padding: 0.35rem 0.5rem;
  font: inherit;
  /* 16 px como mínimo: con menos, Safari/iOS amplía la página al enfocar el campo. */
  font-size: 16px;
  box-sizing: border-box;
}
footer {
  display: flex;
  justify-content: flex-end;
  gap: 0.4rem;
}
</style>
