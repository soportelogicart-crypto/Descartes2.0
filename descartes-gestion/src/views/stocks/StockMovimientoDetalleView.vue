<script setup lang="ts">
import { traducir } from '@/i18n/traducir'
import { computed, onMounted, ref } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { api } from '@/api/client'
import {
  actualizarMovimientoStock,
  crearMovimientoStock,
  editarMovimientoStock,
  listarMovimientosStock,
  obtenerMovimientoStock,
  type AlmacenItem,
  type MovimientoStockLinea,
} from '@/api/stocks'
import { extractApiError } from '@/composables/extractApiError'
import { usePuestoContextoStore } from '@/stores/puestoContexto'

const route = useRoute()
const router = useRouter()
const puesto = usePuestoContextoStore()

const esNuevo = computed(() => !route.params.albaran)
const empresa = computed(() => String(route.params.empresa || puesto.empresaCodigo || '001'))
const albaran = computed(() => Number(route.params.albaran || 0))

const almacenes = ref<AlmacenItem[]>([])
const fechaAlbaran = ref(new Date().toISOString().slice(0, 10))
const suAlbaran = ref('')
const origenExterno = ref(true)
const almacenOrigen = ref(0)
const destinoExterno = ref(false)
const almacenDestino = ref(0)
const observaciones = ref('')
const actualizado = ref(false)
const lineas = ref<MovimientoStockLinea[]>([])

const cargando = ref(false)
const guardando = ref(false)
const actualizando = ref(false)
const error = ref<string | null>(null)
const aviso = ref<string | null>(null)

// Alta rápida de línea
const nuevoCodigo = ref('')
const nuevaCantidad = ref('1')
const nuevoPrecio = ref('')
const buscandoArt = ref(false)

const totalImporte = computed(() =>
  lineas.value.reduce((acc, l) => acc + Number(l.cantidad || 0) * Number(l.precio || 0), 0)
)

async function cargar() {
  cargando.value = true
  error.value = null
  try {
    if (esNuevo.value) {
      const lista = await listarMovimientosStock({ empresa: empresa.value })
      almacenes.value = lista.almacenes
      if (lista.almacenes.length) {
        almacenDestino.value = lista.almacenes[0].codigo
      }
    } else {
      const det = await obtenerMovimientoStock(empresa.value, albaran.value)
      almacenes.value = det.almacenes
      fechaAlbaran.value = det.cabecera.fechaAlbaran || new Date().toISOString().slice(0, 10)
      suAlbaran.value = det.cabecera.suAlbaran
      origenExterno.value = det.cabecera.origenExterno
      almacenOrigen.value = det.cabecera.almacenOrigen
      destinoExterno.value = det.cabecera.destinoExterno
      almacenDestino.value = det.cabecera.almacenDestino
      observaciones.value = det.cabecera.observaciones
      actualizado.value = det.cabecera.actualizado
      lineas.value = det.lineas.map((l) => ({ ...l }))
    }
  } catch (e) {
    error.value = extractApiError(e, traducir('No se pudo cargar el movimiento'))
  } finally {
    cargando.value = false
  }
}

onMounted(() => {
  void cargar()
})

async function anadirLinea() {
  const refArt = nuevoCodigo.value.trim()
  if (!refArt || buscandoArt.value) return
  const cant = Number(nuevaCantidad.value.replace(',traducir(', ').'))
  if (!Number.isFinite(cant) || cant <= 0) {
    error.value = traducir('La cantidad debe ser mayor que cero')
    return
  }

  buscandoArt.value = true
  error.value = null
  try {
    const { data } = await api.get('/api/mantenimiento/articulos', {
      params: { q: refArt, pageSize: 5 },
    })
    const encontrados = Array.isArray(data?.items) ? data.items : []
    const exacto =
      encontrados.find(
        (a: { codigo?: string }) => String(a.codigo ?? '').trim().toLowerCase() === refArt.toLowerCase()
      ) ?? encontrados[0]

    const codigo = exacto ? String(exacto.codigo ?? refArt).trim() : refArt
    const descripcion = exacto ? String(exacto.descripcion ?? '').trim() : ''
    const costeDefecto = exacto
      ? Number(exacto.precioCompra || exacto.precioMedio || 0)
      : 0
    const precio =
      nuevoPrecio.value.trim() !== ''
        ? Number(nuevoPrecio.value.replace(',', '.'))
        : costeDefecto

    lineas.value.push({
      articulo: codigo,
      descripcion,
      cantidad: cant,
      precio: Number.isFinite(precio) && precio >= 0 ? precio : 0,
    })

    nuevoCodigo.value = ''
    nuevaCantidad.value = '1'
    nuevoPrecio.value = ''
  } catch (e) {
    error.value = extractApiError(e, traducir('No se pudo buscar el artículo'))
  } finally {
    buscandoArt.value = false
  }
}

