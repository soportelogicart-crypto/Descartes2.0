<script setup lang="ts">
import { traducir } from '@/i18n/traducir'
import { computed, ref } from 'vue'
import * as pdfjsLib from 'pdfjs-dist'
import pdfWorkerUrl from 'pdfjs-dist/build/pdf.worker.min.mjs?url'
import { extractApiError } from '@/composables/extractApiError'
import {
  aplicarLoteRecuento,
  interpretarHojaRecuento,
  type InventarioEstado,
  type InventarioOcrLinea,
} from '@/api/inventario'

pdfjsLib.GlobalWorkerOptions.workerSrc = pdfWorkerUrl

const props = defineProps<{
  empresa: string
  almacen: number
}>()

const emit = defineEmits<{
  (e: 'cerrar'): void
  (e: 'aplicado', estado: InventarioEstado): void
}>()

type PaginaPreview = {
  id: string
  nombre: string
  dataUrl: string
}

type FilaRevision = {
  incluir: boolean
  pagina: number
  articulo: string
  descripcion: string
  existe: boolean
  contadoActual: number | null
  cantidadTexto: string
  confianza: 'alta' | 'media' | 'baja'
  nota: string
}

const paginas = ref<PaginaPreview[]>([])
const preparando = ref(false)
const interpretando = ref(false)
const aplicando = ref(false)
const error = ref<string | null>(null)
const aviso = ref<string | null>(null)
const filas = ref<FilaRevision[]>([])
const modo = ref<'fijar' | 'sumar'>('fijar')

const MAX_LADO = 2000

const filasSeleccionadas = computed(() =>
  filas.value.filter((f) => f.incluir && f.articulo.trim() !== '' && parseCantidad(f.cantidadTexto) !== null)
)

const dudas = computed(() =>
  filas.value.filter((f) => f.incluir && (!f.existe || f.confianza !== 'alta' || parseCantidad(f.cantidadTexto) === null)).length
)

function parseCantidad(texto: string): number | null {
  const limpio = texto.replace(',', '.').trim()
  if (limpio === '') return null
  const n = Number(limpio)
  if (!Number.isFinite(n) || n < 0) return null
  return Math.round(n * 10000) / 10000
}

async function imagenAJpeg(file: File): Promise<string> {
  const url = URL.createObjectURL(file)
  try {
    const img = await new Promise<HTMLImageElement>((resolve, reject) => {
      const el = new Image()
      el.onload = () => resolve(el)
      el.onerror = () => reject(new Error(traducir('No se pudo leer la imagen {fichero}', { fichero: file.name })))
      el.src = url
    })
    const escala = Math.min(1, MAX_LADO / Math.max(img.width, img.height, 1))
    const w = Math.max(1, Math.round(img.width * escala))
    const h = Math.max(1, Math.round(img.height * escala))
    const canvas = document.createElement('canvas')
    canvas.width = w
    canvas.height = h
    const ctx = canvas.getContext('2d')
    if (!ctx) throw new Error(traducir('No se pudo preparar el lienzo de imagen'))
    ctx.drawImage(img, 0, 0, w, h)
    return canvas.toDataURL('image/jpeg', 0.88)
  } finally {
    URL.revokeObjectURL(url)
  }
}

async function pdfAPaginasJpeg(file: File): Promise<PaginaPreview[]> {
  const buffer = await file.arrayBuffer()
  const pdf = await pdfjsLib.getDocument({ data: buffer }).promise
  const out: PaginaPreview[] = []
  for (let num = 1; num <= pdf.numPages; num++) {
    const page = await pdf.getPage(num)
    const base = page.getViewport({ scale: 1 })
    const escala = Math.min(2.2, MAX_LADO / Math.max(base.width, base.height, 1))
    const viewport = page.getViewport({ scale: escala })
    const canvas = document.createElement('canvas')
    canvas.width = Math.round(viewport.width)
    canvas.height = Math.round(viewport.height)
    const ctx = canvas.getContext('2d')
    if (!ctx) continue
    await page.render({ canvasContext: ctx, viewport, canvas }).promise
    out.push({
      id: `${file.name}-${num}-${Date.now()}-${Math.random()}`,
      nombre: traducir('{fichero} (pág. {num})', { fichero: file.name, num }),
      dataUrl: canvas.toDataURL('image/jpeg', 0.88),
    })
  }
  return out
}

