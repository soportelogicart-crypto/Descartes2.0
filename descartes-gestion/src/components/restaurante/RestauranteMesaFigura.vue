<script setup lang="ts">
import { computed } from 'vue'

/**
 * Mesa dibujada: tablero y sillas alrededor, según la forma y el número de sillas.
 * El estado (libre, ocupada, en uso) solo cambia el borde. El texto va en la ranura.
 *
 * Las sillas pueden representar comensales: numeradas (1..n), con la activa resaltada, las que ya han
 * pedido marcadas y, si es interactiva, tocables para elegir el comensal. Los colores salen de las variables
 * `--skin-*` del skin de la tienda (con valores por defecto).
 */
const props = withDefaults(
  defineProps<{
    forma: string
    /** Número de sillas que se dibujan (en el mapa, los comensales de la cuenta; si no, los asientos). */
    asientos: number
    estado?: 'libre' | 'ocupada' | 'en-uso'
    numeradas?: boolean
    /** Silla (comensal 1..n) resaltada. */
    activa?: number | null
    /** Sillas (comensales) que ya tienen productos en la cuenta. */
    conPedido?: readonly number[]
    /** Las sillas son botones que emiten `silla` con su número. */
    interactiva?: boolean
    deshabilitada?: boolean
  }>(),
  { estado: 'libre', numeradas: false, activa: null, conPedido: () => [], interactiva: false, deshabilitada: false },
)

const emit = defineEmits<{ silla: [numero: number] }>()

type Punto = { left: string; top: string }

// Una silla por asiento configurado; el tope solo evita dibujos ilegibles con cifras absurdas.
const MAX_SILLAS = 24

const sillas = computed<Punto[]>(() => {
  const total = Math.min(Math.max(Math.floor(props.asientos) || 0, 0), MAX_SILLAS)
  if (!total) return []
  if (props.forma === 'redonda') {
    return Array.from({ length: total }, (_, i) => {
      const angulo = -Math.PI / 2 + (2 * Math.PI * i) / total
      return {
        left: `${50 + Math.cos(angulo) * 41}%`,
        top: `${50 + Math.sin(angulo) * 41}%`,
      }
    })
  }
  // En una rectangular caben más sillas en los lados largos.
  const pesos = props.forma === 'rectangular' ? [3, 1, 3, 1] : [1, 1, 1, 1]
  const suma = pesos.reduce((a, b) => a + b, 0)
  const cuentas = pesos.map((p) => Math.floor((total * p) / suma))
  let resto = total - cuentas.reduce((a, b) => a + b, 0)
  for (let i = 0; resto > 0; i = (i + 1) % 4) {
    cuentas[i] += 1
    resto -= 1
  }
  const puntos: Punto[] = []
  const repartir = (cuantas: number, eje: 'h' | 'v', borde: string) => {
    for (let i = 0; i < cuantas; i++) {
      const t = `${((i + 1) / (cuantas + 1)) * 100}%`
      puntos.push(eje === 'h' ? { left: t, top: borde } : { left: borde, top: t })
    }
  }
  repartir(cuentas[0], 'h', '8%')
  repartir(cuentas[1], 'v', '92%')
  repartir(cuentas[2], 'h', '92%')
  repartir(cuentas[3], 'v', '8%')
  return puntos
})

function alPulsar(numero: number) {
  if (props.interactiva && !props.deshabilitada) emit('silla', numero)
}
</script>

<template>
  <span class="figura" :class="[forma, estado]" :aria-hidden="interactiva ? undefined : 'true'">
    <component
      :is="interactiva ? 'button' : 'span'"
      v-for="(s, i) in sillas"
      :key="i"
      class="silla"
      :class="{
        activa: activa === i + 1,
        'con-pedido': conPedido.includes(i + 1),
        numerada: numeradas,
        tocable: interactiva,
      }"
      :style="s"
      v-bind="
        interactiva
          ? {
              type: 'button',
              disabled: deshabilitada,
              'aria-pressed': activa === i + 1,
              'aria-label': `Comensal ${i + 1}`,
            }
          : {}
      "
      @click.stop="alPulsar(i + 1)"
    >
      <template v-if="numeradas">{{ i + 1 }}</template>
    </component>
    <span class="tablero">
      <span class="texto"><slot /></span>
    </span>
  </span>
