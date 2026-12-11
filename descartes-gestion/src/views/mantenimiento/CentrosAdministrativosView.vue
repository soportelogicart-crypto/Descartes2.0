<script setup lang="ts">
import { traducir } from '@/i18n/traducir'
import { computed, nextTick, onMounted, ref, watch } from 'vue'
import { useMantenimiento, extractApiError } from '@/composables/useMantenimiento'
import { usePermisos } from '@/composables/usePermisos'
import {
  getGridColumns,
  type GridFila,
} from '@/config/entidad-grid-columns'
import {
  aplicarFiltrosColumnas,
  filtrosIniciales,
  type ColumnFilter,
} from '@/composables/useGridColumnFilters'
import { lookupCodigoPostal, normalizeCodigoPostal } from '@/composables/useCodigoPostalLookup'
import EntidadGrid from '@/components/mantenimiento/EntidadGrid.vue'
import MantenimientoListadoButton from '@/components/mantenimiento/MantenimientoListadoButton.vue'
import ConfirmDialog from '@/components/common/ConfirmDialog.vue'
import ToolIcon from '@/components/common/ToolIcon.vue'

type CentroFila = GridFila & {
  codigo?: string
  descripcion?: string
  direccion?: string
  codigoPostal?: string
  poblacion?: string
  provincia?: string
  codigoPais?: string
}

const columnas = getGridColumns('centros-administrativos') ?? []
const FILTER_KEYS = ['codigo', 'descripcion', 'direccion', 'codigoPostal', 'poblacion', 'provincia', 'codigoPais']

const { puede } = usePermisos()
const { items, loading, error, listar, obtener, crear, actualizar, eliminar } =
  useMantenimiento('centros-administrativos')

const puedeVer = computed(() => puede('centros-administrativos', 'ver'))
const puedeCrear = computed(() => puede('centros-administrativos', 'crear'))
const puedeEditar = computed(() => puede('centros-administrativos', 'editar'))
const puedeEliminar = computed(() => puede('centros-administrativos', 'eliminar'))

const vista = ref<'grid' | 'ficha'>('grid')
const filas = ref<CentroFila[]>([])
const indiceSeleccionado = ref<number>(-1)
const filtros = ref<Record<string, ColumnFilter>>(filtrosIniciales(FILTER_KEYS))
const busqueda = ref('')

const ficha = ref<Record<string, string>>({})
const esNuevo = ref(false)
const modoEdicion = ref(false)
const camposInvalidos = ref<string[]>([])

const mensaje = ref('')
const mensajeTipo = ref<'ok' | 'error'>('ok')

const confirmBorrarOpen = ref(false)
const avisoModalOpen = ref(false)
const avisoModalTitulo = ref('')
const avisoModalMensaje = ref('')
const avisoCampoEnfocar = ref<string | null>(null)

const codigoInput = ref<HTMLInputElement | null>(null)
const descripcionInput = ref<HTMLInputElement | null>(null)

const filasFiltradas = computed(() =>
  aplicarFiltrosColumnas(filas.value, filtros.value)
)

const filaSeleccionada = computed(() =>
  indiceSeleccionado.value >= 0 ? filasFiltradas.value[indiceSeleccionado.value] ?? null : null
)

const soloLecturaFicha = computed(() => {
  if (esNuevo.value) return !puedeCrear.value
  return !modoEdicion.value || !puedeEditar.value
})

const indiceFicha = computed(() => {
  if (esNuevo.value || !ficha.value.codigo) return -1
  return filas.value.findIndex((f) => String(f.codigo ?? '') === String(ficha.value.codigo ?? ''))
})

const totalFicha = computed(() => filas.value.length)

function mostrarAviso(texto: string, tipo: 'ok' | 'error' = 'ok') {
  mensaje.value = texto
  mensajeTipo.value = tipo
}

