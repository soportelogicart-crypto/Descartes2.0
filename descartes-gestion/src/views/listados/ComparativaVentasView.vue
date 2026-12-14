<script setup lang="ts">
import { ref } from 'vue'
import { useRouter } from 'vue-router'
import { api } from '@/api/client'
import { extractApiError } from '@/composables/useMantenimiento'
import { descargarCsv, escCsv, numCsv } from '@/utils/csvExcel'
import { imprimirListadoHtml } from '@/composables/imprimirListadoHtml'

interface ComparativaRow {
  codigo: string
  nombre: string
  importeA: number
  unidadesA: number
  importeB: number
  unidadesB: number
  diferencia: number
  porcentaje: number | null
}

const router = useRouter()
const cargando = ref(false)
const consultado = ref(false)
const error = ref<string | null>(null)
const aviso = ref<string | null>(null)
const items = ref<ComparativaRow[]>([])
const totales = ref({ importeA: 0, importeB: 0, diferencia: 0, porcentaje: null as number | null })

const hoy = new Date()
const anio = hoy.getFullYear()
const desdeA = ref(`${anio}-01-01`)
const hastaA = ref(hoy.toISOString().slice(0, 10))
const desdeB = ref(`${anio - 1}-01-01`)
const hastaB = ref(`${anio - 1}-${String(hoy.getMonth() + 1).padStart(2, '0')}-${String(hoy.getDate()).padStart(2, '0')}`)
const dimension = ref<'familia' | 'articulo' | 'cliente' | 'empleado'>('familia')

async function consultar() {
  cargando.value = true
  error.value = null
  aviso.value = null
  try {
    const { data } = await api.get<{
      items: ComparativaRow[]
      totales: typeof totales.value
    }>('/api/listados/comparativa-ventas', {
      params: {
        desdeA: desdeA.value,
        hastaA: hastaA.value,
        desdeB: desdeB.value,
        hastaB: hastaB.value,
        dimension: dimension.value,
      },
    })
    items.value = data.items ?? []
    totales.value = data.totales ?? { importeA: 0, importeB: 0, diferencia: 0, porcentaje: null }
    consultado.value = true
  } catch (e) {
    error.value = extractApiError(e, 'No se pudo generar la comparativa de ventas')
  } finally {
    cargando.value = false
  }
}

function exportarCsv() {
  const cab = ['Código', 'Nombre', 'Importe A', 'Unidades A', 'Importe B', 'Unidades B', 'Diferencia', 'Variación %']
  const filas = items.value.map((r) => [
    r.codigo,
    r.nombre,
    numCsv(r.importeA),
    numCsv(r.unidadesA),
    numCsv(r.importeB),
    numCsv(r.unidadesB),
    numCsv(r.diferencia),
    r.porcentaje != null ? numCsv(r.porcentaje) : '',
  ])
  const lineas = [cab.map(escCsv).join(';'), ...filas.map((f) => f.map(escCsv).join(';'))]
  descargarCsv(`comparativa-ventas-${dimension.value}.csv`, lineas)
}

