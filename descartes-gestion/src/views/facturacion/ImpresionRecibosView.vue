<script setup lang="ts">
import { traducir } from '@/i18n/traducir'
import { computed, nextTick, onMounted, ref } from 'vue'
import { listarRecibosImpresion } from '@/api/facturacion'
import { api } from '@/api/client'
import { extractApiError } from '@/composables/useMantenimiento'
import { useOrdenLista } from '@/composables/useOrdenCabeceraGrid'
import { useGridRenderLimit } from '@/composables/useGridRenderLimit'
import { useVentanaPreviewDocumento } from '@/composables/previewDocumentoVentana'
import {
  imprimirA4Recibos,
  prepararImpresionRecibos,
} from '@/composables/useImpresionReciboDocumento'
import type { PrepImpresionFacturas } from '@/composables/useImpresionFacturaDocumento'
import { usePuestoContextoStore } from '@/stores/puestoContexto'
import type { ReciboImpresionItem } from '@/types/facturacion'
import EntidadBuscarModal, {
  type EntidadBuscarResultado,
} from '@/components/common/EntidadBuscarModal.vue'
import FacturasImpresionA4Modal from '@/components/facturacion/FacturasImpresionA4Modal.vue'
import ToolIcon from '@/components/common/ToolIcon.vue'

const puesto = usePuestoContextoStore()
const loading = ref(false)
const printing = ref(false)
const error = ref<string | null>(null)
const mensaje = ref<string | null>(null)
const items = ref<ReciboImpresionItem[]>([])
const selected = ref<Record<string, boolean>>({})
const tiendas = ref<Array<{ value: string; label: string }>>([])
const buscarClienteOpen = ref(false)
const a4Open = ref(false)
const a4Prep = ref<PrepImpresionFacturas | null>(null)
const a4ModalRef = ref<{ capturarHtmlFolio: () => Promise<string> } | null>(null)
const preview = useVentanaPreviewDocumento({ imprimir: () => confirmarImpresionRecibos() })

const hoy = new Date().toISOString().slice(0, 10)
const form = ref({
  empresa: '',
  estado: 'pendientes',
  vencimientoDesde: '',
  vencimientoHasta: hoy,
  cliente: '',
  factura: '' as string | number,
})

function key(r: ReciboImpresionItem) {
  return `${r.empresa}|${r.facturaTipo}|${r.factura}|${r.recibo}`
}

/** Columnas del grid con su texto filtrable (búsqueda mientras se escribe). */
const COLUMNAS = [
  { key: 'vencimiento', label: 'Vencimiento', clase: 'col-venc' },
  { key: 'factura', label: 'Factura', clase: 'col-factura' },
  { key: 'recibo', label: 'Recibo', clase: 'col-recibo' },
  { key: 'cliente', label: 'Cliente', clase: 'col-cliente' },
  { key: 'razonSocial', label: 'Razón social', clase: 'col-razon' },
  { key: 'formaPago', label: 'Forma de pago', clase: 'col-fpago' },
  { key: 'importe', label: 'Importe', clase: 'col-importe', num: true },
  { key: 'estado', label: 'Estado', clase: 'col-estado' },
] as const

type ColumnaKey = (typeof COLUMNAS)[number]['key']

function textoEstado(r: ReciboImpresionItem) {
  return r.liquidado ? 'Liquidado' : r.remesado ? 'Remesado' : 'Pendiente'
}

const textoColumna: Record<ColumnaKey, (r: ReciboImpresionItem) => string> = {
  vencimiento: (r) => String(r.vencimiento ?? ''),
  factura: (r) => `${r.facturaTipo}-${r.factura}`,
  recibo: (r) => String(r.recibo ?? ''),
  cliente: (r) => String(r.cliente ?? ''),
  razonSocial: (r) => String(r.razonSocial ?? ''),
  formaPago: (r) => `${r.formaPago ?? ''} ${r.formaPagoDescripcion ?? ''}`.trim(),
  importe: (r) => Number(r.importe ?? 0).toFixed(2),
  estado: (r) => textoEstado(r),
}

