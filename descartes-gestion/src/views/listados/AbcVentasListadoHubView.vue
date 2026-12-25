<script setup lang="ts">
import { traducir } from '@/i18n/traducir'
import { computed, onMounted } from 'vue'
import { useRouter } from 'vue-router'
import { ABC_VENTAS_LISTADOS } from '@/config/abc-ventas-dimensiones'
import { useListadosRecientes } from '@/composables/useListadosRecientes'
import { usePermisos } from '@/composables/usePermisos'
import { puedeVerSubmenuAbc } from '@/config/listados-permisos'

const router = useRouter()
const { registrarReciente } = useListadosRecientes()
const { puede } = usePermisos()

const opciones = computed(() =>
  ABC_VENTAS_LISTADOS.map((item) => ({
    item,
    habilitado: puedeVerSubmenuAbc(puede, item.dimension),
  })),
)

onMounted(() => registrarReciente('abc-ventas'))

function abrir(dimension: string, habilitado: boolean) {
  if (!habilitado) return
  registrarReciente('abc-ventas')
  void router.push({ name: 'listados-abc-ventas', params: { dimension } })
}

function etiquetaCorta(titulo: string): string {
  const m = titulo.match(/\(([^)]+)\)/)
  return m?.[1] ?? titulo
}
</script>

<template>
  <section class="abc-hub">
    <header class="cabecera">
      <h2>{{ traducir('ABC de ventas') }}</h2>
      <p class="intro">{{ traducir('Elija la dimensión de agrupación (menú VentasABC legacy).') }}</p>
    </header>
    <ul class="opciones">
      <li v-for="row in opciones" :key="row.item.catalogId">
        <button
          type="button"
          class="opcion"
          :class="{ 'opcion-disabled': !row.habilitado }"
          :disabled="!row.habilitado"
          :title="row.habilitado ? undefined : traducir('Sin permiso para este listado')"
          @click="abrir(row.item.dimension, row.habilitado)"
        >
          <span class="opcion-titulo">{{ etiquetaCorta(row.item.titulo) }}</span>
          <span class="opcion-desc">{{ row.item.subtitulo }}</span>
        </button>
      </li>
    </ul>
  </section>
</template>
