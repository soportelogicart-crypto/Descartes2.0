<script setup lang="ts">
import { onMounted, ref } from 'vue'
import { useRouter } from 'vue-router'
import { api } from '@/api/client'
import { usePuestoContextoStore } from '@/stores/puestoContexto'
import { extractApiError } from '@/composables/useMantenimiento'
import { descargarCsv, escCsv } from '@/utils/csvExcel'
import { imprimirListadoHtml } from '@/composables/imprimirListadoHtml'
import EntidadBuscarModal, { type EntidadBuscarResultado } from '@/components/common/EntidadBuscarModal.vue'
import ToolIcon from '@/components/common/ToolIcon.vue'

interface JornadaRow {
  vendedor: string
  nombre: string
  fechaEntrada: string
  fechaSalida: string | null
  minutos: number | null
  horasTexto: string
  observaciones: string
  observacionesSalida: string
}

const router = useRouter()
const puesto = usePuestoContextoStore()

const empleadoFichaje = ref('')
const observacionesFichaje = ref('')
const enJornada = ref(false)
const entradaAbierta = ref<string | null>(null)
const fichando = ref(false)
const msgFichaje = ref<string | null>(null)

const hoy = new Date()
const desde = ref(`${hoy.getFullYear()}-${String(hoy.getMonth() + 1).padStart(2, '0')}-01`)
const hasta = ref(hoy.toISOString().slice(0, 10))
const filtroVendedor = ref('')
const buscarEmpDestino = ref<'fichaje' | 'filtro' | null>(null)

const cargando = ref(false)
const consultado = ref(false)
const error = ref<string | null>(null)
const aviso = ref<string | null>(null)
const items = ref<JornadaRow[]>([])
const totalHorasTexto = ref('0h 00m')

function onEmpleadoSeleccionado(r: EntidadBuscarResultado) {
  if (buscarEmpDestino.value === 'fichaje') {
    empleadoFichaje.value = r.codigo
    void cargarEstado()
  } else if (buscarEmpDestino.value === 'filtro') {
    filtroVendedor.value = r.codigo
  }
  buscarEmpDestino.value = null
}

async function cargarEstado() {
  const v = empleadoFichaje.value.trim()
  if (!v) {
    enJornada.value = false
    entradaAbierta.value = null
    return
  }
  try {
    const { data } = await api.get<{
      enJornada: boolean
      abierta: { fechaEntrada: string } | null
    }>('/api/listados/control-horario/estado', { params: { vendedor: v } })
    enJornada.value = Boolean(data.enJornada)
    entradaAbierta.value = data.abierta?.fechaEntrada ?? null
  } catch {
    enJornada.value = false
    entradaAbierta.value = null
  }
}

async function ficharEntrada() {
  fichando.value = true
  error.value = null
  msgFichaje.value = null
  try {
    await api.post('/api/listados/control-horario/entrada', {
      vendedor: empleadoFichaje.value.trim(),
      observaciones: observacionesFichaje.value.trim(),
    })
    observacionesFichaje.value = ''
    msgFichaje.value = 'Entrada registrada correctamente.'
    await cargarEstado()
    if (consultado.value) await consultar()
  } catch (e) {
    error.value = extractApiError(e, 'No se pudo registrar la entrada')
  } finally {
    fichando.value = false
  }
}

async function ficharSalida() {
  fichando.value = true
  error.value = null
  msgFichaje.value = null
  try {
    await api.post('/api/listados/control-horario/salida', {
      vendedor: empleadoFichaje.value.trim(),
      observacionesSalida: observacionesFichaje.value.trim(),
    })
    observacionesFichaje.value = ''
    msgFichaje.value = 'Salida registrada correctamente.'
    await cargarEstado()
    if (consultado.value) await consultar()
  } catch (e) {
    error.value = extractApiError(e, 'No se pudo registrar la salida')
  } finally {
    fichando.value = false
  }
}

