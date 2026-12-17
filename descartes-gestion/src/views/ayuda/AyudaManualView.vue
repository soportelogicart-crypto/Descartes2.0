<script setup lang="ts">
import { computed, nextTick, onMounted, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRoute, useRouter } from 'vue-router'
import {
  buscarGuiasManual,
  guiaParaRuta,
  normalizarIdiomaManual,
  obtenerCapitulosManual,
  obtenerTodasLasGuias,
  type CapturaManual,
} from '@/config/manual'

const route = useRoute()
const router = useRouter()
const { locale } = useI18n()

const idiomaActual = computed(() => normalizarIdiomaManual(String(locale.value)))

const textosUi = computed(() => {
  if (idiomaActual.value === 'ca') {
    return {
      titulo: 'Manual d\'usuari — Descartes 2.0',
      subtitulo: 'Cerca qualsevol procés, consulta exemples pas a pas o imprimeix el manual en PDF.',
      imprimirGuia: 'Imprimir / PDF (aquesta guia)',
      imprimirTodo: 'Imprimir / PDF (manual complet)',
      placeholderBuscar: 'Cercar al manual (ex. factura, sincronitzar, Norma 43, NIF, estoc, tiquet...)',
      ariaBuscar: 'Cercar al manual',
      guiaSingular: 'guia',
      guiaPlural: 'guies',
      irAyudaPantalla: 'Anar a l\'ajuda de la teva pantalla',
      ariaIndice: 'Índex del manual',
      sinResultados: 'No hi ha guies que coincideixin amb',
      abrirPantalla: 'Obrir pantalla →',
      pasoAPaso: 'Pas a pas',
      ejemplosPracticos: 'Exemples pràctics',
      situacion: 'Situació:',
      resultado: 'Resultat:',
      consejos: 'Consells i avisos',
      capturas: 'Captures de pantalla',
      portadaTitulo: 'Manual d\'usuari — Descartes 2.0',
      portadaSubtitulo: 'Guia completa d\'operació per mòduls',
    }
  }
  if (idiomaActual.value === 'en') {
    return {
      titulo: 'User Manual — Descartes 2.0',
      subtitulo: 'Search any workflow, check step-by-step examples, or print the manual to PDF.',
      imprimirGuia: 'Print / PDF (this guide)',
      imprimirTodo: 'Print / PDF (full manual)',
      placeholderBuscar: 'Search the manual (e.g. invoice, sync, Norma 43, tax ID, stock, receipt...)',
      ariaBuscar: 'Search the manual',
      guiaSingular: 'guide',
      guiaPlural: 'guides',
      irAyudaPantalla: 'Go to help for your screen',
      ariaIndice: 'Manual table of contents',
      sinResultados: 'No guides match',
      abrirPantalla: 'Open screen →',
      pasoAPaso: 'Step by step',
      ejemplosPracticos: 'Practical examples',
      situacion: 'Scenario:',
      resultado: 'Result:',
      consejos: 'Tips and warnings',
      capturas: 'Screenshots',
      portadaTitulo: 'User Manual — Descartes 2.0',
      portadaSubtitulo: 'Complete operation guide by module',
    }
  }
  return {
    titulo: 'Manual de usuario — Descartes 2.0',
    subtitulo: 'Busca cualquier proceso, consulta ejemplos paso a paso o imprime el manual en PDF.',
    imprimirGuia: 'Imprimir / PDF (esta guía)',
    imprimirTodo: 'Imprimir / PDF (manual completo)',
    placeholderBuscar: 'Buscar en el manual (ej. factura, sincronizar, Norma 43, NIF, stock, ticket...)',
    ariaBuscar: 'Buscar en el manual',
    guiaSingular: 'guía',
    guiaPlural: 'guías',
    irAyudaPantalla: 'Ir a ayuda de tu pantalla',
    ariaIndice: 'Índice del manual',
    sinResultados: 'No hay guías que coincidan con',
    abrirPantalla: 'Abrir pantalla →',
    pasoAPaso: 'Paso a paso',
    ejemplosPracticos: 'Ejemplos prácticos',
    situacion: 'Situación:',
    resultado: 'Resultado:',
    consejos: 'Consejos y avisos',
    capturas: 'Capturas de pantalla',
    portadaTitulo: 'Manual de Usuario — Descartes 2.0',
    portadaSubtitulo: 'Guía completa de operación por módulos',
  }
})

