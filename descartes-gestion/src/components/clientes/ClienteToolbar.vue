<script setup lang="ts">
import { traducir } from '@/i18n/traducir'
import ToolIcon from '@/components/common/ToolIcon.vue'

defineProps<{
  puedeCrear?: boolean
  puedeEditar?: boolean
  puedeEliminar?: boolean
  puedeGuardar?: boolean
  modoEdicion?: boolean
  /** Alta: solo Guardar y Cancelar, como en ventas. */
  modoAlta?: boolean
  indice?: number
  total?: number
  loading?: boolean
  hayCliente?: boolean
  /** Carpeta del cliente dentro de la carpeta compartida. */
  mostrarCarpeta?: boolean
}>()

defineEmits<{
  nuevo: []
  modificar: []
  borrar: []
  buscar: []
  guardar: []
  cancelar: []
  primero: []
  anterior: []
  siguiente: []
  ultimo: []
  estadistica: []
  consumo: []
  contactos: []
  intereses: []
  direccion: []
  carpeta: []
}>()
</script>

<template>
  <div>
  <div v-if="modoAlta" class="toolbar toolbar-alta">
    <strong>{{ traducir('Nuevo cliente') }}</strong>
    <div class="toolbar-group">
      <button
        type="button"
        class="tool-btn primary"
        :disabled="loading"
        :title="traducir('Guardar cliente')"
        @click="$emit('guardar')"
      >
        <ToolIcon name="guardar" />
        <span>{{ loading ? traducir('Guardando…') : traducir('Guardar') }}</span>
      </button>
      <button type="button" class="tool-btn" :disabled="loading" @click="$emit('cancelar')">
        {{ traducir('Cancelar') }}
      </button>
    </div>
  </div>
  <div v-else class="toolbar">
    <div class="toolbar-group">
      <button type="button" class="tool-btn" :disabled="loading || !puedeCrear" :title="traducir('Nuevo')" @click="$emit('nuevo')">
        <ToolIcon name="nuevo" />
        <span>{{ traducir('Nuevo') }}</span>
      </button>
      <button
        type="button"
        class="tool-btn"
        :disabled="loading || !puedeEditar || modoEdicion || !hayCliente"
        :title="traducir('Modificar')"
        @click="$emit('modificar')"
      >
        <ToolIcon name="modificar" />
        <span>{{ traducir('Modificar') }}</span>
      </button>
      <button
        type="button"
        class="tool-btn"
        :disabled="loading || !puedeEliminar || !hayCliente"
        :title="traducir('Borrar')"
        @click="$emit('borrar')"
      >
        <ToolIcon name="borrar" />
        <span>{{ traducir('Borrar') }}</span>
      </button>
      <button type="button" class="tool-btn" :disabled="loading" :title="traducir('Buscar')" @click="$emit('buscar')">
        <ToolIcon name="buscar" />
        <span>{{ traducir('Buscar') }}</span>
      </button>
    </div>

    <div v-if="(indice ?? -1) >= 0 && (total ?? 0) > 0" class="toolbar-group nav">
      <button type="button" class="nav-btn" :disabled="loading || (indice ?? -1) < 0" @click="$emit('primero')">{{ traducir('|&lt;') }}</button>
      <button type="button" class="nav-btn" :disabled="loading || (indice ?? -1) <= 0" @click="$emit('anterior')">{{ traducir('&lt;') }}</button>
      <span class="nav-counter">{{ total ? ((indice ?? -1) + 1) : 0 }}/{{ total ?? 0 }}</span>
      <button
        type="button"
        class="nav-btn"
        :disabled="loading || total === 0 || (indice ?? -1) < 0 || (indice ?? -1) >= (total ?? 1) - 1"
        @click="$emit('siguiente')"
      >
        {{ traducir('&gt;') }}
      </button>
      <button
        type="button"
        class="nav-btn"
        :disabled="loading || total === 0 || (indice ?? -1) < 0 || (indice ?? -1) >= (total ?? 1) - 1"
        @click="$emit('ultimo')"
      >
        {{ traducir('&gt;|') }}
      </button>
    </div>

    <div class="toolbar-group">
      <button
        v-if="mostrarCarpeta"
        type="button"
        class="tool-btn"
        :disabled="loading"
        :title="traducir('Carpeta del cliente')"
        @click="$emit('carpeta')"
      >
        <svg class="ico-carpeta" viewBox="0 0 24 24" aria-hidden="true">
          <path d="M10 4H4a2 2 0 0 0-2 2v12a2 2 0 0 0 2 2h16a2 2 0 0 0 2-2V8a2 2 0 0 0-2-2h-8l-2-2z" />
        </svg>
        <span>{{ traducir('Carpeta') }}</span>
      </button>
      <button type="button" class="tool-btn" :disabled="loading || !hayCliente" :title="traducir('Estadistica')" @click="$emit('estadistica')">
        <ToolIcon name="estadistica" />
        <span>{{ traducir('Estadistica') }}</span>
      </button>
      <button type="button" class="tool-btn" :disabled="loading || !hayCliente" :title="traducir('Consumo')" @click="$emit('consumo')">
        <ToolIcon name="consumo" />
        <span>{{ traducir('Consumo') }}</span>
      </button>
      <button type="button" class="tool-btn" :disabled="loading || !hayCliente" :title="traducir('Contactos')" @click="$emit('contactos')">
        <ToolIcon name="contactos" />
        <span>{{ traducir('Contactos') }}</span>
      </button>
      <button type="button" class="tool-btn" :disabled="loading || !hayCliente" :title="traducir('Intereses')" @click="$emit('intereses')">
        <ToolIcon name="intereses" />
        <span>{{ traducir('Intereses') }}</span>
      </button>
      <button type="button" class="tool-btn" :disabled="loading || !hayCliente" :title="traducir('Direccion')" @click="$emit('direccion')">
        <ToolIcon name="direccion" />
        <span>{{ traducir('Direccion') }}</span>
      </button>
    </div>

    <div class="toolbar-group">
      <button
        v-if="modoEdicion"
        type="button"
        class="tool-btn primary"
        :disabled="loading || !puedeGuardar"
        @click="$emit('guardar')"
      >
        <ToolIcon name="guardar" />
        <span>{{ traducir('Guardar') }}</span>
      </button>
      <button v-if="modoEdicion" type="button" class="tool-btn" :disabled="loading" @click="$emit('cancelar')">
        {{ traducir('Cancelar') }}
      </button>
    </div>
  </div>
  </div>
