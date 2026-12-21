<script setup lang="ts">
import { traducir } from '@/i18n/traducir'
import { computed, onBeforeUnmount, onMounted, ref } from 'vue'
import { api } from '@/api/client'
import type { ArticuloField, ArticuloSection } from '@/config/articulos-tabs'
import DecimalInput from '@/components/common/DecimalInput.vue'
import EntidadLookupField from '@/components/common/EntidadLookupField.vue'
import { entidadDesdeOptionsSource } from '@/config/entidad-lookup'
import { listarCocinasRestaurante } from '@/api/restaurante'
import { imagenTeclado, puedeUsarImagenesTeclado, recordarImagenTeclado } from '@/composables/imagenesTeclado'
import { usePuestoContextoStore } from '@/stores/puestoContexto'

const props = defineProps<{
  sections: ArticuloSection[]
  modelValue: Record<string, unknown>
  readonly?: boolean
  codigoReadOnly?: boolean
  /** Keys de campos a marcar como error de validacion. */
  invalidKeys?: string[]
}>()

const emit = defineEmits<{
  'update:modelValue': [value: Record<string, unknown>]
}>()

type FamiliaOpt = { value: string; macroFamiliaCodigo: string }

const familiasAll = ref<FamiliaOpt[]>([])
/** Cocinas del restaurante de la tienda del puesto (las cocinas son por empresa). */
const cocinasRestaurante = ref<{ value: number; label: string }[]>([])
const puestoCtx = usePuestoContextoStore()

const allFields = computed(() => props.sections.flatMap((s) => s.fields))

function opcionesSelect(field: ArticuloField): { value: number; label: string }[] {
  return field.optionsSource === 'cocinas-restaurante' ? cocinasRestaurante.value : []
}

onMounted(async () => {
  if (!allFields.value.some((f) => f.optionsSource === 'cocinas-restaurante')) return
  const empresa = String(puestoCtx.empresaCodigo ?? '').trim()
  if (!empresa) return
  try {
    const lista = await listarCocinasRestaurante(empresa)
    cocinasRestaurante.value = lista.map((c) => ({
      value: c.codigo,
      label: `${c.codigo} · ${c.descripcion || 'Cocina ' + c.codigo}`,
    }))
  } catch {
    cocinasRestaurante.value = []
  }
})

onMounted(async () => {
  const needsFamilias = allFields.value.some(
    (f) => f.optionsSource === 'familias' || f.optionsSource === 'macrofamilias'
  )
  if (!needsFamilias) return
  try {
    const { data } = await api.get('/api/mantenimiento/familias', { params: { pageSize: 500 } })
    familiasAll.value = (data.items ?? []).map(
      (f: { codigo: string; macroFamiliaCodigo?: string }) => ({
        value: String(f.codigo).trim(),
        macroFamiliaCodigo: String(f.macroFamiliaCodigo ?? '').trim(),
      })
    )
  } catch {
    familiasAll.value = []
  }
})

function lookupEntidadField(field: ArticuloField) {
  if (!field.lookup) return null
  return entidadDesdeOptionsSource(field.optionsSource)
}

function updateField(key: string, value: unknown) {
  const next = { ...props.modelValue, [key]: value }
  if (key === 'precioVen1') next.precioVenta = value
  if (key === 'macroFamilia') {
    const macro = String(value ?? '').trim()
    const fam = String(next.familia ?? '').trim()
    if (fam) {
      const hit = familiasAll.value.find((f) => f.value === fam)
      if (hit && hit.macroFamiliaCodigo !== macro) next.familia = null
    }
  }
  if (key === 'familia') {
    const fam = String(value ?? '').trim()
    const hit = familiasAll.value.find((f) => f.value === fam)
    if (hit?.macroFamiliaCodigo) next.macroFamilia = hit.macroFamiliaCodigo
  }
  emit('update:modelValue', next)
}
function isInvalid(field: ArticuloField) {
  return (props.invalidKeys ?? []).includes(field.key)
}

function isReadOnly(field: ArticuloField) {
  return props.readonly || field.readOnly || (field.key === 'codigo' && props.codigoReadOnly)
}

function displayNumber(key: string) {
  const value = props.modelValue[key]
  return value == null || value === '' ? 0 : value
}