const capitulos = computed(() => obtenerCapitulosManual(idiomaActual.value))
const todas = computed(() => obtenerTodasLasGuias(idiomaActual.value))

const busqueda = ref(String(route.query.q ?? ''))
const guiaActivaId = ref(obtenerTodasLasGuias('es')[0]?.guia.id ?? '')
const imprimirTodo = ref(false)
const capturaAmpliada = ref<CapturaManual | null>(null)
const imagenesFallidas = ref<Record<string, boolean>>({})

const baseUrl = import.meta.env.BASE_URL || '/'

function urlImagen(src: string): string {
  return `${baseUrl}${src.replace(/^\/+/, '')}`.replace(/\/{2,}/g, '/')
}

const resultados = computed(() => buscarGuiasManual(busqueda.value, idiomaActual.value))

const capitulosFiltrados = computed(() => {
  const ids = new Set(resultados.value.map((r) => r.guia.id))
  return capitulos.value
    .map((cap) => ({
      ...cap,
      guias: cap.guias.filter((g) => ids.has(g.id)),
    }))
    .filter((cap) => cap.guias.length > 0)
})

const itemActivo = computed(
  () =>
    todas.value.find((x) => x.guia.id === guiaActivaId.value) ??
    resultados.value[0] ??
    todas.value[0]
)

const guiaContextual = computed(() => {
  const pantalla = String(route.query.pantalla ?? '').trim()
  return pantalla ? guiaParaRuta(pantalla, idiomaActual.value) : null
})

function seleccionarGuia(id: string) {
  guiaActivaId.value = id
  const el = document.querySelector('.manual-contenido')
  if (el) el.scrollTop = 0
}

function seleccionarDesdeRuta() {
  const idQuery = String(route.query.guia ?? '').trim()
  if (idQuery && todas.value.some((x) => x.guia.id === idQuery)) {
    guiaActivaId.value = idQuery
    return
  }
  if (guiaContextual.value) {
    guiaActivaId.value = guiaContextual.value.guia.id
  }
}

watch(
  () => [route.query.pantalla, route.query.guia, route.query.q],
  () => {
    if (typeof route.query.q === 'string') {
      busqueda.value = route.query.q
    }
    seleccionarDesdeRuta()
  }
)

watch(resultados, (lista) => {
  if (lista.length > 0 && !lista.some((x) => x.guia.id === guiaActivaId.value)) {
    guiaActivaId.value = lista[0].guia.id
  }
})

onMounted(() => {
  seleccionarDesdeRuta()
})

async function imprimir(completo: boolean) {
  imprimirTodo.value = completo
  await nextTick()
  window.print()
  imprimirTodo.value = false
}

function abrirPantallaRelacionada(ruta: string) {
  if (!ruta || ruta === '/ayuda') return
  void router.push(ruta)
}

function marcarImagenFallida(src: string) {
  imagenesFallidas.value = { ...imagenesFallidas.value, [src]: true }
}
</script>

