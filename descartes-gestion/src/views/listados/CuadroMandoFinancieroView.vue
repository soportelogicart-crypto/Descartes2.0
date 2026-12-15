<script setup lang="ts">
import { ref, onMounted } from 'vue'
import { useRouter } from 'vue-router'
import { api } from '@/api/client'
import { extractApiError } from '@/composables/useMantenimiento'
import { descargarCsv, escCsv, numCsv } from '@/utils/csvExcel'
import { imprimirListadoHtml } from '@/composables/imprimirListadoHtml'

interface MesItem {
  mes: string
  facturado: number
  compras: number
  margen: number
}

interface FormaPagoItem {
  codigo: string
  nombre: string
  num: number
  total: number
  porcentaje: number
}

interface TopClienteItem {
  codigo: string
  nombre: string
  num: number
  total: number
}

const router = useRouter()

const hoy = new Date()
const inicioAnio = new Date(hoy.getFullYear(), 0, 1).toISOString().slice(0, 10)
const hoyIso = hoy.toISOString().slice(0, 10)

const desde = ref(inicioAnio)
const hasta = ref(hoyIso)

const cargando = ref(false)
const consultado = ref(false)
const error = ref<string | null>(null)
const aviso = ref<string | null>(null)

const kpis = ref({
  totalFacturado: 0,
  numFacturas: 0,
  ticketMedio: 0,
  totalCompras: 0,
  numCompras: 0,
  margenEstimado: 0,
})
const evolucionMensual = ref<MesItem[]>([])
const formasPago = ref<FormaPagoItem[]>([])
const topClientes = ref<TopClienteItem[]>([])

const fmtEur = (n: number) =>
  `${(Number(n) || 0).toLocaleString('es-ES', { minimumFractionDigits: 2, maximumFractionDigits: 2 })} €`

async function generar() {
  cargando.value = true
  error.value = null
  aviso.value = null
  try {
    const { data } = await api.get('/api/listados/cuadro-mando-financiero', {
      params: { desde: desde.value, hasta: hasta.value },
    })
    kpis.value = data.kpis ?? kpis.value
    evolucionMensual.value = data.evolucionMensual ?? []
    formasPago.value = data.formasPago ?? []
    topClientes.value = data.topClientes ?? []
    consultado.value = true
  } catch (e) {
    error.value = extractApiError(e, 'No se pudo generar el cuadro de mando financiero')
  } finally {
    cargando.value = false
  }
}

function exportarCsv() {
  if (!evolucionMensual.value.length) return
  const cab = ['Mes', 'Facturado', 'Compras', 'Margen estimado']
  const filas = evolucionMensual.value.map((m) => [
    escCsv(m.mes),
    numCsv(m.facturado),
    numCsv(m.compras),
    numCsv(m.margen),
  ])
  descargarCsv(`cuadro-mando-${desde.value}-${hasta.value}.csv`, [cab.join(';'), ...filas.map((r) => r.join(';'))])
}

async function imprimir() {
  if (!evolucionMensual.value.length) return
  aviso.value = null
  const res = await imprimirListadoHtml({
    titulo: 'Cuadro de mando financiero',
    metaLineas: [
      `Periodo: ${desde.value} a ${hasta.value}`,
      `Facturado: ${fmtEur(kpis.value.totalFacturado)} (${kpis.value.numFacturas} fact.) · Compras: ${fmtEur(kpis.value.totalCompras)} · Margen est.: ${fmtEur(kpis.value.margenEstimado)}`,
    ],
    thead: ['Mes', 'Facturado', 'Compras', 'Margen estimado'],
    filas: evolucionMensual.value.map((m) => [
      m.mes,
      fmtEur(m.facturado),
      fmtEur(m.compras),
      fmtEur(m.margen),
    ]),
    columnas: [{ alineacion: 'left' }, { alineacion: 'right' }, { alineacion: 'right' }, { alineacion: 'right' }],
    pie: [`Ticket medio: ${fmtEur(kpis.value.ticketMedio)}`],
    filenameFallback: `cuadro-mando-${desde.value}.html`,
  })
  if (!res.ok) aviso.value = res.message
}

onMounted(() => {
  generar()
})
</script>

