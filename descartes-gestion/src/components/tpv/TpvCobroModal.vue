<script setup lang="ts">
import { traducir } from '@/i18n/traducir'
import { computed, nextTick, ref, watch } from 'vue'
import { consultarValeCobro } from '@/api/ventas'
import { extractApiError } from '@/composables/extractApiError'
import type { TpvFormaPago } from '@/types/tpv'

const props = defineProps<{
  open: boolean
  total: number
  formasPago: TpvFormaPago[]
  permiteFactura: boolean
  guardando?: boolean
  cobrandoDatafono?: boolean
  /** Tras un abono en TPV: preseleccionar la forma del ticket origen (p. ej. tarjeta). */
  formaPagoInicial?: string
  empresa?: string
  /** Cliente de crédito (no cobra en caja): se puede cerrar como albarán. */
  permiteAlbaran?: boolean
  /** Restringe los tipos ofrecidos (p. ej. restaurante: solo T y F). Sin valor: todos. */
  tiposPermitidos?: string[]
}>()

const emit = defineEmits<{
  confirmar: [
    {
      tipoDocumento: string
      formaPago: string
      entregado: number
      valeCodigo?: number
      valeImporte?: number
      formaPago2?: string
      importePrimera?: number
      /** Cambio a devolver (siempre en efectivo): con dos formas de pago solo afecta a la segunda. */
      cambio?: number
    },
  ]
  cancelar: []
}>()

const tipoDocumento = ref('T')
const formaPago = ref('')
const formaPago2 = ref('')
const entrada = ref('')
/** Importe entregado para la segunda forma de pago (solo en pago partido). */
const entrada2 = ref('')
/** Con dos formas de pago, a qué importe escribe el teclado. */
const objetivo = ref<'primera' | 'segunda'>('primera')
const valeNumero = ref('')
const valeSaldo = ref(0)
const valeCodigo = ref(0)
const valeAviso = ref('')
const valeBuscando = ref(false)
const valeInputRef = ref<HTMLInputElement | null>(null)

/** Contado TPV: ticket o factura. El albarán solo se ofrece a un cliente de crédito. */
const tiposDocumento = computed(() => {
  const tipos = [
    { codigo: 'T', etiqueta: 'TICKET' },
    { codigo: 'P', etiqueta: 'PRESUPUESTO' },
  ]
  if (props.permiteAlbaran) tipos.push({ codigo: 'A', etiqueta: 'ALBARÁN' })
  tipos.push({ codigo: 'F', etiqueta: 'FACTURA' })
  const permitidos = props.tiposPermitidos
  return permitidos?.length ? tipos.filter((t) => permitidos.includes(t.codigo)) : tipos
})

/** Igual que Gestión: Ticket y Factura requieren forma de pago de contado. */
const requierePago = computed(
  () => tipoDocumento.value === 'T' || tipoDocumento.value === 'F'
)

const entregado = computed(() => {
  const n = Number(entrada.value.replace(',', '.'))
  return Number.isFinite(n) ? n : 0
})

const esDevolucion = computed(() => props.total < -0.005)

const formaSeleccionada = computed(() =>
  props.formasPago.find((f) => f.codigo === formaPago.value)
)

const pedirNumeroVale = computed(
  () => requierePago.value && !esDevolucion.value && Boolean(formaSeleccionada.value?.vales)
)

const valeAplicadoPrevisto = computed(() => {
  if (!pedirNumeroVale.value || valeCodigo.value <= 0) return 0
  return Math.min(valeSaldo.value, Math.max(0, props.total))
})

const diferencia = computed(() => {
  if (!pedirNumeroVale.value || valeCodigo.value <= 0) return 0
  return Math.round((Math.max(0, props.total) - valeAplicadoPrevisto.value) * 100) / 100
})

const pedirDiferencia = computed(() => diferencia.value > 0.005)

const formasDiferencia = computed(() => props.formasPago.filter((f) => !f.vales))

const formasSegunda = computed(() =>
  props.formasPago.filter((f) => f.codigo !== formaPago.value && !f.vales)
)

const totalCobro = computed(() => Math.max(0, props.total))

