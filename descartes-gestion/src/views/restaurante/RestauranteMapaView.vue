<script setup lang="ts">
import { traducir } from '@/i18n/traducir'
import { computed, onActivated, onDeactivated, onMounted, onUnmounted, ref } from 'vue'
import { useRouter } from 'vue-router'
import { abrirMesaRestaurante, obtenerMapaRestaurante } from '@/api/restaurante'
import RestauranteAdorno from '@/components/restaurante/RestauranteAdorno.vue'
import RestauranteMesaFigura from '@/components/restaurante/RestauranteMesaFigura.vue'
import { extractApiError } from '@/composables/extractApiError'
import { usePuestoContextoStore } from '@/stores/puestoContexto'
import { useRestauranteCuentaStore } from '@/stores/restauranteCuenta'
import { useSkinTiendaStore } from '@/stores/skinTienda'
import type { RestMapa, RestMesa } from '@/types/restaurante'

const skinTienda = useSkinTiendaStore()
const puesto = usePuestoContextoStore()
const cuentaStore = useRestauranteCuentaStore()
const router = useRouter()

const mapa = ref<RestMapa | null>(null)
const salaActiva = ref<number | null>(null)
const cargando = ref(false)
const error = ref<string | null>(null)
const aviso = ref<string | null>(null)
const mesaSeleccionada = ref<RestMesa | null>(null)
const errorModal = ref<string | null>(null)
const abriendo = ref(false)
let temporizador: number | undefined

const empresa = computed(() => puesto.empresaCodigo?.trim() ?? '')
const codigoPuesto = computed(() => puesto.puestoCodigo?.trim() ?? '')
const salas = computed(() => mapa.value?.salas ?? [])
const salaActual = computed(() => salas.value.find((s) => s.sala === salaActiva.value) ?? salas.value[0] ?? null)
const mesasDeSala = computed(() =>
  (mapa.value?.mesas ?? []).filter((m) => salaActual.value && m.sala === salaActual.value.sala)
)
const adornosDeSala = computed(() =>
  (mapa.value?.adornos ?? []).filter((a) => salaActual.value && a.sala === salaActual.value.sala)
)
const comensalesPosibles = computed(() => {
  const max = Math.max(mesaSeleccionada.value?.asientos ?? 4, 8)
  return Array.from({ length: max }, (_, i) => i + 1)
})

/** Mesas con cuenta abierta de cada sala (se muestra en pequeño junto al nombre de la sala). */
const abiertasPorSala = computed(() => {
  const cuentas = new Map<number, number>()
  for (const m of mapa.value?.mesas ?? []) {
    if (m.ocupada) cuentas.set(m.sala, (cuentas.get(m.sala) ?? 0) + 1)
  }
  return cuentas
})

/** Sillas que se dibujan: los comensales de la cuenta abierta; libre, los asientos de la mesa. */
function sillasDe(m: RestMesa): number {
  const comensales = m.ocupada ? Number(m.cuenta?.comensales) || 0 : 0
  return comensales > 0 ? comensales : m.asientos
}

function estilosMesa(
  m: { x: number; y: number; ancho: number; alto: number },
  sala: { ancho: number; alto: number }
): Record<string, string> {
  return {
    left: `${(m.x / sala.ancho) * 100}%`,
    top: `${(m.y / sala.alto) * 100}%`,
    width: `${(m.ancho / sala.ancho) * 100}%`,
    height: `${(m.alto / sala.alto) * 100}%`,
  }
}

const horaPlano = computed(() => {
  const t = mapa.value?.actualizado ? new Date(mapa.value.actualizado) : null
  return t && !Number.isNaN(t.getTime())
    ? t.toLocaleTimeString('es-ES', { hour: '2-digit', minute: '2-digit' })
    : ''
})

function importe(v: number): string {
  return v.toLocaleString('es-ES', { style: 'currency', currency: 'EUR' })
}