<template>
  <section class="ventas-view abc-form-view">
    <div class="head head-compact no-print">
      <div>
        <button type="button" class="volver-hub" @click="router.push('/listados')">← Listados</button>
        <h2>Cuadro de mando financiero</h2>
      </div>
      <div class="head-actions">
        <button type="button" class="btn-accion" :disabled="!evolucionMensual.length" @click="exportarCsv">
          Excel (CSV)
        </button>
        <button type="button" class="btn-accion" :disabled="!evolucionMensual.length" @click="imprimir">
          Imprimir
        </button>
      </div>
    </div>

    <div class="layout-busqueda layout-abc">
      <form class="panel-filtros panel-filtros-compact no-print" @submit.prevent="generar">
        <fieldset class="bloque-opciones opciones-fila">
          <legend>Periodo</legend>
          <label>
            <span>Desde</span>
            <input v-model="desde" type="date" />
          </label>
          <label>
            <span>Hasta</span>
            <input v-model="hasta" type="date" />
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
            <span>Facturado ({{ kpis.numFacturas }} fact.): <strong>{{ fmtEur(kpis.totalFacturado) }}</strong></span>
            <span>Compras ({{ kpis.numCompras }} alb.): <strong>{{ fmtEur(kpis.totalCompras) }}</strong></span>
            <span>
              Margen est.:
              <strong :class="kpis.margenEstimado >= 0 ? 'pos' : 'neg'">{{ fmtEur(kpis.margenEstimado) }}</strong>
            </span>
            <span>Ticket medio: <strong>{{ fmtEur(kpis.ticketMedio) }}</strong></span>
          </div>

          <h3 class="subtitulo">Evolución mensual</h3>
          <div class="table-scroll">
            <table class="abc-table abc-flujo">
              <thead>
                <tr>
                  <th>Mes</th>
                  <th class="num">Facturado</th>
                  <th class="num">Compras</th>
                  <th class="num">Margen estimado</th>
                </tr>
              </thead>
              <tbody>
                <tr v-if="!evolucionMensual.length">
                  <td colspan="4" class="vacio">Sin datos en el periodo seleccionado.</td>
                </tr>
                <tr v-for="m in evolucionMensual" :key="m.mes">
                  <td>{{ m.mes }}</td>
                  <td class="num">{{ fmtEur(m.facturado) }}</td>
                  <td class="num">{{ fmtEur(m.compras) }}</td>
                  <td class="num" :class="m.margen >= 0 ? 'pos' : 'neg'">{{ fmtEur(m.margen) }}</td>
                </tr>
              </tbody>
            </table>
          </div>

          <div class="dos-col">
            <div class="table-scroll">
              <h3 class="subtitulo">Distribución por forma de pago</h3>
              <table class="abc-table abc-flujo">
                <thead>
                  <tr>
                    <th>Forma de pago</th>
                    <th class="num">Fact.</th>
                    <th class="num">Importe</th>
                    <th class="num">%</th>
                  </tr>
                </thead>
                <tbody>
                  <tr v-if="!formasPago.length">
                    <td colspan="4" class="vacio">Sin datos.</td>
                  </tr>
                  <tr v-for="fp in formasPago" :key="fp.codigo || fp.nombre">
                    <td>{{ fp.nombre }}</td>
                    <td class="num">{{ fp.num }}</td>
                    <td class="num">{{ fmtEur(fp.total) }}</td>
                    <td class="num">{{ fp.porcentaje.toFixed(1) }} %</td>
                  </tr>
                </tbody>
              </table>
            </div>

            <div class="table-scroll">
              <h3 class="subtitulo">Top 10 clientes</h3>
              <table class="abc-table abc-flujo">
                <thead>
                  <tr>
                    <th>Cliente</th>
                    <th class="num">Fact.</th>
                    <th class="num">Importe</th>
                  </tr>
                </thead>
                <tbody>
                  <tr v-if="!topClientes.length">
                    <td colspan="3" class="vacio">Sin datos.</td>
                  </tr>
                  <tr v-for="c in topClientes" :key="c.codigo">
                    <td>{{ c.nombre }}</td>
                    <td class="num">{{ c.num }}</td>
                    <td class="num">{{ fmtEur(c.total) }}</td>
                  </tr>
                </tbody>
              </table>
            </div>
          </div>
        </div>
      </div>
    </div>
  </section>
</template>

<style scoped>
@import './listado-informe-layout.css';
@import './abc-form-view.css';

.totales-bar {
  display: flex;
  flex-wrap: wrap;
  gap: 1rem;
  font-size: 0.85rem;
  margin-bottom: 0.75rem;
  padding: 0.5rem 0.75rem;
  background: #f8fafc;
  border: 1px solid #e2e8f0;
  border-radius: 6px;
}
.pos { color: #15803d; }
.neg { color: #b91c1c; }
.subtitulo {
  margin: 0.85rem 0 0.4rem;
  font-size: 0.9rem;
  color: #1e293b;
}
.dos-col {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(280px, 1fr));
  gap: 1rem;
  margin-top: 0.5rem;
}
.vacio { text-align: center; color: #64748b; padding: 1.2rem; }
.error { color: #b91c1c; font-size: 0.85rem; margin: 0 0 0.5rem; }
.aviso { color: #b45309; font-size: 0.85rem; margin: 0 0 0.5rem; }
</style>