async function onSeleccionarArchivos(ev: Event) {
  const input = ev.target as HTMLInputElement
  const archivos = Array.from(input.files ?? [])
  input.value = ''
  if (!archivos.length) return
  preparando.value = true
  error.value = null
  aviso.value = null
  try {
    for (const file of archivos) {
      if (file.type === 'application/pdf' || file.name.toLowerCase().endsWith('.pdf')) {
        const nuevas = await pdfAPaginasJpeg(file)
        paginas.value.push(...nuevas)
      } else if (file.type.startsWith('image/')) {
        const dataUrl = await imagenAJpeg(file)
        paginas.value.push({
          id: `${file.name}-${Date.now()}-${Math.random()}`,
          nombre: file.name,
          dataUrl,
        })
      }
    }
    if (paginas.value.length > 20) {
      paginas.value = paginas.value.slice(0, 20)
      aviso.value = traducir('Se admiten como máximo 20 páginas por interpretación; se han mantenido las 20 primeras.')
    }
  } catch (e) {
    error.value = extractApiError(e, traducir('No se pudieron preparar los archivos'))
  } finally {
    preparando.value = false
  }
}

function quitarPagina(id: string) {
  paginas.value = paginas.value.filter((p) => p.id !== id)
}

function mapearLineas(lineas: InventarioOcrLinea[]): FilaRevision[] {
  return lineas.map((l) => ({
    incluir: l.existe && l.cantidad !== null,
    pagina: l.pagina,
    articulo: l.articulo,
    descripcion: l.descripcionCatalogo || l.descripcionLeida,
    existe: l.existe,
    contadoActual: l.contadoActual,
    cantidadTexto: l.cantidad !== null ? String(l.cantidad).replace('.', ',') : '',
    confianza: l.confianza,
    nota: l.nota,
  }))
}

async function interpretar() {
  if (!paginas.value.length) return
  interpretando.value = true
  error.value = null
  aviso.value = null
  try {
    const res = await interpretarHojaRecuento(
      props.empresa,
      props.almacen,
      paginas.value.map((p) => p.dataUrl)
    )
    filas.value = mapearLineas(res.lineas)
    if (!filas.value.length) {
      aviso.value = traducir('No se detectaron cantidades escritas a mano en las páginas enviadas.')
    }
  } catch (e) {
    error.value = extractApiError(e, traducir('No se pudo interpretar la hoja de inventario'))
  } finally {
    interpretando.value = false
  }
}

async function aplicar() {
  const lote = filasSeleccionadas.value.map((f) => ({
    articulo: f.articulo.trim(),
    cantidad: parseCantidad(f.cantidadTexto)!,
  }))
  if (!lote.length) {
    error.value = traducir('Marque al menos una fila válida para aplicar al recuento.')
    return
  }
  aplicando.value = true
  error.value = null
  try {
    const estado = await aplicarLoteRecuento(props.empresa, props.almacen, modo.value, lote)
    emit('aplicado', estado)
  } catch (e) {
    error.value = extractApiError(e, traducir('No se pudieron aplicar las cantidades al recuento'))
  } finally {
    aplicando.value = false
  }
}
</script>

