<script setup lang="ts">
import { traducir } from '@/i18n/traducir'
import { computed, ref, watch } from 'vue'
import type { TpvLineaBorrador } from '@/types/tpv'
import { esLineaMensaje } from '@/composables/restauranteNotas'

/**
 * Modo «Dividir cuenta»: se marcan líneas, se asignan a un comensal (C1, C2…) y cada comensal se cobra
 * con su propio ticket o factura. Si una línea marcada tiene varias unidades, se pregunta cuántas van
 * a ese comensal (el resto se queda en la línea original).
 */
const props = defineProps<{
  lineas: readonly TpvLineaBorrador[]
  totales: readonly { comensal: number; importe: number; lineas: number }[]
  puedeCobrar: boolean
  ocupado: boolean
}>()

const emit = defineEmits<{
  cerrar: []
  asignar: [payload: { indices: number[]; comensal: number; unidades: Record<number, number> }]
  cobrar: [comensal: number]
}>()

/** Índices de las líneas marcadas. */
const marcadas = ref<number[]>([])
/** Comensal al que se van a asignar las marcadas mientras se preguntan las unidades (null = no se pregunta). */
const pendiente = ref<number | null>(null)
/** Unidades que van al comensal pendiente, por índice de línea. */
const unidades = ref<Record<number, number>>({})

function esProducto(i: number): boolean {
  const l = props.lineas[i]
  return !!l && !esLineaMensaje(l)
}

const seleccionadas = computed(() => marcadas.value.filter(esProducto).sort((a, b) => a - b))
/** Líneas marcadas con más de una unidad: estas piden cuántas van al comensal. */
const multiples = computed(() => seleccionadas.value.filter((i) => props.lineas[i].cantidad > 1))

/** Unidades pedidas válidas: enteras entre 1 y la cantidad de la línea. */
const unidadesValidas = computed(() =>
  multiples.value.every((i) => {
    const u = Number(unidades.value[i])
    return Number.isInteger(u) && u >= 1 && u <= props.lineas[i].cantidad
  })
)

watch(
  () => props.lineas.length,
  () => {
    // Si las líneas cambian (p. ej. tras un reparto), las marcas antiguas ya no valen.
    marcadas.value = marcadas.value.filter(esProducto)
  }
)

function marcar(i: number, activa: boolean) {
  const sin = marcadas.value.filter((x) => x !== i)
  marcadas.value = activa ? [...sin, i] : sin
}

function marcarTodas() {
  marcadas.value = props.lineas.map((_, i) => i).filter(esProducto)
}

function quitarMarcas() {
  marcadas.value = []
  pendiente.value = null
}

function asignar(n: number) {
  if (seleccionadas.value.length === 0 || props.ocupado) return
  if (multiples.value.length > 0) {
    // Se pregunta cuántas unidades van a este comensal; por defecto todas.
    unidades.value = Object.fromEntries(multiples.value.map((i) => [i, props.lineas[i].cantidad]))
    pendiente.value = n
    return
  }
  emit('asignar', { indices: seleccionadas.value, comensal: n, unidades: {} })
  marcadas.value = []
}

function confirmarUnidades() {
  if (pendiente.value == null || !unidadesValidas.value) return
  const unidadesLimpias: Record<number, number> = {}
  for (const i of multiples.value) unidadesLimpias[i] = Number(unidades.value[i])
  emit('asignar', { indices: seleccionadas.value, comensal: pendiente.value, unidades: unidadesLimpias })
  pendiente.value = null
  marcadas.value = []
}

function cancelarUnidades() {
  pendiente.value = null
}

function euros(n: number): string {
  return n.toLocaleString('es-ES', { minimumFractionDigits: 2, maximumFractionDigits: 2 }) + ' €'
}

function comensalDe(i: number): number | null {
  return props.lineas[i]?.comensal ?? null
}

/** Cuántas líneas de producto quedan en la cuenta (las que se pueden cobrar por comensal). */
const productosEnCuenta = computed(() => props.lineas.filter((l) => !esLineaMensaje(l)).length)
</script>

