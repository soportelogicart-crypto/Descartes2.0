<script setup lang="ts">
import { ref } from 'vue'
import { useRouter } from 'vue-router'
import { api } from '@/api/client'
import { extractApiError } from '@/composables/useMantenimiento'
import { descargarCsv, escCsv, numCsv } from '@/utils/csvExcel'
import { imprimirListadoHtml } from '@/composables/imprimirListadoHtml'

interface FacturaMatch {
  empresa: string
  tipo: string
  numero: number
  cliente: string
  nombreCliente: string
  fecha: string
  importe: number
}

interface MovimientoN43 {
  fechaOperacion: string | null
  fechaValor: string | null
  tipo: 'ABONO' | 'CARGO'
  importe: number
  documento: string
  referencia: string
  concepto: string
  estado: 'conciliado' | 'pendiente'
  facturaCoincidente: FacturaMatch | null
}

const router = useRouter()

const margenDias = ref(5)
const nombreArchivo = ref('')
const contenido = ref('')
const cargando = ref(false)
const consultado = ref(false)
const error = ref<string | null>(null)
const aviso = ref<string | null>(null)

const cabecera = ref({
  entidad: '',
  oficina: '',
  cuenta: '',
  fechaInicial: null as string | null,
  fechaFinal: null as string | null,
  saldoInicial: 0,
  saldoFinal: 0,
})
const resumen = ref({
  totalMovimientos: 0,
  conciliados: 0,
  pendientes: 0,
  totalAbonos: 0,
  totalCargos: 0,
})
const movimientos = ref<MovimientoN43[]>([])

const fmtEur = (n: number) =>
  `${(Number(n) || 0).toLocaleString('es-ES', { minimumFractionDigits: 2, maximumFractionDigits: 2 })} €`

function onFileChange(ev: Event) {
  const input = ev.target as HTMLInputElement
  const file = input.files?.[0]
  if (!file) return
  nombreArchivo.value = file.name
  const reader = new FileReader()
  reader.onload = () => {
    contenido.value = String(reader.result ?? '')
  }
  reader.readAsText(file, 'ISO-8859-1')
}

function cargarEjemplo() {
  const hoy = new Date()
  const yy = String(hoy.getFullYear()).slice(-2)
  const mm = String(hoy.getMonth() + 1).padStart(2, '0')
  const dd = String(hoy.getDate()).padStart(2, '0')
  const f = `${yy}${mm}${dd}`
  nombreArchivo.value = 'ejemplo-norma43.n43'
  contenido.value = [
    `11004900011234567890${f}${f}2000000010000009782EMPRESA EJEMPLO`,
    `22    0001${f}${f}0100120000000001500000000001TRANSF CLI 001  REF001`,
    `2301TRANSFERENCIA CLIENTE FACTURA EJEMPLO                              `,
    `22    0001${f}${f}0200110000000000450000000002RECIBO LUZ      REF002`,
    `2301RECIBO SUMINISTRO ELECTRICO                                        `,
    `3300490001123456789000001000000000045000000100000000015000200000001105000978`,
  ].join('\n')
}

async function conciliar() {
  if (!contenido.value.trim()) {
    error.value = 'Seleccione un fichero Norma 43 (.n43 / .txt) o pulse «Cargar ejemplo».'
    return
  }
  cargando.value = true
  error.value = null
  aviso.value = null
  try {
    const { data } = await api.post('/api/listados/conciliacion-norma43', {
      contenido: contenido.value,
      margenDias: margenDias.value,
    })
    cabecera.value = data.cabecera ?? cabecera.value
    resumen.value = data.resumen ?? resumen.value
    movimientos.value = data.movimientos ?? []
    consultado.value = true
  } catch (e) {
    error.value = extractApiError(e, 'No se pudo procesar el fichero Norma 43')
  } finally {
    cargando.value = false
  }
}

function exportarCsv() {
  if (!movimientos.value.length) return
  const cab = ['Fecha', 'Tipo', 'Importe', 'Concepto', 'Estado', 'Factura coincidente', 'Cliente']
  const filas = movimientos.value.map((m) => [
    escCsv(m.fechaOperacion ?? ''),
    escCsv(m.tipo),
    numCsv(m.importe),
    escCsv(m.concepto || m.referencia),
    escCsv(m.estado),
    escCsv(m.facturaCoincidente ? `${m.facturaCoincidente.tipo}-${m.facturaCoincidente.numero}` : ''),
    escCsv(m.facturaCoincidente?.nombreCliente ?? ''),
  ])
  descargarCsv('conciliacion-norma43.csv', [cab.join(';'), ...filas.map((r) => r.join(';'))])
}

async function imprimir() {
  if (!movimientos.value.length) return
  aviso.value = null
  const res = await imprimirListadoHtml({
    titulo: 'Conciliación bancaria (Norma 43)',
    metaLineas: [
      `Fichero: ${nombreArchivo.value || 'Norma 43'} · Cuenta: ${cabecera.value.entidad}-${cabecera.value.oficina}-${cabecera.value.cuenta}`,
      `Movimientos: ${resumen.value.totalMovimientos} · Conciliados: ${resumen.value.conciliados} · Pendientes: ${resumen.value.pendientes}`,
    ],
    thead: ['Fecha', 'Tipo', 'Importe', 'Concepto', 'Estado', 'Factura'],
    filas: movimientos.value.map((m) => [
      m.fechaOperacion ?? '',
      m.tipo,
      fmtEur(m.importe),
      m.concepto || m.referencia,
      m.estado === 'conciliado' ? 'Conciliado' : 'Pendiente',
      m.facturaCoincidente ? `${m.facturaCoincidente.tipo}-${m.facturaCoincidente.numero} (${m.facturaCoincidente.nombreCliente})` : '—',
    ]),
    columnas: [
      { alineacion: 'left' },
      { alineacion: 'left' },
      { alineacion: 'right' },
      { alineacion: 'left' },
      { alineacion: 'left' },
      { alineacion: 'left' },
    ],
    pie: [`Abonos: ${fmtEur(resumen.value.totalAbonos)} · Cargos: ${fmtEur(resumen.value.totalCargos)}`],
    filenameFallback: 'conciliacion-norma43.html',
  })
  if (!res.ok) aviso.value = res.message
}
</script>

