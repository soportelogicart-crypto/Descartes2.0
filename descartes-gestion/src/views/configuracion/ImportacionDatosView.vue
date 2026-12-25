<script setup lang="ts">
import { traducir } from '@/i18n/traducir'
import { computed, onMounted, ref } from 'vue'
import { RouterLink } from 'vue-router'
import {
  importarLote,
  obtenerDefinicionImportacion,
  type ImportacionContexto,
  type ImportacionDefinicion,
  type ImportacionEntidad,
  type ImportacionFila,
  type ImportacionHoja,
  type ImportacionMensaje,
} from '@/api/importacion'
import { extractApiError } from '@/composables/extractApiError'
import { usePermisos } from '@/composables/usePermisos'
import { usePuestoContextoStore } from '@/stores/puestoContexto'
import { descargarCsv } from '@/utils/csvExcel'
import {
  descargarBlob,
  generarPlantillaXlsx,
  leerFilasTabla,
  type TipoPlantilla,
  leerLibroXlsx,
  lineasInformeErrores,
  normalizarCodigo,
  type HojaLeida,
  type LecturaLibro,
} from '@/utils/importacionExcel'
import type { LibroXlsxLector } from '@/utils/xlsxHojas'

/** Filas por petición: evita pasar del tiempo máximo de PHP en el hosting. */
const TAMANO_LOTE = 200
/** Tablas completas (ventas, stock...): son muchas filas y la API las inserta de golpe sin validar referencias. */
const TAMANO_LOTE_TABLA = 500
/** Errores que se muestran en pantalla (el informe descargable los trae todos). */
const MAX_ERRORES_VISIBLES = 300

interface Resumen {
  hoja: string
  entidad: ImportacionEntidad
  total: number
  creadas: number
  omitidas: number
  errores: number
}

type Fase = 'inicio' | 'leido' | 'simulado' | 'importado'

const { puede } = usePermisos()
const puestoContexto = usePuestoContextoStore()

const definicion = ref<ImportacionDefinicion | null>(null)
const cargando = ref(true)
const error = ref('')
const archivo = ref<File | null>(null)
const lectura = ref<LecturaLibro | null>(null)
const fase = ref<Fase>('inicio')
const trabajando = ref(false)
const progreso = ref('')
const resumenes = ref<Resumen[]>([])
const errores = ref<ImportacionMensaje[]>([])
const avisos = ref<ImportacionMensaje[]>([])
const descargandoPlantilla = ref<TipoPlantilla | null>(null)

onMounted(async () => {
  try {
    definicion.value = await obtenerDefinicionImportacion()
  } catch (e) {
    error.value = extractApiError(e, traducir('No se pudo cargar la definición de la importación'))
  } finally {
    cargando.value = false
  }
})

const hojasConDatos = computed<HojaLeida[]>(() => lectura.value?.hojas.filter((h) => h.filas.length > 0) ?? [])
const tablasDelArchivo = computed(() => lectura.value?.tablas ?? [])
const hayDatos = computed(() => hojasConDatos.value.length > 0 || tablasDelArchivo.value.length > 0)
const totalFilas = computed(() => hojasConDatos.value.reduce((n, h) => n + h.filas.length, 0))
const hayErrores = computed(() => errores.value.length > 0)
const erroresVisibles = computed(() => errores.value.slice(0, MAX_ERRORES_VISIBLES))
const sinPermiso = computed(() =>
  [...hojasConDatos.value, ...tablasDelArchivo.value].filter((h) => !puedeImportar(h.entidad)).map((h) => h.hoja)
)
const hayContadores = computed(() => resumenes.value.some((r) => r.entidad === 'contadores'))
const hayTeclados = computed(() => resumenes.value.some((r) => r.entidad === 'teclados-tpv'))

function definicionDe(entidad: ImportacionEntidad): ImportacionHoja | undefined {
  return definicion.value?.hojas.find((h) => h.entidad === entidad)
}