<template>
  <div class="ocr-fondo" @click.self="!interpretando && !aplicando && emit('cerrar')">
    <div class="ocr-modal" role="dialog" aria-modal="true" :aria-label="traducir('Leer hoja de inventario')">
      <header class="ocr-cabecera">
        <div>
          <h3>{{ traducir('Leer hoja de inventario (foto / PDF)') }}</h3>
          <p class="ocr-sub">
            {{ traducir('Suba una o varias fotos o un PDF escaneado de la hoja de recuento rellenada a mano.') }}
          </p>
        </div>
        <button
          type="button"
          class="btn-cerrar"
          :disabled="interpretando || aplicando"
          @click="emit('cerrar')"
        >
          {{ traducir('Cerrar') }}
        </button>
      </header>

      <div class="ocr-cuerpo">
        <div class="ocr-carga">
          <label class="btn-subir">
            <span>{{ traducir('Seleccionar fotos o PDF') }}</span>
            <input
              type="file"
              accept="image/*,.pdf,application/pdf"
              multiple
              :disabled="preparando || interpretando || aplicando"
              @change="onSeleccionarArchivos"
            />
          </label>
          <label class="btn-subir">
            <span>{{ traducir('Hacer foto con cámara') }}</span>
            <input
              type="file"
              accept="image/*"
              capture="environment"
              :disabled="preparando || interpretando || aplicando"
              @change="onSeleccionarArchivos"
            />
          </label>
          <button
            type="button"
            class="btn-principal"
            :disabled="!paginas.length || preparando || interpretando || aplicando"
            @click="interpretar"
          >
            {{ interpretando ? traducir('Interpretando con IA…')  : traducir('Interpretar ({n} pág.)', { n: paginas.length }) }}
          </button>
        </div>

        <p v-if="preparando" class="ocr-info">{{ traducir('Preparando imágenes…') }}</p>
        <p v-if="error" class="ocr-error">{{ error }}</p>
        <p v-else-if="aviso" class="ocr-aviso">{{ aviso }}</p>

        <div v-if="paginas.length" class="ocr-miniaturas">
          <div v-for="p in paginas" :key="p.id" class="ocr-miniatura">
            <img :src="p.dataUrl" :alt="p.nombre" />
            <span class="ocr-miniatura-nombre" :title="p.nombre">{{ p.nombre }}</span>
            <button
              type="button"
              class="ocr-miniatura-quitar"
              :disabled="interpretando || aplicando"
              @click="quitarPagina(p.id)"
            >
              ×
            </button>
          </div>
        </div>

        <section v-if="filas.length" class="ocr-revision">
          <div class="ocr-revision-barra">
            <span>
              {{ filas.length }} {{ traducir('filas detectadas ·') }} {{ filasSeleccionadas.length }} {{ traducir('listas para aplicar') }}
              <template v-if="dudas > 0"> · <strong>{{ dudas }} {{ traducir('para revisar') }}</strong></template>
            </span>
            <label class="ocr-modo">
              <span>{{ traducir('Al aplicar:') }}</span>
              <select v-model="modo" :disabled="aplicando">
                <option value="fijar">{{ traducir('Fijar cantidad contada') }}</option>
                <option value="sumar">{{ traducir('Sumar a lo ya contado') }}</option>
              </select>
            </label>
          </div>

          <div class="ocr-tabla-wrap">
            <table class="ocr-tabla">
              <thead>
                <tr>
                  <th></th>
                  <th>{{ traducir('Pág.') }}</th>
                  <th>{{ traducir('Código') }}</th>
                  <th>{{ traducir('Descripción') }}</th>
                  <th class="num">{{ traducir('Contado actual') }}</th>
                  <th class="num">{{ traducir('Cantidad leída') }}</th>
                  <th>{{ traducir('Confianza') }}</th>
                  <th>{{ traducir('Nota') }}</th>
                </tr>
              </thead>
              <tbody>
                <tr
                  v-for="(f, i) in filas"
                  :key="i"
                  :class="{
                    'fila-error': !f.existe || parseCantidad(f.cantidadTexto) === null,
                    'fila-duda': f.existe && f.confianza !== 'alta',
                  }"
                >
                  <td><input v-model="f.incluir" type="checkbox" :disabled="aplicando" /></td>
                  <td>{{ f.pagina }}</td>
                  <td>
                    <input v-model="f.articulo" type="text" class="inp-cod" :disabled="aplicando" />
                    <span v-if="!f.existe" class="tag-no">{{ traducir('No encontrado') }}</span>
                  </td>
                  <td>{{ f.descripcion }}</td>
                  <td class="num">{{ f.contadoActual === null ? '—' : f.contadoActual }}</td>
                  <td class="num">
                    <input
                      v-model="f.cantidadTexto"
                      type="text"
                      inputmode="decimal"
                      class="inp-cant"
                      :disabled="aplicando"
                    />
                  </td>
                  <td>
                    <span class="tag-conf" :class="`conf-${f.confianza}`">{{ f.confianza }}</span>
                  </td>
                  <td>{{ f.nota }}</td>
                </tr>
              </tbody>
            </table>
          </div>
        </section>
      </div>

      <footer class="ocr-pie">
        <button type="button" class="btn-cerrar" :disabled="interpretando || aplicando" @click="emit('cerrar')">
          {{ traducir('Cancelar') }}
        </button>
        <button
          type="button"
          class="btn-principal"
          :disabled="!filasSeleccionadas.length || interpretando || aplicando"
          @click="aplicar"
        >
          {{ aplicando ? traducir('Aplicando…') : traducir('Aplicar al recuento ({n})', { n: filasSeleccionadas.length }) }}
        </button>
      </footer>
    </div>
  </div>
</template>

<style scoped>
.ocr-fondo {
  position: fixed;
  inset: 0;
  z-index: 90;
  background: rgba(15, 23, 42, 0.55);
  display: flex;
  align-items: center;
  justify-content: center;
  padding: 1rem;
}

.ocr-modal {
  width: min(980px, 100%);
  max-height: 90vh;
  background: #fff;
  border-radius: 10px;
  box-shadow: 0 20px 50px rgba(0, 0, 0, 0.35);
  display: flex;
  flex-direction: column;
  overflow: hidden;
}

.ocr-cabecera,
.ocr-pie {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 0.75rem;
  padding: 0.85rem 1rem;
  border-bottom: 1px solid #e2e8f0;
}

