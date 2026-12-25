<script setup lang="ts">
import { onMounted, ref } from 'vue'
import { traducir as tx } from '@/i18n/traducir'
import {
  guardarMinimoStock,
  listarMinimosStock,
  type AlmacenItem,
  type StockMinimoItem,
} from '@/api/stocks'
import { extractApiError } from '@/composables/extractApiError'

const almacen = ref(0)
const almacenes = ref<AlmacenItem[]>([])
const items = ref<StockMinimoItem[]>([])
const q = ref('')
const soloBajoMinimo = ref(false)
const soloConfigurados = ref(false)
const cargando = ref(false)
const guardandoCodigo = ref<string | null>(null)
const error = ref<string | null>(null)
const aviso = ref<string | null>(null)

async function cargar() {
  cargando.value = true
  error.value = null
  try {
    const res = await listarMinimosStock({
      almacen: almacen.value || undefined,
      q: q.value.trim() || undefined,
      soloBajoMinimo: soloBajoMinimo.value,
      soloConfigurados: soloConfigurados.value,
    })
    almacen.value = res.almacen
    almacenes.value = res.almacenes
    items.value = res.items
  } catch (e) {
    error.value = extractApiError(e, tx('No se pudieron cargar los mínimos y óptimos'))
  } finally {
    cargando.value = false
  }
}

onMounted(() => {
  void cargar()
})

async function guardarFila(item: StockMinimoItem) {
  if (!almacen.value || guardandoCodigo.value) return
  guardandoCodigo.value = item.articulo
  error.value = null
  aviso.value = null
  try {
    await guardarMinimoStock({
      almacen: almacen.value,
      articulo: item.articulo,
      minimo: Number(item.minimo || 0),
      optimo: Number(item.optimo || 0),
    })
    item.bajoMinimo = item.minimo > 0 && item.stockActual < item.minimo
    item.faltaOptimo = item.optimo > 0 && item.stockActual < item.optimo
      ? Math.round((item.optimo - item.stockActual) * 10000) / 10000
      : 0
    aviso.value = tx('{articulo}: mínimo {minimo}, óptimo {optimo}', { articulo: item.articulo, minimo: item.minimo, optimo: item.optimo })
  } catch (e) {
    error.value = extractApiError(e, tx('No se pudo guardar {articulo}', { articulo: item.articulo }))
  } finally {
    guardandoCodigo.value = null
  }
}
</script>

<template>
  <div class="minimos-page">
    <header class="page-head">
      <div>
        <h1>{{ tx('Stock mínimo y óptimo por almacén') }}</h1>
        <p class="sub">
          {{ tx('Define el stock mínimo (para avisos) y el óptimo (para generar recargas automáticas).') }}
        </p>
      </div>
    </header>

    <section class="filtros">
      <select v-model.number="almacen" class="ctrl" @change="cargar">
        <option v-for="a in almacenes" :key="a.codigo" :value="a.codigo">
          {{ a.codigo }} — {{ a.descripcion }}
        </option>
      </select>

      <input
        v-model="q"
        type="search"
        class="ctrl ctrl-q"
        :placeholder="tx('Buscar código o descripción…')"
        @keydown.enter.prevent="cargar"
      />

      <label class="chk">
        <input v-model="soloBajoMinimo" type="checkbox" @change="cargar" />
        {{ tx('Solo bajo mínimos') }}
      </label>

      <label class="chk">
        <input v-model="soloConfigurados" type="checkbox" @change="cargar" />
        {{ tx('Solo con mínimo/óptimo') }}
      </label>

      <button type="button" class="btn-sec" @click="cargar">{{ tx('Buscar') }}</button>
    </section>

    <p v-if="error" class="msg msg-err">{{ error }}</p>
    <p v-else-if="aviso" class="msg msg-ok">{{ aviso }}</p>

    <div v-if="cargando" class="vacio">{{ tx('Cargando artículos…') }}</div>
    <div v-else-if="!items.length" class="vacio">{{ tx('No hay artículos con los filtros actuales.') }}</div>

    <div v-else class="tabla-wrap">
      <table class="tabla">
        <thead>
          <tr>
            <th>{{ tx('Artículo') }}</th>
            <th>{{ tx('Descripción') }}</th>
            <th class="num">{{ tx('Stock actual') }}</th>
            <th class="num">{{ tx('Mínimo') }}</th>
            <th class="num">{{ tx('Óptimo') }}</th>
            <th class="num">{{ tx('Falta al óptimo') }}</th>
            <th>{{ tx('Estado') }}</th>
            <th></th>
          </tr>
        </thead>
        <tbody>
          <tr v-for="it in items" :key="it.articulo" :class="{ 'fila-alerta': it.bajoMinimo }">
            <td class="cod">{{ it.articulo }}</td>
            <td>{{ it.descripcion }}</td>
            <td class="num">{{ it.stockActual }}</td>
            <td class="num">
              <input v-model.number="it.minimo" type="number" step="any" min="0" class="in-num" />
            </td>
            <td class="num">
              <input v-model.number="it.optimo" type="number" step="any" min="0" class="in-num" />
            </td>
            <td class="num">{{ it.faltaOptimo > 0 ? it.faltaOptimo : '—' }}</td>
            <td>
              <span v-if="it.bajoMinimo" class="badge-alerta">{{ tx('Bajo mínimo') }}</span>
              <span v-else class="badge-ok">{{ tx('OK') }}</span>
            </td>
            <td>
              <button
                type="button"
                class="btn-sm"
                :disabled="guardandoCodigo === it.articulo"
                @click="guardarFila(it)"
              >
                {{ guardandoCodigo === it.articulo ? '…' : tx('Guardar') }}
              </button>
            </td>
          </tr>
        </tbody>
      </table>
    </div>
  </div>
