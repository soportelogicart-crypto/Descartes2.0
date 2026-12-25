<script setup lang="ts">
import { traducir } from '@/i18n/traducir'
import { computed, nextTick, ref, watch } from 'vue'
import {
  parsearPrecio,
  preguntaPrecio,
  responderPreguntaPrecio,
} from '@/composables/preguntaPrecioArticulo'

/** Diálogo único (montado en App.vue) para pedir el precio de un artículo sin precio en la tarifa. */

const texto = ref('')
const input = ref<HTMLInputElement | null>(null)

const p = computed(() => preguntaPrecio.activa)
const hayTarifa1 = computed(() => (p.value?.precioTarifa1 ?? 0) > 0)
const precio = computed(() => parsearPrecio(texto.value))
const nombre = computed(() => p.value?.descripcion || p.value?.codigo || '')

const titulo = computed(() =>
  hayTarifa1.value ? traducir('Sin precio en la tarifa {tarifa}', { tarifa: p.value?.tarifa ?? '' }) : traducir('Artículo sin precio')
)
const explicacion = computed(() => {
  const t = p.value?.tarifa ?? 1
  if (hayTarifa1.value) return traducir('No tiene precio en la tarifa {tarifa}.', { tarifa: t })
  return t === 1
    ? traducir('No tiene precio en la tarifa 1.')
    : traducir('No tiene precio en la tarifa {tarifa} ni en la tarifa 1.', { tarifa: t })
})

function euros(n: number): string {
  return n.toLocaleString('es-ES', { style: 'currency', currency: 'EUR' })
}

watch(p, async (valor) => {
  texto.value = ''
  if (!valor) return
  await nextTick()
  input.value?.focus()
})

function aplicarTarifa1() {
  if (!p.value) return
  responderPreguntaPrecio({ precio: p.value.precioTarifa1, guardar: false })
}
function guardar() {
  if (precio.value === null) return
  responderPreguntaPrecio({ precio: precio.value, guardar: true })
}
function soloEstaVez() {
  if (precio.value === null) return
  responderPreguntaPrecio({ precio: precio.value, guardar: false })
}
function cancelar() {
  responderPreguntaPrecio(null)
}
</script>

<template>
  <div v-if="p" class="overlay" @keydown.esc.prevent="cancelar">
    <section class="ventana" role="dialog" aria-modal="true" :aria-labelledby="traducir('pp-titulo')">
      <header id="pp-titulo" class="barra">{{ titulo }}</header>
      <div class="cuerpo">
        <p class="articulo">{{ nombre }}</p>
        <p class="texto">{{ explicacion }}</p>
        <p v-if="hayTarifa1" class="base">
          {{ traducir('Tarifa 1:') }} <strong>{{ euros(p.precioTarifa1) }}</strong>
        </p>

        <label class="campo">
          <span>
            {{
              hayTarifa1
                ? traducir('Otro precio para la tarifa {tarifa}', { tarifa: p.tarifa })
                : traducir('Precio para la tarifa {tarifa}', { tarifa: p.tarifa })
            }}
          </span>
          <input
            ref="input"
            v-model="texto"
            type="text"
            inputmode="decimal"
            autocomplete="off"
            placeholder="0,00"
            @keydown.enter.prevent="guardar"
          />
        </label>
      </div>
      <footer class="pie">
        <button v-if="hayTarifa1" type="button" class="principal" @click="aplicarTarifa1">
          {{ traducir('Aplicar tarifa 1 (') }}{{ euros(p.precioTarifa1) }})
        </button>
        <button type="button" :class="hayTarifa1 ? '' : 'principal'" :disabled="precio === null" @click="guardar">
          {{ traducir('Guardar en tarifa') }} {{ p.tarifa }} {{ traducir('y añadir') }}
        </button>
        <button v-if="!hayTarifa1" type="button" :disabled="precio === null" @click="soloEstaVez">
          {{ traducir('Añadir solo esta vez') }}
        </button>
        <button type="button" class="cancelar" @click="cancelar">{{ traducir('Cancelar') }}</button>
      </footer>
    </section>
  </div>
</template>

<style scoped>
.overlay {
  position: fixed;
  inset: 0;
  z-index: 6000;
  display: grid;
  place-items: center;
  padding: 1rem;
  background: rgb(0 0 0 / 55%);
}

.ventana {
  display: flex;
  flex-direction: column;
  width: min(30rem, 96vw);
  max-height: 92vh;
  background: #fff;
  border-radius: 14px;
  overflow: hidden;
  box-shadow: 0 20px 45px rgba(15, 23, 42, 0.35);
  color: #0f172a;
  font-family: 'Segoe UI', system-ui, sans-serif;
}

.barra {
  padding: 0.6rem 0.85rem;
  background: linear-gradient(90deg, #0f172a, #1e293b);
  color: #f8fafc;
  font-weight: 600;
}

.cuerpo {
  display: grid;
  gap: 0.5rem;
  padding: 0.9rem;
}

.cuerpo p {
  margin: 0;
}

.articulo {
  font-size: 1.1rem;
  font-weight: 700;
}

.texto {
  color: #475569;
}

.base {
  padding: 0.5rem 0.65rem;
  background: #eff6ff;
  border-radius: 10px;
  color: #1e3a8a;
}

.campo {
  display: grid;
  gap: 0.3rem;
  margin-top: 0.3rem;
  font-weight: 600;
}

input,
button {
  min-height: 2.8rem;
  border: 1px solid #cbd5e1;
  border-radius: 10px;
  font: inherit;
}

input {
  padding: 0.35rem 0.6rem;
  font-size: 1.2rem;
  text-align: right;
}

input:focus {
  outline: none;
  border-color: #2563eb;
  box-shadow: 0 0 0 3px rgb(37 99 235 / 18%);
}

.pie {
  display: grid;
  gap: 0.5rem;
  padding: 0.75rem 0.9rem 0.9rem;
  background: #f8fafc;
  border-top: 1px solid #e2e8f0;
}

button {
  padding: 0.4rem 0.8rem;
  background: #fff;
  font-weight: 600;
  cursor: pointer;
}

button:hover:not(:disabled) {
  background: #f1f5f9;
  border-color: #94a3b8;
}

button:disabled {
  opacity: 0.45;
  cursor: not-allowed;
}

.principal {
  background: #2563eb;
  border-color: #2563eb;
  color: #fff;
}

.principal:hover:not(:disabled) {
  background: #1d4ed8;
  border-color: #1d4ed8;
}

.cancelar {
  color: #b91c1c;
}
</style>
