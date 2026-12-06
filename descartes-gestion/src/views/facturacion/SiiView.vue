<script setup lang="ts">
import { traducir } from '@/i18n/traducir'
import { computed, onMounted, ref } from 'vue'
import {
  descargarSiiLote,
  descargarSiiRegistro,
  generarSii,
  listarSii,
  type SiiFacturaPendiente,
  type SiiGeneracionResultado,
  type SiiListado,
} from '@/api/facturacion'
import { api } from '@/api/client'
import { extractApiError } from '@/composables/useMantenimiento'
import { usePermisos } from '@/composables/usePermisos'
import { usePuestoContextoStore } from '@/stores/puestoContexto'

const { puede } = usePermisos()
const puestoContexto = usePuestoContextoStore()
const ahora = new Date()

const loading = ref(false)
const generando = ref(false)
const error = ref<string | null>(null)
const mensaje = ref<string | null>(null)
const datos = ref<SiiListado | null>(null)
const resultado = ref<SiiGeneracionResultado | null>(null)
const seleccion = ref(new Set<string>())
const regenerar = ref(false)
const tiendas = ref<Array<{ value: string; label: string }>>([])

const filtros = ref({
  empresa: '',
  ejercicio: ahora.getFullYear(),
  periodo: String(ahora.getMonth() + 1).padStart(2, '0'),
})

const MESES = [
  ['01', 'Enero'],
  ['02', 'Febrero'],
  ['03', 'Marzo'],
  ['04', 'Abril'],
  ['05', 'Mayo'],
  ['06', 'Junio'],
  ['07', 'Julio'],
  ['08', 'Agosto'],
  ['09', 'Septiembre'],
  ['10', 'Octubre'],
  ['11', 'Noviembre'],
  ['12', 'Diciembre'],
] as const

const clave = (f: { facturaTipo: string; factura: number }) => `${f.facturaTipo}|${f.factura}`
const validas = computed(() => (datos.value?.pendientes ?? []).filter((f) => f.errores.length === 0))
const conErrores = computed(() => (datos.value?.pendientes ?? []).filter((f) => f.errores.length > 0))
const seleccionadas = computed(() => validas.value.filter((f) => seleccion.value.has(clave(f))))
const todasSeleccionadas = computed(
  () => validas.value.length > 0 && validas.value.every((f) => seleccion.value.has(clave(f)))
)
const titularErrores = computed(() => datos.value?.titular.errores ?? [])
const generados = computed(() => (datos.value?.registros ?? []).filter((r) => r.estado === 'generado'))
const hayEmpresa = computed(() => filtros.value.empresa.trim() !== '')

const ESTADOS: Record<string, string> = {
  pendiente: 'Pendiente',
  generado: 'XML generado',
  enviado: 'Enviado',
  aceptado: 'Aceptado',
  rechazado: 'Rechazado',
  'con errores': 'Con errores',
}
const estadoTexto = (e: string) => traducir(ESTADOS[e] ?? e)

function dinero(value: number) {
  return Number(value || 0).toLocaleString('es-ES', {
    minimumFractionDigits: 2,
    maximumFractionDigits: 2,
  })
}

async function cargarTiendas() {
  try {
    const { data } = await api.get('/api/mantenimiento/tiendas', { params: { pageSize: 500 } })
    tiendas.value = (data.items ?? []).map((t: { codigo: string; nombre: string }) => ({
      value: String(t.codigo ?? '').trim(),
      label: `${String(t.codigo ?? '').trim()} · ${String(t.nombre ?? '').trim()}`,
    }))
    const emp = String(puestoContexto.empresaCodigo ?? '').trim()
    if (!filtros.value.empresa && emp) filtros.value.empresa = emp
  } catch {
    tiendas.value = []
  }
}

/** Errores de descargas (blob): el cuerpo JSON viene como Blob y hay que leerlo. */
async function mensajeError(e: unknown, defecto: string): Promise<string> {
  const data = (e as { response?: { data?: unknown } })?.response?.data
  if (data instanceof Blob) {
    try {
      const body = JSON.parse(await data.text()) as { error?: string }
      if (body.error) return body.error
    } catch {
      /* se usa el mensaje por defecto */
    }
    return defecto
  }
  return extractApiError(e, defecto)
}

async function cargar() {
  if (!puede('facturacion-sii', 'ver')) return
  error.value = null
  if (!hayEmpresa.value) {
    error.value = traducir('Elija la empresa: el SII se prepara siempre para una sola empresa')
    datos.value = null
    return
  }
  loading.value = true
  try {
    datos.value = await listarSii({
      empresa: filtros.value.empresa,
      ejercicio: Number(filtros.value.ejercicio),
      periodo: filtros.value.periodo || undefined,
    })
    seleccion.value = new Set()
  } catch (e: unknown) {
    datos.value = null
    error.value = extractApiError(e, 'No se pudo consultar el SII')
  } finally {
    loading.value = false
  }
}

