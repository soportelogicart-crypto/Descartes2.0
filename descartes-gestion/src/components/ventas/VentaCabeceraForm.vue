<script setup lang="ts">
import { tx } from '@/i18n/tx'
import { computed, nextTick, onMounted, onUnmounted, ref, watch } from 'vue'
import { api } from '@/api/client'
import type { PagosACuentaRespuesta, PagoACuentaItem } from '@/api/ventas'
import type { VentaDetalle } from '@/types/ventas'
import { lookupCodigoPostal } from '@/composables/useCodigoPostalLookup'
import DecimalInput from '@/components/common/DecimalInput.vue'
import CarpetaCompartidaModal from '@/components/carpeta/CarpetaCompartidaModal.vue'
import { useCarpetaCliente } from '@/composables/carpetaCliente'
import EntidadBuscarModal, {
  type EntidadBuscarResultado,
} from '@/components/common/EntidadBuscarModal.vue'

type DireccionEnvioOpcion = {
  key: string
  departamento: string
  direccion: string
  codigoPostal: string
  poblacion: string
  provincia: string
  pais: string
  email: string
  portes: string
  etiqueta: string
}

const props = defineProps<{
  modelValue: VentaDetalle
  readonly?: boolean
  esNuevo?: boolean
  pasoAlta?: 'tienda' | 'cliente' | 'listo'
  compacto?: boolean
  /** Venta nueva en paso artículos: cabecera plegada y resumen compacto. */
  modoLineas?: boolean
  /** Ticket cerrado: solo cliente / NIF / razón / contacto. */
  soloDatosFiscales?: boolean
  /** Albarán o presupuesto en alta/edición: permitir cambiar la fecha de cabecera. */
  puedeEditarFecha?: boolean
  vendedorNombre?: string
  pagosACuenta?: PagosACuentaRespuesta | null
  pagosError?: string | null
  pagosOcupado?: boolean
  totales: {
    bruto: number
    descuento: number
    descuentoFidelizacion?: number
    iva: number
    importe: number
    pjeRetIrpf?: number
    basRetIrpf?: number
    impRetIrpf?: number
    importeLiquido?: number | null
  }
}>()

const emit = defineEmits<{
  'update:modelValue': [value: VentaDetalle]
  'buscar-vendedor': []
  'vendedor-keydown': [event: KeyboardEvent]
  'vendedor-blur': []
  'buscar-cliente': []
  'cliente-keydown': [event: KeyboardEvent]
  'guardar-pago': [payload: { nro: number | null; importe: number; formaPago: string }]
  'borrar-pago': [nro: number]
}>()

const tiendas = ref<{ value: string; label: string }[]>([])
const tiendaSelect = ref<HTMLSelectElement | null>(null)
const clienteInput = ref<HTMLInputElement | null>(null)
const carpetaCliente = useCarpetaCliente()

async function abrirCarpetaCliente() {
  await carpetaCliente.abrir(String(props.modelValue.cliente ?? ''), String(props.modelValue.razonSocial ?? ''))
}
const razonSocialInput = ref<HTMLInputElement | null>(null)
const direccionesEnvio = ref<DireccionEnvioOpcion[]>([])
const dirMenuOpen = ref(false)
const cargandoDirs = ref(false)
const buscarFpagoOpen = ref(false)
const fpagoDescripcion = ref('')

const ficha = computed({
  get: () => props.modelValue,
  set: (v) => emit('update:modelValue', v),
})

const pagoNro = ref<number | null>(null)
const pagoForma = ref('')
const pagoFormaNombre = ref('')
const pagoImporte = ref<number | null>(0)
const buscarFpagoArqueo = ref(false)
const pagoEnviado = ref(false)

const puedeAnotarAdelanto = computed(
  () => Boolean(props.pagosACuenta?.editable || props.esNuevo)
)
const etiquetaFormaElegida = computed(() => {
  if (!pagoForma.value) return 'Buscar forma de pago'
  return pagoFormaNombre.value ? `${pagoForma.value} — ${pagoFormaNombre.value}` : pagoForma.value
})

const totalPagosTexto = computed(() => {
  const total = props.pagosACuenta?.total ?? Number(props.modelValue.pagoACuenta ?? 0)
  return `${total.toFixed(2).replace('.', ',')} €`
})

function dinero(importe: number) {
  return `${importe.toFixed(2).replace('.', ',')} €`
}

function etiquetaForma(pago: PagoACuentaItem) {
  const nombre = pago.formaPagoNombre.trim()
  return nombre ? `${pago.formaPago} — ${nombre}` : pago.formaPago
}

function abrirPagoNuevo() {
  pagoNro.value = null
  pagoImporte.value = 0
}

function editarPago(pago: PagoACuentaItem) {
  pagoNro.value = pago.nro
  pagoForma.value = pago.formaPago
  pagoFormaNombre.value = pago.formaPagoNombre
  pagoImporte.value = pago.importe
}

function abrirBuscarFormaAdelanto() {
  buscarFpagoArqueo.value = true
  buscarFpagoOpen.value = true
}

function confirmarPago() {
  const importe = Math.round((Number(pagoImporte.value) || 0) * 100) / 100
  if (!pagoForma.value) {
    abrirBuscarFormaAdelanto()
    return
  }
  if (importe <= 0) return
  pagoEnviado.value = true
  emit('guardar-pago', { nro: pagoNro.value, importe, formaPago: pagoForma.value })
}

watch(
  () => props.pagosOcupado,
  (ocupado) => {
    if (ocupado || !pagoEnviado.value) return
    pagoEnviado.value = false
    if (!props.pagosError) {
      pagoNro.value = null
      pagoImporte.value = 0
    }
  }
)