function quitarLinea(index: number) {
  lineas.value.splice(index, 1)
}

async function guardar() {
  if (guardando.value || actualizado.value) return
  error.value = null
  aviso.value = null
  guardando.value = true
  try {
    const payload = {
      empresa: empresa.value,
      fechaAlbaran: fechaAlbaran.value,
      suAlbaran: suAlbaran.value.trim(),
      origenExterno: origenExterno.value,
      almacenOrigen: origenExterno.value ? 0 : almacenOrigen.value,
      destinoExterno: destinoExterno.value,
      almacenDestino: destinoExterno.value ? 0 : almacenDestino.value,
      observaciones: observaciones.value.trim(),
      lineas: lineas.value.map((l) => ({
        articulo: l.articulo,
        descripcion: l.descripcion,
        cantidad: Number(l.cantidad),
        precio: Number(l.precio),
        lote: l.lote ?? '',
      })),
    }

    if (esNuevo.value) {
      const res = await crearMovimientoStock(payload)
      aviso.value = traducir('Movimiento #{albaran} guardado', { albaran: res.cabecera.albaran })
      void router.replace(
        `/stocks/movimientos/${encodeURIComponent(res.cabecera.empresa)}/${res.cabecera.albaran}`
      )
    } else {
      const res = await editarMovimientoStock(empresa.value, albaran.value, payload)
      lineas.value = res.lineas.map((l) => ({ ...l }))
      aviso.value = traducir('Movimiento #{albaran} guardado', { albaran: albaran.value })
    }
  } catch (e) {
    error.value = extractApiError(e, traducir('No se pudo guardar el movimiento'))
  } finally {
    guardando.value = false
  }
}

async function actualizarStock() {
  if (actualizando.value || actualizado.value || esNuevo.value) return
  if (!window.confirm(traducir('¿Actualizar este movimiento? Se modificará el stock y no podrá editarse después.'))) {
    return
  }
  actualizando.value = true
  error.value = null
  aviso.value = null
  try {
    const res = await actualizarMovimientoStock(empresa.value, albaran.value)
    actualizado.value = res.cabecera.actualizado
    aviso.value = res.mensaje || traducir('Movimiento actualizado y stock modificado')
  } catch (e) {
    error.value = extractApiError(e, traducir('No se pudo actualizar el stock'))
  } finally {
    actualizando.value = false
  }
}
</script>

