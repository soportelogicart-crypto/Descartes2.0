<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import { traducir as tx } from '@/i18n/traducir'
import { useRouter } from 'vue-router'
import {
  eliminarMovimientoStock,
  generarRecargaOptimo,
  listarMovimientosStock,
  type AlmacenItem,
  type MovimientoStockCabecera,
} from '@/api/stocks'
import { extractApiError } from '@/composables/extractApiError'
import { usePuestoContextoStore } from '@/stores/puestoContexto'

const router = useRouter()
const puesto = usePuestoContextoStore()
const empresa = computed(() => puesto.empresaCodigo || '001')

const items = ref<MovimientoStockCabecera[]>([])
const almacenes = ref<AlmacenItem[]>([])
const cargando = ref(false)
const error = ref<string | null>(null)
const aviso = ref<string | null>(null)

const filtroAlmacen = ref(0)
const filtroEstado = ref<'' | '0' | '1'>('')
const filtroDesde = ref('')
const filtroHasta = ref('')
const filtroTexto = ref('')

// Modal de generación de recarga al óptimo
const recargaAbierta = ref(false)
const recargaDestino = ref(0)
const recargaOrigenExterno = ref(true)
const recargaOrigen = ref(0)
const recargaObs = ref(tx('Recarga automática al stock óptimo'))
const generandoRecarga = ref(false)

async function cargar() {
  cargando.value = true
  error.value = null
  try {
    const res = await listarMovimientosStock({
      empresa: empresa.value,
      almacen: filtroAlmacen.value || undefined,
      actualizado: filtroEstado.value,
      desde: filtroDesde.value || undefined,
      hasta: filtroHasta.value || undefined,
      q: filtroTexto.value.trim() || undefined,
    })
    items.value = res.items
    almacenes.value = res.almacenes
    if (!recargaDestino.value && res.almacenes.length) {
      recargaDestino.value = res.almacenes[0].codigo
    }
  } catch (e) {
    error.value = extractApiError(e, tx('No se pudo cargar el histórico de movimientos'))
  } finally {
    cargando.value = false
  }
}

onMounted(() => {
  void cargar()
})

function nuevoMovimiento() {
  void router.push('/stocks/movimientos/nuevo')
}

function abrirMovimiento(m: MovimientoStockCabecera) {
  void router.push(`/stocks/movimientos/${encodeURIComponent(m.empresa)}/${m.albaran}`)
}

async function borrar(m: MovimientoStockCabecera) {
  if (m.actualizado) return
  if (!window.confirm(tx('¿Eliminar el movimiento #{albaran}?', { albaran: m.albaran }))) return
  error.value = null
  try {
    await eliminarMovimientoStock(m.empresa, m.albaran)
    aviso.value = tx('Movimiento #{albaran} eliminado', { albaran: m.albaran })
    await cargar()
  } catch (e) {
    error.value = extractApiError(e, tx('No se pudo eliminar el movimiento'))
  }
}

async function confirmarRecarga() {
  if (!recargaDestino.value || generandoRecarga.value) return
  generandoRecarga.value = true
  error.value = null
  try {
    const res = await generarRecargaOptimo({
      empresa: empresa.value,
      almacenDestino: recargaDestino.value,
      origenExterno: recargaOrigenExterno.value,
      almacenOrigen: recargaOrigenExterno.value ? 0 : recargaOrigen.value,
      observaciones: recargaObs.value.trim(),
    })
    recargaAbierta.value = false
    void router.push(
      `/stocks/movimientos/${encodeURIComponent(res.cabecera.empresa)}/${res.cabecera.albaran}`
    )
  } catch (e) {
    error.value = extractApiError(e, tx('No se pudo generar el movimiento de recarga'))
  } finally {
    generandoRecarga.value = false
  }
}
</script>

