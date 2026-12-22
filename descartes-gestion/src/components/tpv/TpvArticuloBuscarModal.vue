<script setup lang="ts">
import { traducir } from '@/i18n/traducir'
import { computed, nextTick, onUnmounted, ref, shallowRef, watch } from 'vue'
import {
  buscarArticulosTpv,
  obtenerFiltrosArticulosTpv,
  type TpvFiltroOpcion,
} from '@/api/tpv'
import TpvTecladoAlfanumerico from '@/components/tpv/TpvTecladoAlfanumerico.vue'
import { extractApiError } from '@/composables/extractApiError'
import { miniaturaImagen } from '@/composables/imagenesTeclado'
import type { TpvArticuloPrecio } from '@/types/tpv'
import {
  formatearFechaCorta,
  formatearPorcentaje,
  formatearPrecio,
  incluyeCompras,
} from '@/utils/preciosArticulo'

const props = defineProps<{
  open: boolean
  tarifa: number
  /** Texto ya tecleado en la caja, para no obligar a escribirlo otra vez. */
  inicial?: string
}>()

const emit = defineEmits<{
  seleccionar: [TpvArticuloPrecio]
  cancelar: []
}>()

const consulta = ref('')
const proveedor = ref('')
const macrofamilia = ref('')
const familia = ref('')
const subfamilia = ref('')
const soloConStock = ref(false)

const proveedores = shallowRef<TpvFiltroOpcion[]>([])
const macrofamilias = shallowRef<TpvFiltroOpcion[]>([])
const familias = shallowRef<TpvFiltroOpcion[]>([])
const subfamilias = shallowRef<TpvFiltroOpcion[]>([])
let filtrosCargados = false

const resultados = shallowRef<TpvArticuloPrecio[]>([])
const buscando = ref(false)
const error = ref<string | null>(null)
const buscado = ref(false)
const tecladoVisible = ref(false)
const input = ref<HTMLInputElement | null>(null)

/** La columna de foto solo existe si algún resultado tiene imagen. */
const hayFotos = computed(() => resultados.value.some((a) => String(a.imagen ?? '').trim() !== ''))

const familiasVisibles = computed(() => {
  if (!macrofamilia.value) return familias.value
  return familias.value.filter((f) => !f.padre || f.padre === macrofamilia.value)
})

const subfamiliasVisibles = computed(() => {
  if (!familia.value) return subfamilias.value
  return subfamilias.value.filter((sf) => !sf.padre || sf.padre === familia.value)
})

const hayFiltrosActivos = computed(
  () =>
    proveedor.value !== '' ||
    macrofamilia.value !== '' ||
    familia.value !== '' ||
    subfamilia.value !== '' ||
    soloConStock.value
)

const puedeBuscar = computed(() => consulta.value.trim().length >= MINIMO || hayFiltrosActivos.value)

const MINIMO = 2
let temporizador: ReturnType<typeof setTimeout> | null = null
let abortController: AbortController | null = null
let ultimaPeticion = 0

function cancelarPendiente() {
  if (temporizador !== null) {
    clearTimeout(temporizador)
    temporizador = null
  }
  if (abortController !== null) {
    abortController.abort()
    abortController = null
  }
}

async function cargarFiltrosSiFalta() {
  if (filtrosCargados) return
  filtrosCargados = true
  try {
    const data = await obtenerFiltrosArticulosTpv()
    proveedores.value = data.proveedores
    macrofamilias.value = data.macrofamilias
    familias.value = data.familias
    subfamilias.value = data.subfamilias
  } catch {
    filtrosCargados = false
  }
}

function limpiarFiltros() {
  cancelarPendiente()
  consulta.value = ''
  proveedor.value = ''
  macrofamilia.value = ''
  familia.value = ''
  subfamilia.value = ''
  soloConStock.value = false
  resultados.value = []
  buscado.value = false
  error.value = null
  void nextTick(() => input.value?.focus())
}

watch(
  () => props.open,
  async (abierto) => {
    cancelarPendiente()
    if (!abierto) return
    void cargarFiltrosSiFalta()
    consulta.value = String(props.inicial ?? '').trim()
    proveedor.value = ''
    macrofamilia.value = ''
    familia.value = ''
    subfamilia.value = ''
    soloConStock.value = false
    resultados.value = []
    error.value = null
    buscado.value = false
    await nextTick()
    input.value?.focus()
    if (puedeBuscar.value) void buscar()
  }
)

watch(macrofamilia, (nuevo) => {
  if (nuevo && familia.value) {
    const f = familias.value.find((x) => x.codigo === familia.value)
    if (f?.padre && f.padre !== nuevo) {
      familia.value = ''
      subfamilia.value = ''
    }
  }
})