async function cargar(silencioso = false) {
  if (!empresa.value) {
    error.value = traducir('Configure la tienda y el puesto del equipo para usar el restaurante.')
    return
  }
  if (!silencioso) cargando.value = true
  try {
    mapa.value = await obtenerMapaRestaurante(empresa.value)
    error.value = null
    if (salaActiva.value === null || !mapa.value.salas.some((s) => s.sala === salaActiva.value)) {
      salaActiva.value = mapa.value.salas[0]?.sala ?? null
    }
    if (mesaSeleccionada.value) {
      mesaSeleccionada.value = mapa.value.mesas.find((m) => m.mesa === mesaSeleccionada.value?.mesa) ?? null
    }
  } catch (e: unknown) {
    error.value = extractApiError(e, traducir('No se pudo cargar el restaurante'))
  } finally {
    cargando.value = false
  }
}

function irACuenta(mesa: number) {
  mesaSeleccionada.value = null
  return router.push(`/restaurante/mesa/${mesa}`)
}

// Mesa ocupada: directa a su cuenta. Mesa libre: solo se pregunta cuántos comensales.
function pulsarMesa(m: RestMesa) {
  aviso.value = null
  errorModal.value = null
  if (m.ocupada) {
    void irACuenta(m.mesa)
    return
  }
  mesaSeleccionada.value = m
}

async function abrir(comensales: number) {
  const m = mesaSeleccionada.value
  if (!m || abriendo.value) return
  if (!codigoPuesto.value) {
    errorModal.value = traducir('Configure el puesto del equipo antes de abrir una mesa.')
    return
  }
  errorModal.value = null
  abriendo.value = true
  try {
    const tarifa = mapa.value?.salas.find((s) => s.sala === m.sala)?.tarifa
    await abrirMesaRestaurante(empresa.value, codigoPuesto.value, m.mesa, comensales, tarifa)
    await irACuenta(m.mesa)
  } catch (e: unknown) {
    errorModal.value = extractApiError(e, traducir('No se pudo abrir la mesa'))
    // El mapa estaba desactualizado (p. ej. otro equipo abrió la mesa): se refresca y, si ya
    // tiene cuenta, se entra directamente en ella.
    await cargar(true)
    const actual = mapa.value?.mesas.find((x) => x.mesa === m.mesa)
    if (actual?.ocupada && actual.cuenta) {
      errorModal.value = null
      await irACuenta(m.mesa)
    }
  } finally {
    abriendo.value = false
  }
}

function pararTemporizador() {
  if (temporizador !== undefined) window.clearInterval(temporizador)
  temporizador = undefined
}

function arrancarTemporizador() {
  pararTemporizador()
  temporizador = window.setInterval(() => {
    if (!abriendo.value) void cargar(true)
  }, 20000)
}

// AppLayout cachea las vistas (KeepAlive): al volver del cuadro de cuenta o de otra
// sección hay que releer el mapa, si no sale la mesa como libre aunque tenga cuenta.
let primeraActivacion = true
onMounted(() => {
  void cargar()
})
onActivated(() => {
  // Al volver (p. ej. tras guardar la cuenta) se entra siempre en el mapa limpio, sin cuadros abiertos.
  mesaSeleccionada.value = null
  errorModal.value = null
  // Mensaje que deja la cuenta al guardar (p. ej. «enviado a cocina»).
  if (cuentaStore.avisoMapa) {
    aviso.value = cuentaStore.avisoMapa
    cuentaStore.avisoMapa = null
  }
  if (!primeraActivacion) void cargar()
  primeraActivacion = false
  arrancarTemporizador()
})
onDeactivated(pararTemporizador)
onUnmounted(pararTemporizador)
</script>