function mostrarAvisoModal(titulo: string, texto: string, campo?: string) {
  avisoModalTitulo.value = titulo
  avisoModalMensaje.value = texto
  avisoCampoEnfocar.value = campo ?? null
  avisoModalOpen.value = true
}

function cerrarAvisoModal() {
  avisoModalOpen.value = false
  if (avisoCampoEnfocar.value) {
    const key = avisoCampoEnfocar.value
    avisoCampoEnfocar.value = null
    nextTick(() => {
      const el = document.querySelector<HTMLElement>(`[data-field-key="${key}"]`)
      el?.focus()
    })
  }
}

function esCampoInvalido(key: string) {
  return camposInvalidos.value.includes(key)
}

function limpiarCampoInvalido(key: string) {
  if (camposInvalidos.value.includes(key)) {
    camposInvalidos.value = camposInvalidos.value.filter((k) => k !== key)
  }
}

async function cargar() {
  mensaje.value = ''
  const params: Record<string, string | number | boolean> = { limit: 500 }
  if (busqueda.value.trim()) params.q = busqueda.value.trim()
  await listar(params)
  filas.value = (items.value as CentroFila[]).map((row) => ({ ...row }))
  if (indiceSeleccionado.value >= filasFiltradas.value.length) {
    indiceSeleccionado.value = -1
  }
}

onMounted(() => {
  if (puedeVer.value) {
    void cargar()
  }
})

function seleccionar(index: number) {
  indiceSeleccionado.value = index
}

function crearFichaVacia(): Record<string, string> {
  return {
    codigo: '',
    descripcion: '',
    direccion: '',
    codigoPostal: '',
    poblacion: '',
    provincia: '',
    codigoPais: 'ESP',
  }
}

async function abrirFichaPorCodigo(codigo: string) {
  mensaje.value = ''
  camposInvalidos.value = []
  try {
    const data = await obtener(codigo)
    ficha.value = {
      codigo: String(data.codigo ?? ''),
      descripcion: String(data.descripcion ?? ''),
      direccion: String(data.direccion ?? ''),
      codigoPostal: String(data.codigoPostal ?? ''),
      poblacion: String(data.poblacion ?? ''),
      provincia: String(data.provincia ?? ''),
      codigoPais: String(data.codigoPais ?? ''),
    }
    esNuevo.value = false
    modoEdicion.value = false
    vista.value = 'ficha'
  } catch (e: unknown) {
    mostrarAviso(extractApiError(e, 'No se pudo cargar el centro administrativo'), 'error')
  }
}

async function abrirFicha(index?: number) {
  const idx = index ?? indiceSeleccionado.value
  if (idx === null || idx < 0) return
  const fila = filasFiltradas.value[idx]
  if (!fila?.codigo) return
  await abrirFichaPorCodigo(String(fila.codigo))
}

function onNuevo() {
  if (!puedeCrear.value) return
  mensaje.value = ''
  camposInvalidos.value = []
  ficha.value = crearFichaVacia()
  esNuevo.value = true
  modoEdicion.value = true
  vista.value = 'ficha'
  nextTick(() => codigoInput.value?.focus())
}

function onModificar() {
  if (!puedeEditar.value || esNuevo.value) return
  mensaje.value = ''
  camposInvalidos.value = []
  modoEdicion.value = true
  nextTick(() => descripcionInput.value?.focus())
}

let ultimoCpBuscado = ''
async function autocompletarPorCp(raw: string) {
  if (soloLecturaFicha.value) return
  const cp = normalizeCodigoPostal(raw)
  if (cp.length < 5 || cp === ultimoCpBuscado) return
  ultimoCpBuscado = cp
  try {
    const data = await lookupCodigoPostal(cp)
    if (!data) return
    if (data.poblacion) {
      ficha.value.poblacion = data.poblacion
      limpiarCampoInvalido('poblacion')
    }
    if (data.provincia) {
      ficha.value.provincia = data.provincia
      limpiarCampoInvalido('provincia')
    }
  } catch {
    // Si no se encuentra el CP, el usuario puede rellenar manualmente.
  }
}