watch(familia, (nueva) => {
  if (nueva && subfamilia.value) {
    const sf = subfamilias.value.find((x) => x.codigo === subfamilia.value)
    if (sf?.padre && sf.padre !== nueva) {
      subfamilia.value = ''
    }
  }
})

watch(consulta, () => {
  if (!props.open) return
  cancelarPendiente()
  if (!puedeBuscar.value) {
    ultimaPeticion++
    resultados.value = []
    buscado.value = false
    return
  }
  temporizador = setTimeout(() => {
    temporizador = null
    void buscar()
  }, 350)
})

watch([proveedor, macrofamilia, familia, subfamilia, soloConStock], () => {
  if (!props.open) return
  cancelarPendiente()
  if (!puedeBuscar.value) {
    ultimaPeticion++
    resultados.value = []
    buscado.value = false
    return
  }
  void buscar()
})

onUnmounted(cancelarPendiente)

async function buscar() {
  if (!puedeBuscar.value) return
  if (abortController !== null) {
    abortController.abort()
  }
  const controller = new AbortController()
  abortController = controller
  const q = consulta.value.trim()
  const peticion = ++ultimaPeticion
  buscando.value = true
  error.value = null
  try {
    const items = await buscarArticulosTpv(q, {
      tarifa: props.tarifa,
      limite: 30,
      ambito: 'articulo',
      proveedor: proveedor.value || undefined,
      macrofamilia: macrofamilia.value || undefined,
      familia: familia.value || undefined,
      subfamilia: subfamilia.value || undefined,
      soloConStock: soloConStock.value || undefined,
      precios: true,
      signal: controller.signal,
    })
    if (peticion !== ultimaPeticion) return
    resultados.value = items
    buscado.value = true
  } catch (e: unknown) {
    if (controller.signal.aborted || peticion !== ultimaPeticion) return
    error.value = extractApiError(e, 'No se pudo buscar el artículo')
  } finally {
    if (abortController === controller) abortController = null
    if (peticion === ultimaPeticion) buscando.value = false
  }
}

function euros(n: number): string {
  return n.toLocaleString('es-ES', { minimumFractionDigits: 2, maximumFractionDigits: 2 }) + ' €'
}

function formatearStock(n: number | undefined): string {
  const val = Number(n ?? 0)
  return Number.isInteger(val)
    ? String(val)
    : val.toLocaleString('es-ES', { maximumFractionDigits: 2 })
}

function resumenMeta(a: TpvArticuloPrecio): string {
  const partes: string[] = []
  if (a.familiaDescripcion) partes.push(a.familiaDescripcion)
  if (a.proveedorNombre) partes.push(a.proveedorNombre)
  return partes.join(' · ')
}
</script>

