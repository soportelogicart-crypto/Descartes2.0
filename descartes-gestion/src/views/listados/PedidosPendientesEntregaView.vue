<script setup lang="ts">
import { computed, onMounted, reactive, ref } from 'vue'
import { traducir } from '@/i18n/traducir'
import { api } from '@/api/client'
import ListadoInformeLayout from '@/components/listados/ListadoInformeLayout.vue'
import EntidadLookupField from '@/components/common/EntidadLookupField.vue'
import {
  listarPedidosPendientesEntrega,
  obtenerPedidoPendienteDetalle,
  type PedidoPendienteDetalle,
  type PedidoPendienteFila,
  type PedidoPendienteFiltros,
  type PedidosPendientesResult,
} from '@/api/listados'
import { extractApiError } from '@/composables/useMantenimiento'
import { useListadosRecientes } from '@/composables/useListadosRecientes'
import { descargarCsv, escCsv, numCsv } from '@/utils/csvExcel'
import { imprimirListadoHtml } from '@/composables/imprimirListadoHtml'

type Opt = { value: string; label: string }

const { registrarReciente } = useListadosRecientes()

const generando = ref(false)
const loadingOpts = ref(false)
const cargandoDetalle = ref(false)
const error = ref<string | null>(null)
const mensaje = ref<string | null>(null)
const tiendas = ref<Opt[]>([])
const resultado = ref<PedidosPendientesResult | null>(null)
const detalle = ref<PedidoPendienteDetalle | null>(null)

const form = reactive({
  fechaDesde: '',
  fechaHasta: '',
  previstaDesde: '',
  previstaHasta: '',
  tienda: '',
  clienteDesde: '',
  clienteHasta: '',
  pedidoDesde: '',
  pedidoHasta: '',
  referencia: '',
  situacion: '' as '' | 'parcial' | 'sinAlbaran',
})

const tieneDatos = computed(() => (resultado.value?.items.length ?? 0) > 0)

function normalizarEmpresaCodigo(v: string): string {
  const t = v.trim()
  if (/^\d+$/.test(t)) return String(Number.parseInt(t, 10))
  return t
}

function params(): PedidoPendienteFiltros {
  const p: PedidoPendienteFiltros = {}
  if (form.tienda.trim()) p.tienda = form.tienda.trim()
  if (form.fechaDesde) p.fechaDesde = form.fechaDesde
  if (form.fechaHasta) p.fechaHasta = form.fechaHasta
  if (form.previstaDesde) p.previstaDesde = form.previstaDesde
  if (form.previstaHasta) p.previstaHasta = form.previstaHasta
  if (form.clienteDesde.trim()) p.clienteDesde = form.clienteDesde.trim()
  if (form.clienteHasta.trim()) p.clienteHasta = form.clienteHasta.trim()
  if (form.pedidoDesde.trim()) p.pedidoDesde = form.pedidoDesde.trim()
  if (form.pedidoHasta.trim()) p.pedidoHasta = form.pedidoHasta.trim()
  if (form.referencia.trim()) p.referencia = form.referencia.trim()
  if (form.situacion) p.situacion = form.situacion
  return p
}

function rango(rotulo: string, desde: string, hasta: string): string {
  return `${rotulo}: ${desde || '…'} – ${hasta || '…'}`
}

function metaImpresion(): string[] {
  const lineas = [
    form.fechaDesde || form.fechaHasta
      ? rango(traducir('Fecha del pedido'), form.fechaDesde, form.fechaHasta)
      : traducir('Todas las fechas'),
    form.tienda ? `${traducir('Empresa creadora')}: ${form.tienda}` : traducir('Todas las empresas'),
  ]
  if (form.previstaDesde || form.previstaHasta) {
    lineas.push(rango(traducir('Fecha prevista'), form.previstaDesde, form.previstaHasta))
  }
  if (form.clienteDesde || form.clienteHasta) lineas.push(rango(traducir('Cliente'), form.clienteDesde, form.clienteHasta))
  if (form.pedidoDesde || form.pedidoHasta) lineas.push(rango(traducir('Pedido'), form.pedidoDesde, form.pedidoHasta))
  if (form.referencia.trim()) lineas.push(`${traducir('Referencia del cliente')}: ${form.referencia.trim()}`)
  if (form.situacion) lineas.push(`${traducir('Situación')}: ${etiquetaSituacion(form.situacion)}`)
  lineas.push(`${traducir('Generado')}: ${new Date().toLocaleString()}`)
  return lineas
}

function etiquetaSituacion(s: string): string {
  return s === 'parcial' ? traducir('Entregado en parte') : traducir('Sin albarán')
}