<template>
  <div class="mov-page">
    <header class="page-head">
      <div>
        <h1>{{ esNuevo ? traducir('Nuevo movimiento de stock') : traducir('Movimiento de stock #{albaran}', { albaran }) }}</h1>
        <span class="badge" :class="actualizado ? 'badge-ok' : 'badge-pend'">
          {{ actualizado ? traducir('Actualizado (stock modificado)') : traducir('Pendiente de actualizar') }}
        </span>
      </div>
      <div class="head-acciones">
        <button type="button" class="btn-sec" @click="router.push('/stocks/movimientos')">
          {{ traducir('Volver al histórico') }}
        </button>
        <button
          v-if="!actualizado"
          type="button"
          class="btn-pri"
          :disabled="guardando || !lineas.length"
          @click="guardar"
        >
          {{ guardando ? traducir('Guardando…') : traducir('Guardar movimiento') }}
        </button>
        <button
          v-if="!esNuevo && !actualizado"
          type="button"
          class="btn-ok"
          :disabled="actualizando"
          @click="actualizarStock"
        >
          {{ actualizando ? traducir('Actualizando…') : traducir('Actualizar stock') }}
        </button>
      </div>
    </header>

    <p v-if="error" class="msg msg-err">{{ error }}</p>
    <p v-else-if="aviso" class="msg msg-ok">{{ aviso }}</p>

    <div v-if="cargando" class="vacio">{{ traducir('Cargando…') }}</div>

    <template v-else>
      <section class="cabecera-grid">
        <label class="campo">
          {{ traducir('Fecha') }}
          <input v-model="fechaAlbaran" type="date" class="ctrl" :disabled="actualizado" />
        </label>

        <label class="campo">
          {{ traducir('Su albarán / referencia') }}
          <input v-model="suAlbaran" type="text" class="ctrl" maxlength="20" :disabled="actualizado" />
        </label>

        <div class="campo">
          <span>{{ traducir('Origen') }}</span>
          <label class="chk">
            <input v-model="origenExterno" type="checkbox" :disabled="actualizado" />
            {{ traducir('Almacén exterior (no controlado)') }}
          </label>
          <select v-if="!origenExterno" v-model.number="almacenOrigen" class="ctrl" :disabled="actualizado">
            <option :value="0">{{ traducir('Seleccione almacén origen') }}</option>
            <option v-for="a in almacenes" :key="a.codigo" :value="a.codigo">
              {{ a.codigo }} — {{ a.descripcion }}
            </option>
          </select>
        </div>

        <div class="campo">
          <span>{{ traducir('Destino') }}</span>
          <label class="chk">
            <input v-model="destinoExterno" type="checkbox" :disabled="actualizado" />
            {{ traducir('Almacén exterior') }}
          </label>
          <select v-if="!destinoExterno" v-model.number="almacenDestino" class="ctrl" :disabled="actualizado">
            <option :value="0">{{ traducir('Seleccione almacén destino') }}</option>
            <option v-for="a in almacenes" :key="a.codigo" :value="a.codigo">
              {{ a.codigo }} — {{ a.descripcion }}
            </option>
          </select>
        </div>

        <label class="campo campo-ancho">
          {{ traducir('Observaciones') }}
          <input v-model="observaciones" type="text" class="ctrl" :disabled="actualizado" />
        </label>
      </section>

      <section v-if="!actualizado" class="alta-linea">
        <input
          v-model="nuevoCodigo"
          type="text"
          class="ctrl ctrl-art"
          :placeholder="traducir('Código de artículo o descripción…')"
          @keydown.enter.prevent="anadirLinea"
        />
        <input
          v-model="nuevaCantidad"
          type="text"
          inputmode="decimal"
          class="ctrl ctrl-num"
          :placeholder="traducir('Cantidad')"
          @keydown.enter.prevent="anadirLinea"
        />
        <input
          v-model="nuevoPrecio"
          type="text"
          inputmode="decimal"
          class="ctrl ctrl-num"
          :placeholder="traducir('Precio coste (auto)')"
          @keydown.enter.prevent="anadirLinea"
        />
        <button type="button" class="btn-pri" :disabled="buscandoArt" @click="anadirLinea">
          {{ buscandoArt ? '…' : traducir('Añadir producto') }}
        </button>
      </section>

      <section class="tabla-wrap">
        <table class="tabla">
          <thead>
            <tr>
              <th>{{ traducir('Artículo') }}</th>
              <th>{{ traducir('Descripción') }}</th>
              <th class="num">{{ traducir('Cantidad') }}</th>
              <th class="num">{{ traducir('Precio coste (€)') }}</th>
              <th class="num">{{ traducir('Importe (€)') }}</th>
              <th v-if="!actualizado"></th>
            </tr>
          </thead>
          <tbody>
            <tr v-if="!lineas.length">
              <td :colspan="actualizado ? 5 : 6" class="vacio-td">
                {{ traducir('Añade productos para valorar el movimiento.') }}
              </td>
            </tr>
            <tr v-for="(l, idx) in lineas" :key="`${l.articulo}-${idx}`">
              <td class="cod">{{ l.articulo }}</td>
              <td>{{ l.descripcion }}</td>
              <td class="num">
                <input
                  v-if="!actualizado"
                  v-model.number="l.cantidad"
                  type="number"
                  step="any"
                  min="0"
                  class="in-num"
                />
                <span v-else>{{ l.cantidad }}</span>
              </td>
              <td class="num">
                <input
                  v-if="!actualizado"
                  v-model.number="l.precio"
                  type="number"
                  step="any"
                  min="0"
                  class="in-num"
                />
                <span v-else>{{ l.precio.toFixed(4) }}</span>
              </td>
              <td class="num">{{ (Number(l.cantidad || 0) * Number(l.precio || 0)).toFixed(2) }} €</td>
              <td v-if="!actualizado" class="acc">
                <button type="button" class="btn-del" @click="quitarLinea(idx)">×</button>
              </td>
            </tr>
          </tbody>
          <tfoot>
            <tr>
              <td colspan="4" class="num"><strong>{{ traducir('Total valorado a coste') }}</strong></td>
              <td class="num"><strong>{{ totalImporte.toFixed(2) }} €</strong></td>
              <td v-if="!actualizado"></td>
            </tr>
          </tfoot>
        </table>
      </section>
    </template>
  </div>
