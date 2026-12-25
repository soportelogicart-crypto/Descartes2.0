<script setup lang="ts">
import { traducir } from '@/i18n/traducir'
import { nextTick, ref, watch } from 'vue'
import { api } from '@/api/client'
import { extractApiError } from '@/composables/useMantenimiento'
import TpvTecladoAlfanumerico from '@/components/tpv/TpvTecladoAlfanumerico.vue'

const props = defineProps<{
  open: boolean
  empresa: string
}>()

const emit = defineEmits<{
  cerrar: []
  creado: [codigo: string]
}>()

const nombreInput = ref<HTMLInputElement | null>(null)
const codigoInput = ref<HTMLInputElement | null>(null)
const guardando = ref(false)
const error = ref('')
const codigoAutomatico = ref(false)
const formas = ref<{ codigo: string; descripcion: string }[]>([])
const tecladoVisible = ref(false)

type CampoTexto = 'codigo' | 'nombre' | 'nif' | 'telefono1' | 'direccion' | 'codigoPostal' | 'poblacion'
const campoActivo = ref<CampoTexto>('nombre')
const inputActivo = ref<HTMLInputElement | null>(null)

function enfocarCampo(campo: CampoTexto, event: FocusEvent) {
  campoActivo.value = campo
  inputActivo.value = event.target instanceof HTMLInputElement ? event.target : null
}

async function restaurarFoco() {
  await nextTick()
  inputActivo.value?.focus()
}

function teclear(t: string) {
  const campo = campoActivo.value
  if (campo === 'codigo' && codigoAutomatico.value) return
  const actual = form.value[campo]
  const max = inputActivo.value?.maxLength ?? -1
  if (max > 0 && actual.length >= max) return
  form.value = { ...form.value, [campo]: actual + t }
  void restaurarFoco()
}

function borrarUno() {
  const campo = campoActivo.value
  if (campo === 'codigo' && codigoAutomatico.value) return
  form.value = { ...form.value, [campo]: form.value[campo].slice(0, -1) }
  void restaurarFoco()
}

function limpiarCampo() {
  const campo = campoActivo.value
  if (campo === 'codigo' && codigoAutomatico.value) return
  form.value = { ...form.value, [campo]: '' }
  void restaurarFoco()
}

const form = ref(vacio())

function vacio() {
  return {
    codigo: '',
    nombre: '',
    nif: '',
    telefono1: '',
    direccion: '',
    codigoPostal: '',
    poblacion: '',
    formaPago: '',
  }
}

watch(
  () => props.open,
  async (abierto) => {
    if (!abierto) return
    form.value = vacio()
    error.value = ''
    codigoAutomatico.value = false
    await Promise.all([cargarCodigo(), cargarFormas()])
    await nextTick()
    if (codigoAutomatico.value) {
      campoActivo.value = 'nombre'
      inputActivo.value = nombreInput.value
      nombreInput.value?.focus()
    } else {
      campoActivo.value = 'codigo'
      inputActivo.value = codigoInput.value
      codigoInput.value?.focus()
    }
  }
)

async function cargarCodigo() {
  try {
    const { data } = await api.get('/api/mantenimiento/clientes/siguiente-codigo', {
      params: { empresa: props.empresa || undefined },
    })
    if (data.automatico && data.codigo) {
      form.value = { ...form.value, codigo: String(data.codigo) }
      codigoAutomatico.value = true
    }
  } catch (e: unknown) {
    error.value = extractApiError(e, traducir('No se pudo obtener el código de cliente'))
  }
}

async function cargarFormas() {
  try {
    const { data } = await api.get('/api/mantenimiento/formas-pago', {
      params: { pageSize: 500, activo: true },
    })
    const items = Array.isArray(data?.items) ? data.items : []
    formas.value = items
      .map((f: { codigo?: string; descripcion?: string; nombre?: string }) => ({
        codigo: String(f.codigo ?? '').trim(),
        descripcion: String(f.descripcion ?? f.nombre ?? f.codigo ?? '').trim(),
      }))
      .filter((f: { codigo: string }) => f.codigo !== '')
  } catch {
    formas.value = []
  }
}

async function guardar() {
  if (guardando.value) return
  const nombre = form.value.nombre.trim()
  const nif = form.value.nif.trim()
  const formaPago = form.value.formaPago.trim()
  const codigo = form.value.codigo.trim()
  if (!codigo) {
    error.value = traducir('El código de cliente es obligatorio.')
    return
  }
  if (!nombre) {
    error.value = traducir('La razón social es obligatoria.')
    return
  }
  if (!nif) {
    error.value = traducir('El NIF es obligatorio.')
    return
  }
  if (!formaPago) {
    error.value = traducir('Debe asignar una forma de pago al cliente.')
    return
  }
  const direccion = form.value.direccion.trim()
  const codigoPostal = form.value.codigoPostal.trim()
  const poblacion = form.value.poblacion.trim()
  guardando.value = true
  error.value = ''
  try {
    const { data } = await api.post('/api/mantenimiento/clientes', {
      codigo,
      nombre,
      nif,
      telefono1: form.value.telefono1.trim(),
      direccion,
      codigoPostal,
      poblacion,
      formaPago,
      tiendaCodigo: props.empresa,
      direccionEnvio: direccion,
      codigoPostalEnvio: codigoPostal,
      poblacionEnvio: poblacion,
      pais: 'España',
      paisEnvio: 'España',
    })
    const creado = String(data?.codigo ?? codigo).trim()
    emit('creado', creado)
  } catch (e: unknown) {
    error.value = extractApiError(e, traducir('No se pudo crear el cliente'))
  } finally {
    guardando.value = false
  }
}
</script>