<template>
  <div class="rest" :style="skinTienda.skin.vars">
    <header class="rest-cabecera">
      <div class="rest-salas" role="tablist">
        <button
          v-for="s in salas"
          :key="s.sala"
          type="button"
          role="tab"
          class="rest-sala-tab"
          :class="{ activa: salaActual?.sala === s.sala }"
          :aria-selected="salaActual?.sala === s.sala"
          @click="salaActiva = s.sala"
        >
          {{ s.nombre || traducir('Sala {sala}', { sala: s.sala }) }}
          <small
            class="rest-sala-abiertas"
            :class="{ ninguna: !abiertasPorSala.get(s.sala) }"
            :title="traducir('{n} mesa(s) abierta(s)', { n: abiertasPorSala.get(s.sala) ?? 0 })"
          >{{ abiertasPorSala.get(s.sala) ?? 0 }}</small>
        </button>
      </div>
      <div class="rest-acciones">
        <button type="button" class="rest-btn" :disabled="cargando" @click="cargar()">
          {{ cargando ? traducir('Cargando…') : traducir('Actualizar') }}
        </button>
      </div>
    </header>
    <img v-if="skinTienda.skin.separador" class="rest-separador" :src="skinTienda.skin.separador" alt="" />

    <p v-if="error" class="rest-error" role="alert">{{ error }}</p>
    <p v-if="mapa?.offline" class="rest-aviso" role="status">
      {{ traducir('Sin conexión: se muestra el plano guardado') }}{{ horaPlano ? traducir(' a las {hora}', { hora: horaPlano }) : '' }}{{ traducir('. Las cuentas abiertas en otros equipos pueden no estar al día; las de este equipo se envían al cobrarlas.') }}
    </p>
    <p v-if="aviso" class="rest-aviso" role="status" @click="aviso = null">{{ aviso }}</p>

    <p v-if="!error && mapa && salas.length === 0" class="rest-vacio">
      {{ traducir('Esta tienda aún no tiene salas. Créelas desde el menú, en Restaurante › Salas y mesas.') }}
    </p>

    <div v-if="salaActual" class="rest-plano-wrap">
      <div
        class="rest-plano"
        :style="{
          aspectRatio: `${salaActual.ancho} / ${salaActual.alto}`,
          '--proporcion': String(salaActual.ancho / salaActual.alto),
        }"
      >
        <div
          v-for="a in adornosDeSala"
          :key="`adorno-${a.id}`"
          class="rest-adorno"
          :style="estilosMesa(a, salaActual)"
        >
          <RestauranteAdorno :tipo="a.tipo" />
        </div>
        <button
          v-for="m in mesasDeSala"
          :key="m.mesa"
          type="button"
          class="rest-mesa"
          :class="{ 'en-uso': !!m.cuenta?.enUso }"
          :style="estilosMesa(m, salaActual)"
          :title="m.cuenta?.enUso ? traducir('En uso en el puesto {puesto}{usuario}', { puesto: m.cuenta.enUso.puesto || '?', usuario: m.cuenta.enUso.usuario ? ', ' + m.cuenta.enUso.usuario : '' }) : undefined"
          :aria-label="traducir('Mesa {mesa}, {estado}{enUso}', { mesa: m.nombre || m.mesa, estado: m.ocupada ? traducir('ocupada') : traducir('libre'), enUso: m.cuenta?.enUso ? traducir(', en uso en otro terminal') : '' })"
          @click="pulsarMesa(m)"
        >
          <span v-if="m.cuenta?.enUso" class="rest-mesa-uso">{{ traducir('En uso') }}</span>
          <RestauranteMesaFigura
            :forma="m.forma"
            :asientos="sillasDe(m)"
            :estado="m.cuenta?.enUso ? 'en-uso' : m.ocupada ? 'ocupada' : 'libre'"
          >
            <span class="rest-mesa-num">{{ m.mesa }}</span>
            <span v-if="m.nombre" class="rest-mesa-nombre">{{ m.nombre }}</span>
            <span v-if="m.ocupada && m.cuenta" class="rest-mesa-imp">{{ importe(m.cuenta.importe) }}</span>
          </RestauranteMesaFigura>
        </button>
      </div>
    </div>

    <div v-if="mesaSeleccionada" class="rest-modal-fondo" @click.self="mesaSeleccionada = null">
      <div class="rest-modal" role="dialog" aria-modal="true">
        <h2>{{ traducir('Mesa') }} {{ mesaSeleccionada.mesa }}<template v-if="mesaSeleccionada.nombre"> · {{ mesaSeleccionada.nombre }}</template></h2>
        <p v-if="errorModal" class="rest-error" role="alert">{{ errorModal }}</p>

        <p>{{ traducir('¿Cuántos comensales?') }}</p>
        <div class="rest-comensales">
          <button
            v-for="n in comensalesPosibles"
            :key="n"
            type="button"
            class="rest-btn rest-btn--num"
            :disabled="abriendo"
            @click="abrir(n)"
          >
            {{ n }}
          </button>
        </div>

        <button type="button" class="rest-btn rest-btn--cerrar" @click="mesaSeleccionada = null">{{ traducir('Cerrar') }}</button>
      </div>
    </div>
  </div>