/** El permiso lo marca la API por hoja: crear en el módulo de la entidad (los contadores editan tiendas). */
function puedeImportar(entidad: ImportacionEntidad): boolean {
  const def = definicionDe(entidad)
  return def ? puede(def.modulo, def.permiso) : false
}

function reiniciarResultados() {
  resumenes.value = []
  errores.value = []
  avisos.value = []
  progreso.value = ''
}

async function descargarPlantilla(tipo: TipoPlantilla) {
  if (!definicion.value) return
  error.value = ''
  descargandoPlantilla.value = tipo
  try {
    const blob = await generarPlantillaXlsx(definicion.value, tipo)
    descargarBlob(
      tipo === 'migracion' ? 'plantilla-importacion-descartes-migracion.xlsx' : 'plantilla-importacion-descartes.xlsx',
      blob
    )
  } catch (e) {
    error.value = e instanceof Error ? e.message : traducir('No se pudo generar la plantilla')
  } finally {
    descargandoPlantilla.value = null
  }
}

async function alElegirArchivo(ev: Event) {
  const input = ev.target as HTMLInputElement
  const f = input.files?.[0] ?? null
  input.value = ''
  if (!f || !definicion.value) return
  error.value = ''
  reiniciarResultados()
  lectura.value = null
  archivo.value = f
  fase.value = 'inicio'
  trabajando.value = true
  progreso.value = traducir('Leyendo el archivo…')
  try {
    lectura.value = await leerLibroXlsx(f, definicion.value)
    fase.value = 'leido'
  } catch (e) {
    archivo.value = null
    error.value =
      traducir('No se pudo leer el archivo. Compruebe que es un Excel .xlsx (no .xls ni .csv). ') +
      (e instanceof Error ? e.message : '')
  } finally {
    trabajando.value = false
    progreso.value = ''
  }
}

/** Códigos y campos únicos repetidos dentro del archivo: se rechazan las repeticiones. */
function separarRepetidas(
  hoja: HojaLeida,
  def: ImportacionHoja
): { enviar: ImportacionFila[]; rechazadas: ImportacionMensaje[] } {
  const enviar: ImportacionFila[] = []
  const rechazadas: ImportacionMensaje[] = []
  const codigos = new Map<string, number>()
  const unicos = new Map<string, Map<string, number>>()
  for (const campo of def.unicos) unicos.set(campo, new Map())

  for (const f of hoja.filas) {
    let rechazo: ImportacionMensaje | null = null

    const codigo = String(f.datos[def.claveCodigo] ?? '').trim()
    // Hojas con clave compuesta (p. ej. teclado + nivel + posición): el código se repite a propósito.
    const compuesta = def.clavesCompuestas
      ? def.clavesCompuestas.map((c) => normalizarCodigo(String(f.datos[c] ?? '').trim())).join('|')
      : null
    if (compuesta !== null) {
      const previa = codigos.get(compuesta)
      if (previa !== undefined) {
        rechazo = {
          hoja: def.hoja,
          fila: f.fila,
          campo: def.claveCodigo,
          mensaje: traducir('Esta combinación ya aparece en la fila {previa}', { previa }),
        }
      }
    } else if (codigo !== '') {
      const k = normalizarCodigo(codigo)
      const previa = codigos.get(k)
      if (previa !== undefined) {
        rechazo = {
          hoja: def.hoja,
          fila: f.fila,
          campo: def.claveCodigo,
          mensaje: traducir('Código repetido en el archivo (ya aparece en la fila {previa})', { previa }),
        }
      }
    }
    if (!rechazo) {
      for (const campo of def.unicos) {
        const valor = String(f.datos[campo] ?? '').trim().toLowerCase()
        if (valor === '') continue
        const previa = unicos.get(campo)?.get(valor)
        if (previa !== undefined) {
          const cab = def.columnas.find((c) => c.clave === campo)?.cabecera ?? campo
          rechazo = {
            hoja: def.hoja,
            fila: f.fila,
            campo,
            mensaje: traducir('{cabecera} repetido en el archivo (ya aparece en la fila {previa})', { cabecera: cab, previa }),
          }
          break
        }
      }
    }

    if (rechazo) {
      rechazadas.push(rechazo)
      continue
    }
    if (compuesta !== null) codigos.set(compuesta, f.fila)
    else if (codigo !== '') codigos.set(normalizarCodigo(codigo), f.fila)
    for (const campo of def.unicos) {
      const valor = String(f.datos[campo] ?? '').trim().toLowerCase()
      if (valor !== '') unicos.get(campo)?.set(valor, f.fila)
    }
    enviar.push(f)
  }

  return { enviar, rechazadas }
}