watch(
  () => ficha.value.codigoPostal,
  (val) => {
    if (soloLecturaFicha.value) return
    const cp = normalizeCodigoPostal(String(val ?? ''))
    if (cp.length === 5) {
      void autocompletarPorCp(cp)
    } else if (cp.length < 5) {
      ultimoCpBuscado = ''
    }
  }
)

const CAMPOS_OBLIGATORIOS: { key: string; etiqueta: string }[] = [
  { key: 'codigo', etiqueta: 'Código' },
  { key: 'descripcion', etiqueta: 'Descripción' },
  { key: 'direccion', etiqueta: 'Dirección' },
  { key: 'codigoPostal', etiqueta: 'C.Postal' },
  { key: 'poblacion', etiqueta: 'Población' },
  { key: 'provincia', etiqueta: 'Provincia' },
  { key: 'codigoPais', etiqueta: 'País' },
]

async function onGuardarFicha() {
  if (soloLecturaFicha.value) return
  const faltan = CAMPOS_OBLIGATORIOS.filter((c) => !String(ficha.value[c.key] ?? '').trim())
  if (faltan.length > 0) {
    camposInvalidos.value = faltan.map((c) => c.key)
    mostrarAvisoModal(
      'Campos obligatorios',
      `Debe completar: ${faltan.map((c) => c.etiqueta).join(', ')}.`,
      faltan[0].key
    )
    return
  }

  const payload = {
    codigo: String(ficha.value.codigo ?? '').trim(),
    descripcion: String(ficha.value.descripcion ?? '').trim(),
    direccion: String(ficha.value.direccion ?? '').trim(),
    codigoPostal: String(ficha.value.codigoPostal ?? '').trim(),
    poblacion: String(ficha.value.poblacion ?? '').trim(),
    provincia: String(ficha.value.provincia ?? '').trim(),
    codigoPais: String(ficha.value.codigoPais ?? '').trim().toUpperCase(),
  }

  try {
    if (esNuevo.value) {
      const creado = await crear(payload)
      mostrarAviso('Centro administrativo creado correctamente', 'ok')
      await cargar()
      await abrirFichaPorCodigo(String(creado.codigo ?? payload.codigo))
    } else {
      const codigo = payload.codigo
      await actualizar(codigo, payload)
      mostrarAviso('Centro administrativo actualizado', 'ok')
      await cargar()
      await abrirFichaPorCodigo(codigo)
    }
    modoEdicion.value = false
    esNuevo.value = false
  } catch (e: unknown) {
    const msg = extractApiError(e, 'No se pudo guardar el centro administrativo')
    if (/ya existe|duplicad/i.test(msg)) {
      camposInvalidos.value = ['codigo']
      mostrarAvisoModal('Código duplicado', msg, 'codigo')
      return
    }
    mostrarAvisoModal('Error al guardar', msg)
  }
}

function onCancelarFicha() {
  if (esNuevo.value) {
    volverAlGrid()
    return
  }
  modoEdicion.value = false
  camposInvalidos.value = []
  if (ficha.value.codigo) {
    void abrirFichaPorCodigo(String(ficha.value.codigo))
  }
}

function solicitarBorrar() {
  if (!puedeEliminar.value) return
  if (vista.value === 'ficha' && (esNuevo.value || !ficha.value.codigo)) return
  if (vista.value === 'grid' && !filaSeleccionada.value?.codigo) return
  confirmBorrarOpen.value = true
}

async function confirmarBorrar() {
  confirmBorrarOpen.value = false
  const codigo =
    vista.value === 'ficha'
      ? String(ficha.value.codigo ?? '')
      : String(filaSeleccionada.value?.codigo ?? '')
  if (!codigo) return
  try {
    await eliminar(codigo)
    mostrarAviso('Centro administrativo eliminado', 'ok')
    await cargar()
    if (vista.value === 'ficha') {
      volverAlGrid()
    }
  } catch (e: unknown) {
    mostrarAviso(extractApiError(e, 'No se pudo eliminar el centro administrativo'), 'error')
  }
}