/** Importe escrito menor que el total: esa cantidad va a la forma elegida. */
const parte = computed(() => {
  if (
    !requierePago.value ||
    esDevolucion.value ||
    pedirNumeroVale.value ||
    !formaPago.value ||
    entregado.value <= 0.005 ||
    entregado.value >= totalCobro.value - 0.005
  ) {
    return 0
  }
  return entregado.value
})

const resto = computed(() => {
  if (parte.value <= 0.005) return 0
  return Math.round((totalCobro.value - parte.value) * 100) / 100
})

const pagoPartido = computed(() => resto.value > 0.005)

const formaSegunda = computed(() => props.formasPago.find((f) => f.codigo === formaPago2.value))

/** Pago partido con la segunda forma ya elegida: el teclado puede escribir su importe. */
const segundaActiva = computed(() => pagoPartido.value && Boolean(formaPago2.value))

/** Solo se da cambio con formas que no son datáfono: con tarjeta se cobra el importe justo. */
const segundaPermiteCambio = computed(() => segundaActiva.value && !formaSegunda.value?.datafono)

const campoActivo = computed<'primera' | 'segunda'>(() =>
  segundaPermiteCambio.value && objetivo.value === 'segunda' ? 'segunda' : 'primera'
)

const entregado2 = computed(() => {
  const n = Number(entrada2.value.replace(',', '.'))
  return Number.isFinite(n) ? n : 0
})

/** Entregado en la segunda forma menos lo que queda pendiente: positivo es cambio, negativo es lo que falta. */
const cambio2 = computed(() => {
  if (!segundaPermiteCambio.value || entregado2.value <= 0.005) return 0
  return Math.round((entregado2.value - resto.value) * 100) / 100
})

const falta2 = computed(
  () => segundaPermiteCambio.value && entregado2.value > 0.005 && cambio2.value < -0.005
)

const formaDiferencia = computed(() =>
  formasDiferencia.value.find((f) => f.codigo === formaPago2.value)
)

const datafonoDiferencia = computed(
  () => Boolean(formaDiferencia.value?.datafono && formaDiferencia.value.chipAcumuladoMenu)
)

/** Rótulo del importe que está escribiendo el teclado (fijo sobre el teclado, que no cambia de sitio). */
const etiquetaVisorZona = computed(() => {
  if (!pagoPartido.value) return traducir('ENTREGADO (opcional)')
  if (campoActivo.value === 'segunda' && formaSegunda.value) return traducir('ENTREGADO EN {valor}', { valor: textoForma(formaSegunda.value) })
  return formaSeleccionada.value ? traducir('IMPORTE EN {valor}', { valor: textoForma(formaSeleccionada.value) }) : traducir('ENTREGADO (opcional)')
})

const mostrarEntregado = computed(() => {
  if (!requierePago.value || pagoPartido.value) return false
  if (!pedirNumeroVale.value) return true
  return pedirDiferencia.value && Boolean(formaPago2.value) && !datafonoDiferencia.value
})

const baseEntregado = computed(() => (pedirDiferencia.value ? diferencia.value : props.total))

/** Solo tiene sentido dar cambio en efectivo; con datáfono se cobra el importe justo. */
const cambio = computed(() => {
  if (!mostrarEntregado.value || entregado.value <= 0) return 0
  return Math.round((entregado.value - baseEntregado.value) * 100) / 100
})

const falta = computed(
  () => !pagoPartido.value && mostrarEntregado.value && entregado.value > 0 && cambio.value < 0
)

/** Efectivo recibido y cambio que se devuelve; con dos formas de pago, lo de la segunda. */
const cambioFinal = computed(() => {
  const c = pagoPartido.value ? cambio2.value : cambio.value
  return c > 0.005 ? c : 0
})

const entregadoFinal = computed(() => {
  if (pagoPartido.value) return cambioFinal.value > 0 ? entregado2.value : 0
  return mostrarEntregado.value ? entregado.value : 0
})