function filtrosColumnaVacios(): Record<ColumnaKey, string> {
  return {
    vencimiento: '',
    factura: '',
    recibo: '',
    cliente: '',
    razonSocial: '',
    formaPago: '',
    importe: '',
    estado: '',
  }
}

const filtrosColumna = ref<Record<ColumnaKey, string>>(filtrosColumnaVacios())

/** Compara sin acentos ni mayúsculas: "MARIA" encuentra "María". */
function normalizar(texto: string) {
  return texto
    .normalize('NFD')
    .replace(/[\u0300-\u036f]/g, '')
    .toLowerCase()
}

const filtrosColumnaActivos = computed(() =>
  (Object.entries(filtrosColumna.value) as [ColumnaKey, string][])
    .map(([k, valor]) => ({ key: k, valor: normalizar(valor.trim()) }))
    .filter((f) => f.valor !== '')
)

const hayFiltroColumna = computed(() => filtrosColumnaActivos.value.length > 0)
const { orden, clicarColumna, ordenarFilas } = useOrdenLista()

const itemsFiltrados = computed(() => {
  const activos = filtrosColumnaActivos.value
  const base =
    activos.length === 0
      ? items.value
      : items.value.filter((r) =>
          activos.every((f) => normalizar(textoColumna[f.key](r)).includes(f.valor))
        )
  return ordenarFilas(base, (row, key) => textoColumna[key as ColumnaKey](row), ['fecha'])
})

const { gridEl, visibles, onScrollGrid } = useGridRenderLimit(itemsFiltrados)

function limpiarFiltrosColumna() {
  filtrosColumna.value = filtrosColumnaVacios()
}

const seleccionados = computed(() => itemsFiltrados.value.filter((r) => selected.value[key(r)]))
const todos = computed(
  () => itemsFiltrados.value.length > 0 && itemsFiltrados.value.every((r) => selected.value[key(r)])
)

function toggleTodos(valor: boolean) {
  const next: Record<string, boolean> = { ...selected.value }
  for (const r of itemsFiltrados.value) next[key(r)] = valor
  selected.value = next
}

function abrirBuscarCliente() {
  buscarClienteOpen.value = true
}

function onClienteSeleccionado(sel: EntidadBuscarResultado) {
  buscarClienteOpen.value = false
  form.value.cliente = sel.codigo
}

async function cargarOpciones() {
  try {
    const { data } = await api.get('/api/mantenimiento/tiendas', { params: { pageSize: 500 } })
    tiendas.value = (data.items ?? []).map((t: { codigo: string; nombre: string }) => ({
      value: String(t.codigo).trim(),
      label: `${String(t.codigo).trim()} - ${t.nombre}`,
    }))
    form.value.empresa = String(puesto.empresaCodigo ?? '').trim()
  } catch (e: unknown) {
    error.value = extractApiError(e, traducir('No se pudieron cargar las tiendas'))
  }
}

async function buscar() {
  if (!form.value.empresa) {
    error.value = traducir('Indique la tienda')
    return
  }
  loading.value = true
  error.value = null
  mensaje.value = null
  try {
    const data = await listarRecibosImpresion({
      empresa: form.value.empresa,
      estado: form.value.estado,
      vencimientoDesde: form.value.vencimientoDesde || undefined,
      vencimientoHasta: form.value.vencimientoHasta || undefined,
      cliente: form.value.cliente || undefined,
      factura: Number(form.value.factura) || undefined,
    })
    items.value = data.items ?? []
    selected.value = {}
    mensaje.value = traducir('{recibos} recibos · {toFixed} €', { recibos: data.totales.recibos, toFixed: data.totales.importe.toFixed(2) })
  } catch (e: unknown) {
    items.value = []
    error.value = extractApiError(e, traducir('No se pudieron cargar los recibos'))
  } finally {
    loading.value = false
  }
}

