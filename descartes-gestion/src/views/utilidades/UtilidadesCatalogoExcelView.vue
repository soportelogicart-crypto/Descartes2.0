<script setup lang="ts">
import { traducir } from '@/i18n/traducir'
import { computed, ref } from 'vue'
import {
  descargarCatalogoExcel,
  importarCatalogoExcel,
  type CatalogoExcelResultado,
} from '@/api/utilidades'
import { extractApiError } from '@/composables/extractApiError'
import { usePermisos } from '@/composables/usePermisos'

const { puede } = usePermisos()
const puedeImportar = computed(() => puede('articulos', 'editar'))

const exportando = ref(false)
const importando = ref(false)
const error = ref('')
const aviso = ref('')
const archivo = ref<File | null>(null)
const entrada = ref<HTMLInputElement | null>(null)
/** Informe de la última comprobación o importación. */
const informe = ref<CatalogoExcelResultado | null>(null)
/** true cuando el informe pertenece al fichero seleccionado y ya se comprobó sin errores. */
const comprobadoOk = ref(false)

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

async function exportar() {
  error.value = ''
  aviso.value = ''
  exportando.value = true
  try {
    const blob = await descargarCatalogoExcel()
    const hoy = new Date().toISOString().slice(0, 10)
    descargarBlob(blob, `catalogo-articulos-${hoy}.xlsx`)
    aviso.value = traducir('Excel generado. Edítelo y vuelva a importarlo desde esta misma pantalla.')
  } catch (e) {
    error.value = extractApiError(e, traducir('No se pudo generar el Excel'))
  } finally {
    exportando.value = false
  }
}

function elegirArchivo(ev: Event) {
  const f = (ev.target as HTMLInputElement).files?.[0] ?? null
  archivo.value = f
  informe.value = null
  comprobadoOk.value = false
  error.value = ''
  aviso.value = ''
}

function limpiarArchivo() {
  archivo.value = null
  informe.value = null
  comprobadoOk.value = false
  if (entrada.value) entrada.value.value = ''
}

async function enviar(simular: boolean) {
  if (!archivo.value) return
  error.value = ''
  aviso.value = ''
  importando.value = true
  try {
    const r = await importarCatalogoExcel(archivo.value, simular)
    informe.value = r
    if (simular) {
      comprobadoOk.value = r.errores === 0
      if (r.errores === 0) aviso.value = traducir('Comprobación correcta: no se ha guardado nada todavía.')
    } else if (r.aplicado) {
      comprobadoOk.value = false
      aviso.value = traducir('Importación terminada: los datos se han guardado.')
      limpiarArchivoSoloSeleccion()
    } else {
      comprobadoOk.value = false
    }
  } catch (e) {
    error.value = extractApiError(e, traducir('No se pudo procesar el Excel'))
    informe.value = null
    comprobadoOk.value = false
  } finally {
    importando.value = false
  }
}

/** Tras guardar se libera el fichero pero se deja visible el informe. */
function limpiarArchivoSoloSeleccion() {
  archivo.value = null
  if (entrada.value) entrada.value.value = ''
}

function aplicar() {
  if (!comprobadoOk.value || !archivo.value) return
  const ok = window.confirm(
    traducir('Se van a crear y modificar macrofamilias, familias, subfamilias y artículos con los datos del Excel. ¿Continuar?')
  )
  if (ok) void enviar(false)
}

const totales = computed(() => {
  const h = informe.value?.hojas ?? []
  return {
    creados: h.reduce((s, x) => s + x.creados, 0),
    actualizados: h.reduce((s, x) => s + x.actualizados, 0),
  }
})
</script>