.ocr-pie {
  border-bottom: none;
  border-top: 1px solid #e2e8f0;
  justify-content: flex-end;
}

.ocr-cabecera h3 {
  margin: 0;
  font-size: 1rem;
}

.ocr-sub {
  margin: 0.15rem 0 0;
  font-size: 0.8rem;
  color: #475569;
}

.ocr-cuerpo {
  padding: 0.9rem 1rem;
  overflow: auto;
  display: flex;
  flex-direction: column;
  gap: 0.75rem;
}

.ocr-carga {
  display: flex;
  flex-wrap: wrap;
  gap: 0.5rem;
  align-items: center;
}

.btn-subir,
.btn-cerrar,
.btn-principal {
  display: inline-flex;
  align-items: center;
  gap: 0.35rem;
  padding: 0.42rem 0.75rem;
  border-radius: 6px;
  border: 1px solid #94a3b8;
  background: #f8fafc;
  color: #0f172a;
  font: inherit;
  font-size: 0.84rem;
  cursor: pointer;
}

.btn-subir input {
  display: none;
}

.btn-principal {
  background: #0f766e;
  border-color: #0f766e;
  color: #fff;
  font-weight: 600;
}

.btn-principal:disabled,
.btn-cerrar:disabled {
  opacity: 0.55;
  cursor: not-allowed;
}

.ocr-info {
  margin: 0;
  font-size: 0.83rem;
  color: #334155;
}

.ocr-error {
  margin: 0;
  font-size: 0.84rem;
  color: #b91c1c;
}

.ocr-aviso {
  margin: 0;
  font-size: 0.84rem;
  color: #92400e;
}

.ocr-miniaturas {
  display: flex;
  gap: 0.55rem;
  overflow-x: auto;
  padding-bottom: 0.25rem;
}

.ocr-miniatura {
  position: relative;
  width: 96px;
  flex-shrink: 0;
  border: 1px solid #cbd5e1;
  border-radius: 6px;
  padding: 0.25rem;
  background: #f8fafc;
  display: flex;
  flex-direction: column;
  gap: 0.2rem;
}

.ocr-miniatura img {
  width: 100%;
  height: 92px;
  object-fit: cover;
  border-radius: 4px;
}

.ocr-miniatura-nombre {
  font-size: 0.7rem;
  color: #334155;
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.ocr-miniatura-quitar {
  position: absolute;
  top: 2px;
  right: 2px;
  width: 20px;
  height: 20px;
  border-radius: 50%;
  border: none;
  background: rgba(15, 23, 42, 0.75);
  color: #fff;
  cursor: pointer;
  line-height: 1;
}

.ocr-revision-barra {
  display: flex;
  flex-wrap: wrap;
  justify-content: space-between;
  align-items: center;
  gap: 0.5rem;
  font-size: 0.82rem;
  margin-bottom: 0.45rem;
}

.ocr-modo {
  display: inline-flex;
  align-items: center;
  gap: 0.35rem;
}

.ocr-tabla-wrap {
  max-height: 45vh;
  overflow: auto;
  border: 1px solid #cbd5e1;
  border-radius: 6px;
}

.ocr-tabla {
  width: 100%;
  border-collapse: collapse;
  font-size: 0.82rem;
}

.ocr-tabla th,
.ocr-tabla td {
  padding: 0.35rem 0.45rem;
  border-bottom: 1px solid #e2e8f0;
  text-align: left;
}

.ocr-tabla th {
  position: sticky;
  top: 0;
  background: #f1f5f9;
}

.ocr-tabla .num {
  text-align: right;
}

.fila-duda td {
  background: #fef9c3;
}

.fila-error td {
  background: #fee2e2;
}

.inp-cod {
  width: 6.5rem;
  padding: 0.15rem 0.3rem;
  border: 1px solid #94a3b8;
  border-radius: 4px;
  font: inherit;
}

.inp-cant {
  width: 5.5rem;
  padding: 0.15rem 0.3rem;
  border: 1px solid #94a3b8;
  border-radius: 4px;
  text-align: right;
  font: inherit;
}

.tag-no {
  display: inline-block;
  margin-left: 0.25rem;
  font-size: 0.7rem;
  color: #b91c1c;
  font-weight: 600;
}

.tag-conf {
  display: inline-block;
  padding: 0.1rem 0.35rem;
  border-radius: 999px;
  font-size: 0.72rem;
  font-weight: 600;
}

.conf-alta {
  background: #dcfce7;
  color: #166534;
}

.conf-media {
  background: #fef3c7;
  color: #92400e;
}

.conf-baja {
  background: #fee2e2;
  color: #991b1b;
}
</style>