const valido = computed(
  () =>
    (!requierePago.value || Boolean(formaPago.value)) &&
    (!pedirNumeroVale.value || valeCodigo.value > 0) &&
    (!pedirDiferencia.value || Boolean(formaPago2.value)) &&
    (!pagoPartido.value || Boolean(formaPago2.value)) &&
    !falta.value &&
    !falta2.value
)

function textoForma(f: TpvFormaPago): string {
  if (f.vales) return f.descripcion || 'VALE'
  return f.etiqueta || f.descripcion
}

function euros(n: number): string {
  return n.toLocaleString('es-ES', { minimumFractionDigits: 2, maximumFractionDigits: 2 }) + ' €'
}

watch(
  () => props.open,
  async (abierto) => {
    if (!abierto) return
    tipoDocumento.value = 'T'
    entrada.value = ''
    entrada2.value = ''
    objetivo.value = 'primera'
    formaPago2.value = ''
    valeNumero.value = ''
    valeSaldo.value = 0
    valeCodigo.value = 0
    valeAviso.value = ''
    const sugerida = String(props.formaPagoInicial ?? '').trim()
    if (
      sugerida &&
      props.formasPago.some((f) => f.codigo === sugerida)
    ) {
      formaPago.value = sugerida
    } else {
      formaPago.value = ''
    }
    await nextTick()
    if (pedirNumeroVale.value) valeInputRef.value?.focus()
  },
  { immediate: true }
)

watch(pagoPartido, (activo) => {
  if (!activo && !pedirDiferencia.value) formaPago2.value = ''
  if (!activo) {
    entrada2.value = ''
    objetivo.value = 'primera'
  }
})

/** Elegida la segunda forma, el teclado pasa a su importe; sin ella, vuelve al primero. */
watch(formaPago2, (codigo) => {
  entrada2.value = ''
  objetivo.value = codigo && pagoPartido.value ? 'segunda' : 'primera'
})

watch([formaPago, tipoDocumento], async () => {
  formaPago2.value = ''
  entrada.value = ''
  entrada2.value = ''
  objetivo.value = 'primera'
  if (!pedirNumeroVale.value) {
    valeNumero.value = ''
    valeSaldo.value = 0
    valeCodigo.value = 0
    valeAviso.value = ''
    return
  }
  await nextTick()
  valeInputRef.value?.focus()
})

/** Importe que está escribiendo el teclado: el de la primera forma o, en pago partido, el de la segunda. */
function campoTeclado() {
  return campoActivo.value === 'segunda' ? entrada2 : entrada
}

function pulsar(tecla: string) {
  const campo = campoTeclado()
  if (tecla === ',') {
    if (!campo.value.includes(',')) campo.value = (campo.value || '0') + ','
    return
  }
  const [, decimales] = campo.value.split(',')
  if (decimales !== undefined && decimales.length >= 2) return
  if (campo.value.replace(',', '').length >= 8) return
  campo.value = (campo.value + tecla).replace(/^0+(?=\d)/, '')
}

function borrarUno() {
  const campo = campoTeclado()
  campo.value = campo.value.slice(0, -1)
}

function exacto() {
  if (campoActivo.value === 'segunda') {
    entrada2.value = resto.value.toFixed(2).replace('.', ',')
    return
  }
  formaPago2.value = ''
  entrada.value = baseEntregado.value.toFixed(2).replace('.', ',')
}

function confirmar() {
  if (!valido.value || props.guardando) return
  emit('confirmar', {
    tipoDocumento: tipoDocumento.value,
    formaPago: requierePago.value ? formaPago.value : '',
    entregado: entregadoFinal.value,
    cambio: cambioFinal.value,
    ...(valeCodigo.value > 0
      ? { valeCodigo: valeCodigo.value, valeImporte: valeAplicadoPrevisto.value }
      : {}),
    ...(pedirDiferencia.value && formaPago2.value ? { formaPago2: formaPago2.value } : {}),
    ...(pagoPartido.value && formaPago2.value
      ? { formaPago2: formaPago2.value, importePrimera: parte.value }
      : {}),
  })
}