</template>

<style scoped>
.mov-page { padding: 14px; display: flex; flex-direction: column; gap: 12px; }
.page-head { display: flex; flex-wrap: wrap; justify-content: space-between; align-items: center; gap: 10px; }
.page-head h1 { margin: 0 0 4px; font-size: 1.2rem; color: #0f172a; }
.head-acciones { display: flex; gap: 8px; flex-wrap: wrap; }
.badge { padding: 2px 8px; border-radius: 999px; font-size: 0.78rem; font-weight: 600; }
.badge-ok { background: #dcfce7; color: #15803d; }
.badge-pend { background: #fef3c7; color: #b45309; }
.cabecera-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 10px; background: #fff; border: 1px solid #e2e8f0; border-radius: 8px; padding: 12px; }
.campo { display: flex; flex-direction: column; gap: 4px; font-size: 0.84rem; font-weight: 600; color: #334155; }
.campo-ancho { grid-column: 1 / -1; }
.chk { display: flex; align-items: center; gap: 6px; font-weight: 500; font-size: 0.84rem; color: #0f172a; }
.ctrl { height: 36px; padding: 0 10px; border: 1px solid #cbd5e1; border-radius: 7px; background: #fff; font-size: 0.88rem; }
.alta-linea { display: flex; flex-wrap: wrap; gap: 8px; align-items: center; background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 8px; padding: 10px; }
.ctrl-art { flex: 1 1 240px; }
.ctrl-num { width: 130px; }
.btn-pri { height: 36px; padding: 0 14px; border: 0; border-radius: 7px; background: #2563eb; color: #fff; font-weight: 600; cursor: pointer; }
.btn-ok { height: 36px; padding: 0 14px; border: 0; border-radius: 7px; background: #16a34a; color: #fff; font-weight: 600; cursor: pointer; }
.btn-sec { height: 36px; padding: 0 12px; border: 1px solid #cbd5e1; border-radius: 7px; background: #fff; color: #0f172a; font-weight: 600; cursor: pointer; }
.btn-pri:disabled, .btn-ok:disabled { opacity: 0.55; cursor: default; }
.msg { margin: 0; padding: 8px 10px; border-radius: 7px; font-size: 0.88rem; }
.msg-err { background: #fef2f2; color: #b91c1c; border: 1px solid #fecaca; }
.msg-ok { background: #f0fdf4; color: #15803d; border: 1px solid #bbf7d0; }
.vacio { padding: 30px; text-align: center; color: #64748b; }
.tabla-wrap { overflow: auto; background: #fff; border: 1px solid #e2e8f0; border-radius: 8px; }
.tabla { width: 100%; border-collapse: collapse; font-size: 0.86rem; }
.tabla th, .tabla td { padding: 8px 10px; border-bottom: 1px solid #f1f5f9; text-align: left; }
.tabla th { background: #f8fafc; font-weight: 600; color: #334155; }
.vacio-td { text-align: center !important; color: #64748b; padding: 20px !important; }
.num { text-align: right !important; font-variant-numeric: tabular-nums; }
.cod { font-weight: 700; }
.in-num { width: 95px; height: 30px; padding: 0 6px; text-align: right; border: 1px solid #cbd5e1; border-radius: 6px; }
.btn-del { border: 1px solid #fecaca; background: #fff; color: #b91c1c; border-radius: 6px; padding: 2px 8px; cursor: pointer; }
</style>
