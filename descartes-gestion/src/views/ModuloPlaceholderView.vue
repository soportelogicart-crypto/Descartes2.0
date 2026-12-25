<script setup lang="ts">
import { traducir } from '@/i18n/traducir'
defineProps<{
  titulo: string
}>()
</script>

<template>
  <section class="modulo-placeholder">
    <h2>{{ traducir(titulo) }}</h2>
    <p>{{ traducir('Módulo en construcción. Se completará en siguientes fases.') }}</p>
  </section>
</template>

<style scoped>
.modulo-placeholder {
  max-width: 40rem;
}

.modulo-placeholder h2 {
  margin: 0 0 0.5rem;
}

.modulo-placeholder p {
  margin: 0;
  color: #64748b;
  font-size: 0.95rem;
}
</style>