<template>
  <section class="ventas-view abc-form-view">
    <div class="head head-compact no-print">
      <div>
        <button type="button" class="volver-hub" @click="router.push('/listados')">← Listados</button>
        <h2>Conciliación bancaria (Norma 43)</h2>
      </div>
      <div class="head-actions">
        <button type="button" class="btn-accion" :disabled="!movimientos.length" @click="exportarCsv">
          Excel (CSV)
        </button>
        <button type="button" class="btn-accion" :disabled="!movimientos.length" @click="imprimir">
          Imprimir
        </button>
      </div>
    </div>

    <div class="layout-busqueda layout-abc">
      <form class="panel-filtros panel-filtros-compact no-print" @submit.prevent="conciliar">
        <fieldset class="bloque-opciones opciones-fila">
          <legend>Fichero bancario</legend>
          <label>
            <span>Archivo CSB43 / Norma 43</span>
            <input type="file" accept=".n43,.txt,.csb,.43" @change="onFileChange" />
          </label>
          <small v-if="nombreArchivo" class="nota">Cargado: {{ nombreArchivo }}</small>
          <label>
            <span>Margen de días (±)</span>
            <input v-model.number="margenDias" type="number" min="0" max="60" />
          </label>
        </fieldset>
        <div class="acciones-form">
          <button type="submit" class="btn-generar" :disabled="cargando">
            {{ cargando ? 'Procesando…' : 'Conciliar' }}
          </button>
          <button type="button" class="btn-accion" @click="cargarEjemplo">
            Cargar ejemplo
          </button>
        </div>
      </form>

      <div class="informe-wrap">
        <p v-if="error" class="error">{{ error }}</p>
        <p v-if="aviso" class="aviso">{{ aviso }}</p>
        <p v-if="!error && !consultado && !cargando" class="placeholder">
          Seleccione un extracto bancario en formato Norma 43 (CSB43) o pulse <strong>Cargar ejemplo</strong> y después <strong>Conciliar</strong>.
        </p>

        <div v-else-if="!error && !cargando" class="informe abc-flujo-continuo">
          <div class="totales-bar">
            <span>Cuenta: <strong>{{ cabecera.entidad }}-{{ cabecera.oficina }}-{{ cabecera.cuenta }}</strong></span>
            <span>Movimientos: <strong>{{ resumen.totalMovimientos }}</strong></span>
            <span class="pos">Conciliados: <strong>{{ resumen.conciliados }}</strong></span>
            <span>Pendientes: <strong>{{ resumen.pendientes }}</strong></span>
            <span>Abonos: <strong>{{ fmtEur(resumen.totalAbonos) }}</strong></span>
            <span>Cargos: <strong>{{ fmtEur(resumen.totalCargos) }}</strong></span>
          </div>

          <div class="table-scroll">
            <table class="abc-table abc-flujo">
              <thead>
                <tr>
                  <th>Fecha</th>
                  <th>Tipo</th>
                  <th class="num">Importe</th>
                  <th>Concepto / Referencia</th>
                  <th>Estado</th>
                  <th>Factura coincidente</th>
                </tr>
              </thead>
              <tbody>
                <tr v-if="!movimientos.length">
                  <td colspan="6" class="vacio">No se encontraron movimientos (registros tipo 22) en el fichero.</td>
                </tr>
                <tr v-for="(m, idx) in movimientos" :key="idx">
                  <td>{{ m.fechaOperacion ?? '—' }}</td>
                  <td>{{ m.tipo }}</td>
                  <td class="num">{{ fmtEur(m.importe) }}</td>
                  <td>{{ m.concepto || m.referencia || '—' }}</td>
                  <td>
                    <span :class="m.estado === 'conciliado' ? 'badge-ok' : 'badge-pend'">
                      {{ m.estado === 'conciliado' ? 'Conciliado' : 'Pendiente' }}
                    </span>
                  </td>
                  <td>
                    <span v-if="m.facturaCoincidente">
                      {{ m.facturaCoincidente.tipo }}-{{ m.facturaCoincidente.numero }}
                      ({{ m.facturaCoincidente.nombreCliente }})
                    </span>
                    <span v-else>—</span>
                  </td>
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
.badge-ok {
  background: #dcfce7;
  color: #166534;
  padding: 0.15rem 0.5rem;
  border-radius: 999px;
  font-size: 0.75rem;
  font-weight: 600;
}
.badge-pend {
  background: #fef3c7;
  color: #92400e;
  padding: 0.15rem 0.5rem;
  border-radius: 999px;
  font-size: 0.75rem;
  font-weight: 600;
}
.pos { color: #15803d; }
.nota { font-size: 0.75rem; color: #475569; word-break: break-all; }
.vacio { text-align: center; color: #64748b; padding: 1.5rem; }
.error { color: #b91c1c; font-size: 0.85rem; margin: 0 0 0.5rem; }
.aviso { color: #b45309; font-size: 0.85rem; margin: 0 0 0.5rem; }
</style>
