<script setup lang="ts">
import { traducir } from '@/i18n/traducir'
import { computed, ref, watch } from 'vue'
import {
  filasDesdeCsv,
  guessColumnMap,
  parseCsvText,
  type ColumnMapKey,
  type CsvParseResult,
  type FilaImportCompra,
} from '@/utils/compraDocumentoImport'
import {
  previewImportAlbaranCompra,
  type AlbaranCompraImportPreviewLinea,
} from '@/api/compras'
import { extractApiError } from '@/composables/extractApiError'

type LineaEditable = AlbaranCompraImportPreviewLinea & { incluir: boolean }

const props = defineProps<{
  open: boolean
  proveedor: string
  empresa: string
  almacen: number
  filasIniciales?: FilaImportCompra[]
  csvRaw?: string
  origen?: 'csv' | 'pdf' | 'ocr' | 'manual'
  previewInicial?: AlbaranCompraImportPreviewLinea[]
  avisosIniciales?: string[]
}>()

const emit = defineEmits<{
  close: []
  confirm: [lineas: AlbaranCompraImportPreviewLinea[]]
  'crear-articulo': [codigoLeido: string, descripcion: string]
}>()

const parsed = ref<CsvParseResult | null>(null)
const columnMap = ref<Partial<Record<ColumnMapKey, number>>>({})
const previewLineas = ref<LineaEditable[]>([])
const avisos = ref<string[]>([])
const loading = ref(false)
const error = ref<string | null>(null)

const columnKeys: { key: ColumnMapKey; label: string }[] = [
  { key: 'codigo', label: 'Código / ref.' },
  { key: 'ean', label: 'EAN' },
  { key: 'descripcion', label: 'Descripción' },
  { key: 'cantidad', label: 'Cantidad' },
  { key: 'precio', label: 'Precio' },
  { key: 'dto', label: 'Dto' },
]

const storageKey = computed(() => `compra-csv-map:${props.proveedor || '_'}`)

const filasLocales = computed(() => {
  if (parsed.value && Object.keys(columnMap.value).length) {
    return filasDesdeCsv(parsed.value, columnMap.value)
  }
  return props.filasIniciales ?? []
})

const lineasAVolcar = computed(() =>
  previewLineas.value.filter((l) => l.incluir && String(l.articulo ?? '').trim() && l.estado === 'ok')
)

const totalCantidad = computed(() =>
  lineasAVolcar.value.reduce((s, l) => s + (Number(l.cantidad) || 0), 0)
)

const totalImporte = computed(() =>
  lineasAVolcar.value.reduce((s, l) => {
    const cant = Number(l.cantidad) || 0
    const precio = Number(l.precio) || 0
    const dto = Number(l.dto1 ?? l.pjeDto ?? 0) || 0
    return s + cant * precio * (1 - dto / 100)
  }, 0)
)

const pendientes = computed(
  () => previewLineas.value.filter((l) => l.incluir && l.estado !== 'ok').length
)

function conIncluir(lineas: AlbaranCompraImportPreviewLinea[]): LineaEditable[] {
  return lineas.map((l) => ({
    ...l,
    incluir: l.estado === 'ok',
    sugerencias: l.sugerencias ?? [],
  }))
}

function cargarMapaGuardado(headers: string[]) {
  try {
    const raw = localStorage.getItem(storageKey.value)
    if (!raw) return guessColumnMap(headers)
    const saved = JSON.parse(raw) as Partial<Record<ColumnMapKey, number>>
    return { ...guessColumnMap(headers), ...saved }
  } catch {
    return guessColumnMap(headers)
  }
}

function guardarMapa() {
  try {
    localStorage.setItem(storageKey.value, JSON.stringify(columnMap.value))
  } catch {
    /* ignore */
  }
}