const fechaBloqueada = computed(() =>
  Boolean(props.readonly || props.soloDatosFiscales || props.puedeEditarFecha === false)
)
const docBloqueado = computed(() => Boolean(props.readonly || props.soloDatosFiscales))
const extraBloqueado = computed(() => Boolean(props.readonly || props.soloDatosFiscales))
const puedeElegirDireccion = computed(
  () => !props.readonly && !cargandoDirs.value && direccionesEnvio.value.length > 0
)
const mostrarCliente = computed(() => !props.esNuevo || props.pasoAlta !== 'tienda')
const mostrarDetalles = computed(() => !props.esNuevo || props.pasoAlta !== 'tienda')

const cabeceraExpandida = ref(false)

const textoResumenCabecera = computed(() => {
  const f = props.modelValue
  const tiendaCod = String(f.empresa ?? '').trim()
  const tiendaLbl =
    tiendas.value.find((t) => t.value === tiendaCod)?.label ?? (tiendaCod || '—')
  const cli = String(f.cliente ?? '').trim()
  const cliTxt = cli || 'Venta rápida'
  const razon = String(f.razonSocial ?? '').trim()
  const vend = String(f.vendedor ?? '').trim()
  const vendNom = String(props.vendedorNombre ?? '').trim()
  const parts: string[] = []
  const alb = Number(f.albaran) || 0
  if (!props.esNuevo && alb > 0) {
    const fecha = f.fecha ? String(f.fecha).slice(0, 10) : ''
    parts.push(fecha ? `Albarán ${alb} · ${fecha}` : `Albarán ${alb}`)
  }
  parts.push(tiendaLbl, `Cliente ${cliTxt}`)
  if (razon) parts.push(razon)
  if (vend) parts.push(vendNom ? `Vend. ${vend} · ${vendNom}` : `Vend. ${vend}`)
  return parts.join(' · ')
})

watch(
  () =>
    [
      props.modoLineas,
      props.modelValue.empresa,
      props.modelValue.tipo,
      props.modelValue.albaran,
    ] as const,
  (next, prev) => {
    if (!next[0]) return
    if (!prev) {
      cabeceraExpandida.value = false
      return
    }
    // No plegar al editar fecha u otros campos: solo al pasar a modo líneas o cambiar documento.
    const entroModoLineas = !prev[0] && next[0]
    const cambioDocumento =
      next[1] !== prev[1] || next[2] !== prev[2] || next[3] !== prev[3]
    if (entroModoLineas || cambioDocumento) {
      cabeceraExpandida.value = false
    }
  },
)

function patch<K extends keyof VentaDetalle>(key: K, value: VentaDetalle[K]) {
  emit('update:modelValue', { ...props.modelValue, [key]: value })
}

function patchMany(partial: Partial<VentaDetalle>) {
  emit('update:modelValue', { ...props.modelValue, ...partial })
}

let cpLookupSeq = 0

async function onCodigoPostalEnvio(raw: string) {
  emit('update:modelValue', { ...props.modelValue, codigoPostalEnvio: raw })
  if (props.readonly) return
  const cp = raw.trim()
  if (cp.replace(/\D/g, '').length < 4 && cp.length < 4) return
  const seq = ++cpLookupSeq
  try {
    const data = await lookupCodigoPostal(cp)
    if (seq !== cpLookupSeq || !data) return
    if (!data.poblacion && !data.provincia) return
    emit('update:modelValue', {
      ...props.modelValue,
      codigoPostalEnvio: raw,
      ...(data.poblacion ? { poblacionEnvio: data.poblacion } : {}),
      ...(data.provincia ? { provinciaEnvio: data.provincia } : {}),
    })
  } catch {
    // Sin tabla, sin permiso o CP desconocido: el usuario puede rellenar a mano
  }
}

function fechaInput(): string {
  const iso = props.modelValue.fecha
  if (!iso) return ''
  return iso.slice(0, 10)
}

function setFecha(v: string) {
  if (fechaBloqueada.value) return
  patch('fecha', v ? `${v}T12:00:00` : null)
}

function fpagoCodigo(index: number): string {
  return props.modelValue.formasPago?.[index]?.codigo ?? ''
}

function fpagoImporte(index: number): number {
  return Number(props.modelValue.formasPago?.[index]?.importe ?? 0)
}

function ensureFormas(): { codigo: string; importe: number }[] {
  const actual = [...(props.modelValue.formasPago ?? [])]
  while (actual.length < 2) {
    actual.push({ codigo: '', importe: 0 })
  }
  return actual.slice(0, 2)
}

function setFpago(index: number, codigo: string) {
  const formas = ensureFormas()
  formas[index] = { ...formas[index], codigo }
  patch('formasPago', formas)
}

function abrirBuscarFpago() {
  if (props.readonly) return
  buscarFpagoArqueo.value = false
  buscarFpagoOpen.value = true
}

function onFpagoSeleccionado(sel: EntidadBuscarResultado) {
  buscarFpagoOpen.value = false
  if (buscarFpagoArqueo.value) {
    pagoForma.value = sel.codigo
    pagoFormaNombre.value = sel.etiqueta
    return
  }
  setFpago(0, sel.codigo)
  fpagoDescripcion.value = sel.etiqueta
}

async function cargarDescripcionFpago(codigo: string) {
  const c = codigo.trim()
  if (!c) {
    fpagoDescripcion.value = ''
    return
  }
  try {
    const { data } = await api.get(`/api/mantenimiento/formas-pago/${encodeURIComponent(c)}`)
    fpagoDescripcion.value = String(data.descripcion ?? data.nombre ?? '').trim()
  } catch {
    fpagoDescripcion.value = ''
  }
}

function setImpFpago(index: number, importe: number) {
  const formas = ensureFormas()
  formas[index] = { ...formas[index], importe }
  patch('formasPago', formas)
}

async function focusTienda() {
  await nextTick()
  tiendaSelect.value?.focus()
}

async function focusCliente() {
  await nextTick()
  clienteInput.value?.focus()
  clienteInput.value?.select()
}

async function focusRazonSocial() {
  await nextTick()
  razonSocialInput.value?.focus()
  razonSocialInput.value?.select()
}

/** El código se está tecleando: cada letra no es un cliente y no se piden sus direcciones. */
const clienteEnEdicion = ref(false)