async function consultar() {
  cargando.value = true
  error.value = null
  aviso.value = null
  try {
    const params: Record<string, string> = {
      desde: desde.value,
      hasta: hasta.value,
    }
    if (filtroVendedor.value.trim()) params.vendedor = filtroVendedor.value.trim()
    const { data } = await api.get<{
      items: JornadaRow[]
      totalHorasTexto: string
    }>('/api/listados/control-horario/listado', { params })
    items.value = data.items ?? []
    totalHorasTexto.value = data.totalHorasTexto ?? '0h 00m'
    consultado.value = true
  } catch (e) {
    error.value = extractApiError(e, 'No se pudo consultar el registro de jornadas')
  } finally {
    cargando.value = false
  }
}

function exportarCsv() {
  const cab = ['Empleado', 'Nombre', 'Entrada', 'Salida', 'Duración', 'Obs. entrada', 'Obs. salida']
  const filas = items.value.map((r) => [
    r.vendedor,
    r.nombre,
    r.fechaEntrada,
    r.fechaSalida ?? '',
    r.horasTexto,
    r.observaciones,
    r.observacionesSalida,
  ])
  const lineas = [cab.map(escCsv).join(';'), ...filas.map((f) => f.map(escCsv).join(';'))]
  descargarCsv('control-horario.csv', lineas)
}

async function imprimir() {
  aviso.value = null
  const metaLineas = [`Periodo: ${desde.value} a ${hasta.value}`]
  if (filtroVendedor.value.trim()) metaLineas.push(`Empleado: ${filtroVendedor.value.trim()}`)
  const res = await imprimirListadoHtml({
    titulo: 'Registro de Control Horario',
    metaLineas,
    thead: ['Empleado', 'Nombre', 'Entrada', 'Salida', 'Duración', 'Obs. entrada', 'Obs. salida'],
    filas: items.value.map((r) => [
      r.vendedor,
      r.nombre,
      r.fechaEntrada,
      r.fechaSalida ?? 'En curso',
      r.horasTexto,
      r.observaciones,
      r.observacionesSalida,
    ]),
    pie: [`Jornadas: ${items.value.length} · Total horas: ${totalHorasTexto.value}`],
    filenameFallback: 'control-horario.html',
  })
  if (!res.ok) aviso.value = res.message
}

onMounted(async () => {
  if (!puesto.vendedorCodigo) {
    await puesto.cargarVendedorPuesto()
  }
  if (puesto.vendedorCodigo) {
    empleadoFichaje.value = puesto.vendedorCodigo
    await cargarEstado()
  }
})
</script>

