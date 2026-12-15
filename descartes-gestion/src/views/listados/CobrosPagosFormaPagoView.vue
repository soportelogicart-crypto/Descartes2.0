<script setup lang="ts">
import { ref } from 'vue'
import { useRouter } from 'vue-router'
import { api } from '@/api/client'
import { extractApiError } from '@/composables/useMantenimiento'
import { descargarCsv, escCsv, numCsv } from '@/utils/csvExcel'
import { imprimirListadoHtml } from '@/composables/imprimirListadoHtml'
import EntidadBuscarModal, { type EntidadBuscarResultado } from '@/components/common/EntidadBuscarModal.vue'
import ToolIcon from '@/components/common/ToolIcon.vue'

interface CobroRow {
  empresa: string
  documento: string
  fecha: string
  clienteCodigo: string
  clienteNombre: string
  fpagoCodigo: string
  fpagoNombre: string
  importe: number
}

interface ResumenFp {
  codigo: string
  nombre: string
  documentos: number
  importe: number
}

const router = useRouter()
const cargando = ref(false)
const consultado = ref(false)
const error = ref<string | null>(null)
const aviso = ref<string | null>(null)
const items = ref<CobroRow[]>([])
const resumen = ref<ResumenFp[]>([])
const total = ref(0)

const hoy = new Date()
const desde = ref(`${hoy.getFullYear()}-${String(hoy.getMonth() + 1).padStart(2, '0')}-01`)
const hasta = ref(hoy.toISOString().slice(0, 10))
const fpago = ref('')
const buscarFpagoOpen = ref(false)

function onFpagoSeleccionada(r: EntidadBuscarResultado) {
  fpago.value = r.codigo
  buscarFpagoOpen.value = false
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
    if (fpago.value.trim()) params.fpago = fpago.value.trim()
    const { data } = await api.get<{
      items: CobroRow[]
      resumenFormasPago: ResumenFp[]
      total: number
    }>('/api/listados/cobros-pagos-forma-pago', { params })
    items.value = data.items ?? []
    resumen.value = data.resumenFormasPago ?? []
    total.value = Number(data.total ?? 0)
    consultado.value = true
  } catch (e) {
    error.value = extractApiError(e, 'No se pudo generar el listado de cobros por forma de pago')
  } finally {
    cargando.value = false
  }
}

function exportarCsv() {
  const cab = ['Fecha', 'Tienda', 'Documento', 'Cliente', 'Nombre', 'Forma pago', 'Importe']
  const filas = items.value.map((r) => [
    r.fecha,
    r.empresa,
    r.documento,
    r.clienteCodigo,
    r.clienteNombre,
    r.fpagoNombre,
    numCsv(r.importe),
  ])
  const lineas = [cab.map(escCsv).join(';'), ...filas.map((f) => f.map(escCsv).join(';'))]
  descargarCsv('cobros-forma-pago.csv', lineas)
}

async function imprimir() {
  aviso.value = null
  const metaLineas = [`Periodo: ${desde.value} a ${hasta.value}`]
  if (fpago.value.trim()) metaLineas.push(`Forma de pago: ${fpago.value.trim()}`)
  const res = await imprimirListadoHtml({
    titulo: 'Cobros por forma de pago',
    metaLineas,
    thead: ['Fecha', 'Tienda', 'Documento', 'Cliente', 'Nombre', 'Forma pago', 'Importe'],
    columnas: [
      { align: 'left' },
      { align: 'left' },
      { align: 'left' },
      { align: 'left' },
      { align: 'left' },
      { align: 'left' },
      { align: 'right' },
    ],
    filas: items.value.map((r) => [
      r.fecha,
      r.empresa,
      r.documento,
      r.clienteCodigo,
      r.clienteNombre,
      r.fpagoNombre,
      `${fmt(r.importe)} €`,
    ]),
    pie: [`Documentos: ${items.value.length} · Total: ${fmt(total.value)} €`],
    filenameFallback: 'cobros-forma-pago.html',
  })
  if (!res.ok) aviso.value = res.message
}