function toggle(f: SiiFacturaPendiente) {
  if (f.errores.length) return
  const nueva = new Set(seleccion.value)
  const k = clave(f)
  if (nueva.has(k)) nueva.delete(k)
  else nueva.add(k)
  seleccion.value = nueva
}

function toggleTodas() {
  seleccion.value = todasSeleccionadas.value ? new Set() : new Set(validas.value.map(clave))
}

async function generar() {
  if (!puede('facturacion-sii', 'crear')) {
    error.value = traducir('No tiene permiso para generar el XML del SII')
    return
  }
  const cuantas = seleccionadas.value.length || validas.value.length
  if (cuantas === 0 && !regenerar.value) {
    error.value = traducir('No hay facturas válidas para generar')
    return
  }
  const texto = traducir(
    'Se generará y validará el XML de las facturas elegidas. No se envía nada a la AEAT. ¿Continuar?'
  )
  if (!window.confirm(texto)) return
  generando.value = true
  error.value = null
  mensaje.value = null
  resultado.value = null
  try {
    resultado.value = await generarSii({
      empresa: filtros.value.empresa,
      ejercicio: Number(filtros.value.ejercicio),
      periodo: filtros.value.periodo || undefined,
      facturas: seleccionadas.value.length
        ? seleccionadas.value.map((f) => ({ facturaTipo: f.facturaTipo, factura: f.factura }))
        : undefined,
      regenerar: regenerar.value || undefined,
    })
    const r = resultado.value
    mensaje.value = traducir('XML generado y validado') +
      `: ${r.generados} ` +
      (r.regenerados ? `(+${r.regenerados} ${traducir('regenerados')}) ` : '') +
      (r.conErrores ? `· ${r.conErrores} ${traducir('con errores (siguen pendientes)')}` : '')
    await cargar()
  } catch (e: unknown) {
    error.value = extractApiError(e, 'No se pudo generar el XML del SII')
  } finally {
    generando.value = false
  }
}

function guardarXml(blob: Blob, nombre: string) {
  const url = URL.createObjectURL(blob)
  const a = document.createElement('a')
  a.href = url
  a.download = nombre
  document.body.appendChild(a)
  a.click()
  a.remove()
  URL.revokeObjectURL(url)
}

async function descargarLote() {
  error.value = null
  if (!filtros.value.periodo) {
    error.value = traducir('Elija un mes: cada envío del SII corresponde a un único periodo')
    return
  }
  try {
    const blob = await descargarSiiLote({
      empresa: filtros.value.empresa,
      ejercicio: Number(filtros.value.ejercicio),
      periodo: filtros.value.periodo,
    })
    guardarXml(
      blob,
      `SII_emitidas_${filtros.value.empresa}_${filtros.value.ejercicio}${filtros.value.periodo}.xml`
    )
  } catch (e: unknown) {
    error.value = await mensajeError(e, 'No se pudo descargar el XML')
  }
}

async function descargarUno(r: { empresa: string; facturaTipo: string; factura: number }) {
  error.value = null
  try {
    const blob = await descargarSiiRegistro(r.empresa, r.facturaTipo, r.factura)
    guardarXml(blob, `SII_emitida_${r.empresa}_${r.facturaTipo}${r.factura}.xml`)
  } catch (e: unknown) {
    error.value = await mensajeError(e, 'No se pudo descargar el XML')
  }
}

onMounted(async () => {
  await cargarTiendas()
  if (hayEmpresa.value) await cargar()
})
</script>