</template>

<style scoped>
.figura {
  position: absolute;
  inset: 0;
  pointer-events: none;
}
.silla {
  position: absolute;
  display: flex;
  align-items: center;
  justify-content: center;
  width: var(--silla, 15%);
  aspect-ratio: 1;
  padding: 0;
  transform: translate(-50%, -50%);
  border-radius: 42%;
  border: 1px solid var(--skin-silla-borde, #3f3f46);
  background: linear-gradient(180deg, var(--skin-silla-1, #d4d4d8), var(--skin-silla-2, #71717a));
  box-shadow: 0 1px 2px rgba(24, 24, 27, 0.45);
  color: var(--skin-silla-texto, #18181b);
  font: inherit;
  font-size: 0.72rem;
  font-weight: 800;
  line-height: 1;
  box-sizing: border-box;
}
.silla.tocable {
  pointer-events: auto;
  cursor: pointer;
}
.silla.tocable:disabled {
  cursor: default;
  opacity: 0.6;
}
/* Comensal que ya ha pedido algo. */
.silla.con-pedido {
  background: linear-gradient(180deg, var(--skin-pedido-1, #86efac), var(--skin-pedido-2, #16a34a));
  border-color: var(--skin-pedido-borde, #166534);
  color: var(--skin-pedido-texto, #052e16);
}
/* Comensal al que van ahora los productos. */
.silla.activa {
  z-index: 2;
  background: linear-gradient(180deg, var(--skin-activa-claro, #93c5fd), var(--skin-activa, #1d4ed8));
  border-color: var(--skin-activa-borde, #1e3a8a);
  color: #fff;
  box-shadow:
    0 0 0 3px rgba(255, 255, 255, 0.9),
    0 0 0 5px var(--skin-activa, #1d4ed8),
    0 2px 4px rgba(24, 24, 27, 0.5);
}
.tablero {
  position: absolute;
  inset: 17%;
  display: flex;
  align-items: center;
  justify-content: center;
  padding: 2px;
  border: 3px solid var(--skin-tablero-borde, #8a5a32);
  border-radius: 10px;
  background:
    radial-gradient(ellipse at 30% 18%, rgba(255, 255, 255, 0.5), transparent 46%),
    repeating-linear-gradient(90deg, rgba(120, 72, 30, 0.12) 0 2px, transparent 2px 8px),
    linear-gradient(
      165deg,
      var(--skin-tablero-1, #f3d7ad),
      var(--skin-tablero-2, #c99562) 58%,
      var(--skin-tablero-3, #a56b3c)
    );
  box-shadow:
    inset 0 0 0 2px rgba(255, 255, 255, 0.28),
    0 3px 5px rgba(60, 30, 10, 0.35);
  box-sizing: border-box;
}
.redonda .tablero {
  border-radius: 50%;
}
.libre .tablero {
  border-color: var(--skin-libre, #166534);
  box-shadow:
    inset 0 0 0 3px rgba(22, 163, 74, 0.45),
    0 3px 5px rgba(60, 30, 10, 0.35);
}
.ocupada .tablero {
  border-color: var(--skin-ocupada, #b91c1c);
  box-shadow:
    inset 0 0 0 3px rgba(220, 38, 38, 0.5),
    0 3px 5px rgba(60, 30, 10, 0.35);
}
.en-uso .tablero {
  outline: 2px dashed #d97706;
  outline-offset: 2px;
}
.texto {
  max-width: 100%;
  overflow: hidden;
  color: var(--skin-texto, #3b2412);
  font-weight: 800;
  line-height: 1.05;
  text-align: center;
  text-overflow: ellipsis;
  text-shadow: 0 1px 0 rgba(255, 255, 255, 0.45);
}
</style>