async function buscarVale() {
  const codigo = Number(String(valeNumero.value).replace(/\D/g, ''))
  valeSaldo.value = 0
  valeCodigo.value = 0
  valeAviso.value = ''
  if (!codigo) return
  const empresa = String(props.empresa ?? '').trim()
  if (!empresa) {
    valeAviso.value = traducir('No hay tienda para comprobar el vale')
    return
  }
  valeBuscando.value = true
  try {
    const vale = await consultarValeCobro(empresa, codigo)
    valeCodigo.value = vale.codigo
    valeSaldo.value = Number(vale.saldo) || 0
    formaPago2.value = ''
    const aplicable = Math.min(valeSaldo.value, Math.abs(props.total))
    const sobraVale = Math.round((valeSaldo.value - aplicable) * 100) / 100
    const faltaCompra = Math.round((Math.abs(props.total) - aplicable) * 100) / 100
    if (faltaCompra > 0.005) {
      valeAviso.value = traducir('Vale {codigo}: se aplican {aplicable}. Faltan {faltaCompra}.', { codigo: vale.codigo, aplicable: euros(aplicable), faltaCompra: euros(faltaCompra) })
    } else if (sobraVale > 0.005) {
      valeAviso.value = traducir('Vale {codigo}: se aplican {aplicable} y se imprime otro de {sobraVale}.', { codigo: vale.codigo, aplicable: euros(aplicable), sobraVale: euros(sobraVale) })
    } else {
      valeAviso.value = traducir('Vale {codigo}: se aplican {aplicable}.', { codigo: vale.codigo, aplicable: euros(aplicable) })
    }
  } catch (e: unknown) {
    valeAviso.value = extractApiError(e, traducir('Vale no encontrado'))
  } finally {
    valeBuscando.value = false
  }
}
</script>