watch(
  () => props.open,
  (v) => {
    if (!v) return
    error.value = null
    avisos.value = []
    previewLineas.value = []
    if (props.csvRaw) {
      parsed.value = parseCsvText(props.csvRaw)
      columnMap.value = cargarMapaGuardado(parsed.value.headers)
    } else {
      parsed.value = null
      columnMap.value = {}
    }
    if (props.previewInicial?.length) {
      previewLineas.value = conIncluir(props.previewInicial)
      avisos.value = props.avisosIniciales ?? []
    } else if (props.filasIniciales?.length && !props.csvRaw) {
      void cargarPreview(props.filasIniciales)
    }
  }
)

async function cargarPreview(filas: FilaImportCompra[]) {
  if (!filas.length) {
    error.value = 'No hay filas para importar'
    return
  }
  loading.value = true
  error.value = null
  try {
    const res = await previewImportAlbaranCompra({
      proveedor: props.proveedor,
      empresa: props.empresa,
      almacen: props.almacen,
      filas,
    })
    previewLineas.value = conIncluir(res.lineas)
    avisos.value = res.avisos ?? []
  } catch (e: unknown) {
    error.value = extractApiError(e, 'No se pudo validar la importación')
  } finally {
    loading.value = false
  }
}

async function onPreview() {
  guardarMapa()
  await cargarPreview(filasLocales.value)
}

function aplicarSugerencia(idx: number, codigo: string) {
  const l = previewLineas.value[idx]
  if (!l || !codigo) return
  l.articulo = codigo
  l.estado = 'ok'
  l.estadoLabel = 'OK (sugerencia)'
  l.incluir = true
  const sug = l.sugerencias?.find((s) => s.codigo === codigo)
  if (sug?.descripcion) l.descripcion = sug.descripcion
}

function onArticuloManual(idx: number) {
  const l = previewLineas.value[idx]
  if (!l) return
  const art = String(l.articulo ?? '').trim()
  if (art) {
    l.estado = 'ok'
    l.estadoLabel = 'OK (manual)'
    l.incluir = true
  }
}

function onConfirmar() {
  const validas = lineasAVolcar.value.map(({ incluir: _i, ...rest }) => rest)
  if (!validas.length) return
  emit('confirm', validas)
  emit('close')
}

function fmt(n: number) {
  return n.toLocaleString('es-ES', { minimumFractionDigits: 2, maximumFractionDigits: 2 })
}
</script>

