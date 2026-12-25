<script setup lang="ts">
import { traducir } from '@/i18n/traducir'
import { computed, onActivated, onDeactivated, onMounted, onUnmounted, ref } from 'vue'
import { RouterLink, useRoute } from 'vue-router'
import {
  cambiarEstadoComanda,
  listarCocinasRestaurante,
  listarComandasCocina,
} from '@/api/restaurante'
import { extractApiError } from '@/composables/extractApiError'
import { dividirNotas, esLineaMensaje } from '@/composables/restauranteNotas'
/** Mensaje del ticket («ENTRANTES»): título que separa los productos de la comanda. */
const esApartado = (l: RestComandaLinea): boolean => esLineaMensaje(l)
import { usePuestoContextoStore } from '@/stores/puestoContexto'
import type { RestCocina, RestComanda, RestComandaEstado, RestComandaLinea } from '@/types/restaurante'

const INTERVALO_MS = 5000

const route = useRoute()
const puesto = usePuestoContextoStore()
const empresa = computed(() => puesto.empresaCodigo?.trim() ?? '')
const cocinaCodigo = computed(() => Number(route.params.cocina))

const cocina = ref<RestCocina | null>(null)
const comandas = ref<RestComanda[]>([])
const error = ref<string | null>(null)
const cargadoEn = ref<string>('')
const cambiando = ref<number | null>(null)

/** Siguiente estado de cada comanda al pulsar su botón principal. */
const SIGUIENTE: Record<RestComandaEstado, RestComandaEstado | null> = {
  pendiente: 'preparando',
  preparando: 'listo',
  listo: 'servido',
  servido: null,
}

const ETIQUETA: Record<RestComandaEstado, string> = {
  pendiente: 'Pendiente',
  preparando: 'Preparando',
  listo: 'Listo',
  servido: 'Servido',
}

const ACCION: Record<RestComandaEstado, string> = {
  pendiente: 'Empezar',
  preparando: 'Listo',
  listo: 'Servido',
  servido: '',
}

const visibles = computed(() => comandas.value.filter((c) => c.estado !== 'servido'))
const titulo = computed(() => cocina.value?.descripcion || traducir('Cocina {cocina}', { cocina: cocinaCodigo.value }))

function hora(fecha: string): string {
  // La fecha viene de MySQL en hora del servidor: se muestra la hora tal cual, sin convertirla.
  const m = /(\d{2}:\d{2})/.exec(fecha)
  return m ? m[1] : ''
}

function cantidad(n: number): string {
  return n.toLocaleString('es-ES', { maximumFractionDigits: 3 })
}

function etiquetaOrigen(c: RestComanda): string {
  if (c.mesa !== null && c.mesa > 0) return c.mesaNombre ? c.mesaNombre : traducir('Mesa {mesa}', { mesa: c.mesa })
  return traducir('Sin mesa')
}

let temporizador: ReturnType<typeof setInterval> | null = null
let cargando = false

async function cargarCocina() {
  if (!cocina.value && empresa.value) {
    try {
      const lista = await listarCocinasRestaurante(empresa.value)
      cocina.value = lista.find((c) => c.codigo === cocinaCodigo.value) ?? null
    } catch {
      /* el título cae a «Cocina N» */
    }
  }
}

async function cargar() {
  if (cargando) return
  if (!empresa.value || !Number.isFinite(cocinaCodigo.value)) {
    error.value = traducir('Configure la tienda del equipo para ver las comandas.')
    return
  }
  cargando = true
  try {
    comandas.value = await listarComandasCocina(empresa.value, cocinaCodigo.value)
    error.value = null
    cargadoEn.value = new Date().toLocaleTimeString('es-ES', { hour: '2-digit', minute: '2-digit', second: '2-digit' })
  } catch (e: unknown) {
    error.value = extractApiError(e, traducir('No se pudieron cargar las comandas'))
  } finally {
    cargando = false
  }
}

async function avanzar(c: RestComanda) {
  const siguiente = SIGUIENTE[c.estado]
  if (!siguiente || cambiando.value !== null) return
  cambiando.value = c.id
  try {
    await cambiarEstadoComanda(empresa.value, c.id, siguiente)
    await cargar()
  } catch (e: unknown) {
    error.value = extractApiError(e, traducir('No se pudo cambiar el estado'))
  } finally {
    cambiando.value = null
  }
}

