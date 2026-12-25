<script setup lang="ts">
import { traducir } from '@/i18n/traducir'
import { nextTick, ref, watch } from 'vue'
import {
  enviarMensajeCuenta,
  listarCocinasRestaurante,
  listarMensajesCocina,
} from '@/api/restaurante'
import { extractApiError } from '@/composables/extractApiError'
import type { RestCocina, RestEnvioMensaje, RestMensajePredefinido } from '@/types/restaurante'

const props = defineProps<{
  open: boolean
  empresa: string
  puesto: string
  tipo: string
  albaran: number
  mesaNombre: string
}>()

const emit = defineEmits<{
  cerrar: []
  enviado: [resultado: RestEnvioMensaje]
}>()

const textoInput = ref<HTMLInputElement | null>(null)
const texto = ref('')
/** Cocinas elegidas; vacío = todas. */
const seleccion = ref<number[]>([])
const cocinas = ref<RestCocina[]>([])
const predefinidos = ref<RestMensajePredefinido[]>([])
const cargando = ref(false)
const enviando = ref(false)
const error = ref('')

watch(
  () => props.open,
  async (abierto) => {
    if (!abierto) return
    texto.value = ''
    seleccion.value = []
    error.value = ''
    cargando.value = true
    try {
      const [c, m] = await Promise.all([listarCocinasRestaurante(props.empresa), listarMensajesCocina(props.empresa, 'mesa')])
      cocinas.value = c
      predefinidos.value = m
    } catch (e: unknown) {
      error.value = extractApiError(e, traducir('No se pudieron cargar las cocinas o los mensajes'))
    } finally {
      cargando.value = false
    }
    await nextTick()
    textoInput.value?.focus()
  }
)

function alternarCocina(codigo: number) {
  seleccion.value = seleccion.value.includes(codigo)
    ? seleccion.value.filter((c) => c !== codigo)
    : [...seleccion.value, codigo]
}

function elegir(m: RestMensajePredefinido) {
  texto.value = m.texto
  textoInput.value?.focus()
}

async function enviar() {
  const t = texto.value.trim()
  if (!t) {
    error.value = traducir('Escriba o elija un mensaje')
    return
  }
  enviando.value = true
  error.value = ''
  try {
    const resultado = await enviarMensajeCuenta(
      props.empresa,
      props.tipo || 'A',
      props.albaran,
      props.puesto,
      seleccion.value,
      t
    )
    emit('enviado', resultado)
  } catch (e: unknown) {
    error.value = extractApiError(e, traducir('No se pudo enviar el mensaje'))
  } finally {
    enviando.value = false
  }
}
</script>

<template>
  <div v-if="open" class="overlay" @click.self="emit('cerrar')">
    <form class="panel" @submit.prevent="enviar">
      <header>
        <h2>{{ traducir('Mensaje a cocina ·') }} {{ mesaNombre || traducir('Mesa') }}</h2>
        <button type="button" class="cerrar" @click="emit('cerrar')">{{ traducir('Cerrar') }}</button>
      </header>
      <p v-if="error" class="error" role="alert">{{ error }}</p>
      <p v-if="cargando" class="nota">{{ traducir('Cargando…') }}</p>

      <fieldset class="cocinas">
        <legend>{{ traducir('Enviar a') }}</legend>
        <label class="cocina-op" :class="{ marcada: seleccion.length === 0 }">
          <input type="checkbox" :checked="seleccion.length === 0" @change="seleccion = []" />
          {{ traducir('Todas las cocinas') }}
        </label>
        <label
          v-for="c in cocinas"
          :key="c.codigo"
          class="cocina-op"
          :class="{ marcada: seleccion.includes(c.codigo) }"
        >
          <input type="checkbox" :checked="seleccion.includes(c.codigo)" @change="alternarCocina(c.codigo)" />
          {{ c.descripcion || traducir('Cocina ') + c.codigo }}
        </label>
      </fieldset>

      <div v-if="predefinidos.length" class="chips" :aria-label="traducir('Mensajes predefinidos')">
        <button v-for="m in predefinidos" :key="m.id" type="button" class="chip" @click="elegir(m)">
          {{ m.texto }}
        </button>
      </div>
      <p v-else-if="!cargando" class="nota">
        {{ traducir('No hay mensajes predefinidos. Puede crearlos en Restaurante → Salas y mesas.') }}
      </p>

      <label>
        {{ traducir('Mensaje') }}
        <input ref="textoInput" v-model="texto" type="text" maxlength="200" :placeholder="traducir('Ej.: sin sal en la mesa 4')" />
      </label>

      <footer>
        <button type="button" @click="emit('cerrar')">{{ traducir('Cancelar') }}</button>
        <button type="submit" class="primary" :disabled="enviando || !texto.trim()">
          {{ enviando ? traducir('Enviando…') : traducir('Enviar a cocina') }}
        </button>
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
.cocinas {
  display: flex;
  flex-wrap: wrap;
  gap: 0.4rem;
  margin: 0;
  padding: 0;
  border: 0;
  min-width: 0;
}
.cocinas legend {
  padding: 0;
  margin-bottom: 0.3rem;
  font-size: 0.85rem;
}
.cocina-op {
  flex-direction: row;
  align-items: center;
  gap: 0.45rem;
  min-height: 44px;
  padding: 0 0.8rem;
  border: 1px solid #cbd5e1;
  border-radius: 8px;
  font-size: 1rem;
  cursor: pointer;
}
.cocina-op.marcada {
  border-color: #2563eb;
  background: #eff6ff;
  font-weight: 600;
}
.cocina-op input {
  min-height: 0;
  width: 1.2rem;
  height: 1.2rem;
  padding: 0;
}
label {
  display: flex;
  flex-direction: column;
  gap: 0.2rem;
  font-size: 0.85rem;
}
input,
select {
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
