<script setup lang="ts">
import { ref } from 'vue'
import { useRouter } from 'vue-router'
import { api } from '@/api/client'
import { extractApiError } from '@/composables/useMantenimiento'
import { descargarCsv, escCsv, numCsv } from '@/utils/csvExcel'
import { imprimirListadoHtml } from '@/composables/imprimirListadoHtml'
import EntidadBuscarModal, { type EntidadBuscarResultado } from '@/components/common/EntidadBuscarModal.vue'
import ToolIcon from '@/components/common/ToolIcon.vue'

interface StockAnalisisItem {
  codigo: string
  descripcion: string
  familia: string
  stockActual: number
  unidadesVendidas: number
  unidadesCompradas: number
  velocidadDiaria: number
  diasCobertura: number | null
  ultimaVenta: string | null
  motivo: string
}

const router = useRouter()
const cargando = ref(false)
const consultado = ref(false)
const error = ref<string | null>(null)
const aviso = ref<string | null>(null)
const items = ref<StockAnalisisItem[]>([])

const modo = ref<'sin-ventas' | 'exceso' | 'anomalias'>('sin-ventas')
const dias = ref(90)
const coberturaMax = ref(180)
const familia = ref('')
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
      modo: modo.value,
      dias: dias.value,
      coberturaMax: coberturaMax.value,
    }
    if (familia.value.trim()) params.familia = familia.value.trim()
    const { data } = await api.get<{ items: StockAnalisisItem[] }>('/api/listados/stock-analisis', { params })
    items.value = data.items ?? []
    consultado.value = true
  } catch (e) {
    error.value = extractApiError(e, 'No se pudo generar el análisis de stock')
  } finally {
    cargando.value = false
  }
}

function exportarCsv() {
  const cab = ['Código', 'Descripción', 'Familia', 'Stock', 'Vendidas', 'Compradas', 'Días cobertura', 'Última venta', 'Motivo']
  const filas = items.value.map((r) => [
    r.codigo,
    r.descripcion,
    r.familia,
    numCsv(r.stockActual),
    numCsv(r.unidadesVendidas),
    numCsv(r.unidadesCompradas),
    r.diasCobertura != null ? String(r.diasCobertura) : '',
    r.ultimaVenta ?? '',
    r.motivo,
  ])
  const lineas = [cab.map(escCsv).join(';'), ...filas.map((f) => f.map(escCsv).join(';'))]
  descargarCsv(`analisis-stock-${modo.value}.csv`, lineas)
}

async function imprimir() {
  aviso.value = null
  const etiquetasModo: Record<string, string> = {
    'sin-ventas': 'Sin ventas (con stock)',
    exceso: 'Exceso de stock (cobertura)',
    anomalias: 'Anomalías de inventario',
  }
  const metaLineas: string[] = [
    `Modo: ${etiquetasModo[modo.value] ?? modo.value} · Ventana: ${dias.value} días`,
  ]
  if (modo.value === 'exceso') metaLineas.push(`Cobertura máxima: ${coberturaMax.value} días`)
  if (familia.value.trim()) metaLineas.push(`Familia: ${familia.value.trim()}`)

  const res = await imprimirListadoHtml({
    titulo: 'Análisis de inventario',
    metaLineas,
    thead: ['Código', 'Descripción', 'Familia', 'Stock', 'Vendidas', 'Compradas', 'Cobertura', 'Última venta', 'Motivo'],
    columnas: [
      { align: 'left' },
      { align: 'left' },
      { align: 'left' },
      { align: 'right' },
      { align: 'right' },
      { align: 'right' },
      { align: 'right' },
      { align: 'left' },
      { align: 'left' },
    ],
    filas: items.value.map((r) => [
      r.codigo,
      r.descripcion,
      r.familia,
      r.stockActual,
      r.unidadesVendidas,
      r.unidadesCompradas,
      r.diasCobertura ?? '—',
      r.ultimaVenta ?? '—',
      r.motivo,
    ]),
    pie: [`Artículos detectados: ${items.value.length}`],
    filenameFallback: `analisis-stock-${modo.value}.html`,
  })
  if (!res.ok) aviso.value = res.message
}
</script>

<template>
  <section class="ventas-view abc-form-view">
    <div class="head head-compact no-print">
      <div>
        <button type="button" class="volver-hub" @click="router.push('/listados')">← Listados</button>
        <h2>Análisis de inventario</h2>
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
            <span>Análisis</span>
            <select v-model="modo">
              <option value="sin-ventas">Sin ventas (con stock)</option>
              <option value="exceso">Exceso de stock (cobertura)</option>
              <option value="anomalias">Anomalías de inventario</option>
            </select>
          </label>
          <label>
            <span>Ventana (días)</span>
            <input v-model.number="dias" type="number" min="7" />
          </label>
          <label v-if="modo === 'exceso'">
            <span>Cobertura máx.</span>
            <input v-model.number="coberturaMax" type="number" min="15" />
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
          <p class="resumen-linea">Artículos detectados: <strong>{{ items.length }}</strong></p>
          <div class="table-scroll">
            <table class="abc-table abc-flujo">
              <thead>
                <tr>
                  <th>Código</th>
                  <th>Descripción</th>
                  <th>Familia</th>
                  <th class="num">Stock</th>
                  <th class="num">Vendidas</th>
                  <th class="num">Compradas</th>
                  <th class="num">Cobertura (días)</th>
                  <th>Última venta</th>
                  <th>Motivo</th>
                </tr>
              </thead>
              <tbody>
                <tr v-for="r in items" :key="r.codigo">
                  <td>{{ r.codigo }}</td>
                  <td>{{ r.descripcion }}</td>
                  <td>{{ r.familia }}</td>
                  <td class="num" :class="{ negativo: r.stockActual < 0 }">{{ r.stockActual }}</td>
                  <td class="num">{{ r.unidadesVendidas }}</td>
                  <td class="num">{{ r.unidadesCompradas }}</td>
                  <td class="num">{{ r.diasCobertura ?? '—' }}</td>
                  <td>{{ r.ultimaVenta ?? '—' }}</td>
                  <td>{{ r.motivo }}</td>
                </tr>
                <tr v-if="!items.length">
                  <td colspan="9" class="vacio">No se han detectado artículos con estos criterios.</td>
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
.negativo { color: #b91c1c; font-weight: 600; }
.vacio { text-align: center; color: #64748b; padding: 1.5rem; }
.error { color: #b91c1c; font-size: 0.85rem; margin: 0 0 0.5rem; }
.aviso { color: #0f766e; font-size: 0.82rem; margin: 0 0 0.4rem; }
</style>