<template>
  <div v-if="open" class="overlay" @mousedown.prevent>
    <div
      class="ventana"
      :class="{ 'ventana--fija': requierePago, 'ventana--partido': requierePago && pagoPartido }"
      role="dialog"
      aria-modal="true"
    >
      <header class="barra">{{ esDevolucion ? traducir('DEVOLUCIÓN / ABONO') : traducir('FINALIZAR VENTA') }}</header>

      <div class="cuerpo">
        <div class="visor total">
          <span class="visor-lbl">{{ traducir('TOTAL') }}</span>
          <span class="visor-val">{{ euros(total) }}</span>
        </div>

        <p class="rotulo">{{ traducir('TIPO DE DOCUMENTO') }}</p>
        <div class="tipos">
          <button
            v-for="t in tiposDocumento"
            :key="t.codigo"
            type="button"
            class="btn-legacy tipo"
            :class="{ activa: tipoDocumento === t.codigo }"
            :disabled="t.codigo === 'F' && !permiteFactura"
            :title="
              t.codigo === 'F' && !permiteFactura
                ? traducir('Para factura seleccione un cliente con NIF y razon social')
                : t.etiqueta
            "
            @click="tipoDocumento = t.codigo"
          >
            {{ traducir(t.etiqueta) }}
          </button>
        </div>
        <p v-if="!permiteFactura" class="nota">
          {{ traducir('Factura requiere cliente real con NIF y razon social.') }}
        </p>
        <p v-if="tipoDocumento === 'A'" class="nota">
          {{ traducir('Venta a crédito: no se cobra en caja. El número que se imprime es provisional.') }}
        </p>

        <p v-if="esDevolucion && requierePago" class="nota devolucion">
          {{ traducir('Importe negativo: al confirmar con tarjeta (datáfono) se enviará una') }}
          <strong>{{ traducir('devolución') }}</strong> {{ traducir('al TPV integrado.') }}
        </p>

        <template v-if="requierePago">
          <p class="rotulo">{{ traducir('FORMA DE PAGO (SELECCIONE UNA)') }}</p>
          <div v-if="formasPago.length" class="formas">
          <button
            v-for="f in formasPago"
            :key="f.codigo"
            type="button"
            class="btn-legacy forma"
            :class="{ activa: formaPago === f.codigo }"
            :title="f.descripcion"
            @click="formaPago = f.codigo"
          >
            {{ textoForma(f) }}
          </button>
          </div>
          <p v-else class="sin-formas">
            {{ traducir('No hay formas de pago de contado configuradas (CobroDeArqueo). Revise Mantenimiento → Formas de pago.') }}
          </p>
          <p
            v-if="
              esDevolucion &&
              formaSeleccionada?.datafono &&
              formaSeleccionada.chipAcumuladoMenu
            "
            class="nota datafono-hint"
          >
            {{ traducir('Forma con datáfono: pulse «Cobrar y finalizar» para devolver el importe en el pinpad.') }}
          </p>

          <template v-if="pedirNumeroVale">
            <p class="rotulo">{{ traducir('Nº VALE') }}</p>
            <div class="vale-linea">
              <input
                ref="valeInputRef"
                v-model="valeNumero"
                class="vale-input"
                inputmode="numeric"
                :placeholder="traducir('Número o código de barras')"
                :disabled="valeBuscando"
                @mousedown.stop
                @input="valeCodigo = 0; valeSaldo = 0; formaPago2 = ''"
                @keydown.enter.prevent="buscarVale"
              />
              <button type="button" class="btn-legacy" :disabled="valeBuscando" @click="buscarVale">
                {{ traducir('Comprobar') }}
              </button>
            </div>
            <p v-if="valeAviso" class="nota">{{ valeAviso }}</p>
          </template>

          <template v-if="pedirDiferencia">
            <div class="bloque-diferencia">
              <div class="dif-cab">
                <span class="dif-titulo">{{ traducir('FALTA POR COBRAR') }}</span>
                <strong class="dif-importe">{{ euros(diferencia) }}</strong>
              </div>
              <p class="dif-detalle">
                {{ traducir('Vale') }} {{ valeCodigo }}: {{ euros(valeAplicadoPrevisto) }} {{ traducir('· Total') }} {{ euros(total) }}
              </p>
              <p class="rotulo">{{ traducir('FORMA DE PAGO DE LA DIFERENCIA') }}</p>
              <div v-if="formasDiferencia.length" class="formas">
                <button
                  v-for="f in formasDiferencia"
                  :key="'dif-' + f.codigo"
                  type="button"
                  class="btn-legacy forma"
                  :class="{ activa: formaPago2 === f.codigo }"
                  :title="f.descripcion"
                  @click="formaPago2 = f.codigo"
                >
                  {{ textoForma(f) }}
                </button>
              </div>
              <p v-else class="sin-formas">{{ traducir('No hay otra forma de pago de contado para la diferencia.') }}</p>
            </div>
          </template>

          <template v-if="pagoPartido">
            <p class="rotulo">{{ traducir('IMPORTE EN') }} {{ textoForma(formaSeleccionada!) }}</p>
            <div
              class="visor visor--campo"
              :class="{ 'visor--activo': campoActivo === 'primera' }"
              @click="objetivo = 'primera'"
            >
              <span class="visor-lbl">€</span>
              <span class="visor-val">{{ entrada || '0' }}</span>
            </div>
            <div class="bloque-diferencia">
              <div class="dif-cab">
                <span class="dif-titulo">{{ traducir('PENDIENTE') }}</span>
                <strong class="dif-importe">{{ euros(resto) }}</strong>
              </div>
              <p class="rotulo">{{ traducir('SEGUNDA FORMA DE PAGO') }}</p>
              <div v-if="formasSegunda.length" class="formas">
                <button
                  v-for="f in formasSegunda"
                  :key="'seg-' + f.codigo"
                  type="button"
                  class="btn-legacy forma"
                  :class="{ activa: formaPago2 === f.codigo }"
                  @click="formaPago2 = f.codigo"
                >
                  {{ textoForma(f) }}
                </button>
              </div>
              <p v-else class="sin-formas">{{ traducir('No hay otra forma de pago de contado.') }}</p>

              <template v-if="segundaActiva && formaSegunda">
                <template v-if="segundaPermiteCambio">
                  <p class="rotulo">{{ traducir('ENTREGADO EN') }} {{ textoForma(formaSegunda) }} {{ traducir('(opcional)') }}</p>
                  <div
                    class="visor visor--campo"
                    :class="{ 'visor--activo': campoActivo === 'segunda' }"
                    @click="objetivo = 'segunda'"
                  >
                    <span class="visor-lbl">€</span>
                    <span class="visor-val">{{ entrada2 || '0' }}</span>
                  </div>
                  <p class="cambio" :class="{ falta: falta2 }">
                    <template v-if="falta2">{{ traducir('Faltan') }} {{ euros(-cambio2) }}</template>
                    <template v-else-if="cambio2 > 0.005">
                      {{ traducir('Cambio:') }} <strong>{{ euros(cambio2) }}</strong>
                    </template>
                    <template v-else>
                      {{ traducir('Se cobran') }} {{ euros(resto) }} {{ traducir('en') }} {{ textoForma(formaSegunda) }}{{ traducir('. Si entrega más, se calcula el cambio.') }}
                    </template>
                  </p>
                </template>
                <p v-else class="nota">
                  {{ traducir('Se cobran') }} {{ euros(resto) }} {{ traducir('en') }} {{ textoForma(formaSegunda) }}.
                </p>
              </template>
            </div>
          </template>

          <p v-if="cobrandoDatafono" class="datafono-espera">
            {{ traducir('Esperando respuesta del datáfono…') }}
          </p>
        </template>
        <p v-else class="nota-documento">{{ traducir('El presupuesto no genera cobro.') }}</p>
      </div>

      <!-- Importe entregado, cambio y teclado: fuera de la zona con scroll para que no se muevan al teclear. -->
      <div v-if="requierePago && (mostrarEntregado || pagoPartido)" class="zona-importe">
        <div class="visor">
          <span class="visor-lbl">{{ etiquetaVisorZona }} €</span>
          <span class="visor-val">{{ campoActivo === 'segunda' ? entrada2 || '0' : entrada || '0' }}</span>
        </div>
        <p class="cambio" :class="{ falta: pagoPartido ? campoActivo === 'segunda' && falta2 : falta }">
          <template v-if="pagoPartido">
            <template v-if="campoActivo === 'segunda' && falta2">{{ traducir('Faltan') }} {{ euros(-cambio2) }}</template>
            <template v-else-if="campoActivo === 'segunda' && cambio2 > 0.005">
              {{ traducir('Cambio:') }} <strong>{{ euros(cambio2) }}</strong>
            </template>
            <template v-else>{{ traducir('PENDIENTE') }}: <strong>{{ euros(resto) }}</strong></template>
          </template>
          <template v-else-if="falta">{{ traducir('Faltan') }} {{ euros(-cambio) }}</template>
          <template v-else-if="entregado > 0">{{ traducir('Cambio:') }} <strong>{{ euros(cambio) }}</strong></template>
          <template v-else-if="formaPago && !pedirNumeroVale && !esDevolucion">
            {{ traducir('Se cobra todo con esta forma. Si escribes menos, el resto va a otra forma.') }}
          </template>
          <template v-else>{{ traducir('Sin importe entregado no se calcula cambio') }}</template>
        </p>

        <div class="pad">
          <button
            v-for="t in ['7', '8', '9', '4', '5', '6', '1', '2', '3', '0']"
            :key="t"
            type="button"
            class="btn-legacy num"
            @click="pulsar(t)"
          >
            {{ t }}
          </button>
          <button type="button" class="btn-legacy num" @click="pulsar(',')">,</button>
          <button type="button" class="btn-legacy num aux" @click="borrarUno">←</button>
          <button type="button" class="btn-legacy aux exacto" @click="exacto">{{ traducir('EXACTO') }}</button>
        </div>
      </div>

      <footer class="pie">
        <button
          type="button"
          class="btn-legacy aceptar"
          :disabled="!valido || guardando"
          @click="confirmar"
        >
          {{
            cobrandoDatafono
              ? traducir('ESPERANDO DATÁFONO…')
              : guardando
                ? traducir('FINALIZANDO…')
                : requierePago
                  ? traducir('COBRAR Y FINALIZAR')
                  : traducir('FINALIZAR')
          }}
        </button>
        <button
          type="button"
          class="btn-legacy cancelar"
          :disabled="guardando && !cobrandoDatafono"
          @click="emit('cancelar')"
        >
          {{ traducir('CANCELAR') }}
        </button>
      </footer>
    </div>
  </div>
