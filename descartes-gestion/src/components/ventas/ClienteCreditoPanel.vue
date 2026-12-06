<script setup lang="ts">
import { computed } from 'vue'
import { traducir } from '@/i18n/traducir'
import type { ContextoClienteDocumento } from '@/composables/useClienteContextoDocumento'

const props = defineProps<{
  contexto: ContextoClienteDocumento | null
  cargando?: boolean
}>()

const credito = computed(() => props.contexto?.credito ?? null)

function eur(n: number | null | undefined): string {
  return new Intl.NumberFormat('es-ES', { style: 'currency', currency: 'EUR' }).format(Number(n ?? 0))
}

const excedido = computed(() => {
  const c = credito.value
  return !!c && !c.sinLimite && c.disponible !== null && c.disponible < 0
})
</script>

<template>
  <div v-if="credito || cargando" class="credito-panel" :class="{ excedido }">
    <span class="titulo">{{ traducir('Crédito del cliente') }}</span>
    <template v-if="credito">
      <template v-if="credito.sinLimite">
        <span class="dato">{{ traducir('Sin límite de crédito') }}</span>
        <span class="dato">
          {{ traducir('Consumido') }}: <strong>{{ eur(credito.consumido) }}</strong>
        </span>
      </template>
      <template v-else>
        <span class="dato">
          {{ traducir('Concedido') }}: <strong>{{ eur(credito.concedido) }}</strong>
        </span>
        <span class="dato">
          {{ traducir('Consumido') }}: <strong>{{ eur(credito.consumido) }}</strong>
        </span>
        <span class="dato">
          {{ traducir('Disponible') }}: <strong>{{ eur(credito.disponible) }}</strong>
        </span>
      </template>
    </template>
    <span v-else class="dato">…</span>
  </div>
</template>

<style scoped>
.credito-panel {
  display: flex;
  flex-wrap: wrap;
  align-items: baseline;
  gap: 0.25rem 1.25rem;
  padding: 0.4rem 0.6rem;
  border: 1px solid #e2e8f0;
  border-radius: 6px;
  background: #f8fafc;
  font-size: 0.8rem;
  color: #334155;
}

.credito-panel.excedido {
  border-color: #fca5a5;
  background: #fef2f2;
  color: #991b1b;
}

.titulo {
  font-weight: 600;
}

.dato {
  font-variant-numeric: tabular-nums;
}
</style>