<template>
  <div v-if="open" class="overlay" @click.self="emit('cerrar')">
    <form class="panel" :class="{ ancha: tecladoVisible }" @submit.prevent="guardar">
      <header>
        <h2>{{ traducir('Nuevo cliente') }}</h2>
        <div class="header-acciones">
          <button
            type="button"
            class="teclado-btn"
            :class="{ activo: tecladoVisible }"
            :title="traducir('Teclado en pantalla')"
            @click="tecladoVisible = !tecladoVisible"
          >
            {{ traducir('TECLADO') }}
          </button>
          <button type="button" class="cerrar" @click="emit('cerrar')">{{ traducir('Cerrar') }}</button>
        </div>
      </header>
      <p class="nota">{{ traducir('Alta corta. El NIF es obligatorio. El resto de la ficha se completa después en Mantenimiento.') }}</p>
      <p v-if="error" class="error">{{ error }}</p>
      <div class="campos">
        <label v-if="!codigoAutomatico">
          {{ traducir('Código') }}
          <input ref="codigoInput" v-model="form.codigo" maxlength="9" required @focus="enfocarCampo('codigo', $event)" />
        </label>
        <label v-else>
          {{ traducir('Código') }}
          <input :value="form.codigo" readonly />
        </label>
        <label class="ancho">
          {{ traducir('Razón social') }}
          <input ref="nombreInput" v-model="form.nombre" maxlength="50" required @focus="enfocarCampo('nombre', $event)" />
        </label>
        <label>
          {{ traducir('NIF') }}
          <input v-model="form.nif" maxlength="15" required @focus="enfocarCampo('nif', $event)" />
        </label>
        <label>
          {{ traducir('Teléfono') }}
          <input v-model="form.telefono1" maxlength="15" @focus="enfocarCampo('telefono1', $event)" />
        </label>
        <label class="ancho">
          {{ traducir('Dirección') }}
          <input v-model="form.direccion" maxlength="50" @focus="enfocarCampo('direccion', $event)" />
        </label>
        <label>
          {{ traducir('Código postal') }}
          <input v-model="form.codigoPostal" maxlength="8" @focus="enfocarCampo('codigoPostal', $event)" />
        </label>
        <label>
          {{ traducir('Población') }}
          <input v-model="form.poblacion" maxlength="50" @focus="enfocarCampo('poblacion', $event)" />
        </label>
        <label class="ancho">
          {{ traducir('Forma de pago') }}
          <select v-model="form.formaPago" required>
            <option value="">{{ traducir('Seleccione') }}</option>
            <option v-for="f in formas" :key="f.codigo" :value="f.codigo">
              {{ f.codigo }} — {{ f.descripcion }}
            </option>
          </select>
        </label>
      </div>
      <TpvTecladoAlfanumerico
        v-if="tecladoVisible"
        @tecla="teclear"
        @borrar="borrarUno"
        @limpiar="limpiarCampo"
      />
      <footer>
        <button type="button" @click="emit('cerrar')">{{ traducir('Cancelar') }}</button>
        <button type="submit" class="primary" :disabled="guardando">
          {{ guardando ? traducir('Guardando…') : traducir('Crear y usar en la venta') }}
        </button>
      </footer>
    </form>
  </div>
</template>

<style scoped>
.overlay {
  position: fixed;
  inset: 0;
  z-index: 40;
  display: flex;
  align-items: center;
  justify-content: center;
  background: rgba(15, 23, 42, 0.45);
  padding: 1rem;
}
.panel {
  width: min(36rem, 100%);
  max-height: 94vh;
  overflow: auto;
  background: #fff;
  color: #0f172a;
  border-radius: 8px;
  padding: 1rem 1.1rem;
  display: flex;
  flex-direction: column;
  gap: 0.75rem;
  transition: width 0.1s linear;
}
.panel.ancha {
  width: min(46rem, 100%);
}
header {
  display: flex;
  justify-content: space-between;
  align-items: center;
  gap: 0.5rem;
}
.header-acciones {
  display: flex;
  align-items: center;
  gap: 0.45rem;
}
.teclado-btn {
  border: 1px solid #64748b;
  background: #fff;
  color: #0f172a;
  border-radius: 5px;
  padding: 0.35rem 0.7rem;
  font-weight: 600;
  cursor: pointer;
}
.teclado-btn.activo {
  border-color: #1d4ed8;
  background: #dbeafe;
  color: #1e40af;
}
h2 {
  margin: 0;
  font-size: 1.1rem;
}
.cerrar,
footer button {
  border: 1px solid #64748b;
  background: #fff;
  border-radius: 5px;
  padding: 0.35rem 0.7rem;
  cursor: pointer;
}
.primary {
  border-color: #1d4ed8;
  background: #2563eb;
  color: #fff;
  font-weight: 600;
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
.campos {
  display: grid;
  grid-template-columns: 1fr 1fr;
  gap: 0.55rem 0.75rem;
}
label {
  display: flex;
  flex-direction: column;
  gap: 0.2rem;
  font-size: 0.85rem;
}
.ancho {
  grid-column: 1 / -1;
}
input,
select {
  border: 1px solid #cbd5e1;
  border-radius: 4px;
  padding: 0.35rem 0.45rem;
  font: inherit;
}
footer {
  display: flex;
  justify-content: flex-end;
  gap: 0.4rem;
}
</style>
