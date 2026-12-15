<script setup lang="ts">
import { ref } from 'vue'
import { useRouter } from 'vue-router'
import { api } from '@/api/client'
import { extractApiError } from '@/composables/useMantenimiento'
import { descargarCsv, escCsv, numCsv } from '@/utils/csvExcel'
import { imprimirListadoHtml } from '@/composables/imprimirListadoHtml'

interface FilaAmortizacion {
  periodo: number
  fecha: string
  cuota: number
  acumulada: number
  valorNeto: number
  asiento: string
}

const router = useRouter()

const descripcion = ref('Equipo informático / TPV')
const cuentaActivo = ref('2170000')
const cuentaAcumulada = ref('2817000')
const cuentaGasto = ref('6810000')
const fechaInicio = ref(new Date().toISOString().slice(0, 10))
const valorAdquisicion = ref(3000)
const valorResidual = ref(0)
const vidaUtilAnios = ref(4)
const periodicidad = ref<'anual' | 'mensual'>('anual')

const cargando = ref(false)
const consultado = ref(false)
const error = ref<string | null>(null)
const aviso = ref<string | null>(null)
const baseAmortizable = ref(0)
const porcentajeAnual = ref(0)
const cuadro = ref<FilaAmortizacion[]>([])

const fmtEur = (n: number) =>
  `${(Number(n) || 0).toLocaleString('es-ES', { minimumFractionDigits: 2, maximumFractionDigits: 2 })} €`

async function calcular() {
  cargando.value = true
  error.value = null
  aviso.value = null
  try {
    const { data } = await api.post('/api/listados/amortizaciones-calcular', {
      descripcion: descripcion.value,
      cuentaActivo: cuentaActivo.value,
      cuentaAcumulada: cuentaAcumulada.value,
      cuentaGasto: cuentaGasto.value,
      fechaInicio: fechaInicio.value,
      valorAdquisicion: valorAdquisicion.value,
      valorResidual: valorResidual.value,
      vidaUtilAnios: vidaUtilAnios.value,
      periodicidad: periodicidad.value,
    })
    baseAmortizable.value = data.baseAmortizable ?? 0
    porcentajeAnual.value = data.porcentajeAnual ?? 0
    cuadro.value = data.cuadro ?? []
    consultado.value = true
  } catch (e) {
    error.value = extractApiError(e, 'No se pudo calcular el cuadro de amortización')
  } finally {
    cargando.value = false
  }
}

function exportarCsv() {
  if (!cuadro.value.length) return
  const cab = ['Periodo', 'Fecha', 'Cuota', 'Amort. acumulada', 'Valor neto', 'Asiento sugerido']
  const filas = cuadro.value.map((f) => [
    String(f.periodo),
    escCsv(f.fecha),
    numCsv(f.cuota),
    numCsv(f.acumulada),
    numCsv(f.valorNeto),
    escCsv(f.asiento),
  ])
  descargarCsv(`amortizacion-${fechaInicio.value}.csv`, [cab.join(';'), ...filas.map((r) => r.join(';'))])
}

async function imprimir() {
  if (!cuadro.value.length) return
  aviso.value = null
  const res = await imprimirListadoHtml({
    titulo: `Cuadro de amortización — ${descripcion.value}`,
    metaLineas: [
      `Valor adquisición: ${fmtEur(valorAdquisicion.value)} · Residual: ${fmtEur(valorResidual.value)} · Base: ${fmtEur(baseAmortizable.value)}`,
      `Vida útil: ${vidaUtilAnios.value} años (${porcentajeAnual.value} % anual) · Periodicidad: ${periodicidad.value}`,
    ],
    thead: ['Periodo', 'Fecha', 'Cuota', 'Acumulada', 'Valor neto', 'Asiento'],
    filas: cuadro.value.map((f) => [
      String(f.periodo),
      f.fecha,
      fmtEur(f.cuota),
      fmtEur(f.acumulada),
      fmtEur(f.valorNeto),
      f.asiento,
    ]),
    columnas: [
      { alineacion: 'right' },
      { alineacion: 'left' },
      { alineacion: 'right' },
      { alineacion: 'right' },
      { alineacion: 'right' },
      { alineacion: 'left' },
    ],
    pie: [`Cuenta activo: ${cuentaActivo.value} · Gasto: ${cuentaGasto.value} · Acumulada: ${cuentaAcumulada.value}`],
    filenameFallback: `amortizacion-${fechaInicio.value}.html`,
  })
  if (!res.ok) aviso.value = res.message
}
</script>