<template>
  <div class="manual-view" :class="{ 'manual-view--imprimir-todo': imprimirTodo }">
    <header class="manual-cabecera no-print">
      <div class="manual-cabecera-titulo">
        <h1>{{ textosUi.titulo }}</h1>
        <p>{{ textosUi.subtitulo }}</p>
      </div>
      <div class="manual-acciones">
        <button type="button" class="btn-manual" @click="imprimir(false)">
          {{ textosUi.imprimirGuia }}
        </button>
        <button type="button" class="btn-manual btn-manual--primario" @click="imprimir(true)">
          {{ textosUi.imprimirTodo }}
        </button>
      </div>
    </header>

    <div class="manual-buscador-barra no-print">
      <input
        v-model="busqueda"
        type="search"
        class="manual-input-buscar"
        :placeholder="textosUi.placeholderBuscar"
        :aria-label="textosUi.ariaBuscar"
      />
      <span class="manual-contador">
        {{ resultados.length }} {{ resultados.length === 1 ? textosUi.guiaSingular : textosUi.guiaPlural }}
      </span>
      <button
        v-if="guiaContextual && guiaContextual.guia.id !== itemActivo?.guia.id"
        type="button"
        class="btn-manual"
        @click="seleccionarGuia(guiaContextual.guia.id)"
      >
        {{ textosUi.irAyudaPantalla }}
      </button>
    </div>

    <div class="manual-cuerpo">
      <aside class="manual-indice no-print" :aria-label="textosUi.ariaIndice">
        <p v-if="capitulosFiltrados.length === 0" class="manual-vacio">
          {{ textosUi.sinResultados }} «{{ busqueda }}».
        </p>
        <section v-for="cap in capitulosFiltrados" :key="cap.id" class="indice-capitulo">
          <h2>{{ cap.numero }}. {{ cap.titulo }}</h2>
          <ul>
            <li v-for="g in cap.guias" :key="g.id">
              <button
                type="button"
                class="indice-item"
                :class="{ 'indice-item--activo': g.id === itemActivo?.guia.id }"
                @click="seleccionarGuia(g.id)"
              >
                {{ g.titulo }}
              </button>
            </li>
          </ul>
        </section>
      </aside>

      <main class="manual-contenido">
        <template v-if="!imprimirTodo && itemActivo">
          <article class="guia-articulo">
            <div class="guia-migas">
              <span>{{ itemActivo.capitulo.numero }}. {{ itemActivo.capitulo.titulo }}</span>
              <button
                v-if="itemActivo.guia.rutas[0] && itemActivo.guia.rutas[0] !== '/ayuda'"
                type="button"
                class="btn-ir-pantalla no-print"
                @click="abrirPantallaRelacionada(itemActivo.guia.rutas[0])"
              >
                {{ textosUi.abrirPantalla }}
              </button>
            </div>
            <h2>{{ itemActivo.guia.titulo }}</h2>
            <p class="guia-resumen">{{ itemActivo.guia.resumen }}</p>

            <div class="guia-etiquetas no-print">
              <span v-for="tag in itemActivo.guia.etiquetas" :key="tag" class="guia-tag">
                {{ tag }}
              </span>
            </div>

            <section class="guia-bloque">
              <h3>{{ textosUi.pasoAPaso }}</h3>
              <ol class="guia-pasos">
                <li v-for="(paso, idx) in itemActivo.guia.pasos" :key="idx">
                  <strong>{{ paso.titulo }}:</strong> {{ paso.detalle }}
                </li>
              </ol>
            </section>

            <section v-if="itemActivo.guia.ejemplos?.length" class="guia-bloque">
              <h3>{{ textosUi.ejemplosPracticos }}</h3>
              <div v-for="(ej, idx) in itemActivo.guia.ejemplos" :key="idx" class="guia-ejemplo">
                <h4>{{ ej.titulo }}</h4>
                <p><strong>{{ textosUi.situacion }}</strong> {{ ej.escenario }}</p>
                <p><strong>{{ textosUi.resultado }}</strong> {{ ej.resultado }}</p>
              </div>
            </section>

            <section v-if="itemActivo.guia.consejos?.length" class="guia-bloque">
              <h3>{{ textosUi.consejos }}</h3>
              <ul class="guia-consejos">
                <li v-for="(c, idx) in itemActivo.guia.consejos" :key="idx">{{ c }}</li>
              </ul>
            </section>

            <section
              v-if="itemActivo.guia.capturas?.some((c) => !imagenesFallidas[c.src])"
              class="guia-bloque"
            >
              <h3>{{ textosUi.capturas }}</h3>
              <div class="guia-capturas">
                <figure
                  v-for="cap in itemActivo.guia.capturas"
                  v-show="!imagenesFallidas[cap.src]"
                  :key="cap.src"
                  class="guia-captura"
                >
                  <img
                    :src="urlImagen(cap.src)"
                    :alt="cap.alt"
                    loading="lazy"
                    @click="capturaAmpliada = cap"
                    @error="marcarImagenFallida(cap.src)"
                  />
                  <figcaption>{{ cap.pie }}</figcaption>
                </figure>
              </div>
            </section>
          </article>
        </template>

        <template v-else-if="imprimirTodo">
          <div class="manual-portada-print">
            <h1>{{ textosUi.portadaTitulo }}</h1>
            <p>{{ textosUi.portadaSubtitulo }}</p>
          </div>
          <section v-for="cap in capitulos" :key="cap.id" class="print-capitulo">
            <h2>{{ cap.numero }}. {{ cap.titulo }}</h2>
            <p class="guia-resumen">{{ cap.descripcion }}</p>
            <article v-for="g in cap.guias" :key="g.id" class="guia-articulo print-guia">
              <h3>{{ g.titulo }}</h3>
              <p class="guia-resumen">{{ g.resumen }}</p>
              <ol class="guia-pasos">
                <li v-for="(paso, idx) in g.pasos" :key="idx">
                  <strong>{{ paso.titulo }}:</strong> {{ paso.detalle }}
                </li>
              </ol>
              <div v-for="(ej, idx) in g.ejemplos ?? []" :key="idx" class="guia-ejemplo">
                <h4>{{ ej.titulo }}</h4>
                <p><strong>{{ textosUi.situacion }}</strong> {{ ej.escenario }}</p>
                <p><strong>{{ textosUi.resultado }}</strong> {{ ej.resultado }}</p>
              </div>
              <figure
                v-for="img in g.capturas ?? []"
                v-show="!imagenesFallidas[img.src]"
                :key="img.src"
                class="guia-captura"
              >
                <img
                  :src="urlImagen(img.src)"
                  :alt="img.alt"
                  @error="marcarImagenFallida(img.src)"
                />
                <figcaption>{{ img.pie }}</figcaption>
              </figure>
            </article>
          </section>
        </template>
      </main>
    </div>

    <div
      v-if="capturaAmpliada"
      class="manual-lightbox no-print"
      role="dialog"
      aria-modal="true"
      @click="capturaAmpliada = null"
    >
      <div class="manual-lightbox-caja" @click.stop>
        <img :src="urlImagen(capturaAmpliada.src)" :alt="capturaAmpliada.alt" />
        <p>{{ capturaAmpliada.pie }}</p>
        <button type="button" class="btn-manual" @click="capturaAmpliada = null">Cerrar</button>
      </div>
    </div>
  </div>