<template>
  <div v-if="open" class="modal-backdrop" @click.self="emit('close')">
    <div class="modal" role="dialog" aria-labelledby="import-title">
      <header class="modal-head">
        <h2 id="import-title">{{ traducir('Importar líneas del proveedor') }}</h2>
        <button type="button" class="close" @click="emit('close')">×</button>
      </header>

      <p class="hint">
        {{ traducir('Proveedor') }} <strong>{{ proveedor }}</strong>
        <template v-if="origen"> · {{ origen.toUpperCase() }}</template>
        · revise, corrija códigos y marque las líneas a volcar (no se guarda hasta pulsar Guardar en la
        ficha).
      </p>

      <section v-if="parsed && parsed.headers.length" class="map-section">
        <h3>{{ traducir('Columnas del CSV') }}</h3>
        <div class="map-grid">
          <label v-for="col in columnKeys" :key="col.key">
            <span>{{ col.label }}</span>
            <select v-model.number="columnMap[col.key]">
              <option :value="undefined">—</option>
              <option v-for="(h, idx) in parsed.headers" :key="idx" :value="idx">
                {{ h || `Col ${idx + 1}` }}
              </option>
            </select>
          </label>
        </div>
        <button type="button" class="btn sec" :disabled="loading" @click="onPreview">
          {{ loading ? 'Validando…' : 'Validar con la base de datos' }}
        </button>
      </section>

      <section v-else-if="origen === 'pdf' || origen === 'ocr'" class="map-section">
        <p v-if="previewLineas.length">
          Líneas propuestas. Puede editar artículo, cantidad y precio; use sugerencias si el código no
          coincide.
        </p>
        <p v-else>Pulse validar si faltan artículos.</p>
        <button
          v-if="!previewLineas.length"
          type="button"
          class="btn sec"
          :disabled="loading"
          @click="onPreview"
        >
          {{ loading ? 'Validando…' : 'Validar artículos' }}
        </button>
      </section>

      <p v-if="error" class="err">{{ error }}</p>
      <ul v-if="avisos.length" class="avisos">
        <li v-for="(a, i) in avisos" :key="i">{{ a }}</li>
      </ul>

      <div v-if="previewLineas.length" class="preview-wrap">
        <table>
          <thead>
            <tr>
              <th class="chk"></th>
              <th>{{ traducir('Leído') }}</th>
              <th>{{ traducir('Artículo') }}</th>
              <th>{{ traducir('Descripción') }}</th>
              <th class="num">{{ traducir('Cant.') }}</th>
              <th class="num">{{ traducir('Precio') }}</th>
              <th>{{ traducir('Estado') }}</th>
              <th></th>
            </tr>
          </thead>
          <tbody>
            <tr
              v-for="(l, idx) in previewLineas"
              :key="idx"
              :class="{ warn: l.estado !== 'ok', skip: !l.incluir }"
            >
              <td class="chk">
                <input v-model="l.incluir" type="checkbox" :disabled="l.estado === 'bloqueado'" />
              </td>
              <td>{{ l.codigoLeido }}</td>
              <td>
                <input
                  v-model="l.articulo"
                  class="inp"
                  :placeholder="l.codigoLeido"
                  @change="onArticuloManual(idx)"
                />
                <select
                  v-if="l.sugerencias?.length"
                  class="sug"
                  @change="aplicarSugerencia(idx, ($event.target as HTMLSelectElement).value)"
                >
                  <option value="">Sugerencias…</option>
                  <option v-for="s in l.sugerencias" :key="s.codigo" :value="s.codigo">
                    {{ s.codigo }} · {{ s.descripcion || s.motivo }} ({{ Math.round(s.score * 100) }}%)
                  </option>
                </select>
              </td>
              <td>
                <input v-model="l.descripcion" class="inp wide" />
              </td>
              <td class="num">
                <input v-model.number="l.cantidad" type="number" step="any" class="inp num" />
              </td>
              <td class="num">
                <input v-model.number="l.precio" type="number" step="any" class="inp num" />
              </td>
              <td>{{ l.estadoLabel }}</td>
              <td>
                <button
                  v-if="l.estado === 'no_encontrado'"
                  type="button"
                  class="btn-mini"
                  title="Crear artículo a partir de esta referencia"
                  @click="emit('crear-articulo', l.codigoLeido, l.descripcion || '')"
                >
                  + Art.
                </button>
              </td>
            </tr>
          </tbody>
        </table>
      </div>

      <div v-if="previewLineas.length" class="totales">
        <span>{{ lineasAVolcar.length }} líneas a volcar</span>
        <span v-if="pendientes"> · {{ pendientes }} pendientes de revisar</span>
        <span class="sep">·</span>
        <span>Cant. {{ fmt(totalCantidad) }}</span>
        <span class="sep">·</span>
        <strong>Importe ≈ {{ fmt(totalImporte) }} €</strong>
      </div>

      <footer class="modal-foot">
        <button type="button" class="btn sec" @click="emit('close')">{{ traducir('Cancelar') }}</button>
        <button
          type="button"
          class="btn pri"
          :disabled="!lineasAVolcar.length"
          @click="onConfirmar"
        >
          {{ traducir('Volcar líneas al albarán') }}
        </button>
      </footer>
    </div>
  </div>
</template>