function displayDate(key: string) {
  const value = props.modelValue[key]
  if (!value) return ''
  const s = String(value)
  return s.length >= 10 ? s.slice(0, 10) : s
}

function sectionClass(section: ArticuloSection) {
  return `cols-${section.columns ?? 4}`
}

function gridClass(section: ArticuloSection) {
  return [sectionClass(section), section.flow === 'column' ? 'flow-column' : '']
}

function anchoInput(field: ArticuloField, section: ArticuloSection) {
  if (fieldLayout(field) !== 'inline') return undefined
  return field.inputWidth ?? section.inputWidth
}

/**
 * El ancho se aplica como pista de la rejilla del campo, no como max-width del
 * control: asi todos los campos de la seccion arrancan y terminan igual aunque
 * la etiqueta sea mas larga. '100%' significa ocupar la celda entera.
 */
function fieldStyle(field: ArticuloField, section: ArticuloSection) {
  const ancho = anchoInput(field, section)
  if (!ancho) return undefined
  return { '--input-col': ancho === '100%' ? '1fr' : `minmax(0, ${ancho})` }
}

function gridStyle(section: ArticuloSection) {
  const estilo: Record<string, string> = {}
  if (section.flow === 'column') {
    estilo.gridTemplateRows = `repeat(${section.rows ?? section.fields.length}, auto)`
  }
  if (section.labelWidth) {
    estilo['--label-col'] = `minmax(0, ${section.labelWidth})`
  }
  return Object.keys(estilo).length > 0 ? estilo : undefined
}

function fieldLayout(field: ArticuloField) {
  if (field.layout) return field.layout
  if (field.type === 'checkbox') return 'checkbox'
  if (field.type === 'textarea') return 'textarea'
  return 'inline'
}

/** Vista previa de la foto del artículo: la lee Electron desde la ruta de disco guardada (igual que las teclas). */
function imagenUrl(valor: string): string | null {
  return imagenTeclado(valor) || null
}

/** Imagen ampliada (ruta guardada); null con la vista cerrada. */
const imagenGrande = ref<string | null>(null)
const imagenError = ref<string | null>(null)

function abrirImagenGrande(valor: string) {
  if (imagenUrl(valor)) imagenGrande.value = valor.trim()
}

/** Electron (instaladores recientes) guarda las fotos en la unidad de red W:. */
const puedeSubirFotos = computed(
  () => typeof window !== 'undefined' && typeof window.descartes?.subirFotoArticulo === 'function'
)

/**
 * Elige la foto en el disco, Electron la copia a la unidad de red W: con el código del artículo
 * como nombre, y en el artículo se guarda esa ruta. Se muestra ampliada al terminar.
 */
async function buscarImagen(key: string) {
  imagenError.value = null
  const puente = window.descartes
  if (puente?.subirFotoArticulo) {
    const codigo = String(props.modelValue.codigo ?? '').trim()
    if (!codigo) {
      imagenError.value = 'Indique primero el código del artículo: la foto se guarda con ese nombre.'
      return
    }
    const res = await puente.subirFotoArticulo(codigo)
    if (!res.ok) {
      imagenError.value = res.message || 'No se pudo guardar la foto'
      return
    }
    if (res.cancelado || !res.ruta) return
    recordarImagenTeclado(res.ruta, res.dataUrl ?? '')
    updateField(key, res.ruta)
    imagenGrande.value = res.ruta
    return
  }

  // Electron anterior: se guarda la ruta del fichero elegido tal cual (sin copiarlo).
  const elegir = puente?.elegirImagenTeclado
  if (!elegir) return
  const r = await elegir()
  if (!r.ok) {
    imagenError.value = r.message || 'No se pudo usar la imagen'
    return
  }
  if (r.cancelado || !r.ruta) return
  recordarImagenTeclado(r.ruta, r.dataUrl ?? '')
  updateField(key, r.ruta)
  imagenGrande.value = r.ruta
}

function cerrarConEscape(e: KeyboardEvent) {
  if (e.key === 'Escape' && imagenGrande.value) {
    e.stopPropagation()
    imagenGrande.value = null
  }
}
onMounted(() => window.addEventListener('keydown', cerrarConEscape, true))
onBeforeUnmount(() => window.removeEventListener('keydown', cerrarConEscape, true))

const isTarifasLayout = computed(() =>
  props.sections.some((s) => s.title.startsWith('Unidades') || s.title === 'Precios' || s.title === 'Costes')
)

