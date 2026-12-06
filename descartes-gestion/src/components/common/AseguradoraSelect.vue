<script setup lang="ts">
import { traducir } from '@/i18n/traducir'
import { computed, onMounted } from 'vue'
import { cargarAseguradoras, opcionesAseguradoras, useAseguradoras } from '@/composables/useAseguradoras'

const props = defineProps<{
  modelValue: string | null | undefined
  disabled?: boolean
  fieldKey?: string
}>()

const emit = defineEmits<{
  'update:modelValue': [value: string | null]
}>()

const { lista } = useAseguradoras()

onMounted(() => {
  void cargarAseguradoras()
})

const opciones = computed(() => {
  // `lista` se lee para que el selector se actualice cuando termina la carga.
  void lista.value.length
  return opcionesAseguradoras(props.modelValue)
})

function cambiar(valor: string) {
  emit('update:modelValue', valor === '' ? null : valor)
}
</script>

<template>
  <select
    class="aseguradora-select"
    :data-field-key="fieldKey"
    :value="String(modelValue ?? '').trim()"
    :disabled="disabled"
    @change="cambiar(($event.target as HTMLSelectElement).value)"
  >
    <option value="">{{ traducir('Sin aseguradora') }}</option>
    <option v-for="op in opciones" :key="op.value" :value="op.value">{{ op.label }}</option>
  </select>
</template>