</template>

<style scoped>
/* El salón ocupa todo el alto disponible: el plano se ajusta a la pantalla y no hay que desplazarse. */
.rest {
  display: flex;
  flex-direction: column;
  gap: 0.35rem;
  padding: 0.4rem 0.6rem;
  flex: 1 1 0;
  min-height: 0;
  box-sizing: border-box;
  overflow: hidden;
}
.rest-cabecera {
  display: flex;
  flex-wrap: wrap;
  gap: 0.5rem;
  align-items: center;
  justify-content: space-between;
}
.rest-salas {
  display: flex;
  flex-wrap: wrap;
  gap: 0.4rem;
}
.rest-sala-tab {
  min-height: 40px;
  padding: 0 0.9rem;
  border: 1px solid var(--color-borde, #c9d3dc);
  border-radius: 8px;
  background: #fff;
  font-weight: 600;
  cursor: pointer;
}
.rest-sala-abiertas {
  margin-left: 0.35rem;
  padding: 0 0.4rem;
  border-radius: 999px;
  background: rgba(15, 23, 42, 0.12);
  font-size: 0.7rem;
  font-weight: 700;
  vertical-align: middle;
}
.rest-sala-abiertas.ninguna {
  opacity: 0.45;
}
.rest-sala-tab.activa .rest-sala-abiertas {
  background: rgba(255, 255, 255, 0.28);
}
.rest-sala-tab.activa {
  background: var(--color-primario, #2563eb);
  color: #fff;
  border-color: transparent;
}
.rest-separador {
  display: block;
  flex: 0 0 auto;
  width: auto;
  max-width: min(100%, 520px);
  height: clamp(10px, 2.2vh, 24px);
  object-fit: contain;
  margin: 0 auto;
  pointer-events: none;
}
.rest-acciones {
  display: flex;
  gap: 0.5rem;
  flex-wrap: wrap;
}
.rest-btn {
  min-height: 40px;
  padding: 0 1rem;
  border: none;
  border-radius: 8px;
  background: var(--color-primario, #2563eb);
  color: #fff;
  font-weight: 600;
  cursor: pointer;
  text-decoration: none;
  display: inline-flex;
  align-items: center;
  justify-content: center;
}
.rest-btn:disabled {
  opacity: 0.5;
  cursor: default;
}
.rest-btn--sec {
  background: #e5e7eb;
  color: #111827;
}
.rest-btn--num {
  min-width: 52px;
  min-height: 52px;
  font-size: 1.1rem;
}
.rest-btn--cerrar {
  width: 100%;
  margin-top: 0.75rem;
  background: #e5e7eb;
  color: #111827;
}
.rest-error {
  color: #b91c1c;
  margin: 0;
}
.rest-aviso {
  margin: 0;
  padding: 0.5rem 0.75rem;
  border-radius: 8px;
  background: #ecfdf5;
  color: #065f46;
  cursor: pointer;
}
.rest-vacio {
  color: #4b5563;
}
/* Reserva todo el espacio que queda bajo las salas; el plano se dimensiona dentro de él. */
.rest-plano-wrap {
  flex: 1 1 0;
  min-height: 0;
  width: 100%;
  overflow: auto;
  container-type: size;
  display: flex;
  justify-content: center;
  align-items: flex-start;
}
.rest-plano {
  position: relative;
  flex: 0 0 auto;
  width: 100%;
  /* Cabe a lo ancho y a lo alto: el mayor tamaño que mantiene la proporción de la sala. */
  width: min(100cqw, calc(100cqh * var(--proporcion, 1.5)));
  max-width: 1600px;
  background-color: var(--skin-suelo-color, #d9c4a0);
  background-image: var(
    --skin-suelo-imagen,
    repeating-linear-gradient(180deg, rgba(255, 255, 255, 0.16) 0 2px, transparent 2px 22px)
  );
  background-size: var(--skin-suelo-tamano, auto);
  border: clamp(6px, 1.4vh, 14px) solid var(--skin-marco, #6b5e53);
  border-radius: 8px;
  box-shadow: inset 0 0 0 3px var(--skin-marco-interior, #a89888), 0 8px 18px rgba(60, 40, 20, 0.18);
  box-sizing: border-box;
}
/* Motivo del skin (p. ej. las lunas de Loxarel) como marca de agua en el suelo. */
.rest-plano::before {
  content: '';
  position: absolute;
  inset: 0;
  z-index: 0;
  background: var(--skin-marca-url, none) center / min(46%, 420px) auto no-repeat;
  opacity: var(--skin-marca-opacidad, 0);
  pointer-events: none;
}
.rest-adorno {
  position: absolute;
  z-index: 1;
}
.rest-mesa {
  position: absolute;
  z-index: 2;
  min-width: 44px;
  min-height: 44px;
  padding: 0;
  border: none;
  background: transparent;
  font-size: clamp(0.65rem, 1.4vw, 0.9rem);
  cursor: pointer;
  box-sizing: border-box;
}
.rest-mesa-num,
.rest-mesa-nombre,
.rest-mesa-imp {
  display: block;
}
.rest-mesa-nombre {
  font-size: 0.7em;
  font-weight: 600;
  overflow: hidden;
  text-overflow: ellipsis;
}
.rest-mesa-uso {
  position: absolute;
  top: -0.6rem;
  right: -0.35rem;
  padding: 0 0.35rem;
  border-radius: 999px;
  background: #d97706;
  color: #fff;
  font-size: 0.65rem;
  font-weight: 700;
  line-height: 1.1rem;
  white-space: nowrap;
  pointer-events: none;
}
.rest-mesa-asientos,
.rest-mesa-imp {
  font-size: 0.75em;
  color: #4b5563;
}
.rest-modal-fondo {
  position: fixed;
  inset: 0;
  background: rgba(15, 23, 42, 0.5);
  display: flex;
  align-items: center;
  justify-content: center;
  padding: 1rem;
  z-index: 50;
}
.rest-modal {
  width: min(480px, 100%);
  max-height: 90vh;
  overflow: auto;
  background: #fff;
  border-radius: 14px;
  padding: 1rem;
  box-sizing: border-box;
}
.rest-modal h2 {
  margin: 0 0 0.5rem;
  font-size: 1.25rem;
}
.rest-comensales {
  display: flex;
  flex-wrap: wrap;
  gap: 0.5rem;
}
@media (max-width: 640px) {
  .rest {
    padding: 0.5rem;
  }
  .rest-acciones {
    width: 100%;
  }
  .rest-acciones .rest-btn {
    flex: 1;
  }
}
</style>