function sectionZoneClass(section: ArticuloSection) {
  if (!isTarifasLayout.value) return ''
  if (section.title.startsWith('Unidades')) return 'zone-especiales'
  if (section.title === 'Precios') return 'zone-precios'
  if (section.title === 'Costes') return 'zone-costes'
  return ''
}
</script>

<template>
  <div class="tab-form" :class="{ 'tab-form-tarifas': isTarifasLayout }">
    <div
      v-for="section in sections"
      :key="section.title"
      class="section-slot"
      :class="sectionZoneClass(section)"
    >
    <fieldset
      class="form-section"
      :class="{
        'section-clasificacion': section.title === 'Clasificacion',
        'section-resumen-stock': section.title === 'Resumen stock',
        'section-checkboxes': section.fields.every((f) => f.type === 'checkbox' || f.layout === 'checkbox')
          || section.title === 'Bloqueos y flags'
          || section.title === 'Estado',
      }"
    >
      <legend>{{ traducir(section.title) }}</legend>
      <div
        v-if="section.columnHeaders?.length"
        class="section-headers"
        :class="sectionClass(section)"
      >
        <span v-for="(header, idx) in section.columnHeaders" :key="`${section.title}-h-${idx}`" class="col-header">
          {{ traducir(header) }}
        </span>
      </div>
      <div class="section-grid" :class="gridClass(section)" :style="gridStyle(section)">
        <div
          v-for="field in section.fields"
          :key="field.key"
          class="field"
          :class="[
            `span-${field.span ?? 1}`,
            `field-${fieldLayout(field)}`,
            field.type === 'number' ? 'field-number' : '',
            section.hideFieldLabels ? 'field-no-label' : '',
            isInvalid(field) ? 'field-invalid' : '',
            lookupEntidadField(field) ? 'field-lookup' : '',
            anchoInput(field, section) ? 'field-ancho-fijo' : '',
          ]"
          :style="fieldStyle(field, section)"
        >
          <span v-if="!section.hideFieldLabels" class="field-label">
            {{ traducir(field.label) }}<em v-if="field.required"> *</em>
          </span>

          <textarea
            v-if="field.type === 'textarea'"
            :data-field-key="field.key"
            :value="String(modelValue[field.key] ?? '')"
            :readonly="isReadOnly(field)"
            rows="5"
            @input="updateField(field.key, ($event.target as HTMLTextAreaElement).value)"
          />

          <input
            v-else-if="field.type === 'checkbox'"
            type="checkbox"
            :data-field-key="field.key"
            :checked="Boolean(modelValue[field.key])"
            :disabled="isReadOnly(field)"
            @change="updateField(field.key, ($event.target as HTMLInputElement).checked)"
          />

          <EntidadLookupField
            v-else-if="lookupEntidadField(field)"
            variant="combo"
            :model-value="(modelValue[field.key] as string | number | null) ?? null"
            :entidad="lookupEntidadField(field)!"
            :readonly="isReadOnly(field)"
            :max-length="field.maxLength"
            :field-key="field.key"
            empty-as-null
            @update:model-value="updateField(field.key, $event)"
          />

          <input
            v-else-if="field.type === 'date'"
            type="date"
            :data-field-key="field.key"
            :value="displayDate(field.key)"
            :readonly="isReadOnly(field)"
            @input="updateField(field.key, ($event.target as HTMLInputElement).value || null)"
          />

          <DecimalInput
            v-else-if="field.type === 'number'"
            :field-key="field.key"
            :model-value="(modelValue[field.key] as number | null) ?? null"
            :empty-as-null="true"
            :readonly="isReadOnly(field)"
            @update:model-value="updateField(field.key, $event)"
          />

          <div v-else-if="field.type === 'imagen'" class="imagen-campo">
            <input
              type="text"
              :data-field-key="field.key"
              :value="String(modelValue[field.key] ?? '')"
              :readonly="isReadOnly(field)"
              :maxlength="field.maxLength"
              placeholder="Ruta del fichero (p. ej. C:\Imagenes\LX003.jpg)"
              @input="updateField(field.key, ($event.target as HTMLInputElement).value)"
            />
            <div v-if="!isReadOnly(field) && puedeUsarImagenesTeclado()" class="imagen-botones">
              <button type="button" @click="buscarImagen(field.key)">BUSCAR IMAGEN…</button>
              <button
                v-if="String(modelValue[field.key] ?? '').trim()"
                type="button"
                @click="updateField(field.key, '')"
              >
                {{ traducir('QUITAR') }}
              </button>
            </div>
            <button
              v-if="imagenUrl(String(modelValue[field.key] ?? ''))"
              type="button"
              class="imagen-vista imagen-vista--boton"
              title="Ampliar la imagen"
              @click="abrirImagenGrande(String(modelValue[field.key] ?? ''))"
            >
              <img :src="imagenUrl(String(modelValue[field.key] ?? ''))!" :alt="String(modelValue.descripcion ?? '')" />
            </button>
            <div v-else class="imagen-vista">
              <span v-if="!String(modelValue[field.key] ?? '').trim()" class="imagen-aviso">Sin imagen</span>
              <span v-else class="imagen-aviso">Sin vista previa</span>
            </div>
            <p v-if="puedeSubirFotos && !isReadOnly(field)" class="imagen-carpeta">
              La foto se guarda en la unidad de red W: con el código del artículo como nombre.
            </p>
            <p v-if="imagenError" class="imagen-error" role="alert">{{ imagenError }}</p>
          </div>

          <select
            v-else-if="field.type === 'select'"
            :data-field-key="field.key"
            :value="Number(modelValue[field.key] ?? 0)"
            :disabled="isReadOnly(field)"
            @change="updateField(field.key, Number(($event.target as HTMLSelectElement).value))"
          >
            <option :value="0">— Sin cocina —</option>
            <option v-for="o in opcionesSelect(field)" :key="o.value" :value="o.value">{{ o.label }}</option>
          </select>

          <input
            v-else
            type="text"
            :data-field-key="field.key"
            :value="String(modelValue[field.key] ?? '')"
            :readonly="isReadOnly(field)"
            :maxlength="field.maxLength"
            @input="updateField(field.key, ($event.target as HTMLInputElement).value)"
          />
        </div>
      </div>
    </fieldset>
    </div>

    <Teleport to="body">
      <div
        v-if="imagenGrande && imagenUrl(imagenGrande)"
        class="imagen-grande-fondo"
        role="dialog"
        aria-modal="true"
        @click.self="imagenGrande = null"
      >
        <div class="imagen-grande-caja">
          <button type="button" class="imagen-grande-cerrar" title="Cerrar" @click="imagenGrande = null">×</button>
          <img :src="imagenUrl(imagenGrande)!" :alt="String(modelValue.descripcion ?? '')" />
          <p class="imagen-grande-ruta">{{ imagenGrande }}</p>
        </div>
      </div>
    </Teleport>
  </div>