</template>

<style scoped>
.overlay {
  position: fixed;
  inset: 0;
  z-index: 60;
  display: flex;
  align-items: center;
  justify-content: center;
  background: rgba(0, 0, 0, 0.45);
}

.ventana {
  width: min(28rem, 94vw);
  max-height: min(92vh, 46rem);
  display: flex;
  flex-direction: column;
  background: #fff;
  border-radius: 14px;
  overflow: hidden;
  box-shadow: 0 20px 45px rgba(15, 23, 42, 0.35);
  font-family: 'Segoe UI', system-ui, -apple-system, sans-serif;
  color: #0f172a;
}

.barra {
  padding: 0.6rem 0.85rem;
  background: linear-gradient(90deg, #0f172a, #1e293b);
  color: #f8fafc;
  font-size: 0.85rem;
  font-weight: 600;
}

/* Con cobro, la ventana tiene siempre la misma altura: no se encoge ni crece al teclear el importe. */
.ventana--fija {
  height: min(92vh, 46rem);
}

/* Cobro con dos formas de pago: más alto y ancho para ver los pagos parciales sin bajar con el scroll. */
.ventana--partido {
  width: min(34rem, 96vw);
  height: min(96vh, 60rem);
  max-height: min(96vh, 60rem);
}

.cuerpo {
  flex: 1 1 auto;
  min-height: 0;
  padding: 0.75rem;
  overflow: auto;
  overscroll-behavior: contain;
}

/* Visor del importe, cambio y teclado: siempre en el mismo sitio, encima del pie. */
.zona-importe {
  flex: 0 0 auto;
  padding: 0.4rem 0.75rem 0.5rem;
  border-top: 1px solid #e2e8f0;
}

.zona-importe .visor-lbl {
  white-space: nowrap;
  overflow: hidden;
  text-overflow: ellipsis;
  max-width: 60%;
}

.zona-importe .cambio {
  /* Reserva dos líneas: el texto cambia al teclear y no debe mover el teclado. */
  min-height: 2.4rem;
  margin: 0.25rem 0 0.35rem;
  line-height: 1.2;
}

.zona-importe .btn-legacy {
  min-height: 2.8rem;
}

/* Pantallas bajas (TPV de 768 px): teclado más compacto para dejar sitio a las formas de pago. */
@media (max-height: 820px) {
  .zona-importe {
    padding-top: 0.25rem;
    padding-bottom: 0.35rem;
  }

  .zona-importe .btn-legacy {
    min-height: 2.35rem;
  }

  .zona-importe .cambio {
    min-height: 2.1rem;
    margin: 0.15rem 0 0.25rem;
  }
}

.rotulo {
  margin: 0.6rem 0 0.3rem;
  font-size: 0.68rem;
  font-weight: 600;
  letter-spacing: 0.06em;
  color: #64748b;
}

.visor {
  display: flex;
  align-items: baseline;
  gap: 0.5rem;
  padding: 0.4rem 0.7rem;
  background: #0f172a;
  border-radius: 10px;
  color: #34d399;
  font-family: 'Cascadia Mono', Consolas, monospace;
}

.visor.total .visor-val {
  font-size: 2rem;
}

/* Con dos formas de pago hay dos importes; el que recibe el teclado lleva borde verde. */
.visor--campo {
  cursor: pointer;
  border: 2px solid transparent;
}

.visor--activo {
  border-color: #34d399;
}

.visor-lbl {
  font-size: 0.7rem;
  color: #64748b;
}

.visor-val {
  margin-left: auto;
  font-size: 1.5rem;
  font-weight: 600;
}

.tipos,
.formas {
  display: grid;
  grid-template-columns: repeat(4, 1fr);
  gap: 4px;
}

.tipo.activa,
.forma.activa {
  background: #2563eb;
  border-color: #2563eb;
  color: #fff;
}

.nota.devolucion,
.nota.datafono-hint {
  margin: 0.35rem 0 0.5rem;
  padding: 0.45rem 0.55rem;
  background: #eff6ff;
  border: 1px solid #bfdbfe;
  border-radius: 8px;
  color: #1e3a8a;
  font-size: 0.78rem;
  line-height: 1.35;
}

.nota,
.nota-documento {
  margin: 0.3rem 0;
  font-size: 0.76rem;
  color: #64748b;
}

.vale-linea {
  display: flex;
  gap: 0.4rem;
  margin-bottom: 0.35rem;
}

.vale-input {
  flex: 1;
  min-width: 0;
  padding: 0.45rem 0.55rem;
  border: 1px solid #cbd5e1;
  border-radius: 8px;
  font-size: 1rem;
}

.bloque-diferencia {
  margin: 0.55rem 0 0.35rem;
  padding: 0.7rem 0.75rem;
  border: 2px solid #d97706;
  border-radius: 10px;
  background: #fffbeb;
}

.dif-cab {
  display: flex;
  align-items: baseline;
  justify-content: space-between;
  gap: 0.75rem;
}

.dif-titulo {
  font-size: 0.78rem;
  font-weight: 700;
  letter-spacing: 0.05em;
  color: #92400e;
}

.dif-importe {
  font-size: 1.55rem;
  font-weight: 800;
  color: #9a3412;
  font-variant-numeric: tabular-nums;
}

.dif-detalle {
  margin: 0.25rem 0 0.15rem;
  font-size: 0.75rem;
  color: #78350f;
}

.bloque-diferencia .rotulo {
  color: #92400e;
}

.nota-documento {
  padding: 0.7rem;
  background: #f1f5f9;
  border: 1px solid #e2e8f0;
  border-radius: 10px;
  text-align: center;
}

.sin-formas {
  margin: 0;
  padding: 0.5rem;
  background: #fff1f2;
  border: 1px solid #fecdd3;
  border-radius: 10px;
  color: #be123c;
  font-size: 0.78rem;
}

.cambio {
  margin: 0.35rem 0 0.5rem;
  font-size: 0.85rem;
  text-align: right;
  color: #475569;
}

.cambio strong {
  font-size: 1.15rem;
  color: #047857;
}

.cambio.falta {
  color: #be123c;
  font-weight: 600;
}

.datafono-espera {
  margin: 0.5rem 0;
  padding: 0.65rem;
  border-radius: 10px;
  background: #ecfeff;
  color: #0e7490;
  font-weight: 700;
  text-align: center;
}

.pad {
  display: grid;
  grid-template-columns: repeat(3, 1fr);
  gap: 5px;
}

.btn-legacy {
  min-height: 3rem;
  padding: 0.3rem 0.5rem;
  background: #fff;
  border: 1px solid #cbd5e1;
  border-radius: 10px;
  color: #1e293b;
  font-family: inherit;
  font-size: 0.85rem;
  font-weight: 600;
  cursor: pointer;
  touch-action: manipulation;
  transition: background-color 0.12s ease, border-color 0.12s ease, transform 0.06s ease;
}

.btn-legacy:hover:not(:disabled) {
  background: #f1f5f9;
  border-color: #94a3b8;
}

.btn-legacy:active:not(:disabled) {
  transform: translateY(1px);
}

.btn-legacy:disabled {
  opacity: 0.45;
  cursor: not-allowed;
}

.num {
  font-size: 1.3rem;
  font-weight: 500;
}

.aux {
  background: #f1f5f9;
  color: #475569;
}

.exacto {
  font-size: 0.78rem;
}

.pie {
  display: grid;
  grid-template-columns: 1fr 1fr;
  gap: 6px;
  padding: 0.75rem;
  border-top: 1px solid #e2e8f0;
}

.aceptar {
  background: #059669;
  border-color: #059669;
  color: #fff;
}

.aceptar:hover:not(:disabled) {
  background: #047857;
  border-color: #047857;
}

.cancelar {
  background: #e2e8f0;
  border-color: #cbd5e1;
  color: #334155;
}
</style>