<template>
  <section class="ventas-view abc-form-view">
    <div class="head head-compact no-print">
      <div>
        <button type="button" class="volver-hub" @click="router.push('/listados')">← Listados</button>
        <h2>Amortizaciones y periodificaciones</h2>
      </div>
      <div class="head-actions">
        <button type="button" class="btn-accion" :disabled="!cuadro.length" @click="exportarCsv">
          Excel (CSV)
        </button>
        <button type="button" class="btn-accion" :disabled="!cuadro.length" @click="imprimir">
          Imprimir
        </button>
      </div>
    </div>

    <div class="layout-busqueda layout-abc">
      <form class="panel-filtros panel-filtros-compact no-print" @submit.prevent="calcular">
        <fieldset class="bloque-opciones opciones-fila">
          <legend>Parámetros del bien</legend>
          <label>
            <span>Descripción</span>
            <input v-model="descripcion" type="text" />
          </label>
          <label>
            <span>Fecha inicio</span>
            <input v-model="fechaInicio" type="date" />
          </label>
          <label>
            <span>Valor adquisición (€)</span>
            <input v-model.number="valorAdquisicion" type="number" step="0.01" min="0" />
          </label>
          <label>
            <span>Valor residual (€)</span>
            <input v-model.number="valorResidual" type="number" step="0.01" min="0" />
          </label>
          <label>
            <span>Vida útil (años)</span>
            <input v-model.number="vidaUtilAnios" type="number" min="1" max="50" />
          </label>
          <label>
            <span>Periodicidad</span>
            <select v-model="periodicidad">
              <option value="anual">Anual</option>
              <option value="mensual">Mensual</option>
            </select>
          </label>
          <label>
            <span>Cuenta gasto</span>
            <input v-model="cuentaGasto" type="text" placeholder="6810000" />
          </label>
          <label>
            <span>Cuenta acumulada</span>
            <input v-model="cuentaAcumulada" type="text" placeholder="2817000" />
          </label>
        </fieldset>
        <div class="acciones-form">
          <button type="submit" class="btn-generar" :disabled="cargando">
            {{ cargando ? 'Calculando…' : 'Calcular cuadro' }}
          </button>
        </div>
      </form>

      <div class="informe-wrap">
        <p v-if="error" class="error">{{ error }}</p>
        <p v-if="aviso" class="aviso">{{ aviso }}</p>
        <p v-if="!error && !consultado && !cargando" class="placeholder">
          Indique los datos del bien o gasto a periodificar y pulse <strong>Calcular cuadro</strong>.
        </p>

        <div v-else-if="!error && !cargando" class="informe abc-flujo-continuo">
          <div class="totales-bar">
            <span>Base amortizable: <strong>{{ fmtEur(baseAmortizable) }}</strong></span>
            <span>Tipo anual: <strong>{{ porcentajeAnual.toFixed(2) }} %</strong></span>
            <span>Cuotas: <strong>{{ cuadro.length }}</strong></span>
          </div>

          <div class="table-scroll">
            <table class="abc-table abc-flujo">
              <thead>
                <tr>
                  <th class="num">#</th>
                  <th>Fecha</th>
                  <th class="num">Cuota</th>
                  <th class="num">Acumulada</th>
                  <th class="num">Valor neto</th>
                  <th>Asiento sugerido</th>
                </tr>
              </thead>
              <tbody>
                <tr v-for="f in cuadro" :key="f.periodo">
                  <td class="num">{{ f.periodo }}</td>
                  <td>{{ f.fecha }}</td>
                  <td class="num">{{ fmtEur(f.cuota) }}</td>
                  <td class="num">{{ fmtEur(f.acumulada) }}</td>
                  <td class="num">{{ fmtEur(f.valorNeto) }}</td>
                  <td>{{ f.asiento }}</td>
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
.error { color: #b91c1c; font-size: 0.85rem; margin: 0 0 0.5rem; }
.aviso { color: #b45309; font-size: 0.85rem; margin: 0 0 0.5rem; }
</style>