<template>
  <div v-show="open" class="overlay">
    <section class="ventana" :class="{ ancha: tecladoVisible }" role="dialog" aria-modal="true">
      <header class="barra">
        <span>{{ traducir('BUSCAR ARTÍCULO') }}</span>
        <button
          v-if="consulta || hayFiltrosActivos"
          type="button"
          class="btn-limpiar-top"
          @click="limpiarFiltros"
        >
          {{ traducir('Limpiar filtros') }}
        </button>
      </header>
      <div class="cuerpo">
        <div class="buscador">
          <input
            ref="input"
            v-model="consulta"
            type="text"
            autocomplete="off"
            spellcheck="false"
            placeholder="Descripción, código, EAN, familia o proveedor…"
            @keydown.enter.prevent="buscar"
          />
          <button
            type="button"
            class="teclado-btn"
            :class="{ activo: tecladoVisible }"
            @click="tecladoVisible = !tecladoVisible"
          >
            {{ traducir('TECLADO') }}
          </button>
        </div>

        <div class="filtros">
          <select v-model="proveedor" v-memo="[proveedor, proveedores]" aria-label="Proveedor">
            <option value="">{{ traducir('Todos los proveedores') }}</option>
            <option v-for="p in proveedores" :key="p.codigo" :value="p.codigo">
              {{ p.nombre }} ({{ p.codigo }})
            </option>
          </select>

          <select v-model="macrofamilia" v-memo="[macrofamilia, macrofamilias]" aria-label="Macrofamilia">
            <option value="">{{ traducir('Todas las macrofamilias') }}</option>
            <option v-for="m in macrofamilias" :key="m.codigo" :value="m.codigo">
              {{ m.nombre }}
            </option>
          </select>

          <select v-model="familia" v-memo="[familia, familiasVisibles]" aria-label="Familia">
            <option value="">{{ traducir('Todas las familias') }}</option>
            <option v-for="f in familiasVisibles" :key="f.codigo" :value="f.codigo">
              {{ f.nombre }}
            </option>
          </select>

          <select v-model="subfamilia" v-memo="[subfamilia, subfamiliasVisibles]" aria-label="Subfamilia">
            <option value="">{{ traducir('Todas las subfamilias') }}</option>
            <option v-for="sf in subfamiliasVisibles" :key="`${sf.padre}-${sf.codigo}`" :value="sf.codigo">
              {{ sf.nombre }}
            </option>
          </select>

          <label class="check-stock">
            <input v-model="soloConStock" type="checkbox" />
            <span>{{ traducir('Solo con stock') }}</span>
          </label>
        </div>

        <TpvTecladoAlfanumerico
          v-if="tecladoVisible"
          @tecla="consulta += $event"
          @borrar="consulta = consulta.slice(0, -1)"
          @limpiar="consulta = ''"
        />

        <p v-if="error" class="error">{{ error }}</p>
        <p v-else-if="buscando" class="estado">Buscando…</p>
        <p v-else-if="buscado && resultados.length" class="estado">
          {{ resultados.length }} resultado(s)
        </p>

        <ul v-if="resultados.length" v-memo="[resultados, hayFotos]" class="lista" :class="{ 'con-fotos': hayFotos }">
          <li v-for="a in resultados" :key="a.codigo">
            <button type="button" class="fila" @click="emit('seleccionar', a)">
              <span class="info">
                <span class="nombre">{{ a.descripcion || a.codigo }}</span>
                <span v-if="resumenMeta(a)" class="meta">{{ resumenMeta(a) }}</span>
              </span>
              <span v-if="hayFotos" class="foto">
                <img v-if="miniaturaImagen(a.imagen)" :src="miniaturaImagen(a.imagen)" alt="" />
              </span>
              <span class="cod">{{ a.codigo }}</span>
              <span
                class="stock"
                :class="{ 'stock-ok': (a.stock ?? 0) > 0, 'stock-cero': (a.stock ?? 0) <= 0 }"
              >
                Stock: {{ formatearStock(a.stock) }}
              </span>
              <span class="precio">{{ euros(a.precio) }}</span>
              <span v-if="a.precios" class="precios">
                <template v-if="incluyeCompras(a.precios)">
                  <span>
                    {{ traducir('Compra ant.') }} <b>{{ formatearPrecio(a.precios.compraAnterior) }}</b>
                    {{ formatearFechaCorta(a.precios.compraAnteriorFecha) }}
                  </span>
                  <span>
                    {{ traducir('Últ. compra') }} <b>{{ formatearPrecio(a.precios.compraUltima) }}</b>
                    {{ formatearFechaCorta(a.precios.compraUltimaFecha) }}
                    <b
                      v-if="a.precios.compraVariacion"
                      :class="a.precios.compraVariacion > 0 ? 'sube' : 'baja'"
                    >{{ formatearPorcentaje(a.precios.compraVariacion, true) }}</b>
                  </span>
                </template>
                <span>
                  {{ traducir('PVP ant.') }} <b>{{ formatearPrecio(a.precios.pvpAnterior) }}</b>
                  {{ formatearFechaCorta(a.precios.pvpFecha) }}
                  <template v-if="a.precios.pvpAprox">{{ traducir('aprox.') }}</template>
                </span>
                <span v-if="incluyeCompras(a.precios)" :title="traducir('(PVP − última compra) / PVP, sin descontar el IVA')">
                  {{ traducir('Margen') }} <b>{{ formatearPorcentaje(a.precios.margen) }}</b>
                </span>
              </span>
            </button>
          </li>
        </ul>
        <p v-else-if="buscado && !buscando" class="estado">{{ traducir('Ningún artículo coincide') }}</p>
        <p v-else-if="!puedeBuscar" class="estado">
          Escriba al menos {{ MINIMO }} letras o seleccione un filtro
        </p>
      </div>
      <footer class="pie">
        <button type="button" class="cerrar" @click="emit('cancelar')">{{ traducir('CANCELAR') }}</button>
      </footer>
    </section>
  </div>
</template>

<style scoped>
.overlay {
  position: fixed;
  inset: 0;
  z-index: 5000;
  display: grid;
  place-items: center;
  padding: 1rem;
  background: rgb(0 0 0 / 55%);
}

.ventana {
  display: flex;
  flex-direction: column;
  width: min(56rem, 96vw);
  max-height: 92vh;
  background: #fff;
  border-radius: 14px;
  overflow: hidden;
  box-shadow: 0 20px 45px rgba(15, 23, 42, 0.35);
  color: #0f172a;
  font-family: 'Segoe UI', system-ui, sans-serif;
}

.ventana.ancha {
  width: min(62rem, 96vw);
}

