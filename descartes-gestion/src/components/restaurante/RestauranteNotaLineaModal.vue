<script setup lang="ts">
import { traducir } from '@/i18n/traducir'
import { computed, nextTick, ref, watch } from 'vue'
import { listarMensajesCocina } from '@/api/restaurante'
import { extractApiError } from '@/composables/extractApiError'
import { dividirNotas, MAX_NOTAS, unirNotas } from '@/composables/restauranteNotas'
import type { RestMensajePredefinido } from '@/types/restaurante'

/**
 * Notas para cocina ligadas a un producto de la cuenta («sin cebolla», «poco hecho»). Pueden ser varias:
 * cada una sale en su línea de la comanda, justo debajo de su producto.
 * Es distinta del mensaje general de la mesa («marchen segundos»).
 */
const props = defineProps<{
  open: boolean
  empresa: string
  producto: string
  inicial: string
}>()

const emit = defineEmits<{
  cerrar: []
  guardar: [texto: string]
}>()

const MAX = MAX_NOTAS
const textoInput = ref<HTMLInputElement | null>(null)
const notas = ref<string[]>([])
const libre = ref('')
const rapidas = ref<RestMensajePredefinido[]>([])
const cargando = ref(false)
const error = ref('')

/** Caracteres que ocupan todos los mensajes juntos (el límite es común). */
const longitud = computed(() => unirNotas(notas.value).length)

watch(
  () => props.open,
  async (abierto) => {
    if (!abierto) return
    notas.value = dividirNotas(props.inicial)
    libre.value = ''
    error.value = ''
    cargando.value = true
    try {
      rapidas.value = await listarMensajesCocina(props.empresa, 'producto')
    } catch (e: unknown) {
      rapidas.value = []
      error.value = extractApiError(e, traducir('No se pudieron cargar las notas rápidas'))
    } finally {
      cargando.value = false
    }
    await nextTick()
    textoInput.value?.focus()
  }
)

const igual = (a: string, b: string) => a.trim().toLowerCase() === b.trim().toLowerCase()

function seleccionada(m: RestMensajePredefinido): boolean {
  return notas.value.some((n) => igual(n, m.texto))
}

/** Añade un mensaje a la lista; false si ya no cabe en los 80 caracteres. */
function anadirNota(texto: string): boolean {
  const limpio = texto.trim()
  if (!limpio || notas.value.some((n) => igual(n, limpio))) return true
  const candidata = [...notas.value, limpio]
  if (unirNotas(candidata).length > MAX) {
    error.value = traducir('No caben más mensajes: el máximo es de {MAX} caracteres entre todos.', { MAX: MAX })
    return false
  }
  notas.value = candidata
  error.value = ''
  return true
}

/** Pulsar una nota rápida la añade; volver a pulsarla la quita. */
function alternar(m: RestMensajePredefinido) {
  if (seleccionada(m)) {
    notas.value = notas.value.filter((n) => !igual(n, m.texto))
    error.value = ''
  } else {
    anadirNota(m.texto)
  }
}

function quitar(indice: number) {
  notas.value = notas.value.filter((_, i) => i !== indice)
  error.value = ''
}

/** Añade lo escrito como mensaje nuevo; devuelve false si no cabe. */
function anadirLibre(): boolean {
  for (const parte of dividirNotas(libre.value)) {
    if (!anadirNota(parte)) return false
  }
  libre.value = ''
  textoInput.value?.focus()
  return true
}

/** Intro: con texto añade otro mensaje; con el campo vacío guarda. */
function onIntro() {
  if (libre.value.trim()) anadirLibre()
  else guardar()
}

function guardar() {
  if (libre.value.trim() && !anadirLibre()) return
  emit('guardar', unirNotas(notas.value))
}
</script>