<template>
  <section class="ventas-view abc-form-view">
    <div class="head head-compact no-print">
      <div>
        <button type="button" class="volver-hub" @click="router.push('/listados')">← Listados</button>
        <h2>Control horario y registro de jornada</h2>
      </div>
      <div class="head-actions">
        <button type="button" class="btn-accion" :disabled="!items.length" @click="exportarCsv">
          Excel (CSV)
        </button>
        <button type="button" class="btn-accion" :disabled="!items.length" @click="imprimir">
          Imprimir
        </button>
      </div>
    </div>

    <div class="fichaje-bar no-print">
      <div class="fichaje-campos">
        <label>
          <span>Empleado</span>
          <span class="campo-lupa">
            <input v-model="empleadoFichaje" type="text" placeholder="Código" @change="cargarEstado" />
            <button type="button" class="btn-lupa" title="Buscar empleado" @click="buscarEmpDestino = 'fichaje'">
              <ToolIcon name="buscar" />
            </button>
          </span>
        </label>
        <label class="obs-fichaje">
          <span>Observaciones</span>
          <input v-model="observacionesFichaje" type="text" maxlength="50" placeholder="Opcional (ej. turno mañana)" />
        </label>
      </div>
      <div class="fichaje-acciones">
        <span class="estado-badge" :class="enJornada ? 'abierta' : 'cerrada'">
          {{ enJornada ? `En jornada desde ${entradaAbierta}` : 'Fuera de jornada' }}
        </span>
        <button
          v-if="!enJornada"
          type="button"
          class="btn-entrada"
          :disabled="fichando || !empleadoFichaje.trim()"
          @click="ficharEntrada"
        >
          Fichar entrada
        </button>
        <button
          v-else
          type="button"
          class="btn-salida"
          :disabled="fichando || !empleadoFichaje.trim()"
          @click="ficharSalida"
        >
          Fichar salida
        </button>
      </div>
      <p v-if="msgFichaje" class="aviso">{{ msgFichaje }}</p>
    </div>

    <div class="layout-busqueda layout-abc">
      <form class="panel-filtros panel-filtros-compact no-print" @submit.prevent="consultar">
        <fieldset class="bloque-opciones opciones-fila">
          <legend>Consulta de jornadas</legend>
          <label>
            <span>Desde</span>
            <input v-model="desde" type="date" />
          </label>
          <label>
            <span>Hasta</span>
            <input v-model="hasta" type="date" />
          </label>
          <label>
            <span>Empleado</span>
            <span class="campo-lupa">
              <input v-model="filtroVendedor" type="text" placeholder="Todos" />
              <button type="button" class="btn-lupa" title="Buscar empleado" @click="buscarEmpDestino = 'filtro'">
                <ToolIcon name="buscar" />
              </button>
            </span>
          </label>
        </fieldset>
        <div class="acciones-form">
          <button type="submit" class="btn-generar" :disabled="cargando">
            {{ cargando ? 'Generando…' : 'Generar informe' }}
          </button>
        </div>
      </form>

      <div class="informe-wrap">
        <p v-if="error" class="error">{{ error }}</p>
        <p v-if="aviso" class="aviso">{{ aviso }}</p>
        <p v-if="!error && !consultado && !cargando" class="placeholder">
          Seleccione los filtros y pulse <strong>Generar informe</strong>.
        </p>
        <div v-else-if="!error && !cargando" class="informe abc-flujo-continuo">
          <div class="totales-bar">
            <span>Jornadas: <strong>{{ items.length }}</strong></span>
            <span>Total tiempo trabajado: <strong>{{ totalHorasTexto }}</strong></span>
          </div>

          <div class="table-scroll">
            <table class="abc-table abc-flujo">
              <thead>
                <tr>
                  <th>Empleado</th>
                  <th>Nombre</th>
                  <th>Entrada</th>
                  <th>Salida</th>
                  <th>Duración</th>
                  <th>Obs. entrada</th>
                  <th>Obs. salida</th>
                </tr>
              </thead>
              <tbody>
                <tr v-for="(r, idx) in items" :key="`${r.vendedor}-${r.fechaEntrada}-${idx}`">
                  <td>{{ r.vendedor }}</td>
                  <td>{{ r.nombre }}</td>
                  <td>{{ r.fechaEntrada }}</td>
                  <td>{{ r.fechaSalida ?? 'En curso' }}</td>
                  <td>{{ r.horasTexto }}</td>
                  <td>{{ r.observaciones || '—' }}</td>
                  <td>{{ r.observacionesSalida || '—' }}</td>
                </tr>
                <tr v-if="!items.length">
                  <td colspan="7" class="vacio">Sin fichajes en el periodo seleccionado.</td>
                </tr>
              </tbody>
            </table>
          </div>
        </div>
      </div>
    </div>

    <EntidadBuscarModal
      :open="buscarEmpDestino !== null"
      entidad="trabajadores"
      @seleccionar="onEmpleadoSeleccionado"
      @cerrar="buscarEmpDestino = null"
    />
  </section>
</template>

<style scoped>
@import './listado-informe-layout.css';
@import './abc-form-view.css';

