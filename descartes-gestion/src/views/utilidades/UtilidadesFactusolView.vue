<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import {
  descargarFactusolVentas,
  lotesFactusolVentas,
  resumenFactusolVentas,
  type FactusolLote,
  type FactusolResumen,
  type FactusolVentasParams,
} from '@/api/utilidades'
import { extractApiError } from '@/composables/extractApiError'

const desde = ref('')
const hasta = ref('')
/** Por defecto solo las ventas que todavía no se han exportado. */
const modo = ref<'nuevas' | 'todas'>('nuevas')

const resumen = ref<FactusolResumen | null>(null)
const lotes = ref<FactusolLote[]>([])
const cargando = ref(false)
const exportando = ref(false)
const error = ref('')
const aviso = ref('')

const periodoInvalido = computed(() => !!desde.value && !!hasta.value && desde.value > hasta.value)

function euros(n: number): string {
  return n.toLocaleString('es-ES', { minimumFractionDigits: 2, maximumFractionDigits: 2 }) + ' €'
}

function periodoDeLote(l: FactusolLote): string {
  if (!l.desde && !l.hasta) return 'Todas las fechas'
  return `${l.desde ?? '…'} a ${l.hasta ?? '…'}`
}

function tipoDeLote(l: FactusolLote): string {
  if (l.modo === 'regenerar') return `Regenerado del lote ${l.loteOrigen ?? '?'}`
  if (l.modo === 'todas') return 'Todas las ventas'
  return 'Ventas nuevas'
}

async function cargar() {
  error.value = ''
  cargando.value = true
  try {
    const [r, l] = await Promise.all([
      resumenFactusolVentas(desde.value || undefined, hasta.value || undefined),
      lotesFactusolVentas(),
    ])
    resumen.value = r
    lotes.value = l
  } catch (e) {
    error.value = extractApiError(e, 'No se pudo cargar el resumen')
  } finally {
    cargando.value = false
  }
}

function descargarBlob(blob: Blob, nombre: string) {
  const url = URL.createObjectURL(blob)
  const a = document.createElement('a')
  a.href = url
  a.download = nombre
  a.rel = 'noopener'
  document.body.appendChild(a)
  a.click()
  a.remove()
  window.setTimeout(() => URL.revokeObjectURL(url), 2000)
}

async function generar(params: FactusolVentasParams) {
  error.value = ''
  aviso.value = ''
  exportando.value = true
  try {
    const { blob, nombre } = await descargarFactusolVentas(params)
    descargarBlob(blob, nombre)
    aviso.value =
      params.modo === 'lote'
        ? `Generado ${nombre} con las mismas ventas del lote. No cambia el estado de las ventas.`
        : `Generado ${nombre}. Las ventas incluidas quedan marcadas como exportadas.`
    await cargar()
  } catch (e) {
    error.value = extractApiError(e, 'No se pudo generar el fichero')
  } finally {
    exportando.value = false
  }
}

function exportar() {
  if (periodoInvalido.value) {
    error.value = 'La fecha inicial es posterior a la final.'
    return
  }
  void generar({
    modo: modo.value,
    desde: desde.value || undefined,
    hasta: hasta.value || undefined,
  })
}

function regenerar(l: FactusolLote) {
  void generar({ modo: 'lote', lote: l.lote })
}

onMounted(() => void cargar())
</script>

<template>
  <section class="fac">
    <h2>Ventas para Factusol</h2>
    <p class="intro">
      Exporta las ventas en un ZIP con <strong>FAC.xlsx</strong> (cabeceras de documento) y
      <strong>LFA.xlsx</strong> (líneas), con el formato de importación de Factusol. Cada exportación queda
      registrada: por defecto solo salen las ventas que todavía no se han exportado.
    </p>
    <p class="intro">
      Para importar en Factusol: descomprima el ZIP en una carpeta; en <em>Utilidades › Importaciones › Ficheros
      .XLSX</em> indique esa carpeta, <strong>Fila inicial 2</strong> y active <em>Comprobar la estructura</em>.
      Los clientes se envían con el código 1.
    </p>

    <div class="bloque">
      <h3>Periodo y estado</h3>
      <div class="fila">
        <label>
          Desde
          <input v-model="desde" type="date" :disabled="cargando || exportando" />
        </label>
        <label>
          Hasta
          <input v-model="hasta" type="date" :disabled="cargando || exportando" />
        </label>
        <button type="button" class="btn" :disabled="cargando || exportando" @click="cargar">
          {{ cargando ? 'Actualizando…' : 'Actualizar' }}
        </button>
      </div>
      <p v-if="periodoInvalido" class="msg error" role="alert">La fecha inicial es posterior a la final.</p>

      <div v-if="resumen" class="tarjetas">
        <div class="tarjeta">
          <span>Ventas</span>
          <strong>{{ resumen.total }}</strong>
        </div>
        <div class="tarjeta ok">
          <span>Exportadas</span>
          <strong>{{ resumen.exportadas }}</strong>
        </div>
        <div class="tarjeta" :class="{ pend: resumen.pendientes > 0 }">
          <span>Pendientes</span>
          <strong>{{ resumen.pendientes }}</strong>
          <small>{{ euros(resumen.importePendiente) }}</small>
        </div>
      </div>
    </div>

    <div class="bloque">
      <h3>Exportar</h3>
      <div class="opciones" role="radiogroup" aria-label="Ventas a exportar">
        <label class="opcion">
          <input v-model="modo" type="radio" value="nuevas" :disabled="exportando" />
          <span>
            <strong>Solo ventas no exportadas</strong>
            <small>Recomendado. Las que ya salieron en un fichero anterior no se repiten.</small>
          </span>
        </label>
        <label class="opcion">
          <input v-model="modo" type="radio" value="todas" :disabled="exportando" />
          <span>
            <strong>Todas las ventas del periodo</strong>
            <small>Incluye las ya exportadas. Útil para volver a generar un fichero completo.</small>
          </span>
        </label>
      </div>
      <div class="acciones">
        <button type="button" class="btn primario" :disabled="exportando || periodoInvalido" @click="exportar">
          {{ exportando ? 'Generando…' : 'Generar ZIP' }}
        </button>
      </div>
    </div>

    <p v-if="error" class="msg error" role="alert">{{ error }}</p>
    <p v-if="aviso" class="msg ok" role="status">{{ aviso }}</p>

    <div class="bloque">
      <h3>Lotes generados</h3>
      <p v-if="!lotes.length" class="gris-txt">Todavía no se ha generado ningún fichero.</p>
      <div v-else class="tabla-wrap">
        <table class="lotes">
          <thead>
            <tr>
              <th>Lote</th>
              <th>Fecha</th>
              <th>Usuario</th>
              <th>Tipo</th>
              <th>Periodo</th>
              <th class="num">Documentos</th>
              <th class="num">Líneas</th>
              <th class="num">Importe</th>
              <th></th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="l in lotes" :key="l.lote">
              <td>{{ l.lote }}</td>
              <td>{{ l.fecha }}</td>
              <td>{{ l.usuario }}</td>
              <td>{{ tipoDeLote(l) }}</td>
              <td>{{ periodoDeLote(l) }}</td>
              <td class="num">{{ l.documentos }}</td>
              <td class="num">{{ l.lineas }}</td>
              <td class="num">{{ euros(l.importe) }}</td>
              <td>
                <button type="button" class="btn pequeno" :disabled="exportando" @click="regenerar(l)">
                  Regenerar
                </button>
              </td>
            </tr>
          </tbody>
        </table>
      </div>
      <p class="nota">
        «Regenerar» vuelve a generar el mismo fichero del lote sin cambiar el estado de las ventas.
      </p>
    </div>
  </section>
