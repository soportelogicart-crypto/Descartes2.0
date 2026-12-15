<script setup lang="ts">
import { ref } from 'vue'
import { useRouter } from 'vue-router'
import { api } from '@/api/client'
import { extractApiError } from '@/composables/useMantenimiento'
import { descargarCsv, escCsv, numCsv } from '@/utils/csvExcel'
import { imprimirListadoHtml } from '@/composables/imprimirListadoHtml'
import EntidadBuscarModal, { type EntidadBuscarResultado } from '@/components/common/EntidadBuscarModal.vue'
import ToolIcon from '@/components/common/ToolIcon.vue'

interface ClienteSegmento {
  codigo: string
  nombre: string
  nif: string
  telefono: string
  email: string
  numCompras: number
  importeTotal: number
  ticketMedio: number
  ultimaCompra: string | null
  diasSinComprar: number | null
  segmento: string
}

const router = useRouter()
const cargando = ref(false)
const consultado = ref(false)
const error = ref<string | null>(null)
const aviso = ref<string | null>(null)
const items = ref<ClienteSegmento[]>([])

const diasInactivo = ref(90)
const minCompras = ref(0)
const minImporte = ref(0)
const fechaDesde = ref('')
const fechaHasta = ref('')
const familia = ref('')
const soloInactivos = ref(false)
const buscarFamiliaOpen = ref(false)

function onFamiliaSeleccionada(r: EntidadBuscarResultado) {
  familia.value = r.codigo
  buscarFamiliaOpen.value = false
}

async function consultar() {
  cargando.value = true
  error.value = null
  aviso.value = null
  try {
    const params: Record<string, string | number> = {
      diasInactivo: diasInactivo.value,
      minCompras: minCompras.value,
      minImporte: minImporte.value,
      soloInactivos: soloInactivos.value ? 1 : 0,
    }
    if (fechaDesde.value) params.fechaDesde = fechaDesde.value
    if (fechaHasta.value) params.fechaHasta = fechaHasta.value
    if (familia.value.trim()) params.familia = familia.value.trim()
    const { data } = await api.get<{ items: ClienteSegmento[] }>('/api/listados/clientes-segmentacion', { params })
    items.value = data.items ?? []
    consultado.value = true
  } catch (e) {
    error.value = extractApiError(e, 'No se pudo generar la segmentación de clientes')
  } finally {
    cargando.value = false
  }
}

function exportarCsv() {
  const cab = [
    'Código',
    'Nombre',
    'NIF',
    'Teléfono',
    'Email',
    'Segmento',
    'Nº Compras',
    'Importe total',
    'Ticket medio',
    'Última compra',
    'Días sin comprar',
  ]
  const filas = items.value.map((r) => [
    r.codigo,
    r.nombre,
    r.nif,
    r.telefono,
    r.email,
    r.segmento,
    String(r.numCompras),
    numCsv(r.importeTotal),
    numCsv(r.ticketMedio),
    r.ultimaCompra ?? '',
    r.diasSinComprar != null ? String(r.diasSinComprar) : '',
  ])
  const lineas = [cab.map(escCsv).join(';'), ...filas.map((f) => f.map(escCsv).join(';'))]
  descargarCsv('segmentacion-clientes.csv', lineas)
}