</template>

<style scoped>
.minimos-page { padding: 14px; display: flex; flex-direction: column; gap: 12px; }
.page-head h1 { margin: 0; font-size: 1.2rem; color: #0f172a; }
.sub { margin: 2px 0 0; font-size: 0.86rem; color: #475569; }
.filtros { display: flex; flex-wrap: wrap; gap: 10px; align-items: center; }
.ctrl { height: 36px; padding: 0 10px; border: 1px solid #cbd5e1; border-radius: 7px; background: #fff; font-size: 0.88rem; }
.ctrl-q { flex: 1 1 220px; }
.chk { display: flex; align-items: center; gap: 6px; font-size: 0.86rem; color: #334155; }
.btn-sec { height: 36px; padding: 0 12px; border: 1px solid #cbd5e1; border-radius: 7px; background: #fff; font-weight: 600; cursor: pointer; }
.msg { margin: 0; padding: 8px 10px; border-radius: 7px; font-size: 0.88rem; }
.msg-err { background: #fef2f2; color: #b91c1c; border: 1px solid #fecaca; }
.msg-ok { background: #f0fdf4; color: #15803d; border: 1px solid #bbf7d0; }
.vacio { padding: 30px; text-align: center; color: #64748b; background: #fff; border: 1px dashed #cbd5e1; border-radius: 8px; }
.tabla-wrap { overflow: auto; background: #fff; border: 1px solid #e2e8f0; border-radius: 8px; }
.tabla { width: 100%; border-collapse: collapse; font-size: 0.86rem; }
.tabla th, .tabla td { padding: 7px 10px; border-bottom: 1px solid #f1f5f9; text-align: left; }
.tabla th { background: #f8fafc; font-weight: 600; color: #334155; }
.fila-alerta { background: #fff7ed; }
.num { text-align: right !important; font-variant-numeric: tabular-nums; }
.cod { font-weight: 700; }
.in-num { width: 88px; height: 30px; padding: 0 6px; text-align: right; border: 1px solid #cbd5e1; border-radius: 6px; }
.badge-alerta { padding: 2px 8px; border-radius: 999px; font-size: 0.76rem; font-weight: 600; background: #fee2e2; color: #b91c1c; }
.badge-ok { padding: 2px 8px; border-radius: 999px; font-size: 0.76rem; font-weight: 600; background: #dcfce7; color: #15803d; }
.btn-sm { padding: 4px 10px; border: 1px solid #2563eb; border-radius: 6px; background: #2563eb; color: #fff; cursor: pointer; font-size: 0.8rem; font-weight: 600; }
</style>