function onClienteEscrito(valor: string) {
  clienteEnEdicion.value = true
  patch('cliente', valor)
}

defineExpose({
  focusTienda,
  focusCliente,
  focusRazonSocial,
  cargarDirecciones: () => cargarDireccionesEnvio(String(props.modelValue.cliente ?? '')),
})

async function cargarDireccionesEnvio(clienteCodigo: string) {
  const codigo = clienteCodigo.trim()
  dirMenuOpen.value = false
  if (!codigo || codigo === 'ZZZZZZZZZ') {
    direccionesEnvio.value = []
    return
  }
  cargandoDirs.value = true
  try {
    const { data } = await api.get(
      `/api/mantenimiento/clientes/${encodeURIComponent(codigo)}/direcciones`
    )
    const items = Array.isArray(data?.items) ? data.items : Array.isArray(data) ? data : []
    direccionesEnvio.value = items
      .filter((d: { tipo?: string }) => String(d.tipo ?? '').toUpperCase() === 'E')
      .map((d: Record<string, unknown>, idx: number) => {
        const departamento = String(d.departamento ?? '').trim()
        const direccion = String(d.direccion ?? '').trim()
        const codigoPostal = String(d.codigoPostal ?? '').trim()
        const poblacion = String(d.poblacion ?? '').trim()
        const provincia = String(d.provincia ?? '').trim()
        const pais = String(d.pais ?? '').trim()
        const email = String(d.email ?? '').trim()
        const portes = String(d.portes ?? '').trim()
        const etiqueta = [departamento || null, direccion, codigoPostal, poblacion]
          .filter(Boolean)
          .join(' · ')
        return {
          key: `${d.tipo}-${d.nroLin ?? idx}`,
          departamento,
          direccion,
          codigoPostal,
          poblacion,
          provincia,
          pais,
          email,
          portes,
          etiqueta: etiqueta || `Direccion ${idx + 1}`,
        } satisfies DireccionEnvioOpcion
      })
  } catch {
    direccionesEnvio.value = []
  } finally {
    cargandoDirs.value = false
  }
}

function aplicarDireccion(d: DireccionEnvioOpcion) {
  patchMany({
    ...(d.departamento ? { razonSocial2: d.departamento } : {}),
    direccionEnvio: d.direccion,
    codigoPostalEnvio: d.codigoPostal,
    poblacionEnvio: d.poblacion,
    provinciaEnvio: d.provincia,
    paisEnvio: d.pais,
    ...(d.email ? { email: d.email } : {}),
    ...(d.portes ? { portes: d.portes } : {}),
  })
  dirMenuOpen.value = false
}

function toggleDirMenu() {
  if (!puedeElegirDireccion.value) return
  dirMenuOpen.value = !dirMenuOpen.value
}

function onDocClick(e: MouseEvent) {
  const t = e.target
  if (!(t instanceof Element)) return
  if (!t.closest('.dir-envio')) dirMenuOpen.value = false
}

watch(
  () => props.modelValue.cliente,
  (cli) => {
    if (clienteEnEdicion.value) {
      clienteEnEdicion.value = false
      direccionesEnvio.value = []
      dirMenuOpen.value = false
      return
    }
    void cargarDireccionesEnvio(String(cli ?? ''))
  },
  { immediate: true }
)

watch(
  () => fpagoCodigo(0),
  (codigo) => {
    void cargarDescripcionFpago(codigo)
  },
  { immediate: true }
)

onMounted(async () => {
  document.addEventListener('click', onDocClick)
  try {
    const { data } = await api.get('/api/mantenimiento/tiendas', {
      params: { activo: true, pageSize: 200 },
    })
    tiendas.value = (data.items ?? []).map((t: { codigo: string; nombre: string }) => ({
      value: String(t.codigo).trim(),
      label: `${String(t.codigo).trim()} - ${t.nombre}`,
    }))
  } catch {
    tiendas.value = []
  }
})

onUnmounted(() => {
  document.removeEventListener('click', onDocClick)
})
</script>

