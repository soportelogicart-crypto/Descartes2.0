<script setup lang="ts">
import { computed, onMounted, reactive, ref } from 'vue'
import { traducir } from '@/i18n/traducir'
import { api } from '@/api/client'
import ListadoInformeLayout from '@/components/listados/ListadoInformeLayout.vue'
import EntidadLookupField from '@/components/common/EntidadLookupField.vue'
import {
  generarComisionesAlbaranes,
  type ComisionAlbaranFiltros,
  type ComisionAlbaranFila,
  type ComisionesAlbaranResult,
} from '@/api/listados'
import { extractApiError } from '@/composables/useMantenimiento'
import { useListadosRecientes } from '@/composables/useListadosRecientes'
import { descargarCsv, escCsv, numCsv } from '@/utils/csvExcel'
import { imprimirListadoHtml } from '@/composables/imprimirListadoHtml'

type Opt = { value: string; label: string }

const { registrarReciente } = useListadosRecientes()

const generando = ref(false)
const loadingOpts = ref(false)
const error = ref<string | null>(null)
const mensaje = ref<string | null>(null)
const tiendas = ref<Opt[]>([])
const resultado = ref<ComisionesAlbaranResult | null>(null)

const form = reactive({
  fechaDesde: '',
  fechaHasta: '',
  tienda: '',
  clienteDesde: '',
  clienteHasta: '',
  proveedorDesde: '',
  proveedorHasta: '',
  trabajadorDesde: '',
  trabajadorHasta: '',
})

const tieneDatos = computed(() => (resultado.value?.items.length ?? 0) > 0)
const filasProveedor = computed(() => (resultado.value?.items ?? []).filter((f) => f.tipoComision === 'proveedor'))
const filasTrabajador = computed(() => (resultado.value?.items ?? []).filter((f) => f.tipoComision !== 'proveedor'))

function normalizarEmpresaCodigo(v: string): string {
  const t = v.trim()
  if (/^\d+$/.test(t)) return String(Number.parseInt(t, 10))
  return t
}

function params(): ComisionAlbaranFiltros {
  const p: ComisionAlbaranFiltros = {}
  if (form.tienda.trim()) p.tienda = form.tienda.trim()
  if (form.fechaDesde) p.fechaDesde = form.fechaDesde
  if (form.fechaHasta) p.fechaHasta = form.fechaHasta
  if (form.clienteDesde.trim()) p.clienteDesde = form.clienteDesde.trim()
  if (form.clienteHasta.trim()) p.clienteHasta = form.clienteHasta.trim()
  if (form.proveedorDesde.trim()) p.proveedorDesde = form.proveedorDesde.trim()
  if (form.proveedorHasta.trim()) p.proveedorHasta = form.proveedorHasta.trim()
  if (form.trabajadorDesde.trim()) p.trabajadorDesde = form.trabajadorDesde.trim()
  if (form.trabajadorHasta.trim()) p.trabajadorHasta = form.trabajadorHasta.trim()
  return p
}

function rango(rotulo: string, desde: string, hasta: string): string {
  return `${rotulo}: ${desde || '…'} – ${hasta || '…'}`
}

