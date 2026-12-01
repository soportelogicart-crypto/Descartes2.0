import { createApp } from 'vue'
import { createPinia } from 'pinia'
import App from './App.vue'
import router from './router'
import { i18n } from './i18n'
import { installGlobalErrorReporting } from './api/clientLogger'
import { cargarVinculoInstalacion } from './api/vinculoInstalacion'
import { registerElectronNavigation } from './bridge/electronNavigation'
import { iniciarEstadoConexion } from './offline/estadoConexion'
import { recordarEquipoDeUrl } from './stores/puestoContexto'
import './style.css'
import './assets/mantenimiento-listado.css'
import './views/listados/abc-listado-hub.css'

installGlobalErrorReporting()
iniciarEstadoConexion()
// Antes del router: si la dirección trae ?equipo=, el puesto se recupera aunque la primera ruta redirija.
recordarEquipoDeUrl()

const app = createApp(App)
app.use(createPinia())
app.use(i18n)

// app.use(router) lanza ya la primera navegación y su guard pide el estado:
// sin el vínculo cargado iría a la instalación por defecto.
void cargarVinculoInstalacion().finally(() => {
  app.use(router)
  registerElectronNavigation(router)
  app.mount('#app')
})