function volverAlGrid() {
  vista.value = 'grid'
  modoEdicion.value = false
  esNuevo.value = false
  camposInvalidos.value = []
  ficha.value = {}
}

async function onPrimero() {
  if (totalFicha.value === 0) return
  const fila = filas.value[0]
  if (fila?.codigo) await abrirFichaPorCodigo(String(fila.codigo))
}
async function onAnterior() {
  if (indiceFicha.value <= 0) return
  const fila = filas.value[indiceFicha.value - 1]
  if (fila?.codigo) await abrirFichaPorCodigo(String(fila.codigo))
}
async function onSiguiente() {
  if (indiceFicha.value < 0 || indiceFicha.value >= totalFicha.value - 1) return
  const fila = filas.value[indiceFicha.value + 1]
  if (fila?.codigo) await abrirFichaPorCodigo(String(fila.codigo))
}
async function onUltimo() {
  if (totalFicha.value === 0) return
  const fila = filas.value[totalFicha.value - 1]
  if (fila?.codigo) await abrirFichaPorCodigo(String(fila.codigo))
}
</script>

<template>
  <section class="centros-view">
    <h2>{{ traducir('Centros administrativos') }}</h2>

    <p v-if="!puedeVer" class="flash flash-error">No tiene permiso para ver centros administrativos.</p>

    <template v-else>
      <p v-if="mensaje" class="flash" :class="`flash-${mensajeTipo}`" role="alert">{{ mensaje }}</p>
      <p v-if="error" class="flash flash-error" role="alert">{{ error }}</p>

      <template v-if="vista === 'grid'">
        <div class="mantenimiento-listado">
          <div class="toolbar">
            <MantenimientoListadoButton
              titulo="Centros administrativos"
              :columnas="columnas"
              :filas="filasFiltradas"
              @aviso="mensaje = $event ?? ''"
            />
            <button
              v-if="puedeCrear"
              type="button"
              class="tool-btn"
              :disabled="loading"
              @click="onNuevo"
            >
              <ToolIcon name="nuevo" />
              <span>{{ traducir('Nuevo') }}</span>
            </button>
            <button
              type="button"
              class="tool-btn"
              :disabled="!filaSeleccionada"
              @click="abrirFicha()"
            >
              <ToolIcon name="ficha" />
              <span>{{ traducir('Ficha') }}</span>
            </button>

            <input
              v-model="busqueda"
              class="toolbar-search"
              :placeholder="traducir('Buscar...')"
              @keyup.enter="cargar"
            />
            <button type="button" class="tool-btn" :disabled="loading" @click="cargar">
              <ToolIcon name="buscar" />
              <span>{{ traducir('Buscar') }}</span>
            </button>

            <div class="toolbar-spacer"></div>

            <button
              v-if="puedeEliminar"
              type="button"
              class="tool-btn danger"
              :disabled="loading || !filaSeleccionada"
              @click="solicitarBorrar"
            >
              <ToolIcon name="borrar" />
              <span>{{ traducir('Eliminar') }}</span>
            </button>
          </div>

          <EntidadGrid
            :columns="columnas"
            :filas="filasFiltradas"
            :indice-seleccionado="indiceSeleccionado"
            :filterable-keys="FILTER_KEYS"
            v-model:filters="filtros"
            readonly
            :loading="loading"
            @seleccionar="seleccionar"
            @abrir="abrirFicha"
          />

          <p class="hint">
            Use <strong>{{ traducir('Nuevo') }}</strong> para dar de alta un centro administrativo.
            Doble clic o <strong>{{ traducir('Ficha') }}</strong> abre el detalle.
          </p>
        </div>
      </template>

      <template v-else>
        <div class="sticky-chrome">
          <button type="button" class="btn-volver" @click="volverAlGrid">
            {{ traducir('← Volver a la rejilla') }}
          </button>

          <div class="toolbar ficha-toolbar">
            <div class="toolbar-group">
              <button type="button" class="tool-btn" :disabled="loading || !puedeCrear" @click="onNuevo">
                <ToolIcon name="nuevo" />
                <span>{{ traducir('Nuevo') }}</span>
              </button>
              <button
                type="button"
                class="tool-btn"
                :disabled="loading || !puedeEditar || modoEdicion || esNuevo"
                @click="onModificar"
              >
                <ToolIcon name="modificar" />
                <span>{{ traducir('Modificar') }}</span>
              </button>
              <button
                type="button"
                class="tool-btn"
                :disabled="loading || !puedeEliminar || esNuevo"
                @click="solicitarBorrar"
              >
                <ToolIcon name="borrar" />
                <span>{{ traducir('Eliminar') }}</span>
              </button>
              <button type="button" class="tool-btn" :disabled="loading" @click="volverAlGrid">
                <ToolIcon name="buscar" />
                <span>{{ traducir('Buscar') }}</span>
              </button>
            </div>

            <div class="toolbar-group nav">
              <button type="button" class="nav-btn" :disabled="loading || indiceFicha < 0" @click="onPrimero">
                |&lt;
              </button>
              <button type="button" class="nav-btn" :disabled="loading || indiceFicha <= 0" @click="onAnterior">
                &lt;
              </button>
              <span class="nav-counter">{{ totalFicha ? indiceFicha + 1 : 0 }}/{{ totalFicha }}</span>
              <button
                type="button"
                class="nav-btn"
                :disabled="loading || totalFicha === 0 || indiceFicha < 0 || indiceFicha >= totalFicha - 1"
                @click="onSiguiente"
              >
                &gt;
              </button>
              <button
                type="button"
                class="nav-btn"
                :disabled="loading || totalFicha === 0 || indiceFicha < 0 || indiceFicha >= totalFicha - 1"
                @click="onUltimo"
              >
                &gt;|
              </button>
            </div>

            <div class="toolbar-group">
              <button
                v-if="modoEdicion || esNuevo"
                type="button"
                class="tool-btn primary"
                :disabled="loading"
                @click="onGuardarFicha"
              >
                {{ traducir('Guardar') }}
              </button>
              <button
                v-if="modoEdicion || esNuevo"
                type="button"
                class="tool-btn"
                :disabled="loading"
                @click="onCancelarFicha"
              >
                {{ traducir('Cancelar') }}
              </button>
            </div>
          </div>
        </div>

        <div class="ficha-header">
          <label :class="{ 'campo-invalido': esCampoInvalido('codigo') }">
            <span>{{ traducir('Codigo') }} <span class="req">*</span></span>
            <input
              ref="codigoInput"
              v-model="ficha.codigo"
              data-field-key="codigo"
              class="codigo-input"
              :readonly="!esNuevo"
              maxlength="10"
              required
              @input="limpiarCampoInvalido('codigo')"
            />
          </label>
          <label class="descripcion-input" :class="{ 'campo-invalido': esCampoInvalido('descripcion') }">
            <span>{{ traducir('Descripcion') }} <span class="req">*</span></span>
            <input
              ref="descripcionInput"
              v-model="ficha.descripcion"
              data-field-key="descripcion"
              :readonly="soloLecturaFicha"
              maxlength="40"
              required
              @input="limpiarCampoInvalido('descripcion')"
            />
          </label>
        </div>

        <div class="ficha-section">
          <h3>{{ traducir('Dirección y ubicación') }}</h3>
          <div class="ficha-grid">
            <label class="span-3" :class="{ 'campo-invalido': esCampoInvalido('direccion') }">
              <span>{{ traducir('Direccion') }} <span class="req">*</span></span>
              <input
                v-model="ficha.direccion"
                data-field-key="direccion"
                :readonly="soloLecturaFicha"
                maxlength="80"
                required
                @input="limpiarCampoInvalido('direccion')"
              />
            </label>

            <label :class="{ 'campo-invalido': esCampoInvalido('codigoPostal') }">
              <span>{{ traducir('C.Postal') }} <span class="req">*</span></span>
              <input
                v-model="ficha.codigoPostal"
                data-field-key="codigoPostal"
                :readonly="soloLecturaFicha"
                maxlength="5"
                required
                @input="limpiarCampoInvalido('codigoPostal')"
                @blur="autocompletarPorCp(ficha.codigoPostal ?? '')"
              />
            </label>

            <label :class="{ 'campo-invalido': esCampoInvalido('poblacion') }">
              <span>{{ traducir('Poblacion') }} <span class="req">*</span></span>
              <input
                v-model="ficha.poblacion"
                data-field-key="poblacion"
                :readonly="soloLecturaFicha"
                maxlength="50"
                required
                @input="limpiarCampoInvalido('poblacion')"
              />
            </label>

            <label :class="{ 'campo-invalido': esCampoInvalido('provincia') }">
              <span>{{ traducir('Provincia') }} <span class="req">*</span></span>
              <input
                v-model="ficha.provincia"
                data-field-key="provincia"
                :readonly="soloLecturaFicha"
                maxlength="20"
                required
                @input="limpiarCampoInvalido('provincia')"
              />
            </label>

            <label :class="{ 'campo-invalido': esCampoInvalido('codigoPais') }">
              <span>{{ traducir('Pais') }} <span class="req">*</span></span>
              <input
                v-model="ficha.codigoPais"
                data-field-key="codigoPais"
                :readonly="soloLecturaFicha"
                maxlength="3"
                required
                @input="limpiarCampoInvalido('codigoPais')"
              />
            </label>
          </div>
        </div>
      </template>

      <ConfirmDialog
        :open="confirmBorrarOpen"
        title="Eliminar centro administrativo"
        message="¿Seguro que desea eliminar este centro administrativo? Esta acción no se puede deshacer."
        @confirm="confirmarBorrar"
        @cancel="confirmBorrarOpen = false"
      />
      <ConfirmDialog
        :open="avisoModalOpen"
        :title="avisoModalTitulo"
        :message="avisoModalMensaje"
        confirm-label="Aceptar"
        :danger="false"
        hide-cancel
        @confirm="cerrarAvisoModal"
        @cancel="cerrarAvisoModal"
      />
    </template>
  </section>