</template>

<style scoped>
.toolbar {
  position: relative;
  display: flex;
  flex-wrap: wrap;
  gap: 0.75rem;
  align-items: center;
  padding: 0.75rem;
  background: linear-gradient(180deg, #f8fafc 0%, #e5e7eb 100%);
  border: 1px solid #cbd5e1;
  border-radius: 10px;
  margin-bottom: 0.75rem;
}
.toolbar-alta {
  justify-content: space-between;
}
.toolbar-alta strong {
  font-size: 0.95rem;
  color: #0f172a;
}

.toolbar-group {
  display: flex;
  flex-wrap: wrap;
  gap: 0.35rem;
  align-items: center;
}

.toolbar-group.nav {
  position: absolute;
  left: 50%;
  transform: translateX(-50%);
}

.toolbar > .toolbar-group:last-child {
  margin-left: auto;
}

.ico-carpeta {
  width: 1.05rem;
  height: 1.05rem;
  fill: currentColor;
}

.tool-btn {
  display: flex;
  flex-direction: column;
  align-items: center;
  gap: 0.15rem;
  min-width: 4.2rem;
  padding: 0.35rem 0.45rem;
  border: 1px solid #94a3b8;
  border-radius: 8px;
  background: #fff;
  font-size: 0.7rem;
  cursor: pointer;
  color: #1e293b;
}

.tool-btn:disabled {
  opacity: 0.45;
  cursor: not-allowed;
}

.tool-btn.primary {
  background: #2563eb;
  border-color: #1d4ed8;
  color: #fff;
}

.nav {
  background: #fff;
  border: 1px solid #cbd5e1;
  border-radius: 8px;
  padding: 0.25rem 0.5rem;
}

.nav-btn {
  border: 1px solid #86efac;
  background: #dcfce7;
  color: #166534;
  border-radius: 6px;
  padding: 0.2rem 0.45rem;
  cursor: pointer;
}

.nav-btn:disabled {
  opacity: 0.4;
  cursor: not-allowed;
}

.nav-counter {
  min-width: 3rem;
  text-align: center;
  font-size: 0.85rem;
  font-weight: 600;
}
</style>