<template>
  <div class="stocks-page">
    <header class="page-head">
      <div>
        <h1>{{ tx('Movimientos de stock') }}</h1>
        <p class="sub">{{ tx('Histórico de entradas, salidas y traspasos valorados a precio de coste.') }}</p>
      </div>
      <div class="head-acciones">
        <button type="button" class="btn-sec" @click="recargaAbierta = true">
          {{ tx('Generar recarga al óptimo') }}
        </button>
        <button type="button" class="btn-pri" @click="nuevoMovimiento">
          + {{ tx('Nuevo movimiento') }}
        </button>
      </div>
    </header>

    <section class="filtros">
      <select v-model.number="filtroAlmacen" class="ctrl" @change="cargar">
        <option :value="0">{{ tx('Todos los almacenes') }}</option>
        <option v-for="a in almacenes" :key="a.codigo" :value="a.codigo">
          {{ a.codigo }} — {{ a.descripcion }}
        </option>
      </select>

      <select v-model="filtroEstado" class="ctrl" @change="cargar">
        <option value="">{{ tx('Todos los estados') }}</option>
        <option value="0">{{ tx('Pendiente de actualizar') }}</option>
        <option value="1">{{ tx('Actualizado') }}</option>
      </select>

      <input v-model="filtroDesde" type="date" class="ctrl" :title="tx('Desde')" @change="cargar" />
      <input v-model="filtroHasta" type="date" class="ctrl" :title="tx('Hasta')" @change="cargar" />
      <input
        v-model="filtroTexto"
        type="search"
        class="ctrl ctrl-q"
        :placeholder="tx('Buscar nº, su albarán u observaciones…')"
        @keydown.enter.prevent="cargar"
      />
      <button type="button" class="btn-sec" @click="cargar">{{ tx('Filtrar') }}</button>
    </section>

    <p v-if="error" class="msg msg-err">{{ error }}</p>
    <p v-else-if="aviso" class="msg msg-ok">{{ aviso }}</p>

    <div v-if="cargando" class="vacio">{{ tx('Cargando movimientos…') }}</div>
    <div v-else-if="!items.length" class="vacio">{{ tx('No hay movimientos de stock con los filtros actuales.') }}</div>

    <div v-else class="tabla-wrap">
      <table class="tabla">
        <thead>
          <tr>
            <th>{{ tx('Nº') }}</th>
            <th>{{ tx('Fecha') }}</th>
            <th>{{ tx('Origen') }}</th>
            <th>{{ tx('Destino') }}</th>
            <th>{{ tx('Líneas') }}</th>
            <th class="num">{{ tx('Importe coste') }}</th>
            <th>{{ tx('Estado') }}</th>
            <th>{{ tx('Observaciones') }}</th>
            <th></th>
          </tr>
        </thead>
        <tbody>
          <tr v-for="m in items" :key="`${m.empresa}-${m.albaran}`">
            <td class="cod">#{{ m.albaran }}</td>
            <td>{{ m.fechaAlbaran }}</td>
            <td>{{ m.almacenOrigenNombre || (m.almacenOrigen ? tx('Almacén {almacen}', { almacen: m.almacenOrigen }) : tx('Almacén exterior')) }}</td>
            <td>{{ m.almacenDestinoNombre || (m.almacenDestino ? tx('Almacén {almacen}', { almacen: m.almacenDestino }) : tx('Almacén exterior')) }}</td>
            <td>{{ m.numLineas ?? 0 }}</td>
            <td class="num">{{ m.importeAlb.toFixed(2) }} €</td>
            <td>
              <span class="badge" :class="m.actualizado ? 'badge-ok' : 'badge-pend'">
                {{ m.actualizado ? tx('Actualizado') : tx('Pendiente') }}
              </span>
            </td>
            <td class="obs">{{ m.observaciones }}</td>
            <td class="acc">
              <button type="button" class="btn-sm" @click="abrirMovimiento(m)">
                {{ m.actualizado ? tx('Ver') : tx('Editar') }}
              </button>
              <button v-if="!m.actualizado" type="button" class="btn-sm btn-del" @click="borrar(m)">
                {{ tx('Eliminar') }}
              </button>
            </td>
          </tr>
        </tbody>
      </table>
    </div>

    <div v-if="recargaAbierta" class="modal-bg" @click.self="recargaAbierta = false">
      <form class="modal-box" @submit.prevent="confirmarRecarga">
        <h2>{{ tx('Generar recarga al stock óptimo') }}</h2>
        <p class="sub">
          {{ tx('Crea un movimiento pendiente con las unidades que faltan desde el stock actual hasta el stock óptimo configurado.') }}
        </p>

        <label class="campo">
          {{ tx('Almacén de destino') }}
          <select v-model.number="recargaDestino" class="ctrl" required>
            <option v-for="a in almacenes" :key="a.codigo" :value="a.codigo">
              {{ a.codigo }} — {{ a.descripcion }}
            </option>
          </select>
        </label>

        <label class="campo-chk">
          <input v-model="recargaOrigenExterno" type="checkbox" />
          {{ tx('Entrada desde almacén exterior (no controlado)') }}
        </label>

        <label v-if="!recargaOrigenExterno" class="campo">
          {{ tx('Almacén de origen') }}
          <select v-model.number="recargaOrigen" class="ctrl" required>
            <option :value="0">{{ tx('Seleccione almacén origen') }}</option>
            <option v-for="a in almacenes" :key="a.codigo" :value="a.codigo">
              {{ a.codigo }} — {{ a.descripcion }}
            </option>
          </select>
        </label>

        <label class="campo">
          {{ tx('Observaciones') }}
          <input v-model="recargaObs" type="text" class="ctrl" />
        </label>

        <div class="modal-foot">
          <button type="button" class="btn-sec" @click="recargaAbierta = false">{{ tx('Cancelar') }}</button>
          <button type="submit" class="btn-pri" :disabled="generandoRecarga">
            {{ generandoRecarga ? tx('Generando…') : tx('Generar movimiento') }}
          </button>
        </div>
      </form>
    </div>
  </div>