.fichaje-bar {
  display: flex;
  flex-wrap: wrap;
  align-items: flex-end;
  justify-content: space-between;
  gap: 0.75rem;
  padding: 0.6rem 0.75rem;
  margin-bottom: 0.65rem;
  background: #f8fafc;
  border: 1px solid #cbd5e1;
  border-radius: 6px;
}
.fichaje-campos {
  display: flex;
  flex-wrap: wrap;
  gap: 0.75rem;
  align-items: flex-end;
}
.fichaje-campos label {
  display: flex;
  flex-direction: column;
  gap: 0.15rem;
  font-size: 0.75rem;
  color: #475569;
}
.fichaje-campos input {
  padding: 0.25rem 0.45rem;
  border: 1px solid #cbd5e1;
  border-radius: 4px;
  font-size: 0.82rem;
  background: #fff;
}
.obs-fichaje input { min-width: 14rem; }
.fichaje-acciones {
  display: flex;
  align-items: center;
  gap: 0.6rem;
}
.estado-badge {
  font-size: 0.78rem;
  padding: 0.2rem 0.55rem;
  border-radius: 999px;
}
.estado-badge.abierta { background: #dcfce7; color: #166534; }
.estado-badge.cerrada { background: #e2e8f0; color: #334155; }
.btn-entrada {
  background: #15803d;
  color: #fff;
  border: none;
  border-radius: 4px;
  padding: 0.4rem 0.85rem;
  font-size: 0.82rem;
  font-weight: 600;
  cursor: pointer;
}
.btn-salida {
  background: #b91c1c;
  color: #fff;
  border: none;
  border-radius: 4px;
  padding: 0.4rem 0.85rem;
  font-size: 0.82rem;
  font-weight: 600;
  cursor: pointer;
}
.btn-entrada:disabled,
.btn-salida:disabled { opacity: 0.55; cursor: not-allowed; }
.opciones-fila input[type='date'],
.opciones-fila input[type='text'] {
  width: 100%;
  min-width: 0;
  box-sizing: border-box;
  padding: 0.12rem 0.3rem;
  border: 1px solid #cbd5e1;
  border-radius: 4px;
  font-size: 0.74rem;
  background: #fff;
}
.campo-lupa { display: flex; align-items: center; gap: 0.2rem; min-width: 0; }
.btn-lupa {
  flex-shrink: 0;
  display: inline-flex;
  align-items: center;
  justify-content: center;
  padding: 0.12rem 0.3rem;
  border: 1px solid #94a3b8;
  border-radius: 4px;
  background: #fff;
  cursor: pointer;
}
.btn-lupa :deep(svg) { width: 0.85rem; height: 0.85rem; }
.acciones-form { display: flex; justify-content: flex-end; margin-top: 0.35rem; }
.btn-generar {
  width: 100%;
  background: #006f6f;
  color: #fff;
  border: none;
  border-radius: 4px;
  padding: 0.4rem 0.75rem;
  font-size: 0.82rem;
  font-weight: 600;
  cursor: pointer;
}
.btn-generar:disabled { opacity: 0.6; cursor: not-allowed; }
.informe-wrap { min-width: 0; min-height: 0; overflow: auto; }
.placeholder {
  color: #64748b;
  font-size: 0.85rem;
  padding: 1rem;
  background: #f8fafc;
  border: 1px dashed #cbd5e1;
  border-radius: 6px;
}
.totales-bar {
  display: flex;
  flex-wrap: wrap;
  gap: 1.5rem;
  padding: 0.45rem 0.7rem;
  margin: 0 0 0.5rem;
  background: #f8fafc;
  border: 1px solid #cbd5e1;
  border-radius: 4px;
  font-size: 0.82rem;
}
.abc-table.abc-flujo { width: 100%; border-collapse: collapse; font-size: 0.8rem; }
.abc-table.abc-flujo th,
.abc-table.abc-flujo td { padding: 0.35rem 0.5rem; border-bottom: 1px solid #cbd5e1; text-align: left; }
.abc-table.abc-flujo th { background: #e8e8e8; font-weight: 600; }
.vacio { text-align: center; color: #64748b; padding: 1.5rem; }
.error { color: #b91c1c; font-size: 0.85rem; margin: 0 0 0.5rem; }
.aviso { color: #0f766e; font-size: 0.82rem; margin: 0; }
</style>