function fmt(n: number) {
  return n.toLocaleString('es-ES', { minimumFractionDigits: 2, maximumFractionDigits: 2 })
}
</script>

<template>
  <section class="ventas-view abc-form-view">
    <div class="head head-compact no-print">
      <div>
        <button type="button" class="volver-hub" @click="router.push('/listados')">← Listados</button>
        <h2>Cobros y pagos por forma de pago</h2>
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

    <div class="layout-busqueda layout-abc">
      <form class="panel-filtros panel-filtros-compact no-print" @submit.prevent="consultar">
        <fieldset class="bloque-opciones opciones-fila">
          <legend>Opciones</legend>
          <label>
            <span>Desde</span>
            <input v-model="desde" type="date" />
          </label>
          <label>
            <span>Hasta</span>
            <input v-model="hasta" type="date" />
          </label>
          <label>
            <span>Forma pago</span>
            <span class="campo-lupa">
              <input v-model="fpago" type="text" placeholder="Código (opcional)" />
              <button type="button" class="btn-lupa" title="Buscar forma de pago" @click="buscarFpagoOpen = true">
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
            <span>Total periodo: <strong>{{ fmt(total) }} €</strong> ({{ items.length }} documentos)</span>
            <span v-for="rf in resumen" :key="rf.codigo || rf.nombre">
              {{ rf.nombre }}: <strong>{{ fmt(rf.importe) }} €</strong> ({{ rf.documentos }})
            </span>
          </div>

          <div class="table-scroll">
            <table class="abc-table abc-flujo">
              <thead>
                <tr>
                  <th>Fecha</th>
                  <th>Tienda</th>
                  <th>Documento</th>
                  <th>Cliente</th>
                  <th>Nombre</th>
                  <th>Forma pago</th>
                  <th class="num">Importe</th>
                </tr>
              </thead>
              <tbody>
                <tr v-for="(r, idx) in items" :key="`${r.empresa}-${r.documento}-${idx}`">
                  <td>{{ r.fecha }}</td>
                  <td>{{ r.empresa }}</td>
                  <td>{{ r.documento }}</td>
                  <td>{{ r.clienteCodigo }}</td>
                  <td>{{ r.clienteNombre }}</td>
                  <td>{{ r.fpagoNombre }}</td>
                  <td class="num">{{ fmt(r.importe) }} €</td>
                </tr>
                <tr v-if="!items.length">
                  <td colspan="7" class="vacio">Sin documentos en el periodo seleccionado.</td>
                </tr>
              </tbody>
            </table>
          </div>
        </div>
      </div>
    </div>

    <EntidadBuscarModal
      :open="buscarFpagoOpen"
      entidad="formas-pago"
      @seleccionar="onFpagoSeleccionada"
      @cerrar="buscarFpagoOpen = false"
    />
  </section>
</template>

<style scoped>
@import './listado-informe-layout.css';
@import './abc-form-view.css';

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
.acciones-form {
  display: flex;
  justify-content: flex-end;
  margin-top: 0.35rem;
}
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
  gap: 1rem;
  padding: 0.45rem 0.7rem;
  margin: 0 0 0.5rem;
  background: #f8fafc;
  border: 1px solid #cbd5e1;
  border-radius: 4px;
  font-size: 0.8rem;
}
.abc-table.abc-flujo { width: 100%; border-collapse: collapse; font-size: 0.8rem; }
.abc-table.abc-flujo th,
.abc-table.abc-flujo td { padding: 0.35rem 0.5rem; border-bottom: 1px solid #cbd5e1; text-align: left; }
.abc-table.abc-flujo th { background: #e8e8e8; font-weight: 600; }
.abc-table.abc-flujo .num { text-align: right; font-variant-numeric: tabular-nums; }
.vacio { text-align: center; color: #64748b; padding: 1.5rem; }
.error { color: #b91c1c; font-size: 0.85rem; margin: 0 0 0.5rem; }
.aviso { color: #0f766e; font-size: 0.82rem; margin: 0 0 0.4rem; }
</style>