</template>

<style scoped>
.tab-form {
  display: flex;
  flex-direction: column;
  gap: 0.5rem;
  padding: 0.5rem;
  background: #f0f4f8;
  border: 1px solid #c5cdd8;
  border-radius: 0 0 8px 0;
  min-height: 320px;
  max-width: min(1100px, 100%);
  width: 100%;
  box-sizing: border-box;
  min-width: 0;
}

.tab-form-tarifas {
  display: grid;
  grid-template-columns: minmax(0, 0.85fr) minmax(0, 1.15fr);
  grid-template-areas:
    'especiales precios'
    'especiales costes';
  gap: 0.45rem;
  align-items: start;
  min-width: 0;
  max-width: 100%;
}

.section-slot {
  min-width: 0;
  min-inline-size: 0;
}

.tab-form-tarifas .zone-especiales {
  grid-area: especiales;
}

.tab-form-tarifas .zone-precios {
  grid-area: precios;
}

.tab-form-tarifas .zone-costes {
  grid-area: costes;
}

.tab-form-tarifas .form-section {
  min-width: 0;
  max-width: 100%;
}

.tab-form-tarifas .field-inline .field-label {
  white-space: normal;
}

.tab-form-tarifas input {
  min-width: 0;
}

.form-section {
  margin: 0;
  padding: 0.35rem 0.5rem 0.45rem;
  border: 1px solid #c5cdd8;
  border-radius: 4px;
  background: #fff;
}

.form-section legend {
  padding: 0 0.35rem;
  font-size: 0.75rem;
  font-weight: 600;
  color: #334155;
}

