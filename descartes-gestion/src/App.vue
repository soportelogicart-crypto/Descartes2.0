<script setup lang="ts">
import { RouterView } from 'vue-router'
import ConexionAvisos from '@/components/offline/ConexionAvisos.vue'
import PreguntaPrecioArticulo from '@/components/tpv/PreguntaPrecioArticulo.vue'
</script>

<template>
  <ConexionAvisos />
  <RouterView />
  <PreguntaPrecioArticulo />
</template>
