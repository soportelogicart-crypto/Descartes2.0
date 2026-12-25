<script setup lang="ts">
import { traducir } from '@/i18n/traducir'
import { computed, nextTick, onMounted, ref } from 'vue'
import {
  actualizarRecuento,
  anotarRecuento,
  congelarRecuento,
  corregirRecuento,
  descartarRecuento,
  obtenerHojaRecuento,
  obtenerPreviaRecuento,
  obtenerRecuento,
  type FiltroCongelacion,
  type InventarioEstado,
  type InventarioHojaLinea,
  type InventarioLinea,
  type InventarioPrevia,
} from '@/api/inventario'
import { imprimirListadoHtml } from '@/composables/imprimirListadoHtml'
import InventarioCapturaHojaModal from '@/components/inventario/InventarioCapturaHojaModal.vue'
import EntidadBuscarModal, {
  type EntidadBuscarResultado,
} from '@/components/common/EntidadBuscarModal.vue'
import ToolIcon from '@/components/common/ToolIcon.vue'
import { extractApiError } from '@/composables/extractApiError'
import type { EntidadLookupId } from '@/config/entidad-lookup'
import { usePermisos } from '@/composables/usePermisos'
import { usePuestoContextoStore } from '@/stores/puestoContexto'

const puesto = usePuestoContextoStore()
const { puede } = usePermisos()

const cargando = ref(false)
const guardando = ref(false)
const error = ref<string | null>(null)
const mensaje = ref<string | null>(null)
const estado = ref<InventarioEstado | null>(null)
/** Vista previa de la actualización (lo que cambiará). Se borra con cualquier cambio del recuento. */
const previa = ref<InventarioPrevia | null>(null)
const previaCargando = ref(false)
const almacen = ref(0)
const filtros = ref<FiltroCongelacion>({
  familiaDesde: '',
  familiaHasta: '',
  subfamiliaDesde: '',
  subfamiliaHasta: '',
  agrupacionDesde: '',
  agrupacionHasta: '',
  articuloDesde: '',
  articuloHasta: '',
  proveedorDesde: '',
  proveedorHasta: '',
  excluirBajas: true,
  reservas: 'no',
})
const articulo = ref('')
const cantidad = ref('1')
const soloDiferencias = ref(false)
const articuloInput = ref<HTMLInputElement | null>(null)

const puedeCrear = computed(() => puede('inventario', 'crear'))
const puedeEditar = computed(() => puede('inventario', 'editar'))
const empresa = computed(() => String(puesto.empresaCodigo ?? '').trim())

const rangos = [
  { key: 'familia', label: 'Familia', entidad: 'familias' },
  { key: 'subfamilia', label: 'Subfamilia', entidad: 'subfamilias' },
  { key: 'agrupacion', label: 'Agrupación', entidad: 'agrupaciones' },
  { key: 'articulo', label: 'Artículo', entidad: 'articulos' },
  { key: 'proveedor', label: 'Proveedor', entidad: 'proveedores' },
] as const satisfies readonly { key: string; label: string; entidad: EntidadLookupId }[]

type RangoKey = (typeof rangos)[number]['key']

const lineasVisibles = computed(() => {
  const lineas = estado.value?.lineas ?? []
  if (!soloDiferencias.value) return lineas
  return lineas.filter((l) => Math.abs(l.diferencia) > 0.0001)
})

function uds(n: number): string {
  return n.toLocaleString('es-ES', { minimumFractionDigits: 2, maximumFractionDigits: 2 })
}

function eur(n: number): string {
  return n.toLocaleString('es-ES', { style: 'currency', currency: 'EUR' })
}