.section-headers {
  display: grid;
  gap: 0.2rem 0.5rem;
  margin-bottom: 0.15rem;
}

.section-headers .col-header {
  font-size: 0.72rem;
  font-weight: 600;
  color: #475569;
  text-align: center;
}

.section-grid {
  display: grid;
  gap: 0.2rem 0.5rem;
  align-items: center;
}

.section-grid.cols-1,
.section-headers.cols-1 {
  grid-template-columns: minmax(0, 1fr);
}

.section-grid.cols-2,
.section-headers.cols-2 {
  grid-template-columns: repeat(2, minmax(0, 1fr));
}

.section-grid.cols-3,
.section-headers.cols-3 {
  grid-template-columns: repeat(3, minmax(0, 1fr));
}

.section-grid.cols-4,
.section-headers.cols-4 {
  grid-template-columns: repeat(4, minmax(0, 1fr));
}

/* Rellena cada columna de arriba abajo (grid-template-rows va en el estilo inline). */
.section-grid.flow-column {
  grid-auto-flow: column;
}

.field {
  min-width: 0;
}

.field-invalid .field-label {
  color: #b91c1c;
  font-weight: 600;
}

.field-invalid input,
.field-invalid select,
.field-invalid textarea,
.field-invalid :deep(.lookup-combo) {
  border-color: #dc2626 !important;
  background: #fef2f2 !important;
  box-shadow: 0 0 0 1px #fecaca;
}

.field-invalid :deep(.lookup-combo .lookup-codigo),
.field-invalid :deep(.lookup-combo .lookup-nombre-inner) {
  background: transparent !important;
  box-shadow: none;
}

.field.span-2 {
  grid-column: span 2;
}

.field.span-3 {
  grid-column: span 3;
}

.field.span-4 {
  grid-column: span 4;
}

.field-inline {
  display: grid;
  /* --label-col y --input-col fijan las pistas para que todos los campos de la seccion coincidan. */
  grid-template-columns: var(--label-col, minmax(5.2rem, auto)) var(--input-col, 1fr);
  gap: 0.35rem;
  align-items: center;
}

.field-inline.field-no-label {
  grid-template-columns: 1fr;
}

.field-inline .field-label {
  font-size: 0.78rem;
  color: #475569;
  white-space: nowrap;
  overflow: hidden;
  text-overflow: ellipsis;
}

.field-checkbox {
  display: flex;
  align-items: center;
  gap: 0.3rem;
  padding: 0.1rem 0;
}

.field-checkbox .field-label {
  order: 2;
  font-size: 0.78rem;
  color: #475569;
  line-height: 1.2;
}

.field-checkbox input[type='checkbox'] {
  order: 1;
  margin: 0;
  flex-shrink: 0;
}

.field-textarea {
  display: grid;
  gap: 0.15rem;
}

.field-textarea .field-label {
  font-size: 0.78rem;
  color: #475569;
}

.field-number input {
  max-width: 7rem;
}

/* Con ancho de pista manda la rejilla, no el tope por tipo de campo. */
.field.field-ancho-fijo input:not(.lookup-codigo),
.field.field-ancho-fijo select {
  max-width: none;
  width: 100%;
}

/* El selector de fecha necesita hueco para dd/mm/aaaa mas el icono del calendario. */
.field input[type='date'] {
  max-width: 11rem;
  padding-right: 0.2rem;
}

.field-no-label.field-number input {
  max-width: none;
  width: 100%;
  text-align: right;
}

.field.required .field-label em {
  color: #b91c1c;
  font-style: normal;
}

input,
select,
textarea {
  width: 100%;
  min-width: 0;
  padding: 0.2rem 0.35rem;
  border: 1px solid #94a3b8;
  border-radius: 3px;
  background: #fff;
  font-size: 0.8rem;
  line-height: 1.25;
}

textarea {
  resize: vertical;
  min-height: 4rem;
}

input[type='checkbox'] {
  width: 0.9rem;
  height: 0.9rem;
}

input:read-only:not(.lookup-codigo),
textarea:read-only,
select:disabled {
  background: #e8edf2;
  color: #475569;
}

.field-lookup.field-inline {
  grid-template-columns: var(--label-col, minmax(5.2rem, auto)) minmax(0, 1fr);
}

.section-clasificacion .field-inline {
  grid-template-columns: var(--label-col, minmax(6.25rem, auto)) minmax(0, 1fr);
}