</template>

<style scoped>
.fac {
  max-width: 62rem;
}

h2 {
  margin: 0 0 0.35rem;
}

h3 {
  margin: 0 0 0.5rem;
  font-size: 1rem;
}

.intro {
  margin: 0 0 1rem;
  color: #475569;
  font-size: 0.9rem;
}

.bloque {
  margin: 0 0 1rem;
  padding: 0.85rem 1rem;
  background: #fff;
  border: 1px solid #d5dde6;
  border-radius: 8px;
}

.fila {
  display: flex;
  gap: 0.6rem;
  align-items: flex-end;
  flex-wrap: wrap;
  margin-bottom: 0.8rem;
}

.fila label {
  display: grid;
  gap: 0.2rem;
  font-size: 0.85rem;
  color: #475569;
}

.fila input {
  padding: 0.4rem 0.5rem;
  border: 1px solid #94a3b8;
  border-radius: 6px;
  font: inherit;
}

.tarjetas {
  display: flex;
  gap: 0.75rem;
  flex-wrap: wrap;
}

.tarjeta {
  min-width: 9rem;
  padding: 0.6rem 0.8rem;
  border: 1px solid #d5dde6;
  border-radius: 8px;
  background: #f8fafc;
  display: grid;
  gap: 0.15rem;
}

.tarjeta span {
  font-size: 0.8rem;
  color: #64748b;
}

.tarjeta strong {
  font-size: 1.3rem;
}

.tarjeta small {
  color: #475569;
}

.tarjeta.ok {
  border-color: #bbf7d0;
  background: #f0fdf4;
}

.tarjeta.pend {
  border-color: #fde68a;
  background: #fffbeb;
}

.opciones {
  display: grid;
  gap: 0.5rem;
  margin-bottom: 0.8rem;
}

.opcion {
  display: flex;
  gap: 0.6rem;
  align-items: flex-start;
  padding: 0.5rem 0.7rem;
  border: 1px solid #d5dde6;
  border-radius: 6px;
  cursor: pointer;
}

.opcion span {
  display: grid;
  gap: 0.15rem;
  font-size: 0.9rem;
}

.opcion small {
  color: #64748b;
}

.acciones {
  display: flex;
  gap: 0.6rem;
  flex-wrap: wrap;
}

.btn {
  padding: 0.5rem 1rem;
  border: 1px solid #94a3b8;
  border-radius: 6px;
  background: #fff;
  font: inherit;
  cursor: pointer;
}

.btn.primario {
  background: var(--tema-acento, #2563eb);
  border-color: var(--tema-acento, #2563eb);
  color: #fff;
}

.btn.pequeno {
  padding: 0.25rem 0.6rem;
  font-size: 0.85rem;
}

.btn:disabled {
  opacity: 0.5;
  cursor: not-allowed;
}

.msg {
  margin: 0 0 1rem;
  padding: 0.6rem 0.8rem;
  border-radius: 6px;
  font-size: 0.9rem;
}

.msg.error {
  background: #fef2f2;
  color: #b91c1c;
  border: 1px solid #fecaca;
}

.msg.ok {
  background: #f0fdf4;
  color: #166534;
  border: 1px solid #bbf7d0;
}

.tabla-wrap {
  overflow-x: auto;
}

.lotes {
  border-collapse: collapse;
  width: 100%;
  font-size: 0.88rem;
}

.lotes th,
.lotes td {
  padding: 0.35rem 0.6rem;
  border-bottom: 1px solid #e2e8f0;
  text-align: left;
  white-space: nowrap;
}

.lotes th.num,
.lotes td.num {
  text-align: right;
}

.gris-txt,
.nota {
  color: #64748b;
  font-size: 0.85rem;
}

.nota {
  margin: 0.6rem 0 0;
}
</style>