<template>
  <section class="page">
    <div class="toolbar">
      <div class="toolbar-title">
        <h2>{{ traducir('SII (XML de facturas emitidas)') }}</h2>
        <p class="hint">
          {{ traducir('Prepara y valida el XML del SII de una empresa. Todavía no se envía a la AEAT.') }}
        </p>
      </div>
      <div class="toolbar-actions">
        <button type="button" class="btn" :disabled="loading" @click="cargar">
          {{ loading ? traducir('Buscando…') : traducir('Buscar') }}
        </button>
        <button
          type="button"
          class="btn primary"
          :disabled="generando || !datos || titularErrores.length > 0"
          @click="generar"
        >
          {{
            generando
              ? traducir('Generando…')
              : seleccionadas.length
                ? `${traducir('Generar XML')} (${seleccionadas.length})`
                : traducir('Generar XML de todas las válidas')
          }}
        </button>
        <button
          type="button"
          class="btn"
          :disabled="!datos || !filtros.periodo || generados.length === 0"
          :title="traducir('Descarga el XML de lote de las facturas generadas del mes')"
          @click="descargarLote"
        >
          {{ traducir('Descargar XML del mes') }}
        </button>
      </div>
    </div>

    <p class="aviso">
      {{
        traducir(
          'Solo se genera y valida el XML contra el esquema oficial de la AEAT. No se envía nada a la AEAT: «XML generado» no significa «presentado a Hacienda».'
        )
      }}
    </p>

    <div class="layout">
      <aside class="sidebar">
        <form class="panel" @submit.prevent="cargar">
          <fieldset>
            <legend>{{ traducir('Empresa y periodo') }}</legend>
            <label>
              <span>{{ traducir('Empresa') }} *</span>
              <select v-model="filtros.empresa" required>
                <option value="">{{ traducir('— elegir —') }}</option>
                <option v-for="t in tiendas" :key="t.value" :value="t.value">{{ t.label }}</option>
              </select>
            </label>
            <label>
              <span>{{ traducir('Ejercicio') }}</span>
              <input v-model.number="filtros.ejercicio" type="number" min="2000" max="2100" />
            </label>
            <label>
              <span>{{ traducir('Mes') }}</span>
              <select v-model="filtros.periodo">
                <option value="">{{ traducir('Todo el año') }}</option>
                <option v-for="m in MESES" :key="m[0]" :value="m[0]">{{ traducir(m[1]) }}</option>
              </select>
            </label>
            <label class="check">
              <input v-model="regenerar" type="checkbox" />
              <span>{{ traducir('Regenerar también las ya generadas') }}</span>
            </label>
          </fieldset>

          <div v-if="datos" class="titular">
            <strong>{{ traducir('Titular') }}</strong>
            <span>{{ datos.titular.nombre }}</span>
            <span>NIF {{ datos.titular.nif || '—' }}</span>
            <ul v-if="titularErrores.length" class="error">
              <li v-for="e in titularErrores" :key="e">{{ e }}</li>
            </ul>
          </div>

          <div v-if="datos" class="resumen">
            <div>
              <span>{{ traducir('Pendientes válidas') }}</span>
              <strong>{{ validas.length }}</strong>
            </div>
            <div>
              <span>{{ traducir('Con errores') }}</span>
              <strong :class="{ mal: conErrores.length > 0 }">{{ conErrores.length }}</strong>
            </div>
            <div>
              <span>{{ traducir('XML generados') }}</span>
              <strong>{{ generados.length }}</strong>
            </div>
            <div>
              <span>{{ traducir('Seleccionadas') }}</span>
              <strong>{{ seleccionadas.length }}</strong>
            </div>
          </div>
        </form>
      </aside>

      <div class="resultado">
        <p v-if="error" class="error">{{ error }}</p>
        <p v-if="mensaje && !error" class="ok">{{ mensaje }}</p>
        <p v-if="loading" class="hint">{{ traducir('Cargando…') }}</p>
        <p v-if="!datos && !loading && !error" class="vacio">
          {{ traducir('Elija una empresa y pulse Buscar.') }}
        </p>

        <template v-if="datos">
          <h3>{{ traducir('Facturas pendientes de generar') }} ({{ datos.pendientes.length }})</h3>
          <p v-if="datos.truncado" class="hint">
            {{ traducir('Hay más facturas de las que se muestran: acote el mes.') }}
          </p>
          <div v-if="datos.pendientes.length" class="grid-wrap">
            <table>
              <thead>
                <tr>
                  <th class="sel">
                    <input type="checkbox" :checked="todasSeleccionadas" @change="toggleTodas" />
                  </th>
                  <th>{{ traducir('Factura') }}</th>
                  <th>{{ traducir('Fecha') }}</th>
                  <th>{{ traducir('Cliente') }}</th>
                  <th class="num">{{ traducir('Importe') }}</th>
                  <th>{{ traducir('Comprobación') }}</th>
                </tr>
              </thead>
              <tbody>
                <tr
                  v-for="f in datos.pendientes"
                  :key="clave(f)"
                  :class="{ checked: seleccion.has(clave(f)), conerror: f.errores.length > 0 }"
                  @click="toggle(f)"
                >
                  <td class="sel" @click.stop>
                    <input
                      type="checkbox"
                      :disabled="f.errores.length > 0"
                      :checked="seleccion.has(clave(f))"
                      @change="toggle(f)"
                    />
                  </td>
                  <td>{{ f.numSerie }}</td>
                  <td>{{ f.fecha }}</td>
                  <td class="clip">{{ f.cliente }} {{ f.clienteNombre }}</td>
                  <td class="num">{{ dinero(f.importe) }} €</td>
                  <td class="motivos">
                    <span v-if="!f.errores.length" class="ok">{{ traducir('Correcta') }}</span>
                    <span v-for="e in f.errores" :key="e" class="error">{{ e }}</span>
                  </td>
                </tr>
              </tbody>
            </table>
          </div>
          <p v-else class="vacio">{{ traducir('No hay facturas pendientes en ese periodo.') }}</p>

          <template v-if="resultado && resultado.errores.length">
            <h3>{{ traducir('No se han podido generar') }} ({{ resultado.errores.length }})</h3>
            <ul class="lista-errores">
              <li v-for="f in resultado.errores" :key="clave(f)">
                <strong>{{ f.numSerie }}</strong>
                <span v-for="e in f.errores" :key="e" class="error">{{ e }}</span>
              </li>
            </ul>
          </template>

          <h3>{{ traducir('Registro de facturas preparadas') }} ({{ datos.registros.length }})</h3>
          <div v-if="datos.registros.length" class="grid-wrap">
            <table>
              <thead>
                <tr>
                  <th>{{ traducir('Factura') }}</th>
                  <th>{{ traducir('Fecha') }}</th>
                  <th>{{ traducir('Periodo') }}</th>
                  <th>{{ traducir('NIF cliente') }}</th>
                  <th class="num">{{ traducir('Importe') }}</th>
                  <th>{{ traducir('Estado') }}</th>
                  <th>{{ traducir('Generado') }}</th>
                  <th>{{ traducir('Huella') }}</th>
                  <th></th>
                </tr>
              </thead>
              <tbody>
                <tr v-for="r in datos.registros" :key="clave(r)">
                  <td>{{ r.numSerie }}</td>
                  <td>{{ r.fecha }}</td>
                  <td>{{ r.ejercicio }}/{{ r.periodo }}</td>
                  <td>{{ r.nifContraparte }}</td>
                  <td class="num">{{ dinero(r.importe) }} €</td>
                  <td>
                    <span class="estado" :class="`estado-${r.estado.replace(' ', '-')}`">{{
                      estadoTexto(r.estado)
                    }}</span>
                  </td>
                  <td>{{ r.fechaGeneracion }} {{ r.usuario }}</td>
                  <td class="huella" :title="r.huella">{{ r.huella.slice(0, 10) }}…</td>
                  <td>
                    <button type="button" class="btn small" @click="descargarUno(r)">XML</button>
                  </td>
                </tr>
              </tbody>
            </table>
          </div>
          <p v-else class="vacio">{{ traducir('Todavía no hay XML generados en ese periodo.') }}</p>
        </template>
      </div>
    </div>
  </section>