async function cargarTiendas() {
  loadingOpts.value = true
  try {
    const { data } = await api.get('/api/mantenimiento/tiendas', { params: { pageSize: 500 } })
    tiendas.value = (data.items ?? []).map((t: { codigo: string; nombre?: string }) => ({
      value: normalizarEmpresaCodigo(String(t.codigo ?? '')),
      label: `${t.codigo}${t.nombre ? ` — ${t.nombre}` : ''}`,
    }))
  } catch {
    tiendas.value = []
  } finally {
    loadingOpts.value = false
  }
}

async function generar() {
  if (form.fechaDesde && form.fechaHasta && form.fechaDesde > form.fechaHasta) {
    error.value = traducir('La fecha inicial no puede ser posterior a la final')
    return
  }
  generando.value = true
  error.value = null
  mensaje.value = null
  detalle.value = null
  try {
    resultado.value = await listarPedidosPendientesEntrega(params())
    if (resultado.value.truncado) {
      mensaje.value = `${traducir('Resultado limitado a')} ${resultado.value.limite} ${traducir('filas')}`
    }
  } catch (e: unknown) {
    resultado.value = null
    error.value = extractApiError(e, traducir('No se pudo generar el informe'))
  } finally {
    generando.value = false
  }
}

async function verDetalle(f: PedidoPendienteFila) {
  cargandoDetalle.value = true
  error.value = null
  try {
    detalle.value = await obtenerPedidoPendienteDetalle(f.empresa, f.pedido)
  } catch (e: unknown) {
    error.value = extractApiError(e, traducir('No se pudo cargar el detalle del pedido'))
  } finally {
    cargandoDetalle.value = false
  }
}

function cabeceras(): string[] {
  return [
    traducir('Pedido'),
    traducir('Fecha'),
    traducir('Cliente'),
    traducir('Referencia del cliente'),
    traducir('Empresa creadora'),
    traducir('Fecha prevista'),
    traducir('Importe'),
    traducir('Cant. pendiente'),
    traducir('Importe pendiente'),
    traducir('Situación'),
  ]
}

function filaDatos(f: PedidoPendienteFila): (string | number)[] {
  return [
    f.pedido,
    f.fecha,
    `${f.cliente} ${f.clienteNombre}`.trim(),
    f.referencia,
    f.empresaNombre ? `${f.empresa} ${f.empresaNombre}` : f.empresa,
    f.fechaPrevista,
    numCsv(f.importe),
    numCsv(f.cantidadPendiente),
    numCsv(f.importePendiente),
    etiquetaSituacion(f.situacion),
  ]
}

function exportarExcel() {
  const r = resultado.value
  if (!r || !r.items.length) return
  const lines: string[] = [cabeceras().map(escCsv).join(';')]
  for (const f of r.items) lines.push(filaDatos(f).map(escCsv).join(';'))
  lines.push(
    ['', '', '', '', '', traducir('Total'), numCsv(r.totales.importe), numCsv(r.totales.cantidadPendiente), numCsv(r.totales.importePendiente), '']
      .map(escCsv)
      .join(';')
  )
  descargarCsv('pedidos-pendientes-entrega.csv', lines)
  mensaje.value = traducir('Archivo para Excel generado')
}

async function imprimir() {
  const r = resultado.value
  if (!r || !r.items.length) return
  const res = await imprimirListadoHtml({
    titulo: traducir('Pedidos pendientes de entrega'),
    metaLineas: metaImpresion(),
    thead: cabeceras(),
    filas: r.items.map(filaDatos),
    pie: [
      `${traducir('Pedidos')}: ${r.totales.pedidos}`,
      `${traducir('Importe')}: ${numCsv(r.totales.importe)}`,
      `${traducir('Importe pendiente')}: ${numCsv(r.totales.importePendiente)}`,
    ],
    filenameFallback: 'pedidos-pendientes-entrega.html',
  })
  mensaje.value = res.message
}

async function imprimirDetalle() {
  const d = detalle.value
  if (!d) return
  const res = await imprimirListadoHtml({
    titulo: `${traducir('Pedido pendiente de entrega')} ${d.pedido}`,
    metaLineas: [
      `${traducir('Cliente')}: ${d.cliente} ${d.clienteNombre}`.trim(),
      `${traducir('Referencia del cliente')}: ${d.referencia || '—'}`,
      `${traducir('Empresa creadora')}: ${d.empresaNombre ? `${d.empresa} ${d.empresaNombre}` : d.empresa}`,
      `${traducir('Fecha')}: ${d.fecha}${d.fechaPrevista ? ` · ${traducir('Fecha prevista')}: ${d.fechaPrevista}` : ''}`,
    ],
    thead: [
      traducir('Producto'),
      traducir('Descripción'),
      traducir('Zona'),
      traducir('Pedida'),
      traducir('Entregada'),
      traducir('Pendiente'),
      traducir('Importe pendiente'),
    ],
    filas: d.lineas.map((l) => [
      l.articulo,
      l.descripcion,
      l.zona,
      numCsv(l.cantidadPedida),
      numCsv(l.cantidadEntregada),
      numCsv(l.cantidadPendiente),
      numCsv(l.importePendiente),
    ]),
    pie: [
      `${traducir('Pendiente')}: ${numCsv(d.totales.cantidadPendiente)}`,
      `${traducir('Importe pendiente')}: ${numCsv(d.totales.importePendiente)}`,
    ],
    filenameFallback: `pedido-pendiente-${d.pedido}.html`,
  })
  mensaje.value = res.message
}