/** Códigos que crea el propio archivo: el simulacro los da por existentes para las hojas que dependen de ellos. */
function contextoDelArchivo(): ImportacionContexto {
  const filasDe = (entidad: ImportacionEntidad) =>
    lectura.value?.hojas.find((h) => h.entidad === entidad)?.filas ?? []
  const codigosDe = (entidad: ImportacionEntidad) =>
    filasDe(entidad)
      .map((f) => String(f.datos.codigo ?? '').trim())
      .filter((c) => c !== '')
  return {
    impuestos: codigosDe('impuestos'),
    'formas-pago': codigosDe('formas-pago'),
    almacenes: codigosDe('almacenes'),
    tiendas: codigosDe('tiendas'),
    trabajadores: codigosDe('trabajadores'),
    macrofamilias: codigosDe('macrofamilias'),
    familias: filasDe('familias')
      .map((f) => ({
        codigo: String(f.datos.codigo ?? '').trim(),
        macroFamiliaCodigo: String(f.datos.macroFamiliaCodigo ?? '').trim(),
      }))
      .filter((f) => f.codigo !== '' && f.macroFamiliaCodigo !== ''),
    subfamilias: codigosDe('subfamilias'),
    proveedores: codigosDe('proveedores'),
    articulos: codigosDe('articulos'),
    'teclados-tpv': filasDe('teclados-tpv')
      .map((f) => String(f.datos.teclado ?? '').trim())
      .filter((c) => c !== ''),
  }
}

async function ejecutar(simulacro: boolean) {
  if (!definicion.value || !lectura.value || trabajando.value) return
  error.value = ''
  reiniciarResultados()
  trabajando.value = true
  const contexto = contextoDelArchivo()
  const empresaCodigo = puestoContexto.empresaCodigo ?? ''

  try {
    for (const def of definicion.value.hojas) {
      const hoja = hojasConDatos.value.find((h) => h.entidad === def.entidad)
      if (!hoja) continue

      const resumen: Resumen = {
        hoja: def.hoja,
        entidad: def.entidad,
        total: hoja.filas.length,
        creadas: 0,
        omitidas: 0,
        errores: 0,
      }
      resumenes.value.push(resumen)

      if (!puedeImportar(def.entidad)) {
        errores.value.push({
          hoja: def.hoja,
          fila: 0,
          campo: '',
          mensaje: traducir('No tiene permiso para {accion} {hoja}: la hoja no se procesa', { accion: traducir(def.permiso === 'editar' ? 'modificar' : 'crear'), hoja: def.titulo.toLowerCase() }),
        })
        resumen.errores = hoja.filas.length
        continue
      }

      const { enviar, rechazadas } = separarRepetidas(hoja, def)
      errores.value.push(...rechazadas)
      resumen.errores += rechazadas.length

      for (let i = 0; i < enviar.length; i += TAMANO_LOTE) {
        const lote = enviar.slice(i, i + TAMANO_LOTE)
        progreso.value = traducir('{accion} {hoja}: {actual} de {total}', { accion: traducir(simulacro ? 'Simulando' : 'Importando'), hoja: def.hoja, actual: Math.min(i + lote.length, enviar.length), total: enviar.length })
        const r = await importarLote(def.entidad, lote, {
          simulacro,
          contexto,
          empresaCodigo,
          alReintentar: avisarReintento(def.hoja),
        })
        resumen.creadas += r.creadas
        resumen.omitidas += r.omitidas
        resumen.errores += r.errores.length
        errores.value.push(...r.errores)
        avisos.value.push(...r.avisos)
      }
    }
    await ejecutarTablas(simulacro, empresaCodigo)
    fase.value = simulacro ? 'simulado' : 'importado'
  } catch (e) {
    error.value = extractApiError(e, traducir('Se interrumpió el proceso'))
  } finally {
    trabajando.value = false
    progreso.value = ''
  }
}

