<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import { api } from '@/api/client'
import { extractApiError } from '@/composables/useMantenimiento'
import { descargarCsv, escCsv, numCsv } from '@/utils/csvExcel'
import { imprimirListadoHtml } from '@/composables/imprimirListadoHtml'

const props = defineProps<{
  codigoCliente: string
}>()

type DocItem = {
  empresa: string
  tipo?: string
  numero: number
  fecha: string
  importe: number
  estado?: string
  facturaTipo?: string
  factura?: number | null
  fpago?: string
}

const subtab = ref<'albaranes' | 'facturas' | 'pedidos'>('albaranes')
const desde = ref('')
const hasta = ref('')
const loading = ref(false)
const error = ref('')
const aviso = ref('')
const albaranes = ref<DocItem[]>([])
const facturas = ref<DocItem[]>([])
const pedidos = ref<DocItem[]>([])

const listaActiva = computed(() =>
  subtab.value === 'albaranes' ? albaranes.value : subtab.value === 'facturas' ? facturas.value : pedidos.value
)

async function cargar() {
  const cod = props.codigoCliente.trim()
  if (!cod) {
    albaranes.value = []
    facturas.value = []
    pedidos.value = []
    return
  }
  loading.value = true
  error.value = ''
  aviso.value = ''
  try {
    const { data } = await api.get(`/api/mantenimiento/clientes/${encodeURIComponent(cod)}/historial`, {
      params: {
        desde: desde.value || undefined,
        hasta: hasta.value || undefined,
      },
    })
    albaranes.value = Array.isArray(data.albaranes) ? data.albaranes : []
    facturas.value = Array.isArray(data.facturas) ? data.facturas : []
    pedidos.value = Array.isArray(data.pedidos) ? data.pedidos : []
  } catch (e: unknown) {
    error.value = extractApiError(e, 'No se pudo cargar el historial del cliente')
  } finally {
    loading.value = false
  }
}

watch(() => props.codigoCliente, () => void cargar(), { immediate: true })

function fmtImp(n: unknown): string {
  return Number(n ?? 0).toLocaleString('es-ES', { minimumFractionDigits: 2, maximumFractionDigits: 2 }) + ' €'
}

function exportarCsv() {
  let cab: string[]
  let filas: string[][]
  if (subtab.value === 'albaranes') {
    cab = ['Fecha', 'Tienda', 'Documento', 'Estado', 'Factura', 'Importe']
    filas = albaranes.value.map((a) => [
      a.fecha,
      a.empresa,
      `${a.tipo ?? ''}-${a.numero}`,
      a.estado || '',
      a.factura ? `${a.facturaTipo || ''}-${a.factura}` : '',
      numCsv(Number(a.importe ?? 0)),
    ])
  } else if (subtab.value === 'facturas') {
    cab = ['Fecha', 'Tienda', 'Factura', 'Forma pago', 'Estado', 'Importe']
    filas = facturas.value.map((f) => [
      f.fecha,
      f.empresa,
      `${f.tipo ?? ''}-${f.numero}`,
      f.fpago || '',
      f.estado || '',
      numCsv(Number(f.importe ?? 0)),
    ])
  } else {
    cab = ['Fecha', 'Tienda', 'Pedido', 'Estado', 'Importe']
    filas = pedidos.value.map((p) => [
      p.fecha,
      p.empresa,
      String(p.numero),
      p.estado || '',
      numCsv(Number(p.importe ?? 0)),
    ])
  }
  const lineas = [cab.map(escCsv).join(';'), ...filas.map((f) => f.map(escCsv).join(';'))]
  descargarCsv(`historial-cliente-${props.codigoCliente}-${subtab.value}.csv`, lineas)
}

async function imprimir() {
  aviso.value = ''
  const titulos = {
    albaranes: 'Albaranes / Tickets',
    facturas: 'Facturas',
    pedidos: 'Pedidos / Presupuestos',
  }
  let thead: string[]
  let filas: (string | number)[][]
  if (subtab.value === 'albaranes') {
    thead = ['Fecha', 'Tienda', 'Documento', 'Estado', 'Factura', 'Importe']
    filas = albaranes.value.map((a) => [
      a.fecha,
      a.empresa,
      `${a.tipo ?? ''}-${a.numero}`,
      a.estado || '—',
      a.factura ? `${a.facturaTipo || ''}-${a.factura}` : '—',
      fmtImp(a.importe),
    ])
  } else if (subtab.value === 'facturas') {
    thead = ['Fecha', 'Tienda', 'Factura', 'Forma pago', 'Estado', 'Importe']
    filas = facturas.value.map((f) => [
      f.fecha,
      f.empresa,
      `${f.tipo ?? ''}-${f.numero}`,
      f.fpago || '—',
      f.estado || '—',
      fmtImp(f.importe),
    ])
  } else {
    thead = ['Fecha', 'Tienda', 'Pedido', 'Estado', 'Importe']
    filas = pedidos.value.map((p) => [p.fecha, p.empresa, p.numero, p.estado || '—', fmtImp(p.importe)])
  }

  const res = await imprimirListadoHtml({
    titulo: `Historial cliente ${props.codigoCliente} — ${titulos[subtab.value]}`,
    metaLineas: [
      `Periodo: ${desde.value || 'inicio'} a ${hasta.value || 'hoy'}`,
    ],
    thead,
    filas,
    pie: [`Registros: ${filas.length}`],
    filenameFallback: `historial-cliente-${props.codigoCliente}.html`,
  })
  if (!res.ok) aviso.value = res.message
}
</script>