onMounted(() => {
  registrarReciente('pedidos-pendientes-entrega')
  void cargarTiendas()
})
</script>

<template>
  <ListadoInformeLayout
    :titulo="traducir('Pedidos pendientes de entrega')"
    :descripcion="traducir('Pedidos con mercancía por entregar, incluidos los entregados en parte y los que aún no tienen albarán. Se calcula con todos los albaranes del pedido.')"
    :generando="generando"
    :tiene-datos="tieneDatos"
    @generar="generar"
    @excel="exportarExcel"
    @imprimir="imprimir"
  >
    <template #filtros>
      <label>
        <span>{{ traducir('Desde') }}</span>
        <input v-model="form.fechaDesde" type="date" />
      </label>
      <label>
        <span>{{ traducir('Hasta') }}</span>
        <input v-model="form.fechaHasta" type="date" />
      </label>
      <label>
        <span>{{ traducir('Empresa creadora') }}</span>
        <select v-model="form.tienda" :disabled="loadingOpts">
          <option value="">{{ traducir('Todas') }}</option>
          <option v-for="t in tiendas" :key="t.value" :value="t.value">{{ t.label }}</option>
        </select>
      </label>
      <label>
        <span>{{ traducir('Situación') }}</span>
        <select v-model="form.situacion">
          <option value="">{{ traducir('Todos los pendientes') }}</option>
          <option value="parcial">{{ traducir('Entregado en parte') }}</option>
          <option value="sinAlbaran">{{ traducir('Sin albarán') }}</option>
        </select>
      </label>
      <label>
        <span>{{ traducir('Referencia del cliente') }}</span>
        <input v-model="form.referencia" type="search" maxlength="20" />
      </label>
    </template>

    <template #mas-filtros>
      <div class="rangos">
        <div class="rango">
          <span class="rango-titulo">{{ traducir('Fecha prevista') }}</span>
          <input v-model="form.previstaDesde" type="date" />
          <input v-model="form.previstaHasta" type="date" />
        </div>
        <div class="rango">
          <span class="rango-titulo">{{ traducir('Cliente') }}</span>
          <EntidadLookupField v-model="form.clienteDesde" entidad="clientes" :titulo-modal="traducir('Buscar cliente')" />
          <EntidadLookupField v-model="form.clienteHasta" entidad="clientes" :titulo-modal="traducir('Buscar cliente')" />
        </div>
        <div class="rango">
          <span class="rango-titulo">{{ traducir('Pedido') }}</span>
          <input v-model="form.pedidoDesde" inputmode="numeric" :placeholder="traducir('Desde')" />
          <input v-model="form.pedidoHasta" inputmode="numeric" :placeholder="traducir('Hasta')" />
        </div>
      </div>
    </template>

    <template #aviso>
      <p v-if="error" class="flash flash-error">{{ error }}</p>
      <p v-else-if="mensaje" class="flash flash-ok">{{ mensaje }}</p>
    </template>

    <div v-if="tieneDatos" class="grid-wrap">
      <table class="grid">
        <thead>
          <tr>
            <th v-for="h in cabeceras()" :key="h">{{ h }}</th>
            <th></th>
          </tr>
        </thead>
        <tbody>
          <tr v-for="f in resultado!.items" :key="`${f.empresa}-${f.pedido}`">
            <td>{{ f.pedido }}</td>
            <td>{{ f.fecha }}</td>
            <td>{{ f.cliente }} {{ f.clienteNombre }}</td>
            <td>{{ f.referencia }}</td>
            <td>{{ f.empresa }} {{ f.empresaNombre }}</td>
            <td>{{ f.fechaPrevista }}</td>
            <td class="num">{{ numCsv(f.importe) }}</td>
            <td class="num">{{ numCsv(f.cantidadPendiente) }}</td>
            <td class="num">{{ numCsv(f.importePendiente) }}</td>
            <td>{{ etiquetaSituacion(f.situacion) }}</td>
            <td>
              <button type="button" class="btn-detalle" :disabled="cargandoDetalle" @click="verDetalle(f)">
                {{ traducir('Detalle') }}
              </button>
            </td>
          </tr>
        </tbody>
        <tfoot>
          <tr>
            <td colspan="6"><strong>{{ traducir('Total') }} ({{ resultado!.totales.pedidos }})</strong></td>
            <td class="num"><strong>{{ numCsv(resultado!.totales.importe) }}</strong></td>
            <td class="num"><strong>{{ numCsv(resultado!.totales.cantidadPendiente) }}</strong></td>
            <td class="num"><strong>{{ numCsv(resultado!.totales.importePendiente) }}</strong></td>
            <td colspan="2"></td>
          </tr>
        </tfoot>
      </table>
    </div>
    <p v-else-if="resultado && !generando" class="sin-datos">{{ traducir('No hay pedidos pendientes de entrega con estos filtros') }}</p>

    <section v-if="detalle" class="detalle">
      <header class="detalle-cab">
        <h3>
          {{ traducir('Pedido') }} {{ detalle.pedido }} — {{ detalle.cliente }} {{ detalle.clienteNombre }}
        </h3>
        <div class="detalle-acciones">
          <button type="button" class="btn-detalle" @click="imprimirDetalle">{{ traducir('Imprimir detalle') }}</button>
          <button type="button" class="btn-detalle" @click="detalle = null">{{ traducir('Cerrar') }}</button>
        </div>
      </header>
      <p class="detalle-meta">
        {{ traducir('Referencia del cliente') }}: {{ detalle.referencia || '—' }} ·
        {{ traducir('Empresa creadora') }}: {{ detalle.empresa }} {{ detalle.empresaNombre }} ·
        {{ traducir('Fecha') }}: {{ detalle.fecha }}
        <template v-if="detalle.fechaPrevista"> · {{ traducir('Fecha prevista') }}: {{ detalle.fechaPrevista }}</template>
      </p>
      <div class="grid-wrap">
        <table class="grid">
          <thead>
            <tr>
              <th>{{ traducir('Producto') }}</th>
              <th>{{ traducir('Descripción') }}</th>
              <th>{{ traducir('Zona') }}</th>
              <th class="num">{{ traducir('Pedida') }}</th>
              <th class="num">{{ traducir('Entregada') }}</th>
              <th class="num">{{ traducir('Pendiente') }}</th>
              <th class="num">{{ traducir('Importe pendiente') }}</th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="l in detalle.lineas" :key="l.nroLin">
              <td>{{ l.articulo }}</td>
              <td>{{ l.descripcion }}</td>
              <td>{{ l.zona }}</td>
              <td class="num">{{ numCsv(l.cantidadPedida) }}</td>
              <td class="num">{{ numCsv(l.cantidadEntregada) }}</td>
              <td class="num">{{ numCsv(l.cantidadPendiente) }}</td>
              <td class="num">{{ numCsv(l.importePendiente) }}</td>
            </tr>
          </tbody>
          <tfoot>
            <tr>
              <td colspan="3"><strong>{{ traducir('Total') }}</strong></td>
              <td class="num"><strong>{{ numCsv(detalle.totales.cantidadPedida) }}</strong></td>
              <td class="num"><strong>{{ numCsv(detalle.totales.cantidadEntregada) }}</strong></td>
              <td class="num"><strong>{{ numCsv(detalle.totales.cantidadPendiente) }}</strong></td>
              <td class="num"><strong>{{ numCsv(detalle.totales.importePendiente) }}</strong></td>
            </tr>
          </tfoot>
        </table>
      </div>
    </section>
  </ListadoInformeLayout>
</template>

<style scoped>
@import './listado-grid.css';

.rangos {
  display: grid;
  grid-template-columns: repeat(auto-fill, minmax(16rem, 1fr));
  gap: 0.5rem 1rem;
}
.rango {
  display: flex;
  flex-direction: column;
  gap: 0.25rem;
}
.rango-titulo {
  font-weight: 600;
  font-size: 0.85rem;
  color: #334155;
}
.btn-detalle {
  padding: 0.2rem 0.6rem;
  border: 1px solid #64748b;
  border-radius: 6px;
  background: #fff;
  cursor: pointer;
  font-size: 0.8rem;
}
.detalle {
  margin-top: 1.2rem;
}
.detalle-cab {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 1rem;
}
.detalle-cab h3 {
  margin: 0;
  font-size: 1rem;
}
.detalle-acciones {
  display: flex;
  gap: 0.4rem;
}
.detalle-meta {
  margin: 0.3rem 0 0.6rem;
  color: #64748b;
  font-size: 0.85rem;
}
</style>