/** Texto de progreso cuando el hosting corta un lote y se vuelve a enviar. */
function avisarReintento(hoja: string) {
  return (intento: number, estado: number | undefined) => {
    progreso.value = traducir('{hoja}: el servidor no respondió ({estado}), reintento {intento}…', { hoja, estado: estado ?? traducir('sin conexión'), intento })
  }
}

/**
 * Tablas completas (ventas, stock, barras...): se lee una hoja del Excel cada vez para no llenar la memoria, y se envían
 * por lotes. Las filas que ya existen (misma clave) se omiten, así que se puede repetir si se corta a medias.
 */
async function ejecutarTablas(simulacro: boolean, empresaCodigo: string) {
  const lect = lectura.value
  if (!definicion.value || !lect) return
  for (const tabla of lect.tablas) {
    const def = definicionDe(tabla.entidad)
    if (!def) continue
    const resumen: Resumen = { hoja: def.hoja, entidad: def.entidad, total: 0, creadas: 0, omitidas: 0, errores: 0 }
    resumenes.value.push(resumen)

    if (!puedeImportar(def.entidad)) {
      errores.value.push({
        hoja: def.hoja,
        fila: 0,
        campo: '',
        mensaje: traducir('No tiene permiso para {accion} {hoja}: la hoja no se procesa', { accion: traducir(def.permiso === 'editar' ? 'modificar' : 'crear'), hoja: def.titulo.toLowerCase() }),
      })
      resumen.errores = 1
      continue
    }

    let primerLote = true
    let omitida = false
    // Tabla sin clave: a partir del segundo lote no se repite un lote por error del hosting (podría duplicar filas).
    let sinClave = false
    for (const hojaExcel of tabla.hojasExcel) {
      if (omitida) break
      progreso.value = traducir('{accion} {hoja}: leyendo hoja…', { accion: traducir(simulacro ? 'Simulando' : 'Importando'), hoja: hojaExcel })
      const { columnas, filas, desconocidas } = await leerFilasTabla(lect.lector as LibroXlsxLector, hojaExcel, def)
      if (desconocidas.length > 0) {
        avisos.value.push({
          hoja: hojaExcel,
          fila: 0,
          campo: '',
          mensaje: traducir('Columnas que no existen en la base de datos (no se importan): {columnas}', { columnas: desconocidas.join(', traducir(') }),
        })
      }
      resumen.total += filas.length

      for (let i = 0; i < filas.length; i += TAMANO_LOTE_TABLA) {
        const lote = filas.slice(i, i + TAMANO_LOTE_TABLA)
        progreso.value = traducir('){accion} {hoja}: {actual} de {total}', { accion: traducir(simulacro ? 'Simulando' : 'Importando'), hoja: hojaExcel, actual: Math.min(i + lote.length, filas.length), total: filas.length })
        const r = await importarLote(def.entidad, lote, {
          simulacro,
          empresaCodigo,
          columnas,
          inicio: primerLote,
          reintentar: primerLote || !sinClave,
          alReintentar: avisarReintento(hojaExcel),
        })
        primerLote = false
        sinClave = r.sinClave === true
        resumen.creadas += r.creadas
        resumen.omitidas += r.omitidas
        resumen.errores += r.errores.length
        // En las tablas partidas en varias hojas el numero de fila solo vale dentro de su hoja: se indica cual.
        errores.value.push(...r.errores.map((e) => ({ ...e, hoja: hojaExcel })))
        avisos.value.push(...r.avisos.map((a) => ({ ...a, hoja: hojaExcel })))
        if (r.tablaOmitida) {
          omitida = true
          break
        }
      }
    }
  }
}