<style scoped>
.modal-backdrop {
  position: fixed;
  inset: 0;
  z-index: 2000;
  background: rgba(15, 23, 42, 0.45);
  display: grid;
  place-items: center;
  padding: 1rem;
}
.modal {
  width: min(1100px, 100%);
  max-height: min(92vh, 820px);
  background: #fff;
  border-radius: 12px;
  display: flex;
  flex-direction: column;
  overflow: hidden;
  box-shadow: 0 16px 48px rgba(0, 0, 0, 0.18);
}
.modal-head {
  display: flex;
  align-items: center;
  justify-content: space-between;
  padding: 0.75rem 1rem;
  border-bottom: 1px solid #e2e8f0;
}
.modal-head h2 {
  margin: 0;
  font-size: 1.05rem;
}
.close {
  border: none;
  background: transparent;
  font-size: 1.4rem;
  cursor: pointer;
  color: #64748b;
}
.hint {
  margin: 0;
  padding: 0.65rem 1rem;
  font-size: 0.85rem;
  color: #475569;
  background: #f8fafc;
  border-bottom: 1px solid #e2e8f0;
}
.map-section {
  padding: 0.75rem 1rem;
  border-bottom: 1px solid #e2e8f0;
}
.map-section h3 {
  margin: 0 0 0.5rem;
  font-size: 0.9rem;
}
.map-grid {
  display: grid;
  grid-template-columns: repeat(auto-fill, minmax(140px, 1fr));
  gap: 0.5rem;
  margin-bottom: 0.65rem;
}
.map-grid label {
  display: flex;
  flex-direction: column;
  gap: 0.2rem;
  font-size: 0.78rem;
  color: #64748b;
}
.map-grid select {
  font-size: 0.85rem;
  padding: 0.25rem;
}
.preview-wrap {
  flex: 1;
  overflow: auto;
  padding: 0 1rem;
}
table {
  width: 100%;
  border-collapse: collapse;
  font-size: 0.82rem;
}
th,
td {
  border-bottom: 1px solid #e2e8f0;
  padding: 0.35rem 0.35rem;
  text-align: left;
  vertical-align: top;
}
.chk {
  width: 2rem;
  text-align: center;
}
.num {
  text-align: right;
}
tr.warn {
  background: #fff7ed;
}
tr.skip {
  opacity: 0.55;
}
.inp {
  width: 7.5rem;
  font-size: 0.8rem;
  padding: 0.2rem 0.3rem;
  border: 1px solid #cbd5e1;
  border-radius: 4px;
}
.inp.wide {
  width: 100%;
  min-width: 8rem;
}
.inp.num {
  width: 4.5rem;
  text-align: right;
}
.sug {
  display: block;
  margin-top: 0.2rem;
  max-width: 12rem;
  font-size: 0.72rem;
}
.btn-mini {
  border: 1px solid #93c5fd;
  background: #eff6ff;
  color: #1d4ed8;
  border-radius: 4px;
  font-size: 0.72rem;
  padding: 0.15rem 0.35rem;
  cursor: pointer;
  white-space: nowrap;
}
.totales {
  padding: 0.5rem 1rem;
  font-size: 0.85rem;
  color: #334155;
  background: #f1f5f9;
  border-top: 1px solid #e2e8f0;
}
.totales .sep {
  margin: 0 0.35rem;
  color: #94a3b8;
}
.avisos {
  margin: 0.5rem 1rem;
  padding-left: 1.2rem;
  font-size: 0.82rem;
  color: #b45309;
}
.err {
  margin: 0.5rem 1rem;
  color: #b91c1c;
  font-size: 0.85rem;
}
.modal-foot {
  display: flex;
  justify-content: flex-end;
  gap: 0.5rem;
  padding: 0.75rem 1rem;
  border-top: 1px solid #e2e8f0;
}
.btn {
  border-radius: 8px;
  padding: 0.45rem 0.85rem;
  font-size: 0.88rem;
  cursor: pointer;
  border: 1px solid #cbd5e1;
  background: #fff;
}
.btn.pri {
  background: #2563eb;
  border-color: #2563eb;
  color: #fff;
}
.btn:disabled {
  opacity: 0.5;
  cursor: not-allowed;
}
</style>