<template>
  <section class="ventas-view abc-form-view historial-abc">
    <div class="head head-compact no-print">
      <div class="historial-tabs">
        <button type="button" :class="{ active: subtab === 'albaranes' }" @click="subtab = 'albaranes'">
          Albaranes / Tickets ({{ albaranes.length }})
        </button>
        <button type="button" :class="{ active: subtab === 'facturas' }" @click="subtab = 'facturas'">
          Facturas ({{ facturas.length }})
        </button>
        <button type="button" :class="{ active: subtab === 'pedidos' }" @click="subtab = 'pedidos'">
          Pedidos / Presupuestos ({{ pedidos.length }})
        </button>
      </div>
      <div class="head-actions">
        <button type="button" class="btn-accion" :disabled="!listaActiva.length" @click="exportarCsv">
          Excel (CSV)
        </button>
        <button type="button" class="btn-accion" :disabled="!listaActiva.length" @click="imprimir">
          Imprimir
        </button>
      </div>
    </div>

    <div class="layout-busqueda layout-abc">
      <form class="panel-filtros panel-filtros-compact no-print" @submit.prevent="cargar">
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
        </fieldset>
        <div class="acciones-form">
          <button type="submit" class="btn-generar" :disabled="loading">
            {{ loading ? 'Cargando…' : 'Actualizar' }}
          </button>
        </div>
      </form>

      <div class="informe-wrap">
        <p v-if="error" class="error">{{ error }}</p>
        <p v-if="aviso" class="aviso">{{ aviso }}</p>

        <div v-if="!error" class="informe abc-flujo-continuo">
          <div class="table-scroll">
            <table v-if="subtab === 'albaranes'" class="abc-table abc-flujo">
              <thead>
                <tr>
                  <th>Fecha</th>
                  <th>Tienda</th>
                  <th>Documento</th>
                  <th>Estado</th>
                  <th>Factura</th>
                  <th class="num">Importe</th>
                </tr>
              </thead>
              <tbody>
                <tr v-for="a in albaranes" :key="`${a.empresa}-${a.tipo}-${a.numero}`">
                  <td>{{ a.fecha }}</td>
                  <td>{{ a.empresa }}</td>
                  <td>{{ a.tipo }}-{{ a.numero }}</td>
                  <td>{{ a.estado || '—' }}</td>
                  <td>{{ a.factura ? `${a.facturaTipo || ''}-${a.factura}` : '—' }}</td>
                  <td class="num">{{ fmtImp(a.importe) }}</td>
                </tr>
                <tr v-if="!loading && albaranes.length === 0">
                  <td colspan="6" class="vacio">Sin albaranes ni tickets en este periodo.</td>
                </tr>
              </tbody>
            </table>

            <table v-else-if="subtab === 'facturas'" class="abc-table abc-flujo">
              <thead>
                <tr>
                  <th>Fecha</th>
                  <th>Tienda</th>
                  <th>Factura</th>
                  <th>Forma pago</th>
                  <th>Estado</th>
                  <th class="num">Importe</th>
                </tr>
              </thead>
              <tbody>
                <tr v-for="f in facturas" :key="`${f.empresa}-${f.tipo}-${f.numero}`">
                  <td>{{ f.fecha }}</td>
                  <td>{{ f.empresa }}</td>
                  <td>{{ f.tipo }}-{{ f.numero }}</td>
                  <td>{{ f.fpago || '—' }}</td>
                  <td>{{ f.estado || '—' }}</td>
                  <td class="num">{{ fmtImp(f.importe) }}</td>
                </tr>
                <tr v-if="!loading && facturas.length === 0">
                  <td colspan="6" class="vacio">Sin facturas en este periodo.</td>
                </tr>
              </tbody>
            </table>

            <table v-else class="abc-table abc-flujo">
              <thead>
                <tr>
                  <th>Fecha</th>
                  <th>Tienda</th>
                  <th>Pedido</th>
                  <th>Estado</th>
                  <th class="num">Importe</th>
                </tr>
              </thead>
              <tbody>
                <tr v-for="p in pedidos" :key="`${p.empresa}-${p.numero}`">
                  <td>{{ p.fecha }}</td>
                  <td>{{ p.empresa }}</td>
                  <td>{{ p.numero }}</td>
                  <td>{{ p.estado || '—' }}</td>
                  <td class="num">{{ fmtImp(p.importe) }}</td>
                </tr>
                <tr v-if="!loading && pedidos.length === 0">
                  <td colspan="5" class="vacio">Sin pedidos ni presupuestos en este periodo.</td>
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
@import '../../views/listados/listado-informe-layout.css';
@import '../../views/listados/abc-form-view.css';

.historial-abc {
  padding-top: 0.5rem;
  --abc-panel-filtros-width: 240px;
}
.historial-tabs {
  display: flex;
  flex-wrap: wrap;
  gap: 0.35rem;
}
.historial-tabs button {
  padding: 0.35rem 0.7rem;
  border: 1px solid #94a3b8;
  border-radius: 6px;
  background: #fff;
  color: #1e293b;
  cursor: pointer;
  font-size: 0.82rem;
}
.historial-tabs button.active {
  background: #006f6f;
  color: #fff;
  border-color: #006f6f;
}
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
  max-height: 420px;
  overflow: auto;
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
.vacio { text-align: center; color: #64748b; padding: 1.5rem; }
.error { color: #b91c1c; font-size: 0.85rem; margin: 0 0 0.5rem; }
.aviso { color: #0f766e; font-size: 0.82rem; margin: 0 0 0.4rem; }
</style>