.section-clasificacion :deep(.lookup-combo) {
  --lookup-codigo-w: 3.35rem;
}

.section-resumen-stock .field-inline .field-label {
  white-space: normal;
  line-height: 1.15;
}

.field-textarea textarea {
  width: 100%;
  max-width: 100%;
}

@media (max-width: 900px) {
  .tab-form-tarifas {
    grid-template-columns: 1fr;
    grid-template-areas:
      'especiales'
      'precios'
      'costes';
  }
}

@media (max-width: 720px) {
  .tab-form-tarifas {
    grid-template-columns: 1fr;
    grid-template-areas:
      'especiales'
      'precios'
      'costes';
  }

  .section-grid.cols-4,
  .section-headers.cols-4,
  .section-checkboxes .section-grid.cols-4 {
    grid-template-columns: repeat(2, minmax(0, 1fr));
  }

  .section-grid.cols-2,
  .section-headers.cols-2,
  .section-resumen-stock .section-grid.cols-2 {
    grid-template-columns: 1fr;
  }

  .section-grid.flow-column {
    grid-auto-flow: row;
    grid-template-rows: none;
  }

  .field.span-2,
  .field.span-3,
  .field.span-4 {
    grid-column: span 1;
  }

  .section-checkboxes .field.span-2 {
    grid-column: span 2;
  }
}

.imagen-campo {
  display: flex;
  flex-wrap: wrap;
  gap: 0.5rem 0.75rem;
  align-items: center;
  min-width: 0;
}

.imagen-campo input {
  flex: 1 1 14rem;
  min-width: 0;
}

.imagen-botones {
  display: flex;
  gap: 0.4rem;
  flex: 0 0 auto;
}

.imagen-botones button {
  padding: 0.3rem 0.65rem;
  border: 1px solid #94a3b8;
  border-radius: 4px;
  background: #fff;
  font: inherit;
  font-size: 0.75rem;
  font-weight: 600;
  cursor: pointer;
}

.imagen-botones button:hover {
  background: #eef2f7;
}

.imagen-vista {
  flex: 0 0 auto;
  width: 9rem;
  height: 9rem;
  display: flex;
  align-items: center;
  justify-content: center;
  padding: 0;
  border: 1px solid #d1d5db;
  border-radius: 6px;
  background: #f8fafc;
  overflow: hidden;
}

.imagen-vista--boton {
  cursor: zoom-in;
}

.imagen-vista--boton:hover {
  border-color: #64748b;
}

.imagen-vista img {
  max-width: 100%;
  max-height: 100%;
  object-fit: contain;
}

.imagen-aviso {
  font-size: 0.7rem;
  color: #64748b;
  text-align: center;
  padding: 0.25rem;
}

.imagen-carpeta {
  flex-basis: 100%;
  margin: 0;
  font-size: 0.7rem;
  color: #64748b;
  word-break: break-all;
}

.imagen-error {
  flex-basis: 100%;
  margin: 0;
  font-size: 0.75rem;
  color: #b91c1c;
}

.imagen-grande-fondo {
  position: fixed;
  inset: 0;
  z-index: 3000;
  display: flex;
  align-items: center;
  justify-content: center;
  padding: 1rem;
  background: rgba(15, 23, 42, 0.78);
}

.imagen-grande-caja {
  position: relative;
  display: flex;
  flex-direction: column;
  align-items: center;
  gap: 0.5rem;
  max-width: 94vw;
  max-height: 94vh;
  padding: 0.75rem;
  border-radius: 10px;
  background: #fff;
  box-shadow: 0 20px 50px rgba(0, 0, 0, 0.45);
}

.imagen-grande-caja img {
  max-width: 90vw;
  max-height: 82vh;
  object-fit: contain;
}

.imagen-grande-ruta {
  margin: 0;
  max-width: 90vw;
  font-size: 0.75rem;
  color: #64748b;
  word-break: break-all;
  text-align: center;
}

.imagen-grande-cerrar {
  position: absolute;
  top: -0.9rem;
  right: -0.9rem;
  width: 2.2rem;
  height: 2.2rem;
  border: 0;
  border-radius: 50%;
  background: #0f172a;
  color: #fff;
  font-size: 1.4rem;
  line-height: 1;
  cursor: pointer;
}
</style>