function descargarInforme() {
  descargarCsv('informe-importacion.csv', lineasInformeErrores(errores.value, avisos.value))
}

function vistaPrevia(h: HojaLeida): ImportacionFila[] {
  return h.filas.slice(0, 5)
}

function columnasDe(entidad: ImportacionEntidad) {
  return definicionDe(entidad)?.columnas ?? []
}

const etiquetaImportar = computed(() =>
  hayErrores.value ? traducir('Importar solo las filas correctas') : traducir('Importar')
)
</script>

<template>
  <section class="importacion">
    <RouterLink to="/configuracion" class="volver">{{ traducir('← Configuración') }}</RouterLink>
    <h2>{{ traducir('Importación de datos') }}</h2>
    <p class="intro">
      {{ traducir('Cargue impuestos, formas de pago, almacenes, tiendas, vendedores, puestos de trabajo, macrofamilias, familias, subfamilias, proveedores, artículos, teclados del TPV, clientes y los contadores de documentos desde un Excel. Un Excel de migración también puede traer tablas completas (ventas, líneas, facturas con Verifactu, stock, códigos de barras…), una fila del Excel por fila de la base de datos. Primero se hace una simulación (no guarda nada) y después la importación. Lo que ya existe no se modifica (los contadores solo suben).') }}
    </p>

    <p v-if="cargando">{{ traducir('Cargando…') }}</p>
    <template v-else-if="definicion">
      <div class="panel">
        <h3>{{ traducir('1. Descargar plantilla') }}</h3>
        <p class="nota">
          {{ traducir('Una hoja por tipo de dato y una hoja «Instrucciones». Las columnas con * son obligatorias.') }}
        </p>
        <div class="fila">
          <button
            type="button"
            class="principal"
            :disabled="descargandoPlantilla !== null"
            @click="descargarPlantilla('nueva')"
          >
            {{ descargandoPlantilla === 'nueva' ? traducir('Generando…') : traducir('Plantilla para empresa nueva (.xlsx)') }}
          </button>
          <button
            type="button"
            :disabled="descargandoPlantilla !== null"
            @click="descargarPlantilla('migracion')"
          >
            {{ descargandoPlantilla === 'migracion' ? traducir('Generando…') : traducir('Plantilla de migración (.xlsx)') }}
          </button>
        </div>
        <p class="nota">
          <strong>{{ traducir('Empresa nueva:') }}</strong> {{ traducir('impuestos, formas de pago, almacenes, tiendas, vendedores, puestos de trabajo, macrofamilias, familias, subfamilias, proveedores, artículos, teclados TPV, clientes y contadores.') }}
          <strong>{{ traducir('Migración:') }}</strong> {{ traducir('lo mismo más las tablas completas del programa anterior (ventas, facturas con Verifactu, stock, códigos de barras…), que se rellenan con el programa de migración.') }}
        </p>
      </div>

      <div class="panel">
        <h3>{{ traducir('2. Subir el Excel rellenado') }}</h3>
        <label class="archivo">
          <input type="file" accept=".xlsx" :disabled="trabajando" @change="alElegirArchivo" />
        </label>
        <p v-if="archivo" class="nota">{{ traducir('Archivo:') }} {{ archivo.name }}</p>

        <ul v-if="lectura && lectura.avisos.length > 0" class="avisos">
          <li v-for="(a, i) in lectura.avisos" :key="i">{{ a }}</li>
        </ul>

        <template v-if="lectura">
          <p v-if="!hayDatos" class="aviso">
            {{ traducir('El archivo no tiene filas para importar.') }}
          </p>
          <template v-else>
            <p v-if="hojasConDatos.length > 0" class="ok">
              {{ totalFilas }} {{ traducir('filas leídas en') }} {{ hojasConDatos.length }} {{ traducir('hoja(s).') }}
            </p>
            <p v-if="tablasDelArchivo.length > 0" class="ok">
              {{ tablasDelArchivo.length }} {{ traducir('tabla(s) completas (ventas, stock, códigos de barras…) en') }}
              {{ tablasDelArchivo.reduce((n, t) => n + t.hojasExcel.length, 0) }} {{ traducir('hoja(s): se leen y envían por trozos al simular e importar, así que puede tardar varios minutos.') }}
            </p>
            <p v-if="sinPermiso.length > 0" class="aviso">
              {{ traducir('Sin permiso para crear en:') }} {{ sinPermiso.join(', ') }}{{ traducir('. Esas hojas no se procesarán.') }}
            </p>
            <details v-for="h in hojasConDatos" :key="h.entidad" class="previa">
              <summary>{{ h.hoja }} — {{ h.filas.length }} {{ traducir('filas (vista previa de las 5 primeras)') }}</summary>
              <div class="tabla-wrap">
                <table>
                  <thead>
                    <tr>
                      <th>{{ traducir('Fila') }}</th>
                      <th v-for="c in columnasDe(h.entidad)" :key="c.clave">{{ c.cabecera }}</th>
                    </tr>
                  </thead>
                  <tbody>
                    <tr v-for="f in vistaPrevia(h)" :key="f.fila">
                      <td>{{ f.fila }}</td>
                      <td v-for="c in columnasDe(h.entidad)" :key="c.clave">{{ f.datos[c.clave] ?? '' }}</td>
                    </tr>
                  </tbody>
                </table>
              </div>
            </details>
          </template>
        </template>
      </div>

      <div v-if="hayDatos" class="panel">
        <h3>{{ traducir('3. Simular e importar') }}</h3>
        <div class="fila">
          <button type="button" :disabled="trabajando" @click="ejecutar(true)">{{ traducir('Simular (no guarda)') }}</button>
          <button
            type="button"
            class="principal"
            :disabled="trabajando || fase !== 'simulado'"
            :title="fase !== 'simulado' ? traducir('Primero haga la simulación') : ''"
            @click="ejecutar(false)"
          >
            {{ etiquetaImportar }}
          </button>
        </div>
        <p v-if="progreso" class="nota">{{ progreso }}</p>
        <p v-if="fase === 'simulado' && hayErrores" class="aviso">
          {{ traducir('La simulación ha encontrado errores. Puede corregir el Excel y volver a subirlo, o importar solo las filas correctas.') }}
        </p>
        <p v-if="fase === 'simulado' && !hayErrores" class="ok">
          {{ traducir('Simulación correcta: no se ha guardado nada. Ya puede importar.') }}
        </p>
        <p v-if="fase === 'importado'" class="ok">{{ traducir('Importación terminada.') }}</p>
      </div>

      <div v-if="resumenes.length > 0" class="panel">
        <h3>{{ fase === 'importado' ? traducir('Resultado de la importación') : traducir('Resultado de la simulación') }}</h3>
        <table class="resumen">
          <thead>
            <tr>
              <th>{{ traducir('Hoja') }}</th>
              <th>{{ traducir('Filas') }}</th>
              <th>{{ fase === 'importado' ? traducir('Creadas') : traducir('Se crearían') }}</th>
              <th>{{ traducir('Omitidas (ya existen)') }}</th>
              <th>{{ traducir('Con error') }}</th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="r in resumenes" :key="r.entidad">
              <td>{{ r.hoja }}</td>
              <td>{{ r.total }}</td>
              <td>{{ r.creadas }}</td>
              <td>{{ r.omitidas }}</td>
              <td :class="{ malo: r.errores > 0 }">{{ r.errores }}</td>
            </tr>
          </tbody>
        </table>
        <p v-if="hayContadores" class="nota">
          {{ traducir('En «Contadores», «') }}{{ fase === 'importado' ? traducir('Creadas') : traducir('Se crearían') }}{{ traducir('» son las tiendas cuyo contador se actualiza y «Omitidas» las que ya estaban iguales o por encima.') }}
        </p>
        <p v-if="hayTeclados" class="nota">
          {{ traducir('En «Teclados TPV», cada fila es un botón: «') }}{{ fase === 'importado' ? traducir('Creadas') : traducir('Se crearían') }}{{ traducir('» cuenta los botones. El teclado se crea la primera vez que aparece.') }}
        </p>

        <template v-if="errores.length > 0 || avisos.length > 0">
          <div class="fila informe">
            <button type="button" @click="descargarInforme">{{ traducir('Descargar informe (CSV)') }}</button>
          </div>
          <div v-if="errores.length > 0" class="tabla-wrap">
            <table class="errores">
              <thead>
                <tr>
                  <th>{{ traducir('Hoja') }}</th>
                  <th>{{ traducir('Fila') }}</th>
                  <th>{{ traducir('Campo') }}</th>
                  <th>{{ traducir('Error') }}</th>
                </tr>
              </thead>
              <tbody>
                <tr v-for="(e, i) in erroresVisibles" :key="i">
                  <td>{{ e.hoja }}</td>
                  <td>{{ e.fila || '—' }}</td>
                  <td>{{ e.campo }}</td>
                  <td>{{ traducir(e.mensaje) }}</td>
                </tr>
              </tbody>
            </table>
          </div>
          <p v-if="errores.length > MAX_ERRORES_VISIBLES" class="nota">
            {{ traducir('Se muestran los primeros') }} {{ MAX_ERRORES_VISIBLES }} {{ traducir('de') }} {{ errores.length }} {{ traducir('errores. Descargue el informe para verlos todos.') }}
          </p>
        </template>
      </div>
    </template>

    <p v-if="error" class="error">{{ error }}</p>
  </section>