async function imprimir() {
  if (!seleccionados.value.length) {
    error.value = traducir('Seleccione al menos un recibo')
    return
  }
  printing.value = true
  error.value = null
  try {
    const prep = await prepararImpresionRecibos(seleccionados.value, {
      puestoCodigo: String(puesto.puestoCodigo || ''),
    })
    if (!preview.abrir(prep.documentos.length === 1 ? prep.documentos[0].titulo : 'Recibos')) {
      throw new Error(traducir('Permita las ventanas emergentes para previsualizar el documento'))
    }
    a4Prep.value = prep
    a4Open.value = true
    await nextTick()
    const html = (await a4ModalRef.value?.capturarHtmlFolio()) || ''
    if (!html) {
      preview.cerrar()
      throw new Error(traducir('No hay plantilla configurada para los recibos en el puesto'))
    }
    preview.mostrar(html, { impresoraNombre: prep.impresoraNombre })
  } catch (e: unknown) {
    error.value = extractApiError(e, traducir('No se pudieron preparar los recibos'))
  } finally {
    printing.value = false
  }
}

async function confirmarImpresionRecibos() {
  if (!a4Prep.value) return
  printing.value = true
  error.value = null
  try {
    const html = (await a4ModalRef.value?.capturarHtmlFolio()) || ''
    mensaje.value = await imprimirA4Recibos(a4Prep.value, html)
    preview.cerrar()
    a4Open.value = false
  } catch (e: unknown) {
    const texto = extractApiError(e, traducir('No se pudieron imprimir los recibos'))
    error.value = texto
    preview.notificarError(texto)
  } finally {
    printing.value = false
  }
}

onMounted(async () => {
  await cargarOpciones()
  await buscar()
})
</script>