function arrancar() {
  if (temporizador) return
  void cargarCocina()
  void cargar()
  temporizador = setInterval(() => void cargar(), INTERVALO_MS)
}

function parar() {
  if (temporizador) {
    clearInterval(temporizador)
    temporizador = null
  }
}

/* KeepAlive: al volver a la pantalla se recarga y se reanuda el sondeo. */
let primeraActivacion = true
onMounted(() => arrancar())
onActivated(() => {
  if (primeraActivacion) {
    primeraActivacion = false
    return
  }
  arrancar()
})
onDeactivated(parar)
onUnmounted(parar)
</script>

<template>
  <div class="cocina">
    <header class="cocina-cab">
      <div>
        <h1>{{ titulo }}</h1>
        <p class="cocina-sub">
          {{ visibles.length }} {{ visibles.length === 1 ? traducir('comanda abierta') : traducir('comandas abiertas') }}
          <span v-if="cargadoEn"> {{ traducir('· actualizado') }} {{ cargadoEn }}</span>
        </p>
      </div>
      <RouterLink class="cocina-volver" to="/restaurante/configuracion">{{ traducir('Configuración') }}</RouterLink>
    </header>

    <p v-if="error" class="cocina-error" role="alert">{{ error }}</p>

    <p v-if="!visibles.length && !error" class="cocina-vacio">{{ traducir('No hay comandas pendientes en esta cocina.') }}</p>

    <div class="cocina-grid">
      <article
        v-for="c in visibles"
        :key="c.id"
        class="cocina-card"
        :class="'cocina-card--' + c.estado"
      >
        <header class="cocina-card-cab">
          <strong class="cocina-origen">{{ etiquetaOrigen(c) }}</strong>
          <span class="cocina-hora">{{ hora(c.creado) }}</span>
        </header>
        <p class="cocina-meta">
          <span v-if="c.albaran">{{ traducir('Cuenta') }} {{ c.albaran }}</span>
          <span v-if="c.puesto"> {{ traducir('· Puesto') }} {{ c.puesto }}</span>
          <span class="cocina-chip" :class="'cocina-chip--' + c.estado">{{ traducir(ETIQUETA[c.estado]) }}</span>
        </p>

        <p v-if="c.tipo === 'anulacion'" class="cocina-anulacion">{{ traducir('ANULAR · no preparar estas unidades') }}</p>

        <p v-if="c.tipo === 'mensaje'" class="cocina-mensaje cocina-mensaje--grande">
          {{ traducir('MENSAJE:') }} {{ traducir(c.mensaje) }}
        </p>

        <ul v-else class="cocina-lineas">
          <li v-for="l in c.lineas" :key="l.nroLin" :class="{ 'cocina-apartado': esApartado(l) }">
            <template v-if="esApartado(l)">{{ l.descripcion }}</template>
            <template v-else>
            <span v-if="l.comensal" class="cocina-comensal">{{ traducir('C') }}{{ l.comensal }}</span>
            <strong>{{ cantidad(l.cantidad) }}</strong> × {{ l.descripcion || l.articulo }}
            <span v-for="(nota, n) in dividirNotas(l.anotacion)" :key="n" class="nota-linea">» {{ nota }}</span>
            </template>
          </li>
        </ul>
        <p v-if="c.tipo !== 'mensaje' && c.mensaje" class="cocina-mensaje">{{ traducir(c.mensaje) }}</p>

        <button
          v-if="SIGUIENTE[c.estado]"
          type="button"
          class="cocina-accion"
          :disabled="cambiando !== null"
          @click="avanzar(c)"
        >
          {{ cambiando === c.id ? traducir('Guardando…') : traducir(ACCION[c.estado]) }}
        </button>
      </article>
    </div>
  </div>
</template>