</template>

<style scoped>
.manual-view {
  display: flex;
  flex-direction: column;
  gap: 0.75rem;
  height: 100%;
  padding: 0.75rem 1rem;
  box-sizing: border-box;
}

.manual-cabecera {
  display: flex;
  justify-content: space-between;
  align-items: center;
  gap: 1rem;
  flex-wrap: wrap;
}

.manual-cabecera-titulo h1 {
  margin: 0;
  font-size: 1.25rem;
}

.manual-cabecera-titulo p {
  margin: 0.2rem 0 0;
  font-size: 0.88rem;
  color: var(--color-text-muted, #556070);
}

.manual-acciones {
  display: flex;
  gap: 0.5rem;
  flex-wrap: wrap;
}

.btn-manual {
  padding: 0.45rem 0.85rem;
  border-radius: 6px;
  border: 1px solid var(--color-border, #cfd6df);
  background: var(--color-surface, #fff);
  color: var(--color-text, #1f2937);
  cursor: pointer;
  font-size: 0.85rem;
}

.btn-manual--primario {
  background: var(--color-primary, #1e5aa8);
  border-color: var(--color-primary, #1e5aa8);
  color: #fff;
}

.manual-buscador-barra {
  display: flex;
  align-items: center;
  gap: 0.75rem;
  flex-wrap: wrap;
}

.manual-input-buscar {
  flex: 1;
  min-width: 240px;
  padding: 0.55rem 0.8rem;
  border-radius: 6px;
  border: 1px solid var(--color-border, #cfd6df);
  font-size: 0.92rem;
}

.manual-contador {
  font-size: 0.85rem;
  color: var(--color-text-muted, #556070);
}

.manual-cuerpo {
  display: grid;
  grid-template-columns: 280px 1fr;
  gap: 1rem;
  min-height: 0;
  flex: 1;
}

.manual-indice {
  border: 1px solid var(--color-border, #dce2ea);
  border-radius: 8px;
  background: var(--color-surface, #fff);
  padding: 0.75rem;
  overflow-y: auto;
}

.indice-capitulo + .indice-capitulo {
  margin-top: 0.9rem;
}

.indice-capitulo h2 {
  margin: 0 0 0.35rem;
  font-size: 0.85rem;
  text-transform: uppercase;
  letter-spacing: 0.02em;
  color: var(--color-text-muted, #556070);
}

.indice-capitulo ul {
  list-style: none;
  margin: 0;
  padding: 0;
}

.indice-item {
  width: 100%;
  text-align: left;
  padding: 0.4rem 0.55rem;
  border: none;
  border-radius: 5px;
  background: transparent;
  cursor: pointer;
  font-size: 0.88rem;
  color: var(--color-text, #1f2937);
}

.indice-item:hover {
  background: rgba(30, 90, 168, 0.08);
}

.indice-item--activo {
  background: rgba(30, 90, 168, 0.14);
  font-weight: 600;
  color: var(--color-primary, #1e5aa8);
}

.manual-contenido {
  border: 1px solid var(--color-border, #dce2ea);
  border-radius: 8px;
  background: var(--color-surface, #fff);
  padding: 1.25rem 1.5rem;
  overflow-y: auto;
}

.guia-migas {
  display: flex;
  justify-content: space-between;
  align-items: center;
  font-size: 0.82rem;
  color: var(--color-text-muted, #556070);
  margin-bottom: 0.35rem;
}

.btn-ir-pantalla {
  border: 1px solid var(--color-border, #cfd6df);
  background: transparent;
  border-radius: 5px;
  padding: 0.25rem 0.6rem;
  font-size: 0.8rem;
  cursor: pointer;
  color: var(--color-primary, #1e5aa8);
}

.guia-articulo h2 {
  margin: 0 0 0.4rem;
  font-size: 1.35rem;
}

.guia-resumen {
  margin: 0 0 0.9rem;
  color: var(--color-text-muted, #4b5563);
  line-height: 1.5;
}

.guia-etiquetas {
  display: flex;
  flex-wrap: wrap;
  gap: 0.35rem;
  margin-bottom: 1rem;
}

.guia-tag {
  font-size: 0.75rem;
  padding: 0.15rem 0.5rem;
  border-radius: 999px;
  background: #eef3fa;
  color: #1e4b87;
}

.guia-bloque {
  margin-top: 1.15rem;
}

.guia-bloque h3 {
  margin: 0 0 0.55rem;
  font-size: 1rem;
  border-bottom: 1px solid #e5e9f0;
  padding-bottom: 0.25rem;
}

.guia-pasos,
.guia-consejos {
  margin: 0;
  padding-left: 1.25rem;
  display: flex;
  flex-direction: column;
  gap: 0.55rem;
  line-height: 1.5;
}

.guia-ejemplo {
  background: #f6f9fd;
  border-left: 3px solid var(--color-primary, #1e5aa8);
  padding: 0.65rem 0.9rem;
  border-radius: 4px;
  margin-bottom: 0.6rem;
}

.guia-ejemplo h4 {
  margin: 0 0 0.35rem;
  font-size: 0.92rem;
}

.guia-ejemplo p {
  margin: 0.2rem 0;
  font-size: 0.88rem;
}

.guia-capturas {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(280px, 1fr));
  gap: 0.9rem;
}

.guia-captura {
  margin: 0;
  border: 1px solid #dce2ea;
  border-radius: 6px;
  overflow: hidden;
  background: #fafafa;
}

.guia-captura img {
  display: block;
  width: 100%;
  height: auto;
  cursor: zoom-in;
}

.guia-captura figcaption {
  padding: 0.45rem 0.65rem;
  font-size: 0.8rem;
  color: #4b5563;
}

.manual-lightbox {
  position: fixed;
  inset: 0;
  background: rgba(0, 0, 0, 0.72);
  display: flex;
  align-items: center;
  justify-content: center;
  padding: 1.5rem;
  z-index: 1000;
}

.manual-lightbox-caja {
  background: #fff;
  padding: 1rem;
  border-radius: 8px;
  max-width: 92vw;
  max-height: 90vh;
  display: flex;
  flex-direction: column;
  gap: 0.6rem;
  align-items: center;
}

.manual-lightbox-caja img {
  max-width: 100%;
  max-height: 75vh;
  object-fit: contain;
}

@media (max-width: 820px) {
  .manual-cuerpo {
    grid-template-columns: 1fr;
  }
}

@media print {
  .no-print {
    display: none !important;
  }
  .manual-view,
  .manual-cuerpo,
  .manual-contenido {
    display: block !important;
    height: auto !important;
    overflow: visible !important;
    border: none !important;
    padding: 0 !important;
  }
  .print-capitulo {
    page-break-before: always;
  }
  .print-capitulo:first-of-type {
    page-break-before: auto;
  }
  .guia-captura {
    break-inside: avoid;
    margin-top: 0.75rem;
  }
}
</style>