<template>
  <section class="page">
    <header>
      <div>
        <h2>{{ traducir('Impresión de recibos') }}</h2>
        <p>{{ traducir('Recibos generados por las facturas a crédito.') }}</p>
      </div>
      <div class="actions">
        <button
          type="button"
          class="primary"
          :disabled="printing || !seleccionados.length"
          @click="imprimir"
        >
          {{ printing ? traducir('Generando…') : traducir('Imprimir') }}
        </button>
      </div>
    </header>

    <div class="layout">
      <form @submit.prevent="buscar">
        <label>
          {{ traducir('Tienda') }}
          <select v-model="form.empresa">
            <option value="">—</option>
            <option v-for="t in tiendas" :key="t.value" :value="t.value">{{ traducir(t.label) }}</option>
          </select>
        </label>
        <label>
          {{ traducir('Estado') }}
          <select v-model="form.estado">
            <option value="pendientes">{{ traducir('Pendientes') }}</option>
            <option value="liquidados">{{ traducir('Liquidados') }}</option>
            <option value="todos">{{ traducir('Todos') }}</option>
          </select>
        </label>
        <label>{{ traducir('Vencimiento desde') }} <input v-model="form.vencimientoDesde" type="date" /></label>
        <label>{{ traducir('Vencimiento hasta') }} <input v-model="form.vencimientoHasta" type="date" /></label>
        <label>
          {{ traducir('Cliente') }}
          <div class="con-lupa">
            <input v-model="form.cliente" type="text" maxlength="12" />
            <button
              type="button"
              class="btn-lupa"
              :title="traducir('Buscar cliente')"
              @click="abrirBuscarCliente"
            >
              <ToolIcon name="buscar" />
            </button>
          </div>
        </label>
        <label>{{ traducir('Factura') }} <input v-model="form.factura" type="number" min="1" /></label>
        <button type="submit" class="primary btn-buscar" :disabled="loading">
          {{ loading ? traducir('Buscando…') : traducir('Buscar') }}
        </button>
      </form>

      <main>
        <p v-if="error" class="error">{{ error }}</p>
        <p v-else-if="mensaje" class="ok">{{ mensaje }}</p>
        <p v-if="loading" class="hint">{{ traducir('Cargando…') }}</p>
        <div v-if="items.length" ref="gridEl" class="grid" @scroll.passive="onScrollGrid">
          <table>
            <thead>
              <tr>
                <th class="sel">
                  <input
                    type="checkbox"
                    :checked="todos"
                    @change="toggleTodos(($event.target as HTMLInputElement).checked)"
                  />
                </th>
                <th v-for="c in COLUMNAS" :key="c.key" :class="c.clase">
                  <span
                    class="th-titulo"
                    :class="{ num: c.num }"
                    :title="traducir('Ordenar por {label}', { label: c.label })"
                    @click="clicarColumna(c.key)"
                  >
                    {{ traducir(c.label) }}
                    <span v-if="orden?.key === c.key" class="marca-orden">{{
                      orden.dir === 'asc' ? '▲' : '▼'
                    }}</span>
                  </span>
                  <input
                    v-model="filtrosColumna[c.key]"
                    type="search"
                    class="filtro-col"
                    :title="traducir('Filtrar por {label}', { label: c.label })"
                    :aria-label="traducir('Filtrar por {label}', { label: c.label })"
                  />
                </th>
              </tr>
            </thead>
            <tbody>
              <tr
                v-for="r in visibles"
                :key="key(r)"
                :class="{ checked: selected[key(r)] }"
                @click="selected[key(r)] = !selected[key(r)]"
              >
                <td class="sel" @click.stop>
                  <input v-model="selected[key(r)]" type="checkbox" />
                </td>
                <td>{{ r.vencimiento }}</td>
                <td>{{ r.facturaTipo }}-{{ r.factura }}</td>
                <td>{{ r.recibo }}</td>
                <td>{{ r.cliente }}</td>
                <td class="clip">{{ r.razonSocial }}</td>
                <td>{{ r.formaPago }} {{ r.formaPagoDescripcion }}</td>
                <td class="num">{{ r.importe.toFixed(2) }}</td>
                <td>{{ textoEstado(r) }}</td>
              </tr>
              <tr v-if="!itemsFiltrados.length">
                <td :colspan="COLUMNAS.length + 1" class="empty">{{ traducir('Ningún recibo con esos filtros') }}</td>
              </tr>
            </tbody>
          </table>
        </div>
        <p v-else-if="!loading && !error" class="empty">
          {{ traducir('No hay recibos con estas opciones e intervalos.') }}
        </p>
        <div v-if="hayFiltroColumna" class="pie-grid">
          <span class="listadas">{{ itemsFiltrados.length }} {{ traducir('de') }} {{ items.length }}</span>
          <button type="button" @click="limpiarFiltrosColumna">{{ traducir('Limpiar filtros') }}</button>
        </div>
      </main>
    </div>

    <EntidadBuscarModal
      :open="buscarClienteOpen"
      entidad="clientes"
      :titulo="traducir('Buscar cliente')"
      :busqueda-inicial="form.cliente"
      @seleccionar="onClienteSeleccionado"
      @cerrar="buscarClienteOpen = false"
    />

    <FacturasImpresionA4Modal
      ref="a4ModalRef"
      :open="a4Open"
      :documentos="a4Prep?.documentos ?? []"
      :impresora-nombre="a4Prep?.impresoraNombre || ''"
      :imprimiendo="printing"
      oculto
      @cerrar="a4Open = false"
      @imprimir="confirmarImpresionRecibos"
    />
  </section>
</template>