async function imprimir() {
  aviso.value = null
  const res = await imprimirListadoHtml({
    titulo: 'Comparativa de ventas entre periodos',
    metaLineas: [
      `Agrupación: ${dimension.value}`,
      `Periodo A: ${desdeA.value} a ${hastaA.value} · Periodo B: ${desdeB.value} a ${hastaB.value}`,
    ],
    thead: ['Código', 'Nombre', 'Importe A', 'Uds A', 'Importe B', 'Uds B', 'Diferencia', 'Var. %'],
    columnas: [
      { align: 'left' },
      { align: 'left' },
      { align: 'right' },
      { align: 'right' },
      { align: 'right' },
      { align: 'right' },
      { align: 'right' },
      { align: 'right' },
    ],
    filas: items.value.map((r) => [
      r.codigo,
      r.nombre,
      `${fmt(r.importeA)} €`,
      r.unidadesA,
      `${fmt(r.importeB)} €`,
      r.unidadesB,
      `${r.diferencia >= 0 ? '+' : ''}${fmt(r.diferencia)} €`,
      r.porcentaje != null ? `${r.porcentaje}%` : '—',
    ]),
    pie: [
      `Total Periodo A: ${fmt(totales.value.importeA)} € · Total Periodo B: ${fmt(totales.value.importeB)} € · Diferencia: ${totales.value.diferencia >= 0 ? '+' : ''}${fmt(totales.value.diferencia)} €` +
        (totales.value.porcentaje != null ? ` (${totales.value.porcentaje}%)` : ''),
    ],
    filenameFallback: `comparativa-ventas-${dimension.value}.html`,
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
        <h2>Comparativa de ventas entre periodos</h2>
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
            <span>Agrupar por</span>
            <select v-model="dimension">
              <option value="familia">Familia</option>
              <option value="articulo">Artículo</option>
              <option value="cliente">Cliente</option>
              <option value="empleado">Empleado</option>
            </select>
          </label>
          <label>
            <span>Periodo A desde</span>
            <input v-model="desdeA" type="date" />
          </label>
          <label>
            <span>Periodo A hasta</span>
            <input v-model="hastaA" type="date" />
          </label>
          <label>
            <span>Periodo B desde</span>
            <input v-model="desdeB" type="date" />
          </label>
          <label>
            <span>Periodo B hasta</span>
            <input v-model="hastaB" type="date" />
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
            <span>Periodo A: <strong>{{ fmt(totales.importeA) }} €</strong></span>
            <span>Periodo B: <strong>{{ fmt(totales.importeB) }} €</strong></span>
            <span>
              Diferencia:
              <strong :class="totales.diferencia >= 0 ? 'pos' : 'neg'">
                {{ totales.diferencia >= 0 ? '+' : '' }}{{ fmt(totales.diferencia) }} €
                <template v-if="totales.porcentaje != null"> ({{ totales.porcentaje }}%)</template>
              </strong>
            </span>
          </div>

          <div class="table-scroll">
            <table class="abc-table abc-flujo">
              <thead>
                <tr>
                  <th>Código</th>
                  <th>Nombre</th>
                  <th class="num">Importe A</th>
                  <th class="num">Uds A</th>
                  <th class="num">Importe B</th>
                  <th class="num">Uds B</th>
                  <th class="num">Diferencia</th>
                  <th class="num">Var. %</th>
                </tr>
              </thead>
              <tbody>
                <tr v-for="r in items" :key="r.codigo">
                  <td>{{ r.codigo }}</td>
                  <td>{{ r.nombre }}</td>
                  <td class="num">{{ fmt(r.importeA) }} €</td>
                  <td class="num">{{ r.unidadesA }}</td>
                  <td class="num">{{ fmt(r.importeB) }} €</td>
                  <td class="num">{{ r.unidadesB }}</td>
                  <td class="num" :class="r.diferencia >= 0 ? 'pos' : 'neg'">
                    {{ r.diferencia >= 0 ? '+' : '' }}{{ fmt(r.diferencia) }} €
                  </td>
                  <td class="num" :class="(r.porcentaje ?? 0) >= 0 ? 'pos' : 'neg'">
                    {{ r.porcentaje != null ? `${r.porcentaje}%` : '—' }}
                  </td>
                </tr>
                <tr v-if="!items.length">
                  <td colspan="8" class="vacio">Sin ventas en los periodos seleccionados.</td>
                </tr>
              </tbody>
            </table>
          </div>
        </div>
      </div>
    </div>
  </section>
</template>

<style scoped>
@import './listado-informe-layout.css';
@import './abc-form-view.css';

.opciones-fila input[type='date'] {
  width: 100%;
  min-width: 0;
  box-sizing: border-box;
  padding: 0.12rem 0.3rem;
  border: 1px solid #cbd5e1;
  border-radius: 4px;
  font-size: 0.74rem;
  background: #fff;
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
.pos { color: #166534; }
.neg { color: #b91c1c; }
.vacio { text-align: center; color: #64748b; padding: 1.5rem; }
.error { color: #b91c1c; font-size: 0.85rem; margin: 0 0 0.5rem; }
.aviso { color: #0f766e; font-size: 0.82rem; margin: 0 0 0.4rem; }
</style>