/* ---------- Informe de la vista previa (CSV e impresión) ---------- */
function csvCelda(valor: string | number): string {
  const texto = String(valor)
  return /[";\n]/.test(texto) ? `"${texto.replace(/"/g, '""')}"` : texto
}

/** Exporta la vista previa completa a CSV (separador ; para Excel en español). */
function exportarPreviaCsv() {
  const p = previa.value
  if (!p) return
  const cabecera = ['Artículo', 'Descripción', 'Congelado', 'Stock real', 'Contado', 'Diferencia', 'Precio medio', 'Importe']
  const filas = p.lineas.map((l) => [
    l.articulo,
    l.descripcion,
    l.congelado,
    l.stockReal,
    l.contado,
    l.diferencia,
    l.precioMedio,
    l.importe,
  ])
  const texto = [cabecera, ...filas].map((f) => f.map(csvCelda).join(';')).join('\r\n')
  const blob = new Blob(['\uFEFF' + texto], { type: 'text/csv;charset=utf-8' })
  const url = URL.createObjectURL(blob)
  const a = document.createElement('a')
  a.href = url
  a.download = `inventario-previa-almacen-${p.almacen}.csv`
  a.click()
  URL.revokeObjectURL(url)
}

/** Imprime la vista previa (informe de lo que cambiará al actualizar). */
async function imprimirPrevia() {
  const p = previa.value
  if (!p) return
  const res = await imprimirListadoHtml({
    titulo: 'Vista previa de la actualización de inventario',
    metaLineas: [`Almacén ${p.almacen}`, `Tienda ${p.empresa}`],
    thead: ['Artículo', 'Descripción', 'Congelado', 'Stock real', 'Contado', 'Diferencia', 'Importe'],
    filas: p.lineas.map((l) => [l.articulo, l.descripcion, uds(l.congelado), uds(l.stockReal), uds(l.contado), uds(l.diferencia), eur(l.importe)]),
    pie: [
      `${p.resumen.conDiferencia} artículos cambian`,
      `Unidades: ${uds(p.resumen.unidades)}`,
      `Importe: ${eur(p.resumen.importe)}`,
      'Sobrante (+) y falta (−), valorados a precio medio',
    ],
    filenameFallback: 'inventario-previa.html',
  })
  if (res.ok) mensaje.value = res.message
  else error.value = res.message
}

/* ---------- Hoja de recuento impresa ---------- */
/** Hoja para contar sobre papel: por familia; a ciegas salvo que se pida el stock teórico. */
const hojaAbierta = ref(false)
const hojaConStock = ref(false)
const hojaOrden = ref<'codigo' | 'descripcion'>('codigo')
const capturaAbierta = ref(false)

function onLoteAplicado(data: InventarioEstado) {
  capturaAbierta.value = false
  aplicarEstado(data)
  mensaje.value = data.mensaje ?? 'Cantidades aplicadas al recuento'
}

async function imprimirHoja() {
  if (!almacen.value) return
  error.value = null
  let lineas: InventarioHojaLinea[]
  try {
    lineas = (await obtenerHojaRecuento(empresa.value, almacen.value)).lineas
  } catch (e) {
    error.value = extractApiError(e, traducir('No se pudo preparar la hoja de recuento'))
    return
  }
  if (!lineas.length) {
    error.value = traducir('No hay artículos activos en este almacén para la hoja')
    return
  }
  const porDescripcion = hojaOrden.value === 'descripcion'
  // Familias por código; dentro de cada una, por código o por descripción según la opción elegida.
  const ordenadas = [...lineas].sort((a, b) => {
    const fa = a.familia ?? ''
    const fb = b.familia ?? ''
    if (fa !== fb) return fa.localeCompare(fb, 'es', { numeric: true })
    return porDescripcion
      ? (a.descripcion ?? '').localeCompare(b.descripcion ?? '', 'es')
      : a.articulo.localeCompare(b.articulo, 'es', { numeric: true })
  })
  const filas: (string | number)[][] = []
  let familiaActual: string | null = null
  for (const l of ordenadas) {
    const fam = l.familia ?? ''
    if (fam !== familiaActual) {
      familiaActual = fam
      const nombre = fam ? `FAMILIA ${fam} ${l.familiaDescripcion ?? ''}`.trim() : 'SIN FAMILIA'
      filas.push([nombre, '', '', '', ...(hojaConStock.value ? [''] : []), '', ''])
    }
    filas.push([
      l.articulo,
      l.ean ?? '',
      l.descripcion,
      l.unidad ?? '',
      ...(hojaConStock.value ? [uds(l.stockTeorico)] : []),
      '',
      '',
    ])
  }
  const cabecera = hojaConStock.value
    ? ['Código', 'Código de barras', 'Descripción', 'Unidad', 'Stock teórico', 'Contado', 'Notas']
    : ['Código', 'Código de barras', 'Descripción', 'Unidad', 'Contado', 'Notas']
  const res = await imprimirListadoHtml({
    titulo: 'Hoja de recuento de inventario',
    metaLineas: [
      `Almacén ${almacen.value}`,
      `Tienda ${empresa.value}`,
      `Fecha: ${new Date().toLocaleDateString('es-ES')}`,
    ],
    thead: cabecera,
    filas,
    pie: ['Recuento realizado por: ____________________________', 'Firma: ____________________________'],
    filenameFallback: 'hoja-recuento.html',
  })
  if (res.ok) mensaje.value = res.message
  else error.value = res.message
}

/** Artículo cuya cantidad contada se está corrigiendo en la tabla (null = ninguno). */
const corrigiendo = ref<string | null>(null)
const corregirValor = ref('')

function abrirCorreccion(lin: InventarioLinea) {
  corrigiendo.value = lin.articulo
  corregirValor.value = String(lin.contado)
}

/** Fija la cantidad contada de la línea. «Sin contar» la deja en cero (pasará a cero al actualizar). */
async function guardarCorreccion(sinContar = false) {
  if (!puedeEditar.value) {
    error.value = traducir('Sin permiso para corregir el recuento')
    return
  }
  const articulo = corrigiendo.value
  if (!articulo) return
  guardando.value = true
  error.value = null
  mensaje.value = null
  try {
    const data = await corregirRecuento(empresa.value, almacen.value, articulo, sinContar ? '0' : corregirValor.value)
    aplicarEstado(data)
    mensaje.value = traducir('{articulo}: contado {contado}', { articulo: articulo, contado: uds(Number(data.contado ?? 0)) })
    corrigiendo.value = null
  } catch (e: unknown) {
    error.value = extractApiError(e, traducir('No se pudo corregir la cantidad'))
  } finally {
    guardando.value = false
  }
}

/** Líneas de la vista previa que cambian (las demás no se tocan). */
const previaLineas = computed(() =>
  (previa.value?.lineas ?? []).filter((l) => Math.abs(l.diferencia) > 0.0001)
)

function valorRango(key: RangoKey, lado: 'Desde' | 'Hasta'): string {
  return String(filtros.value[`${key}${lado}` as keyof FiltroCongelacion] ?? '')
}

function setRango(key: RangoKey, lado: 'Desde' | 'Hasta', valor: string) {
  const campo = `${key}${lado}` as keyof FiltroCongelacion
  ;(filtros.value as Record<string, string | boolean>)[campo] = valor
}

const buscarOpen = ref(false)
const buscarEntidad = ref<EntidadLookupId>('familias')
const buscarCampo = ref<keyof FiltroCongelacion>('familiaDesde')
const buscarInicial = ref('')

function abrirBuscar(key: RangoKey, entidad: EntidadLookupId, lado: 'Desde' | 'Hasta') {
  const campo = `${key}${lado}` as keyof FiltroCongelacion
  buscarCampo.value = campo
  buscarEntidad.value = entidad
  buscarInicial.value = valorRango(key, lado)
  buscarOpen.value = true
}

function onEntidadSeleccionada(r: EntidadBuscarResultado) {
  const codigo = r.codigo.trim()
  const campo = buscarCampo.value
  ;(filtros.value as Record<string, string | boolean>)[campo] = codigo
  if (String(campo).endsWith('Desde')) {
    const hasta = `${String(campo).slice(0, -5)}Hasta` as keyof FiltroCongelacion
    ;(filtros.value as Record<string, string | boolean>)[hasta] = codigo
  }
  buscarOpen.value = false
}

function aplicarEstado(data: InventarioEstado) {
  // Cualquier cambio en el recuento deja anticuada la vista previa anterior.
  previa.value = null
  estado.value = data
  if (data.almacen > 0) almacen.value = data.almacen
  if (data.mensaje) mensaje.value = data.mensaje
}

async function cargar() {
  cargando.value = true
  error.value = null
  try {
    aplicarEstado(await obtenerRecuento(empresa.value, almacen.value))
  } catch (e: unknown) {
    error.value = extractApiError(e, traducir('No se pudo cargar el recuento'))
  } finally {
    cargando.value = false
  }
}

async function congelar() {
  if (!puedeCrear.value) {
    error.value = traducir('Sin permiso para congelar el stock')
    return
  }
  if (almacen.value <= 0) {
    error.value = traducir('Elija el almacén')
    return
  }
  const hay = (estado.value?.resumen.filas ?? 0) > 0
  if (
    !window.confirm(
      hay
        ? 'Ya hay un recuento. Se sustituye por el stock actual y las cantidades contadas se pierden. ¿Continuar?'
        : 'Se congela el stock del almacén. Lo que no se cuente se regularizará a cero al actualizar. ¿Continuar?'
    )
  ) {
    return
  }
  guardando.value = true
  error.value = null
  mensaje.value = null
  try {
    aplicarEstado(await congelarRecuento(empresa.value, almacen.value, hay, filtros.value))
    await enfocarArticulo()
  } catch (e: unknown) {
    error.value = extractApiError(e, traducir('No se pudo congelar el stock'))
  } finally {
    guardando.value = false
  }
}

async function anotar() {
  if (!puedeCrear.value) {
    error.value = traducir('Sin permiso para contar')
    return
  }
  if (almacen.value <= 0) {
    error.value = traducir('Elija el almacén')
    return
  }
  guardando.value = true
  error.value = null
  mensaje.value = null
  try {
    const data = await anotarRecuento(empresa.value, almacen.value, articulo.value, cantidad.value)
    aplicarEstado(data)
    mensaje.value = data.articulo
      ? `${data.articulo}: contado ${uds(Number(data.contado ?? 0))}`
      : null
    articulo.value = ''
    cantidad.value = '1'
    await enfocarArticulo()
  } catch (e: unknown) {
    error.value = extractApiError(e, traducir('No se pudo anotar el artículo'))
  } finally {
    guardando.value = false
  }
}

async function descartar() {
  if (!puedeEditar.value) {
    error.value = traducir('Sin permiso para descartar el recuento')
    return
  }
  if ((estado.value?.resumen.filas ?? 0) <= 0) {
    error.value = traducir('No hay recuento que descartar')
    return
  }
  if (!window.confirm(traducir('Se borra el recuento de este almacén. El stock no cambia. ¿Continuar?'))) {
    return
  }
  guardando.value = true
  error.value = null
  mensaje.value = null
  try {
    aplicarEstado(await descartarRecuento(empresa.value, almacen.value))
  } catch (e: unknown) {
    error.value = extractApiError(e, traducir('No se pudo descartar el recuento'))
  } finally {
    guardando.value = false
  }
}

/** Calcula la vista previa con el stock real de este momento. Devuelve null si falla. */
async function cargarPrevia(): Promise<InventarioPrevia | null> {
  if (almacen.value <= 0) {
    error.value = traducir('Elija el almacén')
    return null
  }
  previaCargando.value = true
  error.value = null
  try {
    previa.value = await obtenerPreviaRecuento(empresa.value, almacen.value)
    return previa.value
  } catch (e: unknown) {
    error.value = extractApiError(e, traducir('No se pudo calcular la vista previa'))
    return null
  } finally {
    previaCargando.value = false
  }
}

async function actualizar() {
  if (!puedeEditar.value) {
    error.value = traducir('Sin permiso para actualizar el stock')
    return
  }
  const resumen = estado.value?.resumen
  if (!resumen || resumen.filas <= 0) {
    error.value = traducir('No hay recuento que actualizar')
    return
  }
  // La confirmación usa la vista previa de este momento: lo que se va a aplicar, no una estimación.
  const p = await cargarPrevia()
  if (!p) return
  if (
    !window.confirm(
      traducir('Se regulariza el stock de {conDiferencia} artículos ', { conDiferencia: p.resumen.conDiferencia }) +
        `(${uds(p.resumen.unidades)} uds, ${eur(p.resumen.importe)}).` +
        (resumen.sinContar > 0
          ? `\n${resumen.sinContar} sin contar pasarán a cero.`
          : '') +
        '\nDespués se cierra el recuento. ¿Continuar?'
    )
  ) {
    return
  }
  guardando.value = true
  error.value = null
  mensaje.value = null
  try {
    const result = await actualizarRecuento(empresa.value, almacen.value)
    mensaje.value = result.mensaje
    await cargar()
  } catch (e: unknown) {
    error.value = extractApiError(e, traducir('No se pudo actualizar el stock'))
  } finally {
    guardando.value = false
  }
}

async function enfocarArticulo() {
  await nextTick()
  articuloInput.value?.focus()
  articuloInput.value?.select()
}

function claseFila(lin: InventarioLinea): string {
  if (Math.abs(lin.contado) <= 0.0001) return 'sin-contar'
  if (Math.abs(lin.diferencia) > 0.0001) return 'con-dif'
  return ''
}

onMounted(async () => {
  await cargar()
  await enfocarArticulo()
})
</script>

<template>
  <section class="ventas-view inventario-view">
    <div class="head head-compact">
      <div>
        <h2>{{ traducir('Recuento de inventario') }}</h2>
        <p class="hint">
          {{ traducir('Congela el stock, anota lo contado y actualiza la diferencia. Lo no contado se da por cero.') }}
        </p>
      </div>
      <div class="head-actions">
        <button
          type="button"
          class="btn-accion"
          :disabled="cargando || guardando || !puedeEditar"
          @click="descartar"
        >
          {{ traducir('Descartar') }}
        </button>
        <button
          type="button"
          class="btn-accion"
          :disabled="cargando || guardando || !almacen"
          :aria-expanded="hojaAbierta"
          @click="hojaAbierta = !hojaAbierta"
        >
          {{ traducir('Hoja de recuento') }}
        </button>
        <button
          type="button"
          class="btn-accion"
          :disabled="cargando || guardando || !almacen || !(puedeCrear && puedeEditar)"
          @click="capturaAbierta = true"
        >
          {{ traducir('Leer hoja (foto / PDF)') }}
        </button>
        <button
          type="button"
          class="btn-accion"
          :disabled="cargando || guardando || previaCargando || !(estado && estado.resumen.filas > 0)"
          @click="cargarPrevia"
        >
          {{ previaCargando ? traducir('Calculando…') : traducir('Vista previa') }}
        </button>
        <button
          type="button"
          class="btn-accion btn-primary"
          :disabled="cargando || guardando || !puedeEditar"
          @click="actualizar"
        >
          {{ guardando ? traducir('Procesando…') : traducir('Actualizar stock') }}
        </button>
      </div>
    </div>

    <div class="layout-busqueda layout-inventario">
      <form class="panel-filtros panel-filtros-compact" @submit.prevent="congelar">
        <fieldset class="bloque-opciones opciones-fila">
          <legend>{{ traducir('Opciones') }}</legend>
          <label>
            <span>{{ traducir('Almacén') }}</span>
            <select v-model.number="almacen" :disabled="cargando || guardando" @change="cargar">
              <option :value="0">—</option>
              <option v-for="a in estado?.almacenes ?? []" :key="a.codigo" :value="a.codigo">
                {{ a.codigo }} — {{ a.descripcion }}
              </option>
            </select>
          </label>
          <label>
            <span>{{ traducir('Excluir bajas') }}</span>
            <select v-model="filtros.excluirBajas" :disabled="guardando">
              <option :value="true">{{ traducir('Sí') }}</option>
              <option :value="false">{{ traducir('No') }}</option>
            </select>
          </label>
          <label>
            <span>{{ traducir('Reservas') }}</span>
            <select v-model="filtros.reservas" :disabled="guardando">
              <option value="no">{{ traducir('No añadir') }}</option>
              <option value="inventariadas">{{ traducir('Añadir como inventariadas') }}</option>
            </select>
          </label>
        </fieldset>

        <fieldset class="bloque-intervalos bloque-intervalos-col">
          <legend>{{ traducir('Intervalos') }}</legend>
          <div class="intervalos-col">
            <div class="rango-head">
              <span />
              <span>{{ traducir('Desde') }}</span>
              <span>{{ traducir('Hasta') }}</span>
            </div>
            <div v-for="row in rangos" :key="row.key" class="rango-row">
              <span class="rango-label">{{ traducir(row.label) }}</span>
              <div class="celda-intervalo">
                <div class="con-lupa">
                  <input
                    :value="valorRango(row.key, 'Desde')"
                    type="text"
                    maxlength="20"
                    autocomplete="off"
                    :disabled="guardando"
                    @input="setRango(row.key, 'Desde', ($event.target as HTMLInputElement).value)"
                  />
                  <button
                    type="button"
                    class="btn-lupa"
                    :title="traducir('Buscar {label} desde', { label: row.label })"
                    :disabled="guardando"
                    @click="abrirBuscar(row.key, row.entidad, 'Desde')"
                  >
                    <ToolIcon name="buscar" />
                  </button>
                </div>
              </div>
              <div class="celda-intervalo">
                <div class="con-lupa">
                  <input
                    :value="valorRango(row.key, 'Hasta')"
                    type="text"
                    maxlength="20"
                    autocomplete="off"
                    :disabled="guardando"
                    @input="setRango(row.key, 'Hasta', ($event.target as HTMLInputElement).value)"
                  />
                  <button
                    type="button"
                    class="btn-lupa"
                    :title="traducir('Buscar {label} hasta', { label: row.label })"
                    :disabled="guardando"
                    @click="abrirBuscar(row.key, row.entidad, 'Hasta')"
                  >
                    <ToolIcon name="buscar" />
                  </button>
                </div>
              </div>
            </div>
          </div>
        </fieldset>

        <button
          type="submit"
          class="btn-buscar btn-buscar-compact"
          :disabled="cargando || guardando || !puedeCrear"
        >
          {{ guardando ? traducir('Congelando…') : traducir('Congelar stock') }}
        </button>
      </form>

      <div class="panel-listado">
        <form class="barra-conteo" @submit.prevent="anotar">
          <label>
            <span>{{ traducir('Artículo / EAN') }}</span>
            <input
              ref="articuloInput"
              v-model="articulo"
              type="text"
              autocomplete="off"
              :disabled="guardando"
            />
          </label>
          <label>
            <span>{{ traducir('Cantidad') }}</span>
            <input
              v-model="cantidad"
              type="text"
              inputmode="decimal"
              autocomplete="off"
              :disabled="guardando"
            />
          </label>
          <button type="submit" class="btn-accion" :disabled="guardando || !puedeCrear">{{ traducir('Añadir') }}</button>
          <label class="check">
            <input v-model="soloDiferencias" type="checkbox" />
            <span>{{ traducir('Solo con diferencia') }}</span>
          </label>
        </form>

        <div v-if="hojaAbierta" class="hoja-opciones" :aria-label="traducir('Opciones de la hoja de recuento')">
          <label class="check">
            <input v-model="hojaConStock" type="checkbox" />
            <span>{{ traducir('Mostrar stock teórico') }}</span>
          </label>
          <label>
            <span>{{ traducir('Ordenar dentro de la familia por') }}</span>
            <select v-model="hojaOrden">
              <option value="codigo">{{ traducir('Código') }}</option>
              <option value="descripcion">{{ traducir('Descripción') }}</option>
            </select>
          </label>
          <button type="button" class="btn-accion btn-primary" :disabled="!almacen" @click="imprimirHoja">
            {{ traducir('Imprimir hoja') }}
          </button>
        </div>

        <p v-if="error" class="error">{{ error }}</p>
        <p v-else-if="mensaje" class="ok">{{ mensaje }}</p>
        <p v-if="estado" class="resumen">
          {{ estado.resumen.filas }} {{ traducir('artículos ·') }} {{ estado.resumen.sinContar }} {{ traducir('sin contar ·') }}
          {{ estado.resumen.conDiferencia }} {{ traducir('con diferencia') }}
        </p>

        <section v-if="previa" class="previa" :aria-label="traducir('Vista previa de la actualización')">
          <h3>{{ traducir('Vista previa de la actualización') }}</h3>
          <p class="resumen">
            {{ previa.resumen.conDiferencia }} {{ traducir('artículos cambian ·') }} {{ uds(previa.resumen.unidades) }} {{ traducir('uds ·') }}
            {{ eur(previa.resumen.importe) }}
            <small>{{ traducir('Sobrante (+) y falta (−), valorados a precio medio. Lo no contado pasa a cero.') }}</small>
          </p>
          <div v-if="previaLineas.length" class="grid-wrap">
            <table class="grid">
              <thead>
                <tr>
                  <th>{{ traducir('Artículo') }}</th>
                  <th>{{ traducir('Descripción') }}</th>
                  <th class="num">{{ traducir('Congelado') }}</th>
                  <th class="num">{{ traducir('Stock real') }}</th>
                  <th class="num">{{ traducir('Contado') }}</th>
                  <th class="num">{{ traducir('Diferencia') }}</th>
                  <th class="num">{{ traducir('Importe') }}</th>
                </tr>
              </thead>
              <tbody>
                <tr v-for="lin in previaLineas" :key="lin.articulo">
                  <td>{{ lin.articulo }}</td>
                  <td>{{ lin.descripcion }}</td>
                  <td class="num">{{ uds(lin.congelado) }}</td>
                  <td class="num">{{ uds(lin.stockReal) }}</td>
                  <td class="num">{{ uds(lin.contado) }}</td>
                  <td class="num">{{ uds(lin.diferencia) }}</td>
                  <td class="num">{{ eur(lin.importe) }}</td>
                </tr>
              </tbody>
            </table>
          </div>
          <p v-else class="empty">{{ traducir('Sin diferencias: al actualizar el stock no cambia.') }}</p>
          <div class="acciones-previa">
            <button type="button" class="btn-accion" @click="imprimirPrevia">{{ traducir('Imprimir informe') }}</button>
            <button type="button" class="btn-accion" @click="exportarPreviaCsv">{{ traducir('Exportar CSV') }}</button>
            <button type="button" class="btn-accion" @click="previa = null">{{ traducir('Cerrar vista previa') }}</button>
          </div>
        </section>

        <div v-if="lineasVisibles.length" class="grid-wrap">
          <table class="grid">
            <thead>
              <tr>
                <th>{{ traducir('Artículo') }}</th>
                <th>{{ traducir('Descripción') }}</th>
                <th class="num">{{ traducir('Congelado') }}</th>
                <th class="num">{{ traducir('Contado') }}</th>
                <th class="num">{{ traducir('Diferencia') }}</th>
                <th></th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="lin in lineasVisibles" :key="lin.articulo" :class="claseFila(lin)">
                <td>{{ lin.articulo }}</td>
                <td>{{ lin.descripcion }}</td>
                <td class="num">{{ uds(lin.congelado) }}</td>
                <td class="num">
                  <template v-if="corrigiendo === lin.articulo">
                    <input
                      v-model="corregirValor"
                      type="text"
                      inputmode="decimal"
                      autocomplete="off"
                      :aria-label="traducir('Cantidad contada')"
                      class="input-correccion"
                      @keydown.enter.prevent="guardarCorreccion()"
                    />
                  </template>
                  <template v-else>{{ uds(lin.contado) }}</template>
                </td>
                <td class="num">{{ uds(lin.diferencia) }}</td>
                <td class="acciones-linea">
                  <template v-if="corrigiendo === lin.articulo">
                    <button type="button" class="btn-accion" :disabled="guardando" @click="guardarCorreccion()">{{ traducir('Guardar') }}</button>
                    <button type="button" class="btn-accion" :disabled="guardando" @click="guardarCorreccion(true)">{{ traducir('Sin contar') }}</button>
                    <button type="button" class="btn-accion" :disabled="guardando" @click="corrigiendo = null">{{ traducir('Cancelar') }}</button>
                  </template>
                  <button
                    v-else
                    type="button"
                    class="btn-accion"
                    :disabled="guardando || !puedeEditar"
                    @click="abrirCorreccion(lin)"
                  >
                    {{ traducir('Corregir') }}
                  </button>
                </td>
              </tr>
            </tbody>
          </table>
        </div>
        <p v-else-if="!cargando" class="empty">
          {{ traducir('No hay líneas. Congele el stock o anote un artículo.') }}
        </p>
      </div>
    </div>

    <EntidadBuscarModal
      :open="buscarOpen"
      :entidad="buscarEntidad"
      :busqueda-inicial="buscarInicial"
      @seleccionar="onEntidadSeleccionada"
      @cerrar="buscarOpen = false"
    />

    <InventarioCapturaHojaModal
      v-if="capturaAbierta"
      :empresa="empresa"
      :almacen="almacen"
      @cerrar="capturaAbierta = false"
      @aplicado="onLoteAplicado"
    />
  </section>
</template>

<style scoped>
@import '../listados/listado-informe-layout.css';
@import '../listados/listado-grid.css';

.inventario-view {
  --stock-col-etiq: 6.25rem;
}

.head-compact {
  margin-bottom: 0.35rem;
}

.head-compact h2 {
  font-size: 1.05rem;
}

.btn-primary {
  background: #1e40af;
  border-color: #1e40af;
  color: #fff;
}

.layout-inventario {
  grid-template-columns: minmax(17rem, 22rem) minmax(0, 1fr);
  align-items: start;
}

.panel-filtros-compact {
  max-height: none;
  overflow: visible;
  padding: 0.35rem 0.4rem;
  gap: 0.3rem;
}

.panel-filtros-compact fieldset {
  padding: 0.3rem 0.35rem 0.35rem;
}

.panel-filtros-compact legend {
  font-size: 0.68rem;
}

.opciones-fila {
  display: flex;
  flex-direction: column;
  gap: 0.22rem;
}

.opciones-fila label {
  display: grid !important;
  grid-template-columns: var(--stock-col-etiq) minmax(0, 1fr);
  align-items: center;
  gap: 0.35rem;
  flex-direction: row !important;
  font-size: 0.75rem !important;
  color: #475569 !important;
}

.opciones-fila label > span {
  text-align: right;
  line-height: 1.2;
}

.opciones-fila select {
  width: 100%;
  min-width: 0;
  box-sizing: border-box;
  padding: 0.2rem 0.35rem !important;
  font-size: 0.78rem !important;
}

.bloque-intervalos-col {
  padding-left: 0;
  padding-right: 0;
}

.intervalos-col {
  display: grid;
  grid-template-columns: var(--stock-col-etiq) minmax(0, 1fr) minmax(0, 1fr);
  column-gap: 0.35rem;
  row-gap: 0.22rem;
  align-items: center;
  width: 100%;
}

.intervalos-col .rango-head,
.intervalos-col .rango-row {
  display: contents;
}

.intervalos-col .rango-head span:nth-child(2),
.intervalos-col .rango-head span:nth-child(3) {
  font-size: 0.72rem;
  color: #64748b;
  text-align: center;
  padding-bottom: 0.05rem;
}

.intervalos-col .rango-label {
  text-align: right;
  font-size: 0.75rem;
  line-height: 1.2;
  color: #475569;
  padding-right: 0.05rem;
}

.celda-intervalo {
  min-width: 0;
  display: flex;
  align-items: center;
}

.celda-intervalo input {
  width: 100%;
  min-width: 0;
  box-sizing: border-box;
  padding: 0.2rem 0.35rem;
  border: 1px solid #94a3b8;
  border-radius: 4px;
  font: inherit;
  font-size: 0.78rem;
  line-height: 1.25;
  background: #fff;
}

.intervalos-col .con-lupa {
  width: 100%;
}

.intervalos-col .btn-lupa {
  width: 1.35rem;
  height: 1.35rem;
}

.intervalos-col .btn-lupa:disabled {
  opacity: 0.55;
  cursor: not-allowed;
}

.btn-buscar-compact {
  margin-top: 0.1rem;
  padding: 0.32rem 0.55rem;
  font-size: 0.82rem;
}

.panel-listado {
  display: flex;
  flex-direction: column;
  gap: 0.45rem;
  min-width: 0;
  min-height: 0;
}

.barra-conteo {
  display: flex;
  flex-wrap: wrap;
  gap: 0.45rem 0.65rem;
  align-items: end;
  padding: 0.45rem 0.55rem;
  border: 1px solid #cbd5e1;
  border-radius: 6px;
  background: #f8fafc;
}

.barra-conteo label {
  display: grid;
  gap: 0.12rem;
  font-size: 0.75rem;
  color: #475569;
}

.barra-conteo input[type='text'] {
  padding: 0.28rem 0.4rem;
  border: 1px solid #94a3b8;
  border-radius: 4px;
  min-width: 8rem;
  font: inherit;
  font-size: 0.85rem;
}

.barra-conteo .check {
  display: flex;
  flex-direction: row;
  align-items: center;
  gap: 0.3rem;
  font-size: 0.8rem;
  margin-bottom: 0.15rem;
}

.resumen {
  margin: 0;
  color: #334155;
  font-size: 0.82rem;
}

.hoja-opciones {
  display: flex;
  flex-wrap: wrap;
  gap: 0.45rem 0.9rem;
  align-items: center;
  padding: 0.45rem 0.55rem;
  border: 1px dashed #94a3b8;
  border-radius: 6px;
  font-size: 0.82rem;
  color: #334155;
}

.hoja-opciones label {
  display: inline-flex;
  align-items: center;
  gap: 0.3rem;
}

.acciones-previa {
  display: flex;
  flex-wrap: wrap;
  gap: 0.4rem;
  margin-bottom: 0.4rem;
}

.input-correccion {
  width: 6rem;
  padding: 0.15rem 0.3rem;
  border: 1px solid #94a3b8;
  border-radius: 4px;
  font: inherit;
  font-size: 0.82rem;
  text-align: right;
}

.error {
  color: #b91c1c;
  margin: 0;
  font-size: 0.85rem;
}

.ok {
  color: #047857;
  margin: 0;
  font-size: 0.85rem;
}

.grid-wrap {
  flex: 1;
  min-height: 8rem;
  max-height: calc(100vh - 16rem);
  overflow: auto;
  border: 1px solid #94a3b8;
  border-radius: 4px;
  background: #fff;
}

.sin-contar td {
  background: #fff7ed;
}

.con-dif td {
  background: #eff6ff;
}

.empty {
  color: #64748b;
  font-size: 0.85rem;
  margin: 0.5rem 0 0;
}

@media (max-width: 900px) {
  .layout-inventario {
    grid-template-columns: 1fr;
  }
}
</style>
