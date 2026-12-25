<script setup lang="ts">
import { traducir } from '@/i18n/traducir'
import { computed } from 'vue'
import { useRoute } from 'vue-router'

const route = useRoute()

const titulo = computed(() => String(route.meta.titulo ?? 'Sección'))
</script>

<template>
  <section class="placeholder">
    <h2>{{ traducir(titulo) }}</h2>
    <p>{{ traducir('Esta sección se implementará próximamente.') }}</p>
  </section>
</template>

<style scoped>
.placeholder h2 {
  margin: 0 0 0.5rem;
}

.placeholder p {
  margin: 0;
  color: #64748b;
}
</style>