<template>
  <div class="tab-form" :class="{ 'tab-form-modo-lineas': modoLineas }">
    <div class="doc-row">
      <div
        v-if="modoLineas && !cabeceraExpandida"
        class="cabecera-resumen section grow"
        :title="textoResumenCabecera"
      >
        <span class="cabecera-resumen-text">{{ textoResumenCabecera }}</span>
        <button type="button" class="btn-cabecera-toggle" @click="cabeceraExpandida = true">
          {{ tx('Ver cabecera') }}
        </button>
      </div>
      <section v-show="!modoLineas || cabeceraExpandida" class="section grow">
        <h3>{{ tx('Documento') }}</h3>
        <div class="fields cols-6">
          <label class="field field-tienda">
            <span class="label">{{ tx('Tienda') }}</span>
            <select
              ref="tiendaSelect"
              :value="ficha.empresa"
              :disabled="docBloqueado || !esNuevo || pasoAlta !== 'tienda'"
              @change="patch('empresa', ($event.target as HTMLSelectElement).value)"
            >
              <option value="">--</option>
              <option v-for="t in tiendas" :key="t.value" :value="t.value">{{ t.label }}</option>
            </select>
          </label>
          <label class="field">
            <span class="label">{{ tx('N. albaran') }}</span>
            <input
              v-if="esNuevo && !(Number(ficha.albaran) > 0)"
              value="Al finalizar"
              readonly
              :title="tx('El número se asigna al pulsar Guardar y finalizar')"
            />
            <DecimalInput
              v-else
              :model-value="(ficha.albaran as number | null) ?? null"
              :integer="true"
              readonly
            />
          </label>
          <label class="field">
            <span class="label">{{ tx('Fecha') }}</span>
            <input
              :value="fechaInput()"
              type="date"
              :readonly="fechaBloqueada"
              :title="fechaBloqueada ? undefined : 'Fecha del documento'"
              @input="setFecha(($event.target as HTMLInputElement).value)"
            />
          </label>
          <label class="field">
            <span class="label">{{ tx('Pedido') }}</span>
            <DecimalInput
              :model-value="(ficha.pedido as number | null) ?? null"
              :empty-as-null="true"
              :integer="true"
              :readonly="docBloqueado"
              @update:model-value="patch('pedido', $event)"
            />
          </label>
          <label class="field">
            <span class="label">{{ tx('Puesto') }}</span>
            <input
              :value="ficha.puesto ?? ''"
              maxlength="2"
              :readonly="docBloqueado"
              @input="patch('puesto', ($event.target as HTMLInputElement).value)"
            />
          </label>
          <label class="field checkbox">
            <input
              type="checkbox"
              :checked="!!ficha.sujetoPasivo"
              :disabled="docBloqueado"
              @change="patch('sujetoPasivo', ($event.target as HTMLInputElement).checked)"
            />
            <span>{{ tx('Sujeto pasivo') }}</span>
          </label>
        </div>
      </section>
      <div class="totales-box">
        <div><span>{{ tx('Bruto') }}</span><strong>{{ totales.bruto.toFixed(2) }}</strong></div>
        <div><span>{{ tx('Dto') }}</span><strong>{{ totales.descuento.toFixed(2) }}</strong></div>
        <div><span>{{ tx('IVA') }}</span><strong>{{ totales.iva.toFixed(2) }}</strong></div>
        <div v-if="Number(totales.descuentoFidelizacion || 0) > 0" class="fid">
          <span>{{ tx('Dto. fidelización') }}</span>
          <strong>-{{ Number(totales.descuentoFidelizacion).toFixed(2) }}</strong>
        </div>
        <div class="imp"><span>{{ tx('Importe') }}</span><strong>{{ totales.importe.toFixed(2) }}</strong></div>
        <template v-if="Number(totales.impRetIrpf || 0) !== 0">
          <div>
            <span>{{ tx('Base IRPF') }}</span>
            <strong>{{ Number(totales.basRetIrpf || 0).toFixed(2) }}</strong>
          </div>
          <div>
            <span>Ret. IRPF {{ Number(totales.pjeRetIrpf || 0).toFixed(2) }}%</span>
            <strong>{{ (-Number(totales.impRetIrpf || 0)).toFixed(2) }}</strong>
          </div>
          <div class="imp">
            <span>{{ tx('Líquido a pagar') }}</span>
            <strong>{{ Number(totales.importeLiquido ?? totales.importe).toFixed(2) }}</strong>
          </div>
        </template>
      </div>
    </div>

    <div v-if="modoLineas && cabeceraExpandida" class="cabecera-plegar-fila">
      <button type="button" class="btn-cabecera-toggle" @click="cabeceraExpandida = false">
        {{ tx('Plegar cabecera') }}
      </button>
    </div>

    <div v-show="!modoLineas || cabeceraExpandida" class="cabecera-cuerpo">
    <div v-if="mostrarCliente" class="section-row paired single">
      <section class="section">
        <h3>{{ tx('Cliente') }}</h3>
        <div class="fields cols-3">
          <label class="field">
            <span class="label">{{ tx('Codigo') }}</span>
            <div class="vendedor-row">
              <input
                ref="clienteInput"
                :value="ficha.cliente ?? ''"
                maxlength="9"
                :readonly="readonly"
                :placeholder="tx('Vacío + Intro = venta rápida')"
                :title="tx('Intro vacío = venta rápida (ZZZZZZZZZ); F4 o … para buscar cliente')"
                @input="onClienteEscrito(($event.target as HTMLInputElement).value)"
                @keydown="emit('cliente-keydown', $event)"
              />
              <button
                type="button"
                class="btn-buscar"
                :disabled="readonly"
                :title="tx('Buscar cliente (Intro / F4)')"
                @click="emit('buscar-cliente')"
              >
                ...
              </button>
              <button
                v-if="carpetaCliente.disponible.value && carpetaCliente.tieneCarpeta(ficha.cliente)"
                type="button"
                class="btn-buscar btn-carpeta"
                :title="tx('Carpeta del cliente')"
                @click="abrirCarpetaCliente"
              >
                <svg viewBox="0 0 24 24" aria-hidden="true">
                  <path d="M10 4H4a2 2 0 0 0-2 2v12a2 2 0 0 0 2 2h16a2 2 0 0 0 2-2V8a2 2 0 0 0-2-2h-8l-2-2z" />
                </svg>
              </button>
            </div>
          </label>
          <p v-if="carpetaCliente.error.value" class="carpeta-error">{{ carpetaCliente.error.value }}</p>
          <CarpetaCompartidaModal
            :open="carpetaCliente.abierta.value"
            :ruta="carpetaCliente.ruta.value"
            :titulo="carpetaCliente.titulo.value"
            :solo-archivos="false"
            @cerrar="carpetaCliente.cerrar()"
          />
          <label class="field">
            <span class="label">{{ tx('NIF') }}</span>
            <input
              :value="ficha.nif ?? ''"
              maxlength="16"
              :readonly="readonly"
              @input="patch('nif', ($event.target as HTMLInputElement).value)"
            />
          </label>
          <label class="field">
            <span class="label">{{ tx('Vendedor') }}</span>
            <div class="combo-input" :class="{ locked: readonly }">
              <input
                class="combo-codigo"
                :value="ficha.vendedor ?? ''"
                maxlength="4"
                :placeholder="tx('Cód.')"
                :readonly="readonly"
                :title="vendedorNombre || 'Por defecto el del puesto. Intro / F4 para cambiar.'"
                @input="patch('vendedor', ($event.target as HTMLInputElement).value)"
                @keydown="emit('vendedor-keydown', $event)"
                @blur="emit('vendedor-blur')"
              />
              <span class="combo-nombre" :title="vendedorNombre">{{ vendedorNombre }}</span>
              <button
                type="button"
                class="btn-buscar"
                :disabled="readonly"
                :title="vendedorNombre ? `Cambiar vendedor — ${vendedorNombre}` : 'Buscar vendedor (Intro / F4)'"
                @click="emit('buscar-vendedor')"
              >
                ...
              </button>
            </div>
          </label>
          <label class="field">
            <span class="label">{{ tx('Forma de pago') }}</span>
            <div class="combo-input" :class="{ locked: readonly || soloDatosFiscales }">
              <input
                class="combo-codigo"
                :value="fpagoCodigo(0)"
                readonly
                :placeholder="tx('Cód.')"
                :title="fpagoDescripcion || 'Buscar forma de pago'"
              />
              <span class="combo-nombre" :title="fpagoDescripcion">{{ fpagoDescripcion }}</span>
              <button
                type="button"
                class="btn-buscar"
                :disabled="readonly || soloDatosFiscales"
                :title="tx('Buscar forma de pago')"
                @click="abrirBuscarFpago"
              >
                ...
              </button>
            </div>
          </label>
          <label class="field">
            <span class="label">{{ tx('Razon social') }}</span>
            <input
              ref="razonSocialInput"
              :value="ficha.razonSocial ?? ''"
              maxlength="50"
              :readonly="readonly"
              @input="patch('razonSocial', ($event.target as HTMLInputElement).value)"
            />
          </label>
          <label class="field">
            <span class="label">{{ tx('Razon social 2') }}</span>
            <input
              :value="ficha.razonSocial2 ?? ''"
              maxlength="60"
              :readonly="readonly"
              @input="patch('razonSocial2', ($event.target as HTMLInputElement).value)"
            />
          </label>
        </div>
      </section>
    </div>

    <section v-if="mostrarDetalles" class="section">
      <h3>{{ tx('Envío') }}</h3>
      <div class="fields cols-3">
        <div class="field span-2 dir-envio">
          <span class="label">{{ tx('Direccion') }}</span>
          <div class="dir-row">
            <input
              :value="ficha.direccionEnvio ?? ''"
              maxlength="50"
              :readonly="readonly"
              @input="patch('direccionEnvio', ($event.target as HTMLInputElement).value)"
            />
            <button
              type="button"
              class="btn-dirs"
              :disabled="!puedeElegirDireccion"
              :title="
                puedeElegirDireccion
                  ? 'Elegir otra direccion de envio del cliente'
                  : 'Este cliente no tiene direcciones en ClientesDirecciones'
              "
              @click.stop="toggleDirMenu"
            >
              ▾
            </button>
          </div>
          <ul v-if="dirMenuOpen && puedeElegirDireccion" class="dir-menu" role="listbox">
            <li
              v-for="d in direccionesEnvio"
              :key="d.key"
              role="option"
              @click="aplicarDireccion(d)"
            >
              <strong v-if="d.departamento">{{ d.departamento }}</strong>
              <span>{{ d.direccion || '—' }}</span>
              <small>{{ [d.codigoPostal, d.poblacion, d.provincia].filter(Boolean).join(' · ') }}</small>
            </li>
          </ul>
        </div>
        <label class="field">
          <span class="label">{{ tx('C.P.') }}</span>
          <input
            :value="ficha.codigoPostalEnvio ?? ''"
            maxlength="8"
            inputmode="numeric"
            :readonly="readonly"
            @input="onCodigoPostalEnvio(($event.target as HTMLInputElement).value)"
            @blur="onCodigoPostalEnvio(($event.target as HTMLInputElement).value)"
          />
        </label>
        <label class="field">
          <span class="label">{{ tx('Poblacion') }}</span>
          <input
            :value="ficha.poblacionEnvio ?? ''"
            maxlength="50"
            :readonly="readonly"
            @input="patch('poblacionEnvio', ($event.target as HTMLInputElement).value)"
          />
        </label>
        <label class="field">
          <span class="label">{{ tx('Provincia') }}</span>
          <input
            :value="ficha.provinciaEnvio ?? ''"
            maxlength="50"
            :readonly="readonly"
            @input="patch('provinciaEnvio', ($event.target as HTMLInputElement).value)"
          />
        </label>
      </div>
    </section>

    <details v-if="mostrarDetalles" class="detalles-adicionales" :open="!compacto || esNuevo">
      <summary>{{ tx('Más datos de la venta') }}</summary>
      <section class="section">
        <h3>{{ tx('Contacto') }}</h3>
        <div class="fields cols-3">
          <label class="field">
            <span class="label">{{ tx('Pais') }}</span>
            <input
              :value="ficha.paisEnvio ?? ''"
              maxlength="50"
              :readonly="readonly"
              @input="patch('paisEnvio', ($event.target as HTMLInputElement).value)"
            />
          </label>
          <label class="field">
            <span class="label">{{ tx('Telefono') }}</span>
            <input
              :value="ficha.telefono ?? ''"
              maxlength="15"
              :readonly="readonly"
              @input="patch('telefono', ($event.target as HTMLInputElement).value)"
            />
          </label>
          <label class="field">
            <span class="label">{{ tx('Movil') }}</span>
            <input
              :value="ficha.telefono2 ?? ''"
              maxlength="15"
              :readonly="readonly"
              @input="patch('telefono2', ($event.target as HTMLInputElement).value)"
            />
          </label>
          <label class="field">
            <span class="label">{{ tx('Fax') }}</span>
            <input
              :value="ficha.fax ?? ''"
              maxlength="15"
              :readonly="readonly"
              @input="patch('fax', ($event.target as HTMLInputElement).value)"
            />
          </label>
          <label class="field span-2">
            <span class="label">{{ tx('Email') }}</span>
            <input
              :value="ficha.email ?? ''"
              maxlength="200"
              type="email"
              :readonly="readonly"
              @input="patch('email', ($event.target as HTMLInputElement).value)"
            />
          </label>
        </div>
      </section>

    <section class="section">
      <h3>{{ tx('Otros') }}</h3>
      <div class="fields cols-6">
        <label class="field">
          <span class="label">{{ tx('Transportista') }}</span>
          <input
            :value="ficha.transporte ?? ''"
            maxlength="40"
            :readonly="extraBloqueado"
            @input="patch('transporte', ($event.target as HTMLInputElement).value)"
          />
        </label>
        <label class="field">
          <span class="label">{{ tx('Referencia 1') }}</span>
          <input
            :value="ficha.referencia1 ?? ''"
            maxlength="40"
            :readonly="extraBloqueado"
            @input="patch('referencia1', ($event.target as HTMLInputElement).value)"
          />
        </label>
        <label class="field">
          <span class="label">{{ tx('Referencia 2') }}</span>
          <input
            :value="ficha.referencia2 ?? ''"
            maxlength="40"
            :readonly="extraBloqueado"
            @input="patch('referencia2', ($event.target as HTMLInputElement).value)"
          />
        </label>
        <label class="field">
          <span class="label">{{ tx('N. serie') }}</span>
          <input
            :value="ficha.numeroDeSerie ?? ''"
            maxlength="20"
            :readonly="extraBloqueado"
            @input="patch('numeroDeSerie', ($event.target as HTMLInputElement).value)"
          />
        </label>
        <label class="field">
          <span class="label">{{ tx('Almacen') }}</span>
          <DecimalInput
            :model-value="(ficha.almacen as number | null) ?? null"
            :empty-as-null="true"
            :integer="true"
            :readonly="extraBloqueado"
            @update:model-value="patch('almacen', $event)"
          />
        </label>
        <label class="field">
          <span class="label">{{ tx('Representante') }}</span>
          <input
            :value="ficha.representante ?? ''"
            maxlength="4"
            :readonly="extraBloqueado"
            @input="patch('representante', ($event.target as HTMLInputElement).value)"
          />
        </label>
        <label class="field span-2">
          <span class="label">{{ tx('Cliente final') }}</span>
          <input
            :value="ficha.clienteFinal ?? ''"
            maxlength="80"
            :readonly="extraBloqueado"
            @input="patch('clienteFinal', ($event.target as HTMLInputElement).value)"
          />
        </label>
        <label class="field">
          <span class="label">{{ tx('Comisionista') }}</span>
          <input
            :value="ficha.comisionista ?? ''"
            maxlength="40"
            :readonly="extraBloqueado"
            @input="patch('comisionista', ($event.target as HTMLInputElement).value)"
          />
        </label>
        <label class="field">
          <span class="label">{{ tx('Comisión %') }}</span>
          <DecimalInput
            :model-value="(ficha.pjeComision as number | null) ?? 0"
            :empty-as-null="false"
            :readonly="extraBloqueado"
            @update:model-value="patch('pjeComision', $event ?? 0)"
          />
        </label>
        <div class="field span-6 pagos-cuenta">
          <span class="label">{{ tx('Pago a cuenta') }}</span>
          <strong class="pagos-total">{{ totalPagosTexto }}</strong>
          <template v-if="pagosACuenta || esNuevo">
            <p v-if="pagosACuenta?.motivo" class="pagos-nota">{{ pagosACuenta.motivo }}</p>
            <p v-else-if="esNuevo && !(Number(ficha.albaran) > 0)" class="pagos-nota">
              Añadir anota el adelanto en la caja abierta. En un albarán nuevo, primero hay que poner artículos.
            </p>
            <table v-if="pagosACuenta?.items.length" class="pagos-tabla">
              <thead>
                <tr>
                  <th>{{ tx('Fecha') }}</th>
                  <th>{{ tx('Importe') }}</th>
                  <th>{{ tx('Forma de pago') }}</th>
                  <th>{{ tx('Caja') }}</th>
                  <th v-if="pagosACuenta?.editable"></th>
                </tr>
              </thead>
              <tbody>
                <tr v-for="p in pagosACuenta?.items ?? []" :key="p.nro">
                  <td>{{ p.fecha }}</td>
                  <td>{{ dinero(p.importe) }}</td>
                  <td>{{ etiquetaForma(p) }}</td>
                  <td>{{ p.enCajaHoy ? 'Caja de hoy' : 'Caja cerrada' }}</td>
                  <td v-if="pagosACuenta?.editable" class="pagos-acciones">
                    <button type="button" :disabled="pagosOcupado" @click="editarPago(p)">{{ tx('Cambiar') }}</button>
                    <button type="button" :disabled="pagosOcupado" @click="emit('borrar-pago', p.nro)">
                      {{ tx('Borrar') }}
                    </button>
                  </td>
                </tr>
              </tbody>
            </table>
            <p v-else class="pagos-nota">{{ tx('Sin pagos a cuenta.') }}</p>
            <div v-if="puedeAnotarAdelanto" class="pagos-form">
              <label>
                {{ tx('Importe') }}
                <DecimalInput v-model="pagoImporte" :empty-as-null="false" :disabled="pagosOcupado" />
              </label>
              <label>
                {{ tx('Forma de pago') }}
                <div class="combo-input">
                  <span class="combo-nombre">{{ etiquetaFormaElegida }}</span>
                  <button
                    type="button"
                    class="btn-buscar"
                    :title="tx('Buscar forma de pago')"
                    :disabled="pagosOcupado"
                    @click="abrirBuscarFormaAdelanto"
                  >
                    ...
                  </button>
                </div>
              </label>
              <button type="button" :disabled="pagosOcupado" @click="confirmarPago">
                {{ pagoNro == null ? 'Añadir' : 'Guardar' }}
              </button>
              <button v-if="pagoNro != null" type="button" :disabled="pagosOcupado" @click="abrirPagoNuevo">
                {{ tx('Cancelar') }}
              </button>
            </div>
          </template>
          <p v-else class="pagos-nota">{{ tx('Sin pagos a cuenta. El adelanto se anota al finalizar.') }}</p>
          <p v-if="pagosError" class="pagos-error">{{ pagosError }}</p>
        </div>
        <label class="field">
          <span class="label">{{ tx('Idioma') }}</span>
          <select
            :value="String(ficha.idioma ?? 0)"
            :disabled="extraBloqueado"
            @change="patch('idioma', Number(($event.target as HTMLSelectElement).value))"
          >
            <option value="0">Español</option>
            <option value="1">{{ tx('Francés') }}</option>
            <option value="2">{{ tx('Inglés') }}</option>
          </select>
        </label>
        <label class="field span-6">
          <span class="label">{{ tx('Observaciones / notas') }}</span>
          <textarea
            :value="ficha.observaciones ?? ''"
            rows="2"
            maxlength="500"
            :readonly="extraBloqueado"
            @input="patch('observaciones', ($event.target as HTMLTextAreaElement).value)"
          />
        </label>
      </div>
    </section>

    <section class="section">
      <h3>{{ tx('Desglose de cobro') }}</h3>
      <div class="fields cols-6">
        <label class="field">
          <span class="label">{{ tx('Importe 1') }}</span>
          <DecimalInput
            :model-value="fpagoImporte(0)"
            :empty-as-null="false"
            :readonly="extraBloqueado"
            @update:model-value="setImpFpago(0, $event ?? 0)"
          />
        </label>
        <label class="field">
          <span class="label">{{ tx('Fpago 2') }}</span>
          <input
            :value="fpagoCodigo(1)"
            maxlength="2"
            :readonly="extraBloqueado"
            @input="setFpago(1, ($event.target as HTMLInputElement).value)"
          />
        </label>
        <label class="field">
          <span class="label">{{ tx('Importe 2') }}</span>
          <DecimalInput
            :model-value="fpagoImporte(1)"
            :empty-as-null="false"
            :readonly="extraBloqueado"
            @update:model-value="setImpFpago(1, $event ?? 0)"
          />
        </label>
      </div>
    </section>
    </details>
    </div>

    <EntidadBuscarModal
      :open="buscarFpagoOpen"
      entidad="formas-pago"
      :titulo="buscarFpagoArqueo ? 'Forma de pago del adelanto' : 'Seleccionar forma de pago'"
      :codigo-actual="buscarFpagoArqueo ? pagoForma : fpagoCodigo(0)"
      :solo-cobro-de-arqueo="buscarFpagoArqueo"
      @seleccionar="onFpagoSeleccionado"
      @cerrar="buscarFpagoOpen = false"
    />
  </div>