.barra {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 0.5rem;
  padding: 0.6rem 0.85rem;
  background: linear-gradient(90deg, #0f172a, #1e293b);
  color: #f8fafc;
  font-weight: 600;
}

.btn-limpiar-top {
  min-height: 1.9rem;
  padding: 0.2rem 0.65rem;
  border: 1px solid rgb(248 250 252 / 35%);
  border-radius: 8px;
  background: transparent;
  color: #f8fafc;
  font-size: 0.8rem;
  font-weight: 500;
  cursor: pointer;
}

.btn-limpiar-top:hover {
  background: rgb(255 255 255 / 12%);
}

.cuerpo {
  min-height: 0;
  padding: 0.75rem;
  overflow: auto;
}

.buscador {
  display: grid;
  grid-template-columns: minmax(0, 1fr) auto;
  gap: 0.4rem;
}

.filtros {
  display: grid;
  grid-template-columns: repeat(4, minmax(0, 1fr)) auto;
  gap: 0.4rem;
  align-items: center;
  margin-top: 0.5rem;
}

@media (max-width: 780px) {
  .filtros {
    grid-template-columns: repeat(2, minmax(0, 1fr));
  }
}

input[type='text'],
select,
button {
  min-height: 2.5rem;
  border: 1px solid #cbd5e1;
  border-radius: 10px;
  font: inherit;
}

input[type='text'],
select {
  padding: 0.35rem 0.6rem;
  background: #fff;
  color: #0f172a;
}

select {
  font-size: 0.85rem;
}

input[type='text']:focus,
select:focus {
  outline: none;
  border-color: #2563eb;
  box-shadow: 0 0 0 3px rgb(37 99 235 / 18%);
}

.check-stock {
  display: inline-flex;
  align-items: center;
  gap: 0.4rem;
  min-height: 2.5rem;
  padding: 0 0.65rem;
  border: 1px solid #cbd5e1;
  border-radius: 10px;
  background: #f8fafc;
  font-size: 0.85rem;
  font-weight: 600;
  color: #1e293b;
  white-space: nowrap;
  cursor: pointer;
  user-select: none;
}

.check-stock input {
  width: 1.05rem;
  height: 1.05rem;
  margin: 0;
  cursor: pointer;
}

.teclado-btn {
  padding: 0.3rem 0.7rem;
  background: #fff;
  font-weight: 600;
  cursor: pointer;
}

.teclado-btn.activo {
  background: #1e293b;
  border-color: #1e293b;
  color: #fff;
}

.lista {
  display: grid;
  gap: 4px;
  margin: 0.55rem 0 0;
  padding: 0;
  list-style: none;
}

.fila {
  display: grid;
  grid-template-columns: minmax(0, 1fr) auto auto auto;
  gap: 0.65rem;
  align-items: center;
  width: 100%;
  padding: 0.45rem 0.65rem;
  background: #fff;
  text-align: left;
  cursor: pointer;
}

.con-fotos .fila {
  grid-template-columns: minmax(0, 1fr) 2.6rem auto auto auto;
}

.fila:hover {
  background: #f8fafc;
  border-color: #94a3b8;
}

.info {
  display: flex;
  flex-direction: column;
  min-width: 0;
}

.foto {
  display: flex;
  align-items: center;
  justify-content: center;
  width: 2.6rem;
  height: 2.6rem;
  margin: -0.3rem 0;
}

.foto img {
  max-width: 100%;
  max-height: 100%;
  object-fit: contain;
}

.nombre {
  overflow: hidden;
  font-weight: 600;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.meta {
  overflow: hidden;
  color: #64748b;
  font-size: 0.76rem;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.cod,
.precio {
  color: #64748b;
  font-size: 0.85rem;
}

.stock {
  padding: 0.15rem 0.45rem;
  border-radius: 6px;
  font-size: 0.8rem;
  font-weight: 600;
  font-variant-numeric: tabular-nums;
  white-space: nowrap;
}

.stock-ok {
  background: #dcfce7;
  color: #166534;
}

.stock-cero {
  background: #f1f5f9;
  color: #64748b;
}

.precio {
  font-weight: 600;
  color: #0f172a;
  font-variant-numeric: tabular-nums;
}

/* Segunda línea del resultado, a todo el ancho. */
.precios {
  grid-column: 1 / -1;
  display: flex;
  flex-wrap: wrap;
  gap: 0.15rem 1.1rem;
  margin-top: -0.35rem;
  color: #64748b;
  font-size: 0.76rem;
  font-variant-numeric: tabular-nums;
}

.precios b {
  color: #0f172a;
  font-weight: 600;
}

.precios b.sube {
  color: #b91c1c;
}

.precios b.baja {
  color: #166534;
}

.estado,
.error {
  margin: 0.55rem 0 0;
  font-size: 0.85rem;
}

.error {
  color: #be123c;
}

.estado {
  color: #64748b;
}

.pie {
  padding: 0.75rem;
  border-top: 1px solid #e2e8f0;
}

.cerrar {
  width: 100%;
  background: #e2e8f0;
  font-weight: 600;
  cursor: pointer;
}
</style>