<template>
  <section class="divide" :aria-label="traducir('Dividir cuenta por comensal')">
    <header>
      <h2>{{ traducir('Dividir cuenta') }}</h2>
      <button type="button" class="cerrar" :disabled="ocupado" @click="emit('cerrar')">{{ traducir('Salir de dividir') }}</button>
    </header>

    <p class="ayuda">
      {{ traducir('Marque los productos de cada persona y pulse su comensal. Después cobre a cada uno con su ticket o factura.') }}
    </p>

    <!-- Totales por comensal: cada uno se puede cobrar cuando tenga productos. -->
    <div class="comensales" role="list">
      <div v-for="t in totales" :key="t.comensal" class="comensal" role="listitem">
        <button
          type="button"
          class="asignar"
          :disabled="ocupado || seleccionadas.length === 0"
          :title="seleccionadas.length ? traducir('Asignar lo marcado a C{comensal}', { comensal: t.comensal }) : traducir('Marque productos primero')"
          @click="asignar(t.comensal)"
        >
          {{ traducir('Asignar a C') }}{{ t.comensal }}
        </button>
        <div class="total">
          <strong>{{ traducir('C') }}{{ t.comensal }}</strong>
          <span>{{ euros(t.importe) }}</span>
          <small>{{ t.lineas }} {{ traducir('prod.') }}</small>
        </div>
        <button
          type="button"
          class="cobrar"
          :disabled="ocupado || !puedeCobrar || t.lineas === 0"
          @click="emit('cobrar', t.comensal)"
        >
          {{ traducir('Cobrar C') }}{{ t.comensal }}
        </button>
      </div>
    </div>

    <!-- Preguntar unidades cuando alguna línea marcada tiene varias. -->
    <div v-if="pendiente != null" class="unidades" role="group" :aria-label="traducir('Unidades para el comensal')">
      <p>
        {{ traducir('Cuántas unidades van a') }} <strong>{{ traducir('C') }}{{ pendiente }}</strong>:
      </p>
      <ul>
        <li v-for="i in multiples" :key="i">
          <span>{{ lineas[i].descripcion || lineas[i].articulo }} {{ traducir('(de') }} {{ lineas[i].cantidad }})</span>
          <input
            v-model.number="unidades[i]"
            type="number"
            min="1"
            :max="lineas[i].cantidad"
            step="1"
            inputmode="numeric"
            :aria-label="traducir('Unidades de {producto} para C{comensal}', { producto: lineas[i].descripcion || lineas[i].articulo, comensal: pendiente })"
          />
        </li>
      </ul>
      <footer>
        <button type="button" @click="cancelarUnidades">{{ traducir('Cancelar') }}</button>
        <button type="button" class="primario" :disabled="!unidadesValidas || ocupado" @click="confirmarUnidades">
          {{ traducir('Asignar') }}
        </button>
      </footer>
    </div>

    <div class="lineas-bar">
      <button type="button" :disabled="ocupado || productosEnCuenta === 0" @click="marcarTodas">{{ traducir('Marcar todas') }}</button>
      <button type="button" :disabled="ocupado || seleccionadas.length === 0" @click="quitarMarcas">
        {{ traducir('Desmarcar') }}
      </button>
      <span>{{ seleccionadas.length }} {{ traducir('marcadas') }}</span>
    </div>

    <ul class="lista" :aria-label="traducir('Productos de la cuenta')">
      <li v-for="(l, i) in lineas" :key="`${l.nroLin}-${i}`" :class="{ mensaje: esLineaMensaje(l) }">
        <template v-if="esProducto(i)">
          <label class="fila">
            <input
              type="checkbox"
              :checked="marcadas.includes(i)"
              :disabled="ocupado"
              @change="marcar(i, ($event.target as HTMLInputElement).checked)"
            />
            <span class="nombre">
              {{ l.descripcion || l.articulo }}
              <small v-if="l.cantidad > 1">× {{ l.cantidad }}</small>
              <small v-if="l.impresaCocina" class="cocina">{{ traducir('en cocina') }}</small>
            </span>
            <span class="com" :class="{ sin: comensalDe(i) == null }">
              {{ comensalDe(i) != null ? traducir('C{i}', { i: comensalDe(i) }) : traducir('sin asignar') }}
            </span>
            <span class="importe">{{ euros(l.importe) }}</span>
          </label>
        </template>
        <template v-else>
          <span class="mensaje-ticket">{{ l.descripcion }}</span>
        </template>
      </li>
    </ul>
  </section>