</template>

<style scoped>
.importacion { max-width: 64rem; }
.volver { color: #2563eb; text-decoration: none; font-size: .85rem; }
h2 { margin: .6rem 0 .25rem; }
h3 { margin: 0 0 .7rem; font-size: .95rem; color: #0f172a; }
.intro { margin: 0 0 1rem; color: #64748b; }
.panel { margin-bottom: 1rem; padding: 1rem; border: 1px solid #cbd5e1; border-radius: 10px; background: #fff; }
.fila { display: flex; flex-wrap: wrap; gap: .5rem; align-items: center; }
.informe { margin: .8rem 0 .5rem; }
button { padding: .45rem .8rem; border: 1px solid #94a3b8; border-radius: 7px; background: #fff; cursor: pointer; }
button.principal { color: #fff; border-color: #1d4ed8; background: #2563eb; }
button:disabled { opacity: .5; cursor: not-allowed; }
.nota { margin: .5rem 0; color: #64748b; font-size: .82rem; }
.aviso { margin: .5rem 0; padding: .6rem; background: #fffbeb; color: #92400e; border-radius: 7px; font-size: .85rem; }
.avisos { margin: .5rem 0; padding: .6rem 1.4rem; background: #fffbeb; color: #92400e; border-radius: 7px; font-size: .82rem; }
.error { color: #b91c1c; }
.ok { color: #047857; }
.malo { color: #b91c1c; font-weight: 600; }
.previa { margin: .4rem 0; }
.previa summary { cursor: pointer; font-size: .85rem; color: #334155; }
.tabla-wrap { overflow: auto; max-height: 22rem; margin-top: .5rem; border: 1px solid #e2e8f0; border-radius: 7px; }
table { border-collapse: collapse; width: 100%; font-size: .8rem; }
th, td { padding: .35rem .55rem; border-bottom: 1px solid #e2e8f0; text-align: left; white-space: nowrap; }
th { position: sticky; top: 0; background: #f1f5f9; }
.errores td:last-child { white-space: normal; }
.resumen { width: auto; min-width: 28rem; }
</style>