</template>

<style scoped>
.stocks-page { padding: 14px; display: flex; flex-direction: column; gap: 12px; }
.page-head { display: flex; flex-wrap: wrap; justify-content: space-between; align-items: center; gap: 10px; }
.page-head h1 { margin: 0; font-size: 1.2rem; color: #0f172a; }
.sub { margin: 2px 0 0; font-size: 0.86rem; color: #475569; }
.head-acciones { display: flex; gap: 8px; flex-wrap: wrap; }
.filtros { display: flex; flex-wrap: wrap; gap: 8px; align-items: center; }
.ctrl { height: 36px; padding: 0 10px; border: 1px solid #cbd5e1; border-radius: 7px; background: #fff; font-size: 0.88rem; }
.ctrl-q { flex: 1 1 220px; }
.btn-pri { height: 36px; padding: 0 14px; border: 0; border-radius: 7px; background: #2563eb; color: #fff; font-weight: 600; cursor: pointer; }
.btn-sec { height: 36px; padding: 0 12px; border: 1px solid #cbd5e1; border-radius: 7px; background: #fff; color: #0f172a; font-weight: 600; cursor: pointer; }
.msg { margin: 0; padding: 8px 10px; border-radius: 7px; font-size: 0.88rem; }
.msg-err { background: #fef2f2; color: #b91c1c; border: 1px solid #fecaca; }
.msg-ok { background: #f0fdf4; color: #15803d; border: 1px solid #bbf7d0; }
.vacio { padding: 30px; text-align: center; color: #64748b; background: #fff; border: 1px dashed #cbd5e1; border-radius: 8px; }
.tabla-wrap { overflow: auto; background: #fff; border: 1px solid #e2e8f0; border-radius: 8px; }
.tabla { width: 100%; border-collapse: collapse; font-size: 0.86rem; }
.tabla th, .tabla td { padding: 8px 10px; border-bottom: 1px solid #f1f5f9; text-align: left; }
.tabla th { background: #f8fafc; font-weight: 600; color: #334155; }
.num { text-align: right !important; font-variant-numeric: tabular-nums; }
.cod { font-weight: 700; }
.obs { max-width: 240px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; color: #475569; }
.badge { padding: 2px 8px; border-radius: 999px; font-size: 0.76rem; font-weight: 600; }
.badge-ok { background: #dcfce7; color: #15803d; }
.badge-pend { background: #fef3c7; color: #b45309; }
.acc { display: flex; gap: 6px; justify-content: flex-end; }
.btn-sm { padding: 4px 10px; border: 1px solid #cbd5e1; border-radius: 6px; background: #fff; cursor: pointer; font-size: 0.8rem; }
.btn-del { color: #b91c1c; border-color: #fecaca; }
.modal-bg { position: fixed; inset: 0; z-index: 50; background: rgba(15, 23, 42, 0.45); display: flex; align-items: center; justify-content: center; padding: 16px; }
.modal-box { width: 100%; max-width: 460px; background: #fff; border-radius: 10px; padding: 18px; display: flex; flex-direction: column; gap: 12px; }
.modal-box h2 { margin: 0; font-size: 1.05rem; }
.campo { display: flex; flex-direction: column; gap: 4px; font-size: 0.85rem; font-weight: 600; color: #334155; }
.campo-chk { display: flex; align-items: center; gap: 8px; font-size: 0.88rem; color: #0f172a; }
.modal-foot { display: flex; justify-content: flex-end; gap: 8px; margin-top: 4px; }
</style>