</template>

<style scoped>
.divide {
  display: flex;
  flex-direction: column;
  gap: 0.6rem;
  background: #fff;
  color: #0f172a;
  border: 1px solid #cbd5e1;
  border-radius: 10px;
  padding: 0.75rem;
  box-sizing: border-box;
}
header {
  display: flex;
  justify-content: space-between;
  align-items: center;
  gap: 0.5rem;
}
h2 {
  margin: 0;
  font-size: 1.05rem;
}
.ayuda {
  margin: 0;
  color: #334155;
  font-size: 0.88rem;
}
button {
  min-height: 44px;
  border: 1px solid #64748b;
  background: #fff;
  border-radius: 6px;
  padding: 0.35rem 0.7rem;
  cursor: pointer;
  font: inherit;
}
button:disabled {
  opacity: 0.5;
  cursor: not-allowed;
}
.comensales {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(10rem, 1fr));
  gap: 0.5rem;
}
.comensal {
  display: flex;
  flex-direction: column;
  gap: 0.35rem;
  border: 1px solid #e2e8f0;
  border-radius: 8px;
  padding: 0.5rem;
}
.total {
  display: flex;
  flex-wrap: wrap;
  align-items: baseline;
  gap: 0.35rem;
}
.total small {
  color: #64748b;
}
.asignar {
  border-color: #93c5fd;
  background: #eff6ff;
  color: #1e3a8a;
  font-weight: 600;
}
.cobrar {
  border-color: #1d4ed8;
  background: #2563eb;
  color: #fff;
  font-weight: 600;
}
.unidades {
  border: 1px solid #fbbf24;
  background: #fffbeb;
  border-radius: 8px;
  padding: 0.6rem;
  display: flex;
  flex-direction: column;
  gap: 0.4rem;
}
.unidades p {
  margin: 0;
}
.unidades ul {
  list-style: none;
  margin: 0;
  padding: 0;
  display: flex;
  flex-direction: column;
  gap: 0.35rem;
}
.unidades li {
  display: flex;
  justify-content: space-between;
  align-items: center;
  gap: 0.5rem;
}
.unidades input {
  width: 5rem;
  min-height: 44px;
  font-size: 16px;
  border: 1px solid #cbd5e1;
  border-radius: 6px;
  padding: 0.3rem 0.4rem;
}
.unidades footer {
  display: flex;
  justify-content: flex-end;
  gap: 0.4rem;
}
.primario {
  border-color: #1d4ed8;
  background: #2563eb;
  color: #fff;
  font-weight: 600;
}
.lineas-bar {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 0.4rem;
  font-size: 0.9rem;
}
.lineas-bar span {
  color: #475569;
  margin-left: auto;
}
.lista {
  list-style: none;
  margin: 0;
  padding: 0;
  display: flex;
  flex-direction: column;
  gap: 0.2rem;
  max-height: 50vh;
  overflow: auto;
}
.fila {
  display: grid;
  grid-template-columns: auto 1fr auto auto;
  align-items: center;
  gap: 0.5rem;
  min-height: 44px;
  padding: 0.2rem 0.35rem;
  border-radius: 6px;
  cursor: pointer;
}
.fila:hover {
  background: #f1f5f9;
}
.fila input {
  width: 1.4rem;
  height: 1.4rem;
}
.nombre {
  display: flex;
  flex-wrap: wrap;
  gap: 0.35rem;
  align-items: baseline;
}
.nombre small {
  color: #64748b;
}
.cocina {
  color: #b45309;
}
.com {
  font-weight: 700;
  color: #1d4ed8;
  white-space: nowrap;
}
.com.sin {
  color: #b45309;
  font-weight: 400;
}
.importe {
  white-space: nowrap;
  font-variant-numeric: tabular-nums;
}
.mensaje-ticket {
  display: block;
  padding: 0.2rem 0.35rem;
  color: #475569;
  font-style: italic;
  font-size: 0.9rem;
}
</style>
