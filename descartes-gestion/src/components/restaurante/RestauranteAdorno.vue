<script setup lang="ts">
/** Dibujo de un adorno del plano. Rellena la caja que le da el plano (posición y tamaño). */
defineProps<{ tipo: string }>()
</script>

<template>
  <span class="adorno" :class="tipo">
    <svg v-if="tipo === 'planta'" viewBox="0 0 64 64" aria-hidden="true">
      <ellipse cx="32" cy="60" rx="14" ry="3" fill="#000" opacity="0.18" />
      <path d="M22 38h20l-3 18H25z" fill="#a16207" />
      <path d="M23 38h18v4H23z" fill="#854d0e" />
      <circle cx="32" cy="26" r="12" fill="#15803d" />
      <circle cx="19" cy="31" r="9" fill="#22c55e" />
      <circle cx="45" cy="31" r="9" fill="#16a34a" />
      <circle cx="32" cy="15" r="8" fill="#4ade80" />
    </svg>
  </span>
</template>

<style scoped>
.adorno {
  display: block;
  width: 100%;
  height: 100%;
  position: relative;
  pointer-events: none;
  box-sizing: border-box;
}
svg {
  display: block;
  width: 100%;
  height: 100%;
}
.muro {
  border: 2px solid #57534e;
  border-radius: 2px;
  background:
    linear-gradient(#78716c, #78716c) center / 100% 2px no-repeat,
    repeating-linear-gradient(90deg, #a8a29e 0 18px, #78716c 18px 20px),
    linear-gradient(#d6d3d1, #a8a29e);
  box-shadow: inset 0 2px 0 rgba(255, 255, 255, 0.35), 0 2px 3px rgba(0, 0, 0, 0.28);
}
.barra {
  border: 2px solid #6b3f1d;
  border-radius: 8px;
  background:
    linear-gradient(180deg, rgba(255, 255, 255, 0.28), transparent 40%),
    repeating-linear-gradient(90deg, rgba(90, 45, 15, 0.15) 0 3px, transparent 3px 14px),
    linear-gradient(180deg, #e7c9a0, #8b5a2b);
  box-shadow: 0 4px 0 #4a2c14;
}
.puerta {
  border: 2px solid #78350f;
  border-radius: 8px 8px 2px 2px;
  background: linear-gradient(180deg, #e7c8a0, #92400e);
}
.puerta::after {
  content: '';
  position: absolute;
  right: 14%;
  top: 46%;
  width: 12%;
  aspect-ratio: 1;
  border-radius: 50%;
  background: #fde68a;
  box-shadow: 0 0 0 1px #a16207;
}
.ventana {
  border: 3px solid #e7e5e4;
  border-radius: 3px;
  background:
    linear-gradient(#0c4a6e, #0c4a6e) center / 3px 100% no-repeat,
    linear-gradient(#0c4a6e, #0c4a6e) center / 100% 3px no-repeat,
    linear-gradient(180deg, #e0f2fe, #38bdf8);
  box-shadow: inset 0 0 8px rgba(3, 105, 161, 0.45), 0 1px 2px rgba(0, 0, 0, 0.25);
}
.columna {
  border-radius: 50%;
  background: radial-gradient(circle at 35% 30%, #f8fafc, #94a3b8 46%, #475569);
  box-shadow: 3px 3px 5px rgba(0, 0, 0, 0.35);
}
</style>