</template>

<style scoped>
.page {
  display: flex;
  flex-direction: column;
  gap: 0.75rem;
  min-height: 0;
  height: 100%;
  box-sizing: border-box;
}
.toolbar {
  display: flex;
  flex-wrap: wrap;
  align-items: flex-start;
  justify-content: space-between;
  gap: 0.75rem;
  flex-shrink: 0;
}
.toolbar-title h2 {
  margin: 0;
  font-size: 1.15rem;
}
.hint {
  margin: 0.2rem 0 0;
  color: #64748b;
  font-size: 0.82rem;
}
.aviso {
  margin: 0;
  padding: 0.45rem 0.65rem;
  border: 1px solid #fcd34d;
  border-radius: 4px;
  background: #fffbeb;
  color: #92400e;
  font-size: 0.82rem;
}
.toolbar-actions {
  display: flex;
  gap: 0.4rem;
  flex-wrap: wrap;
}
.btn {
  border: 1px solid #94a3b8;
  background: #fff;
  border-radius: 4px;
  padding: 0.4rem 0.85rem;
  font: inherit;
  font-size: 0.875rem;
  cursor: pointer;
}
.btn.small {
  padding: 0.1rem 0.5rem;
  font-size: 0.75rem;
}
.btn:disabled {
  opacity: 0.55;
  cursor: not-allowed;
}
.btn.primary {
  background: #0f172a;
  color: #fff;
  border-color: #0f172a;
}
.layout {
  display: grid;
  grid-template-columns: 21rem minmax(0, 1fr);
  gap: 0.85rem;
  align-items: stretch;
  min-height: 0;
  flex: 1;
}
@media (max-width: 960px) {
  .layout {
    grid-template-columns: 1fr;
  }
}
.sidebar {
  width: 21rem;
  max-width: 100%;
  min-width: 0;
  display: flex;
  flex-direction: column;
}
.panel {
  display: flex;
  flex-direction: column;
  gap: 0.65rem;
  border: 1px solid #94a3b8;
  border-radius: 4px;
  padding: 0.65rem;
  background: #f8fafc;
  width: 100%;
  height: 100%;
  box-sizing: border-box;
  overflow: auto;
  min-height: 0;
}
fieldset {
  border: 1px solid #cbd5e1;
  border-radius: 4px;
  margin: 0;
  padding: 0.55rem 0.55rem 0.65rem;
  background: #fff;
  width: 100%;
  box-sizing: border-box;
  min-width: 0;
  display: flex;
  flex-direction: column;
  gap: 0.3rem;
}
legend {
  padding: 0 0.3rem;
  font-size: 0.78rem;
  font-weight: 600;
  color: #334155;
}
.panel label {
  display: grid;
  grid-template-columns: 6.2rem minmax(0, 1fr);
  align-items: center;
  gap: 0.3rem;
  font-size: 0.75rem;
  color: #334155;
  min-width: 0;
}
.panel label.check {
  grid-template-columns: auto minmax(0, 1fr);
}
.panel input[type='number'],
.panel select {
  padding: 0.2rem 0.3rem;
  border: 1px solid #94a3b8;
  border-radius: 3px;
  height: 1.65rem;
  font: inherit;
  font-size: 0.78rem;
  background: #fff;
  width: 100%;
  min-width: 0;
  box-sizing: border-box;
}
.titular {
  display: flex;
  flex-direction: column;
  gap: 0.15rem;
  padding: 0.45rem;
  border: 1px solid #cbd5e1;
  border-radius: 4px;
  background: #fff;
  font-size: 0.78rem;
}
.resumen {
  display: grid;
  grid-template-columns: 1fr 1fr;
  gap: 0.4rem;
  padding: 0.45rem;
  border: 1px solid #cbd5e1;
  border-radius: 4px;
  background: #fff;
  font-size: 0.78rem;
  box-sizing: border-box;
  margin-top: auto;
}
.resumen strong {
  display: block;
  color: #0f172a;
  font-size: 1rem;
}
.resumen strong.mal {
  color: #b91c1c;
}
.resultado {
  min-width: 0;
  min-height: 0;
  display: flex;
  flex-direction: column;
  gap: 0.5rem;
  overflow: auto;
  border: 1px solid #e2e8f0;
  border-radius: 4px;
  padding: 0.65rem;
  background: #fff;
  box-sizing: border-box;
}
.resultado h3 {
  margin: 0.4rem 0 0;
  font-size: 0.95rem;
}
.error {
  color: #b91c1c;
  margin: 0;
}
.ok {
  color: #047857;
  margin: 0;
}
.grid-wrap {
  overflow: auto;
  border: 1px solid #e2e8f0;
  border-radius: 4px;
  max-height: 22rem;
}
table {
  width: 100%;
  border-collapse: collapse;
  font-size: 0.8rem;
}
th,
td {
  padding: 0.3rem 0.4rem;
  border-bottom: 1px solid #f1f5f9;
  text-align: left;
  white-space: nowrap;
}
th {
  background: #f1f5f9;
  font-weight: 600;
  position: sticky;
  top: 0;
  z-index: 1;
}
th.sel,
td.sel {
  width: 2rem;
  text-align: center;
}
td.num,
th.num {
  text-align: right;
  font-variant-numeric: tabular-nums;
}
td.clip {
  max-width: 16rem;
  overflow: hidden;
  text-overflow: ellipsis;
}
td.motivos {
  white-space: normal;
  min-width: 14rem;
}
td.motivos span {
  display: block;
}
td.huella {
  font-family: ui-monospace, monospace;
  color: #64748b;
}
tbody tr {
  cursor: pointer;
}
tbody tr:hover {
  background: #f8fafc;
}
tbody tr.checked {
  background: #eff6ff;
}
tbody tr.conerror {
  background: #fef2f2;
  cursor: default;
}
.lista-errores {
  margin: 0;
  padding-left: 1.1rem;
  font-size: 0.8rem;
}
.lista-errores li span {
  display: block;
}
.estado {
  display: inline-block;
  padding: 0.05rem 0.45rem;
  border-radius: 999px;
  font-size: 0.72rem;
  background: #e2e8f0;
  color: #334155;
}
.estado-generado {
  background: #dbeafe;
  color: #1e40af;
}
.vacio {
  color: #64748b;
  text-align: center;
  padding: 1rem;
}
</style>