<style scoped>
.page { display: flex; flex-direction: column; gap: .75rem; height: 100%; min-height: 0; }
header { display: flex; justify-content: space-between; gap: .75rem; align-items: flex-start; }
h2 { margin: 0; }
header p { margin: .15rem 0 0; color: #64748b; font-size: .85rem; }
.actions { display: flex; gap: .4rem; }
button { padding: .4rem .8rem; border: 1px solid #94a3b8; border-radius: 5px; background: #fff; cursor: pointer; }
button.primary { color: #fff; background: #0f172a; border-color: #0f172a; }
button:disabled { opacity: .5; cursor: not-allowed; }
.btn-buscar { width: 100%; margin: 0.1rem 0 0.35rem; }
.layout { display: grid; grid-template-columns: 21rem minmax(0, 1fr); gap: .75rem; flex: 1; min-height: 0; }
form { display: flex; flex-direction: column; gap: .5rem; padding: .65rem; border: 1px solid #cbd5e1; border-radius: 5px; background: #f8fafc; width: 21rem; max-width: 100%; box-sizing: border-box; align-self: start; }
label { display: grid; gap: .15rem; font-size: .78rem; color: #334155; }
form input,
form select {
  box-sizing: border-box;
  width: 100%;
  height: 1.65rem;
  padding: 0.2rem 0.3rem;
  border: 1px solid #94a3b8;
  border-radius: 3px;
  background: #fff;
  font: inherit;
  font-size: 0.78rem;
}
.con-lupa {
  display: flex;
  align-items: center;
  gap: 0.15rem;
  min-width: 0;
}
.con-lupa input {
  flex: 1;
  min-width: 0;
}
.btn-lupa {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  width: 1.65rem;
  height: 1.65rem;
  padding: 0;
  border: 1px solid #94a3b8;
  border-radius: 3px;
  background: #fff;
  cursor: pointer;
  color: #334155;
  flex-shrink: 0;
}
.btn-lupa:hover {
  background: #e0f2fe;
  border-color: #38bdf8;
}
main { min-width: 0; min-height: 0; display: flex; flex-direction: column; gap: .5rem; }
.hint { margin: 0; color: #64748b; font-size: .82rem; }
.grid { overflow: auto; flex: 1; border: 1px solid #cbd5e1; border-radius: 4px; min-height: 0; }
table { width: 100%; border-collapse: collapse; font-size: .8rem; }
th, td { padding: .32rem .4rem; border-bottom: 1px solid #e2e8f0; text-align: left; white-space: nowrap; }
th { position: sticky; top: 0; background: #f1f5f9; z-index: 1; vertical-align: top; font-weight: 600; }
th.sel,
td.sel {
  width: 2rem;
  text-align: center;
}
th.sel input[type='checkbox'],
td.sel input[type='checkbox'] {
  width: auto;
  height: auto;
  margin: 0;
  padding: 0;
  vertical-align: middle;
}
.th-titulo {
  display: block;
  padding: 0 0.1rem 0.15rem;
  overflow: hidden;
  text-overflow: ellipsis;
  cursor: pointer;
  user-select: none;
}
.th-titulo.num { text-align: right; }
.th-titulo:hover { color: #1d4ed8; }
.marca-orden { font-size: 0.65rem; margin-left: 0.15rem; color: #1d4ed8; }
.filtro-col {
  width: 100%;
  box-sizing: border-box;
  padding: 0.15rem 0.3rem;
  border: 1px solid #94a3b8;
  border-radius: 3px;
  background: #fff;
  font: inherit;
  font-size: 0.76rem;
  font-weight: 400;
  height: auto;
}
.filtro-col:focus {
  outline: 2px solid #2563eb;
  outline-offset: -1px;
}
.col-venc { width: 7rem; }
.col-factura { width: 6.5rem; }
.col-recibo { width: 5rem; }
.col-cliente { width: 7rem; }
.col-importe { width: 6rem; }
.col-estado { width: 6.5rem; }
tbody tr { cursor: pointer; }
tbody tr:hover { background: #f8fafc; }
tbody tr.checked { background: #eff6ff; }
.num { text-align: right; font-variant-numeric: tabular-nums; }
td.clip { max-width: 16rem; overflow: hidden; text-overflow: ellipsis; }
.error { color: #b91c1c; margin: 0; }
.ok { color: #047857; margin: 0; }
.empty { text-align: center; color: #64748b; padding: 1rem; }
.pie-grid { display: flex; justify-content: flex-end; align-items: center; gap: .75rem; flex-shrink: 0; }
.listadas { font-size: .78rem; color: #64748b; }
@media (max-width: 900px) { .layout { grid-template-columns: 1fr; } form { width: 100%; } }
</style>