function metaImpresion(): string[] {
  const lineas = [
    form.fechaDesde || form.fechaHasta
      ? rango(traducir('Fecha'), form.fechaDesde, form.fechaHasta)
      : traducir('Todas las fechas'),
    form.tienda ? `${traducir('Empresa emisora del albarán')}: ${form.tienda}` : traducir('Todas las empresas emisoras'),
  ]
  if (form.clienteDesde || form.clienteHasta) lineas.push(rango(traducir('Cliente'), form.clienteDesde, form.clienteHasta))
  if (form.proveedorDesde || form.proveedorHasta) {
    lineas.push(rango(traducir('Proveedor'), form.proveedorDesde, form.proveedorHasta))
  }
  if (form.trabajadorDesde || form.trabajadorHasta) {
    lineas.push(rango(traducir('Trabajador'), form.trabajadorDesde, form.trabajadorHasta))
  }
  lineas.push(`${traducir('Generado')}: ${new Date().toLocaleString()}`)
  return lineas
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
  try {
    resultado.value = await generarComisionesAlbaranes(params())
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

function etiquetaTipo(f: ComisionAlbaranFila): string {
  if (f.tipoComision === 'proveedor') return traducir('Proveedor')
  return f.tipoComision === 'trabajador1' ? traducir('Comisionista 1') : traducir('Comisionista 2')
}

function etiquetaCondicion(f: ComisionAlbaranFila): string {
  return f.condicion === 'fijo' ? traducir('Importe fijo') : `${numCsv(f.pje)} %`
}

function albaranTexto(f: ComisionAlbaranFila): string {
  return `${f.tipoAlbaran}-${f.albaran}`
}

function filaDatos(f: ComisionAlbaranFila): (string | number)[] {
  return [
    albaranTexto(f),
    f.fecha,
    `${f.cliente} ${f.clienteNombre}`.trim(),
    f.empresa,
    f.pedido > 0 ? `${f.empresaPedido ? `${f.empresaPedido}-` : ''}${f.pedido}` : '',
    etiquetaTipo(f),
    `${f.beneficiario} ${f.beneficiarioNombre}`.trim(),
    numCsv(f.importeAlbaran),
    etiquetaCondicion(f),
    numCsv(f.comision),
  ]
}

function cabeceras(): string[] {
  return [
    traducir('Albarán'),
    traducir('Fecha'),
    traducir('Cliente'),
    traducir('Empresa emisora'),
    traducir('Pedido origen'),
    traducir('Tipo'),
    traducir('Proveedor / trabajador'),
    traducir('Importe albarán'),
    traducir('Condición'),
    traducir('Comisión'),
  ]
}

function pieTotales(): string[] {
  const t = resultado.value!.totales
  return [
    `${traducir('Albaranes')}: ${t.albaranes}`,
    `${traducir('Importe albaranes')}: ${numCsv(t.importeAlbaranes)}`,
    `${traducir('Comisión proveedor')}: ${numCsv(t.comisionProveedor)}`,
    `${traducir('Comisionista 1')}: ${numCsv(t.comisionTrabajador1)}`,
    `${traducir('Comisionista 2')}: ${numCsv(t.comisionTrabajador2)}`,
    `${traducir('Total comisiones')}: ${numCsv(t.comisionTotal)}`,
  ]
}

/** Proveedor primero y trabajadores después, para no mezclar las dos liquidaciones. */
function filasOrdenadas(): ComisionAlbaranFila[] {
  return [...filasProveedor.value, ...filasTrabajador.value]
}

function exportarExcel() {
  const r = resultado.value
  if (!r || !r.items.length) return
  const lines: string[] = [cabeceras().map(escCsv).join(';')]
  for (const f of filasOrdenadas()) lines.push(filaDatos(f).map(escCsv).join(';'))
  lines.push(['', '', '', '', '', '', traducir('Total comisiones'), '', '', numCsv(r.totales.comisionTotal)].map(escCsv).join(';'))
  descargarCsv('comisiones-albaranes.csv', lines)
  mensaje.value = traducir('Archivo para Excel generado')
}

async function imprimir() {
  const r = resultado.value
  if (!r || !r.items.length) return
  const res = await imprimirListadoHtml({
    titulo: traducir('Comisiones por albarán'),
    metaLineas: metaImpresion(),
    thead: cabeceras(),
    filas: filasOrdenadas().map(filaDatos),
    pie: pieTotales(),
    filenameFallback: 'comisiones-albaranes.html',
  })
  mensaje.value = res.message
}

onMounted(() => {
  registrarReciente('comisiones-albaranes')
  void cargarTiendas()
})
</script>

<template>
  <ListadoInformeLayout
    :titulo="traducir('Comisiones por albarán')"
    :descripcion="traducir('Comisiones de proveedor y de comisionistas por albarán, listas para liquidar. Cada albarán cuenta una sola vez aunque venga del mismo pedido.')"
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
        <span>{{ traducir('Empresa emisora del albarán') }}</span>
        <select v-model="form.tienda" :disabled="loadingOpts">
          <option value="">{{ traducir('Todas') }}</option>
          <option v-for="t in tiendas" :key="t.value" :value="t.value">{{ t.label }}</option>
        </select>
      </label>
    </template>

    <template #mas-filtros>
      <div class="rangos">
        <div class="rango">
          <span class="rango-titulo">{{ traducir('Cliente') }}</span>
          <EntidadLookupField v-model="form.clienteDesde" entidad="clientes" :titulo-modal="traducir('Buscar cliente')" />
          <EntidadLookupField v-model="form.clienteHasta" entidad="clientes" :titulo-modal="traducir('Buscar cliente')" />
        </div>
        <div class="rango">
          <span class="rango-titulo">{{ traducir('Proveedor') }}</span>
          <EntidadLookupField v-model="form.proveedorDesde" entidad="proveedores" :titulo-modal="traducir('Buscar proveedor')" />
          <EntidadLookupField v-model="form.proveedorHasta" entidad="proveedores" :titulo-modal="traducir('Buscar proveedor')" />
        </div>
        <div class="rango">
          <span class="rango-titulo">{{ traducir('Trabajador') }}</span>
          <EntidadLookupField v-model="form.trabajadorDesde" entidad="trabajadores" :titulo-modal="traducir('Buscar trabajador')" />
          <EntidadLookupField v-model="form.trabajadorHasta" entidad="trabajadores" :titulo-modal="traducir('Buscar trabajador')" />
        </div>
      </div>
    </template>

    <template #aviso>
      <p v-if="error" class="flash flash-error">{{ error }}</p>
      <p v-else-if="mensaje" class="flash flash-ok">{{ mensaje }}</p>
    </template>

    <template v-if="tieneDatos">
      <section v-for="bloque in [
        { clave: 'proveedor', titulo: traducir('Comisiones de proveedor'), filas: filasProveedor },
        { clave: 'trabajador', titulo: traducir('Comisiones de comisionistas'), filas: filasTrabajador },
      ]" :key="bloque.clave">
        <template v-if="bloque.filas.length">
          <h3 class="bloque-titulo">{{ bloque.titulo }}</h3>
          <div class="grid-wrap">
            <table class="grid">
              <thead>
                <tr>
                  <th>{{ traducir('Albarán') }}</th>
                  <th>{{ traducir('Fecha') }}</th>
                  <th>{{ traducir('Cliente') }}</th>
                  <th>{{ traducir('Empresa emisora') }}</th>
                  <th>{{ traducir('Pedido origen') }}</th>
                  <th>{{ bloque.clave === 'proveedor' ? traducir('Proveedor') : traducir('Trabajador') }}</th>
                  <th class="num">{{ traducir('Importe albarán') }}</th>
                  <th>{{ traducir('Condición') }}</th>
                  <th class="num">{{ traducir('Comisión') }}</th>
                </tr>
              </thead>
              <tbody>
                <tr v-for="f in bloque.filas" :key="f.clave + f.tipoComision">
                  <td>{{ albaranTexto(f) }}</td>
                  <td>{{ f.fecha }}</td>
                  <td>{{ f.cliente }} {{ f.clienteNombre }}</td>
                  <td>{{ f.empresa }}</td>
                  <td>{{ f.pedido > 0 ? f.pedido : '' }}</td>
                  <td>
                    <span v-if="bloque.clave === 'trabajador'">{{ etiquetaTipo(f) }}: </span>{{ f.beneficiario }}
                    {{ f.beneficiarioNombre }}
                  </td>
                  <td class="num">{{ numCsv(f.importeAlbaran) }}</td>
                  <td>{{ etiquetaCondicion(f) }}</td>
                  <td class="num">{{ numCsv(f.comision) }}</td>
                </tr>
              </tbody>
            </table>
          </div>
        </template>
      </section>

      <table class="grid totales">
        <tbody>
          <tr>
            <td>{{ traducir('Albaranes') }}</td>
            <td class="num">{{ resultado!.totales.albaranes }}</td>
            <td>{{ traducir('Importe albaranes') }}</td>
            <td class="num">{{ numCsv(resultado!.totales.importeAlbaranes) }}</td>
          </tr>
          <tr>
            <td>{{ traducir('Comisión proveedor') }}</td>
            <td class="num">{{ numCsv(resultado!.totales.comisionProveedor) }}</td>
            <td>{{ traducir('Comisionista 1') }}</td>
            <td class="num">{{ numCsv(resultado!.totales.comisionTrabajador1) }}</td>
          </tr>
          <tr>
            <td>{{ traducir('Comisionista 2') }}</td>
            <td class="num">{{ numCsv(resultado!.totales.comisionTrabajador2) }}</td>
            <td><strong>{{ traducir('Total comisiones') }}</strong></td>
            <td class="num"><strong>{{ numCsv(resultado!.totales.comisionTotal) }}</strong></td>
          </tr>
        </tbody>
      </table>
    </template>
    <p v-else-if="resultado && !generando" class="sin-datos">{{ traducir('No hay comisiones con estos filtros') }}</p>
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
.bloque-titulo {
  margin: 0.9rem 0 0.4rem;
  font-size: 0.95rem;
}
.totales {
  margin-top: 1rem;
  max-width: 40rem;
}
</style>