<template>
  <div v-if="open" class="overlay" @click.self="emit('cerrar')">
    <form class="panel" @submit.prevent="guardar">
      <header>
        <h2>{{ traducir('Notas para cocina ·') }} {{ producto }}</h2>
        <button type="button" class="cerrar" @click="emit('cerrar')">{{ traducir('Cerrar') }}</button>
      </header>
      <p v-if="error" class="error" role="alert">{{ error }}</p>

      <div v-if="rapidas.length" class="chips" :aria-label="traducir('Notas rápidas')">
        <button
          v-for="m in rapidas"
          :key="m.id"
          type="button"
          class="chip"
          :class="{ 'chip--on': seleccionada(m) }"
          :aria-pressed="seleccionada(m)"
          @click="alternar(m)"
        >
          {{ m.texto }}
        </button>
      </div>
      <p v-else-if="!cargando" class="nota">
        {{ traducir('No hay notas rápidas. Puede crearlas en Restaurante → Salas y mesas, o escribir las notas aquí.') }}
      </p>

      <ul v-if="notas.length" class="tags" :aria-label="traducir('Notas de este producto')">
        <li v-for="(n, i) in notas" :key="n" class="tag">
          <span>{{ n }}</span>
          <button type="button" class="tag-quitar" :aria-label="traducir('Quitar {nota}', { nota: n })" @click="quitar(i)">✕</button>
        </li>
      </ul>

      <label>
        {{ traducir('Otra nota') }}
        <span class="fila">
          <input
            ref="textoInput"
            v-model="libre"
            type="text"
            :maxlength="MAX"
            :placeholder="traducir('Ej.: sin cebolla')"
            @keydown.enter.prevent="onIntro"
          />
          <button type="button" class="anadir" :disabled="!libre.trim()" @click="anadirLibre">{{ traducir('Añadir') }}</button>
        </span>
      </label>
      <p class="contador" :class="{ 'contador--lleno': longitud >= MAX }">{{ longitud }} / {{ MAX }} {{ traducir('caracteres') }}</p>

      <footer>
        <button v-if="inicial" type="button" class="peligro" @click="emit('guardar', '')">{{ traducir('Quitar notas') }}</button>
        <button type="button" @click="emit('cerrar')">{{ traducir('Cancelar') }}</button>
        <button type="submit" class="primary">{{ traducir('Guardar notas') }}</button>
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
  overflow-wrap: anywhere;
}
.cerrar,
footer button,
.anadir {
  min-height: 44px;
  border: 1px solid #64748b;
  background: #fff;
  border-radius: 6px;
  padding: 0.35rem 0.8rem;
  cursor: pointer;
}
.anadir:disabled {
  opacity: 0.45;
  cursor: not-allowed;
}
.primary {
  border-color: #1d4ed8;
  background: #2563eb;
  color: #fff;
  font-weight: 600;
}
.peligro {
  border-color: #b91c1c;
  color: #b91c1c;
  margin-right: auto;
}
.nota {
  margin: 0;
  color: #334155;
  font-size: 0.9rem;
}
.error {
  margin: 0;
  color: #b91c1c;
}
.chips {
  display: flex;
  flex-wrap: wrap;
  gap: 0.4rem;
}
.chip {
  min-height: 44px;
  padding: 0 0.7rem;
  border: 1px solid #93c5fd;
  background: #eff6ff;
  color: #1e3a8a;
  border-radius: 999px;
  cursor: pointer;
}
/* Nota rápida ya añadida: se ve marcada y al pulsarla se quita. */
.chip--on {
  border-color: #1d4ed8;
  background: #2563eb;
  color: #fff;
  font-weight: 600;
}
.tags {
  list-style: none;
  margin: 0;
  padding: 0;
  display: flex;
  flex-direction: column;
  gap: 0.35rem;
}
.tag {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 0.5rem;
  padding: 0.25rem 0.25rem 0.25rem 0.7rem;
  border: 1px solid #fcd34d;
  background: #fffbeb;
  color: #92400e;
  border-radius: 8px;
  font-weight: 600;
  overflow-wrap: anywhere;
}
.tag-quitar {
  flex: none;
  min-width: 44px;
  min-height: 44px;
  border: 0;
  background: transparent;
  color: #b91c1c;
  font-size: 1rem;
  cursor: pointer;
}
label {
  display: flex;
  flex-direction: column;
  gap: 0.2rem;
  font-size: 0.85rem;
}
.fila {
  display: flex;
  gap: 0.4rem;
}
.fila input {
  flex: 1;
  min-width: 0;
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
.contador {
  margin: 0;
  text-align: right;
  font-size: 0.8rem;
  color: #64748b;
}
.contador--lleno {
  color: #b91c1c;
  font-weight: 600;
}
footer {
  display: flex;
  justify-content: flex-end;
  gap: 0.4rem;
}
</style>