<template>
  <section class="cat-excel">
    <h2>{{ traducir('Catálogo en Excel') }}</h2>
    <p class="intro">
      {{ traducir('Un único libro con una hoja por tabla:') }} <strong>{{ traducir('Macrofamilias') }}</strong>, <strong>{{ traducir('Familias') }}</strong>,
      <strong>{{ traducir('Subfamilias') }}</strong> {{ traducir('y') }} <strong>{{ traducir('Artículos') }}</strong> {{ traducir('(con todos los campos de la tabla de artículos).') }}
    </p>

    <div class="bloque">
      <h3>{{ traducir('1. Exportar') }}</h3>
      <p>{{ traducir('Genera el Excel con todos los datos actuales para consultarlo o editarlo.') }}</p>
      <button type="button" class="btn primario" :disabled="exportando" @click="exportar">
        {{ exportando ? traducir('Generando…') : traducir('Exportar a Excel') }}
      </button>
    </div>

    <div class="bloque">
      <h3>{{ traducir('2. Importar') }}</h3>
      <ul class="reglas">
        <li>{{ traducir('Se identifica cada fila por su') }} <strong>{{ traducir('código') }}</strong>{{ traducir(': si existe se modifica; si no, se crea.') }}</li>
        <li>{{ traducir('Una') }} <strong>{{ traducir('celda vacía no cambia') }}</strong> {{ traducir('el dato actual (no sirve para borrar).') }}</li>
        <li>{{ traducir('Las columnas con cabecera') }} <span class="gris">{{ traducir('gris') }}</span> {{ traducir('son informativas y se ignoran al importar.') }}</li>
        <li>{{ traducir('No cambie los nombres de las cabeceras ni de las hojas. Las hojas que quite no se tocan.') }}</li>
        <li>{{ traducir('Si hay algún error no se guarda nada. Primero se comprueba y luego se aplica.') }}</li>
        <li>{{ traducir('Fechas: AAAA-MM-DD. Sí/No: SI o NO.') }}</li>
      </ul>

      <p v-if="!puedeImportar" class="aviso-permiso">{{ traducir('No tiene permiso para modificar artículos, no puede importar.') }}</p>
      <template v-else>
        <div class="fila-archivo">
          <input ref="entrada" type="file" accept=".xlsx" :disabled="importando" @change="elegirArchivo" />
          <button v-if="archivo" type="button" class="btn" :disabled="importando" @click="limpiarArchivo">
            {{ traducir('Quitar') }}
          </button>
        </div>
        <div class="acciones">
          <button type="button" class="btn" :disabled="!archivo || importando" @click="enviar(true)">
            {{ importando ? traducir('Procesando…') : traducir('Comprobar') }}
          </button>
          <button type="button" class="btn primario" :disabled="!comprobadoOk || importando" @click="aplicar">
            {{ traducir('Aplicar importación') }}
          </button>
        </div>
      </template>
    </div>

    <p v-if="error" class="msg error" role="alert">{{ error }}</p>
    <p v-if="aviso" class="msg ok" role="status">{{ aviso }}</p>

    <div v-if="informe" class="bloque informe">
      <h3>
        {{ informe.aplicado ? traducir('Resultado de la importación') : traducir('Resultado de la comprobación') }}
        <small v-if="informe.errores === 0">— {{ totales.creados }} {{ traducir('nuevos,') }} {{ totales.actualizados }} {{ traducir('modificados') }}</small>
        <small v-else class="rojo">— {{ informe.errores }} {{ traducir('errores, no se ha guardado nada') }}</small>
      </h3>
      <table class="resumen">
        <thead>
          <tr>
            <th>{{ traducir('Hoja') }}</th>
            <th>{{ traducir('Filas') }}</th>
            <th>{{ traducir('Nuevos') }}</th>
            <th>{{ traducir('Modificados') }}</th>
            <th>{{ traducir('Errores') }}</th>
          </tr>
        </thead>
        <tbody>
          <tr v-for="h in informe.hojas" :key="h.entidad">
            <td>{{ h.hoja }}</td>
            <template v-if="h.presente">
              <td>{{ h.filas }}</td>
              <td>{{ h.creados }}</td>
              <td>{{ h.actualizados }}</td>
              <td :class="{ rojo: h.errores > 0 }">{{ h.errores }}</td>
            </template>
            <td v-else colspan="4" class="gris-txt">{{ traducir('No viene en el fichero') }}</td>
          </tr>
        </tbody>
      </table>

      <template v-for="h in informe.hojas" :key="'d' + h.entidad">
        <div v-if="h.detalle.length" class="errores">
          <h4>{{ traducir('Errores en «') }}{{ h.hoja }}»</h4>
          <ul>
            <li v-for="(d, i) in h.detalle" :key="i">
              <span v-if="d.fila">{{ traducir('Fila') }} {{ d.fila }}</span>
              <span v-if="d.codigo"> · {{ d.codigo }}</span>
              : {{ traducir(d.mensaje) }}
            </li>
          </ul>
          <p v-if="h.errores > h.detalle.length" class="gris-txt">
            {{ traducir('… y') }} {{ h.errores - h.detalle.length }} {{ traducir('errores más.') }}
          </p>
        </div>
      </template>
    </div>
  </section>
</template>

<style scoped>
.cat-excel {
  max-width: 56rem;
}

h2 {
  margin: 0 0 0.35rem;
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

.bloque h3 {
  margin: 0 0 0.4rem;
  font-size: 1rem;
}

.bloque p {
  margin: 0 0 0.6rem;
  font-size: 0.9rem;
}

.reglas {
  margin: 0 0 0.8rem;
  padding-left: 1.2rem;
  font-size: 0.88rem;
  line-height: 1.5;
  color: #334155;
}

.gris {
  display: inline-block;
  padding: 0 0.4rem;
  background: #cbd5e1;
  border-radius: 3px;
}

.fila-archivo {
  display: flex;
  gap: 0.6rem;
  align-items: center;
  flex-wrap: wrap;
  margin-bottom: 0.6rem;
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

.aviso-permiso {
  color: #92400e;
}

.resumen {
  border-collapse: collapse;
  width: 100%;
  font-size: 0.88rem;
}

.resumen th,
.resumen td {
  padding: 0.35rem 0.6rem;
  border-bottom: 1px solid #e2e8f0;
  text-align: right;
}

.resumen th:first-child,
.resumen td:first-child {
  text-align: left;
}

.rojo {
  color: #b91c1c;
  font-weight: 600;
}

.gris-txt {
  color: #64748b;
  text-align: left !important;
}

.errores {
  margin-top: 0.8rem;
}

.errores h4 {
  margin: 0 0 0.3rem;
  font-size: 0.92rem;
}

.errores ul {
  margin: 0;
  padding-left: 1.2rem;
  max-height: 16rem;
  overflow: auto;
  font-size: 0.85rem;
  line-height: 1.45;
  color: #b91c1c;
}
</style>