</template>

<style scoped>
.tab-form {
  background: #f8fafc;
  border: 1px solid #c5cdd8;
  padding: 0.4rem;
  max-width: 960px;
  border-radius: 0 0 6px 6px;
  display: flex;
  flex-direction: column;
  gap: 0.35rem;
}

.tab-form-modo-lineas .doc-row {
  align-items: stretch;
}

.cabecera-resumen {
  display: flex;
  align-items: center;
  gap: 0.5rem;
  min-height: 2.5rem;
  min-width: 0;
}

.cabecera-resumen-text {
  flex: 1;
  min-width: 0;
  font-size: 0.75rem;
  font-weight: 600;
  color: #1e293b;
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.btn-cabecera-toggle {
  flex-shrink: 0;
  border: 1px solid #64748b;
  border-radius: 4px;
  background: #fff;
  color: #1e40af;
  font-size: 0.72rem;
  font-weight: 700;
  padding: 0.25rem 0.55rem;
  cursor: pointer;
}

.btn-cabecera-toggle:hover {
  background: #eff6ff;
  border-color: #2563eb;
}

.cabecera-plegar-fila {
  display: flex;
  justify-content: flex-end;
}

.doc-row {
  display: flex;
  gap: 0.35rem;
  align-items: stretch;
}

.doc-row .grow {
  flex: 1;
  min-width: 0;
}

.section-row.paired {
  display: grid;
  grid-template-columns: 1fr 1fr;
  gap: 0.35rem;
  align-items: stretch;
}

.section-row.paired.single {
  grid-template-columns: 1fr;
}

.detalles-adicionales {
  border: 1px solid #cbd5e1;
  border-radius: 4px;
  background: #f8fafc;
  padding: 0.25rem;
}

.detalles-adicionales > summary {
  cursor: pointer;
  color: #1e40af;
  font-size: 0.75rem;
  font-weight: 700;
  padding: 0.2rem 0.35rem;
}

.detalles-adicionales[open] {
  display: grid;
  gap: 0.35rem;
}

.section {
  margin: 0;
  padding: 0.3rem 0.4rem 0.35rem;
  background: #fff;
  border: 1px solid #e2e8f0;
  border-radius: 4px;
}

.section h3 {
  margin: 0 0 0.25rem;
  font-size: 0.68rem;
  font-weight: 700;
  color: #334155;
  border-bottom: 1px solid #e2e8f0;
  padding-bottom: 0.15rem;
  text-transform: uppercase;
  letter-spacing: 0.02em;
}

.fields {
  display: grid;
  gap: 0.2rem 0.35rem;
}

.cols-3 {
  grid-template-columns: repeat(3, minmax(0, 1fr));
}
.cols-6 {
  grid-template-columns: repeat(6, minmax(0, 1fr));
}

.field {
  display: grid;
  gap: 0.05rem;
  font-size: 0.68rem;
  min-width: 0;
}

.field.checkbox {
  display: flex;
  align-items: center;
  gap: 0.3rem;
  padding-top: 0.85rem;
}

.span-2 {
  grid-column: span 2;
}

.span-6 {
  grid-column: span 6;
}

textarea {
  width: 100%;
  min-height: 2.5rem;
  resize: vertical;
  font: inherit;
  padding: 0.25rem 0.35rem;
  border: 1px solid #cbd5e1;
  border-radius: 4px;
}

.label {
  color: #64748b;
  white-space: nowrap;
}

input,
select {
  width: 100%;
  min-width: 0;
  height: 1.65rem;
  box-sizing: border-box;
  padding: 0.12rem 0.25rem;
  border: 1px solid #94a3b8;
  border-radius: 2px;
  font-size: 0.75rem;
  line-height: 1.2;
  background: #fff;
  color: #0f172a;
}

input:read-only,
select:disabled {
  background: #f1f5f9;
}

.field-tienda select:not(:disabled) {
  border-color: #2563eb;
  background: #eff6ff;
  font-weight: 600;
}

.dir-envio {
  position: relative;
}

.dir-row {
  display: flex;
  gap: 0.2rem;
  align-items: stretch;
}

.dir-row input {
  flex: 1;
}

.vendedor-row {
  display: flex;
  gap: 0.2rem;
  align-items: stretch;
  height: 1.65rem;
}

.vendedor-row input {
  flex: 1;
  min-width: 0;
  height: 100%;
}

.combo-input {
  display: flex;
  align-items: stretch;
  min-width: 0;
  height: 1.65rem;
  box-sizing: border-box;
  border: 1px solid #94a3b8;
  border-radius: 2px;
  background: #fff;
}

.combo-input.locked {
  background: #f1f5f9;
}

.combo-input:focus-within {
  border-color: #2563eb;
}

.combo-codigo {
  flex: 0 0 2.6rem;
  width: 2.6rem;
  height: 100%;
  border: none !important;
  border-right: 1px solid #e2e8f0 !important;
  border-radius: 0 !important;
  background: transparent !important;
}

.combo-nombre {
  flex: 1;
  min-width: 0;
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
  padding: 0 0.3rem;
  font-size: 0.75rem;
  line-height: 1.65rem;
  color: #334155;
}

.combo-input .btn-buscar {
  flex: 0 0 1.7rem;
  height: auto;
  border: none;
  border-left: 1px solid #e2e8f0;
  border-radius: 0;
  background: transparent;
}

.btn-buscar {
  flex: 0 0 1.7rem;
  height: 1.65rem;
  box-sizing: border-box;
  border: 1px solid #64748b;
  border-radius: 2px;
  background: #fff;
  cursor: pointer;
  font-size: 0.7rem;
  padding: 0;
  color: #334155;
}

.btn-buscar:disabled {
  opacity: 0.5;
  cursor: not-allowed;
}

.carpeta-error {
  margin: 0.2rem 0 0;
  font-size: 0.75rem;
  color: #b91c1c;
}

.btn-carpeta svg {
  width: 0.95rem;
  height: 0.95rem;
  fill: currentColor;
  display: block;
  margin: 0 auto;
}

.btn-buscar:not(:disabled):hover {
  background: #eff6ff;
  border-color: #2563eb;
  color: #1d4ed8;
}

.btn-dirs {
  flex: 0 0 1.7rem;
  border: 1px solid #94a3b8;
  border-radius: 2px;
  background: #fff;
  color: #334155;
  font-size: 0.85rem;
  line-height: 1;
  cursor: pointer;
  padding: 0;
}

.btn-dirs:disabled {
  opacity: 0.4;
  cursor: not-allowed;
  background: #f1f5f9;
}

.btn-dirs:not(:disabled):hover {
  background: #eff6ff;
  border-color: #2563eb;
}

.dir-menu {
  position: absolute;
  z-index: 20;
  left: 0;
  right: 0;
  top: calc(100% + 2px);
  margin: 0;
  padding: 0.2rem 0;
  list-style: none;
  background: #fff;
  border: 1px solid #94a3b8;
  border-radius: 4px;
  box-shadow: 0 6px 16px rgba(15, 23, 42, 0.12);
  max-height: 12rem;
  overflow: auto;
}

.dir-menu li {
  display: grid;
  gap: 0.05rem;
  padding: 0.35rem 0.5rem;
  cursor: pointer;
  font-size: 0.72rem;
  color: #0f172a;
}

.dir-menu li:hover {
  background: #eff6ff;
}

.dir-menu strong {
  font-size: 0.7rem;
  color: #1e40af;
}

.dir-menu small {
  color: #64748b;
}

.totales-box {
  display: grid;
  grid-template-columns: 1fr 1fr;
  gap: 0.1rem 0.45rem;
  align-content: center;
  min-width: 9.5rem;
  background: #fff;
  border: 1px solid #94a3b8;
  border-radius: 4px;
  padding: 0.3rem 0.45rem;
  font-size: 0.68rem;
}

.totales-box span {
  color: #64748b;
}

.totales-box strong {
  font-variant-numeric: tabular-nums;
  display: block;
  text-align: right;
}

.totales-box .fid strong {
  color: #15803d;
}
.totales-box .imp strong {
  font-size: 0.9rem;
  color: #0f172a;
}

.pagos-cuenta {
  display: grid;
  gap: 0.35rem;
}

.pagos-total {
  font-variant-numeric: tabular-nums;
}

.pagos-nota,
.pagos-error {
  margin: 0;
  font-size: 0.75rem;
}

.pagos-error {
  color: #b91c1c;
}

.pagos-tabla {
  width: 100%;
  border-collapse: collapse;
  font-size: 0.75rem;
}

.pagos-tabla th,
.pagos-tabla td {
  padding: 0.2rem 0.35rem;
  border-bottom: 1px solid #e2e8f0;
  text-align: left;
}

.pagos-acciones {
  display: flex;
  gap: 0.25rem;
}

.pagos-form {
  display: flex;
  flex-wrap: wrap;
  gap: 0.4rem;
  align-items: end;
}

.pagos-buscar {
  position: relative;
  display: grid;
  gap: 0.15rem;
  font-size: 0.75rem;
}

.pagos-forma {
  align-self: end;
}

.pagos-lista {
  position: absolute;
  z-index: 5;
  top: 100%;
  left: 0;
  right: 0;
  margin: 0;
  padding: 0;
  list-style: none;
  background: #fff;
  border: 1px solid #94a3b8;
  max-height: 10rem;
  overflow: auto;
}

.pagos-lista button {
  width: 100%;
  text-align: left;
  background: transparent;
  border: none;
  padding: 0.25rem 0.4rem;
}

.pagos-lista button:hover {
  background: #eff6ff;
}

@media (max-width: 900px) {
  .doc-row {
    flex-direction: column;
  }
  .section-row.paired {
    grid-template-columns: 1fr;
  }
  .cols-6 {
    grid-template-columns: repeat(3, minmax(0, 1fr));
  }
}
</style>