async function imprimir() {
  aviso.value = null
  const metaLineas: string[] = [
    `Días inactivo: ${diasInactivo.value} · Mín. compras: ${minCompras.value} · Mín. importe: ${minImporte.value} €`,
  ]
  if (fechaDesde.value || fechaHasta.value) {
    metaLineas.push(`Periodo: ${fechaDesde.value || 'inicio'} a ${fechaHasta.value || 'hoy'}`)
  }
  if (familia.value.trim()) metaLineas.push(`Familia: ${familia.value.trim()}`)
  if (soloInactivos.value) metaLineas.push('Solo inactivos: Sí')

  const res = await imprimirListadoHtml({
    titulo: 'Segmentación de clientes e inactivos',
    metaLineas,
    thead: ['Código', 'Nombre', 'Segmento', 'Compras', 'Importe', 'Ticket medio', 'Última compra', 'Días s/c', 'Contacto'],
    columnas: [
      { align: 'left' },
      { align: 'left' },
      { align: 'left' },
      { align: 'right' },
      { align: 'right' },
      { align: 'right' },
      { align: 'left' },
      { align: 'right' },
      { align: 'left' },
    ],
    filas: items.value.map((r) => [
      r.codigo,
      r.nombre,
      r.segmento,
      r.numCompras,
      `${fmt(r.importeTotal)} €`,
      `${fmt(r.ticketMedio)} €`,
      r.ultimaCompra ?? '—',
      r.diasSinComprar ?? '—',
      r.telefono || r.email || '—',
    ]),
    pie: [`Total clientes: ${items.value.length}`],
    filenameFallback: 'segmentacion-clientes.html',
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
        <h2>Segmentación de clientes e inactivos</h2>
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
            <span>Días inactivo</span>
            <input v-model.number="diasInactivo" type="number" min="1" />
          </label>
          <label>
            <span>Mín. compras</span>
            <input v-model.number="minCompras" type="number" min="0" />
          </label>
          <label>
            <span>Mín. importe (€)</span>
            <input v-model.number="minImporte" type="number" min="0" step="10" />
          </label>
          <label>
            <span>Desde</span>
            <input v-model="fechaDesde" type="date" />
          </label>
          <label>
            <span>Hasta</span>
            <input v-model="fechaHasta" type="date" />
          </label>
          <label>
            <span>Familia</span>
            <span class="campo-lupa">
              <input v-model="familia" type="text" placeholder="Código familia" />
              <button type="button" class="btn-lupa" title="Buscar familia" @click="buscarFamiliaOpen = true">
                <ToolIcon name="buscar" />
              </button>
            </span>
          </label>
          <label class="chk-row">
            <span>Solo inactivos</span>
            <input v-model="soloInactivos" type="checkbox" />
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
          <p class="resumen-linea">Total clientes encontrados: <strong>{{ items.length }}</strong></p>
          <div class="table-scroll">
            <table class="abc-table abc-flujo">
              <thead>
                <tr>
                  <th>Código</th>
                  <th>Nombre</th>
                  <th>Segmento</th>
                  <th class="num">Compras</th>
                  <th class="num">Importe</th>
                  <th class="num">Ticket medio</th>
                  <th>Última compra</th>
                  <th class="num">Días sin comprar</th>
                  <th>Contacto</th>
                </tr>
              </thead>
              <tbody>
                <tr v-for="r in items" :key="r.codigo">
                  <td>{{ r.codigo }}</td>
                  <td>{{ r.nombre }}</td>
                  <td>
                    <span class="seg" :class="r.segmento.toLowerCase().replace(/[^a-z]+/g, '-')">{{ r.segmento }}</span>
                  </td>
                  <td class="num">{{ r.numCompras }}</td>
                  <td class="num">{{ fmt(r.importeTotal) }} €</td>
                  <td class="num">{{ fmt(r.ticketMedio) }} €</td>
                  <td>{{ r.ultimaCompra ?? '—' }}</td>
                  <td class="num">{{ r.diasSinComprar ?? '—' }}</td>
                  <td>{{ r.telefono || r.email || '—' }}</td>
                </tr>
                <tr v-if="!items.length">
                  <td colspan="9" class="vacio">Sin clientes que cumplan los filtros.</td>
                </tr>
              </tbody>
            </table>
          </div>
        </div>
      </div>
    </div>

    <EntidadBuscarModal
      :open="buscarFamiliaOpen"
      entidad="familias"
      @seleccionar="onFamiliaSeleccionada"
      @cerrar="buscarFamiliaOpen = false"
    />
  </section>
</template>

<style scoped>
@import './listado-informe-layout.css';
@import './abc-form-view.css';

.opciones-fila input[type='number'],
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
.campo-lupa {
  display: flex;
  align-items: center;
  gap: 0.2rem;
  min-width: 0;
}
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
.btn-lupa :deep(svg) {
  width: 0.85rem;
  height: 0.85rem;
}
.chk-row input[type='checkbox'] {
  justify-self: start;
}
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
.btn-generar:disabled {
  opacity: 0.6;
  cursor: not-allowed;
}
.informe-wrap {
  min-width: 0;
  min-height: 0;
  overflow: auto;
}
.placeholder {
  color: #64748b;
  font-size: 0.85rem;
  padding: 1rem;
  background: #f8fafc;
  border: 1px dashed #cbd5e1;
  border-radius: 6px;
}
.resumen-linea {
  font-size: 0.82rem;
  color: #334155;
  margin: 0 0 0.4rem;
}
.informe.abc-flujo-continuo {
  border: none;
  border-radius: 0;
  padding: 0;
}
.abc-table.abc-flujo {
  width: 100%;
  border-collapse: collapse;
  font-size: 0.8rem;
}
.abc-table.abc-flujo th,
.abc-table.abc-flujo td {
  padding: 0.35rem 0.5rem;
  border-bottom: 1px solid #cbd5e1;
  text-align: left;
}
.abc-table.abc-flujo th {
  background: #e8e8e8;
  font-weight: 600;
}
.abc-table.abc-flujo .num {
  text-align: right;
  font-variant-numeric: tabular-nums;
}
.seg {
  display: inline-block;
  padding: 0.1rem 0.45rem;
  border-radius: 999px;
  font-size: 0.72rem;
  background: #e2e8f0;
  color: #1e293b;
}
.seg.vip-frecuente { background: #dcfce7; color: #166534; }
.seg.inactivo { background: #fee2e2; color: #991b1b; }
.seg.habitual { background: #dbeafe; color: #1e40af; }
.vacio { text-align: center; color: #64748b; padding: 1.5rem; }
.error { color: #b91c1c; font-size: 0.85rem; margin: 0 0 0.5rem; }
.aviso { color: #0f766e; font-size: 0.82rem; margin: 0 0 0.4rem; }
</style>