</template>

<style scoped>
.centros-view h2 {
  margin: 0 0 0.75rem;
}

.toolbar {
  display: flex;
  flex-wrap: wrap;
  gap: 0.35rem;
  align-items: center;
  padding: 0.5rem;
  background: linear-gradient(180deg, #f8fafc 0%, #e5e7eb 100%);
  border: 1px solid #cbd5e1;
  border-radius: 8px;
  margin-bottom: 0.5rem;
}

.ficha-toolbar {
  position: relative;
  gap: 0.75rem;
}

.toolbar-group {
  display: flex;
  flex-wrap: wrap;
  gap: 0.35rem;
  align-items: center;
}

.toolbar-group.nav {
  position: absolute;
  left: 50%;
  transform: translateX(-50%);
}

.toolbar-group:last-child {
  margin-left: auto;
}

.toolbar-spacer {
  flex: 1;
}

.toolbar-search {
  padding: 0.32rem 0.55rem;
  border: 1px solid #cbd5e1;
  border-radius: 6px;
  font-size: 0.85rem;
  min-width: 11rem;
}

.sticky-chrome {
  max-width: 920px;
}

.tool-btn {
  display: inline-flex;
  flex-direction: column;
  align-items: center;
  justify-content: center;
  gap: 0.1rem;
  min-width: 4.25rem;
  padding: 0.3rem 0.45rem;
  background: #ffffff;
  border: 1px solid #94a3b8;
  border-radius: 8px;
  font-size: 0.72rem;
  cursor: pointer;
  color: #1e293b;
}

.tool-btn:hover:not(:disabled) {
  background: #f1f5f9;
}

.tool-btn:disabled {
  opacity: 0.45;
  cursor: not-allowed;
}

.tool-btn.primary {
  background: #2563eb;
  border-color: #1d4ed8;
  color: #ffffff;
}

.tool-btn.danger {
  color: #b91c1c;
  border-color: #fecaca;
}

.nav-btn {
  min-width: 2rem;
  padding: 0.3rem 0.45rem;
  background: #ffffff;
  border: 1px solid #94a3b8;
  border-radius: 6px;
  cursor: pointer;
}

.nav-btn:disabled {
  opacity: 0.45;
  cursor: not-allowed;
}

.nav-counter {
  font-size: 0.8rem;
  color: #475569;
  min-width: 3.5rem;
  text-align: center;
}

.btn-volver {
  margin-bottom: 0.5rem;
  padding: 0.3rem 0.65rem;
  border: 1px solid #94a3b8;
  border-radius: 6px;
  background: #ffffff;
  color: #1e293b;
  cursor: pointer;
  font-size: 0.8rem;
}

.ficha-header {
  display: flex;
  flex-wrap: wrap;
  gap: 0.5rem 0.75rem;
  align-items: end;
  padding: 0.45rem 0.65rem;
  background: #ffffff;
  border: 1px solid #cbd5e1;
  border-radius: 8px;
  margin-bottom: 0.75rem;
  max-width: 920px;
}

.ficha-header label {
  display: flex;
  flex-direction: column;
  gap: 0.2rem;
  font-size: 0.78rem;
  color: #334155;
  font-weight: 500;
}

.codigo-input {
  width: 9.5rem;
}

.descripcion-input {
  flex: 1;
  min-width: 16rem;
}

.ficha-section {
  padding: 0.75rem;
  background: #ffffff;
  border: 1px solid #cbd5e1;
  border-radius: 8px;
  max-width: 920px;
}

.ficha-section h3 {
  margin: 0 0 0.75rem;
  font-size: 0.92rem;
  color: #1e293b;
  border-bottom: 1px solid #e2e8f0;
  padding-bottom: 0.35rem;
}

.ficha-grid {
  display: grid;
  grid-template-columns: 8rem 1fr 1fr 6rem;
  gap: 0.75rem;
}

.ficha-grid label {
  display: flex;
  flex-direction: column;
  gap: 0.25rem;
  font-size: 0.82rem;
  color: #334155;
  font-weight: 500;
}

.ficha-grid .span-3 {
  grid-column: 1 / -1;
}

.ficha-header input,
.ficha-grid input {
  padding: 0.38rem 0.55rem;
  border: 1px solid #cbd5e1;
  border-radius: 6px;
  font-size: 0.88rem;
  background: #ffffff;
}

.ficha-header input[readonly],
.ficha-grid input[readonly] {
  background: #f1f5f9;
  color: #475569;
}

.campo-invalido input {
  border-color: #dc2626;
  background: #fef2f2;
}

.req {
  color: #dc2626;
}

.hint {
  margin-top: 0.5rem;
  font-size: 0.82rem;
  color: #64748b;
}

.flash {
  padding: 0.5rem 0.75rem;
  border-radius: 6px;
  margin-bottom: 0.5rem;
  font-size: 0.88rem;
}

.flash-ok {
  background: #ecfdf5;
  color: #065f46;
  border: 1px solid #a7f3d0;
}

.flash-error {
  background: #fef2f2;
  color: #991b1b;
  border: 1px solid #fecaca;
}
</style>