<style scoped>
.cocina {
  min-height: 100%;
  box-sizing: border-box;
  padding: 0.9rem;
  background: #0f172a;
  color: #e2e8f0;
  display: flex;
  flex-direction: column;
  gap: 0.8rem;
}
.cocina-cab {
  display: flex;
  justify-content: space-between;
  align-items: center;
  gap: 0.75rem;
  flex-wrap: wrap;
}
h1 {
  margin: 0;
  font-size: 1.5rem;
}
.cocina-sub {
  margin: 0.15rem 0 0;
  color: #94a3b8;
  font-size: 0.9rem;
}
.cocina-volver {
  min-height: 44px;
  display: inline-flex;
  align-items: center;
  padding: 0 0.9rem;
  border-radius: 8px;
  background: #334155;
  color: #f8fafc;
  text-decoration: none;
  font-weight: 600;
}
.cocina-error {
  margin: 0;
  padding: 0.5rem 0.7rem;
  border-radius: 8px;
  background: #7f1d1d;
  color: #fee2e2;
}
.cocina-vacio {
  margin: 2rem 0;
  text-align: center;
  color: #94a3b8;
  font-size: 1.1rem;
}
.cocina-grid {
  display: grid;
  grid-template-columns: repeat(auto-fill, minmax(min(100%, 17rem), 1fr));
  gap: 0.75rem;
  align-items: start;
}
.cocina-card {
  background: #1e293b;
  border: 2px solid #475569;
  border-radius: 12px;
  padding: 0.7rem 0.8rem;
  display: flex;
  flex-direction: column;
  gap: 0.45rem;
}
.cocina-card--pendiente {
  border-color: #f59e0b;
}
.cocina-card--preparando {
  border-color: #3b82f6;
}
.cocina-card--listo {
  border-color: #22c55e;
}
.cocina-card-cab {
  display: flex;
  justify-content: space-between;
  align-items: baseline;
  gap: 0.5rem;
  font-size: 1.1rem;
}
.cocina-hora {
  color: #94a3b8;
  font-variant-numeric: tabular-nums;
}
.cocina-meta {
  margin: 0;
  color: #94a3b8;
  font-size: 0.85rem;
  display: flex;
  flex-wrap: wrap;
  gap: 0.35rem;
  align-items: center;
}
.cocina-chip {
  padding: 0.1rem 0.5rem;
  border-radius: 999px;
  font-weight: 700;
  font-size: 0.75rem;
  background: #475569;
  color: #f8fafc;
}
.cocina-chip--pendiente {
  background: #f59e0b;
  color: #111827;
}
.cocina-chip--preparando {
  background: #3b82f6;
}
.cocina-chip--listo {
  background: #22c55e;
  color: #052e16;
}
.cocina-lineas {
  list-style: none;
  margin: 0;
  padding: 0;
  display: flex;
  flex-direction: column;
  gap: 0.25rem;
  font-size: 1.05rem;
}
.cocina-apartado {
  margin-top: 0.35rem;
  padding: 0.1rem 0.4rem;
  border-radius: 4px;
  background: #fde68a;
  color: #78350f;
  font-weight: 800;
  letter-spacing: 0.05em;
  text-transform: uppercase;
  text-align: center;
}
.cocina-comensal {
  display: inline-block;
  margin-right: 0.35rem;
  padding: 0 0.35rem;
  border-radius: 4px;
  background: #1e3a8a;
  color: #fff;
  font-size: 0.9em;
  font-weight: 700;
}
.nota-linea {
  display: block;
  margin-top: 0.1rem;
  color: #fde68a;
  font-weight: 700;
  overflow-wrap: anywhere;
}
.cocina-mensaje {
  margin: 0;
  padding: 0.35rem 0.5rem;
  border-radius: 6px;
  background: #422006;
  color: #fde68a;
  font-weight: 600;
}
.cocina-anulacion {
  margin: 0;
  padding: 0.35rem 0.5rem;
  border-radius: 6px;
  background: #7f1d1d;
  color: #fee2e2;
  font-weight: 700;
}
.cocina-mensaje--grande {
  font-size: 1.15rem;
  background: #7c2d12;
  color: #ffedd5;
}
.cocina-accion {
  min-height: 56px;
  margin-top: 0.2rem;
  border: none;
  border-radius: 10px;
  background: #2563eb;
  color: #fff;
  font-size: 1.1rem;
  font-weight: 700;
  cursor: pointer;
}
.cocina-card--preparando .cocina-accion {
  background: #16a34a;
}
.cocina-card--pendiente .cocina-accion {
  background: #d97706;
}
.cocina-accion:disabled {
  opacity: 0.55;
  cursor: default;
}
</style>
