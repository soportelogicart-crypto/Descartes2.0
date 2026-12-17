import { ref } from 'vue'
import { createRouter, createWebHistory, type RouteComponent } from 'vue-router'
import { useAuthStore } from '@/stores/auth'
import { usePermisos } from '@/composables/usePermisos'
import { getInstalacionEstado, olvidarInstalacionEstado } from '@/api/instalacion'
import { isElectronShell } from '@/bridge/electron'
import { vinculoEnMemoria } from '@/api/vinculoInstalacion'
import { puedeAccederHubListados } from '@/config/listados-nav'
import {
  abcComprasModuloPermiso,
  abcVentasModuloPermiso,
  puedeAccederHubAbc,
  puedeAccederHubAbcCompras,
  puedeAccederHubStock,
  stockListadoModuloPermiso,
} from '@/config/listados-permisos'
import LoginView from '@/views/LoginView.vue'
import InstalacionView from '@/views/InstalacionView.vue'
import AppLayout from '@/components/layout/AppLayout.vue'
import HomeView from '@/views/HomeView.vue'
import EntidadView from '@/views/mantenimiento/EntidadView.vue'
import MacrofamiliasView from '@/views/mantenimiento/MacrofamiliasView.vue'
import FamiliasView from '@/views/mantenimiento/FamiliasView.vue'
import SubfamiliasView from '@/views/mantenimiento/SubfamiliasView.vue'
import AgrupacionesView from '@/views/mantenimiento/AgrupacionesView.vue'
import ImpuestosView from '@/views/mantenimiento/ImpuestosView.vue'
import ProveedoresView from '@/views/mantenimiento/ProveedoresView.vue'

/** Carga la pantalla al abrirla. Login, instalación, marco y inicio siguen en el arranque. */
function vista(loader: () => Promise<{ default: RouteComponent }>) {
  return () => loader().then((modulo) => modulo.default)
}

const EmpresaClienteView = vista(() => import('@/views/mantenimiento/EmpresaClienteView.vue'))
const ArticuloSeccionPlaceholder = vista(() => import('@/views/mantenimiento/ArticuloSeccionPlaceholder.vue'))
const ActividadesView = vista(() => import('@/views/mantenimiento/ActividadesView.vue'))
const InteresesComercialesView = vista(() => import('@/views/mantenimiento/InteresesComercialesView.vue'))
const OfertaClientesView = vista(() => import('@/views/mantenimiento/OfertaClientesView.vue'))
const CampanasView = vista(() => import('@/views/mantenimiento/CampanasView.vue'))
const AlbaranesPeriodicosView = vista(() => import('@/views/mantenimiento/AlbaranesPeriodicosView.vue'))
const ParametrosPuestoView = vista(() => import('@/views/mantenimiento/ParametrosPuestoView.vue'))
const PuestosView = vista(() => import('@/views/mantenimiento/PuestosView.vue'))
const FormasPagoView = vista(() => import('@/views/mantenimiento/FormasPagoView.vue'))
const OfertaProveedoresView = vista(() => import('@/views/mantenimiento/OfertaProveedoresView.vue'))
const TiposDescuentoView = vista(() => import('@/views/mantenimiento/TiposDescuentoView.vue'))
const ComprasAlbaranesListView = vista(() => import('@/views/compras/ComprasAlbaranesListView.vue'))
const CompraAlbaranDetalleView = vista(() => import('@/views/compras/CompraAlbaranDetalleView.vue'))
const ComprasPedidosListView = vista(() => import('@/views/compras/ComprasPedidosListView.vue'))
const CompraPedidoDetalleView = vista(() => import('@/views/compras/CompraPedidoDetalleView.vue'))
const ComprasFacturasListView = vista(() => import('@/views/compras/ComprasFacturasListView.vue'))
const CompraFacturaDetalleView = vista(() => import('@/views/compras/CompraFacturaDetalleView.vue'))
const EtiquetasColaView = vista(() => import('@/views/etiquetas/EtiquetasColaView.vue'))
const VentasListView = vista(() => import('@/views/ventas/VentasListView.vue'))
const VentaDetalleView = vista(() => import('@/views/ventas/VentaDetalleView.vue'))
const ArqueoView = vista(() => import('@/views/ventas/ArqueoView.vue'))
const SituacionVentasView = vista(() => import('@/views/ventas/SituacionVentasView.vue'))
const ArqueoDesgloseView = vista(() => import('@/views/ventas/ArqueoDesgloseView.vue'))
const AnulacionesView = vista(() => import('@/views/ventas/AnulacionesView.vue'))
const CobrosPagosView = vista(() => import('@/views/ventas/CobrosPagosView.vue'))
const ValesView = vista(() => import('@/views/ventas/ValesView.vue'))
const PedidosClientesView = vista(() => import('@/views/ventas/PedidosClientesView.vue'))
const EncargosView = vista(() => import('@/views/ventas/EncargosView.vue'))
const PedidoDetalleView = vista(() => import('@/views/ventas/PedidoDetalleView.vue'))
const AbcVentasListadoShell = vista(() => import('@/views/listados/AbcVentasListadoShell.vue'))
const AbcComprasListadoShell = vista(() => import('@/views/listados/AbcComprasListadoShell.vue'))
const GeneracionFacturasManualView = vista(() => import('@/views/facturacion/GeneracionFacturasManualView.vue'))
const GeneracionFacturasView = vista(() => import('@/views/facturacion/GeneracionFacturasView.vue'))
const ImpresionFacturasView = vista(() => import('@/views/facturacion/ImpresionFacturasView.vue'))
const ImpresionRecibosView = vista(() => import('@/views/facturacion/ImpresionRecibosView.vue'))
const DiarioFacturacionView = vista(() => import('@/views/facturacion/DiarioFacturacionView.vue'))
const AlbaranesPendientesView = vista(() => import('@/views/facturacion/AlbaranesPendientesView.vue'))
const RetrocesoFacturaView = vista(() => import('@/views/facturacion/RetrocesoFacturaView.vue'))
const TraspasoContableView = vista(() => import('@/views/facturacion/TraspasoContableView.vue'))
const SiiView = vista(() => import('@/views/facturacion/SiiView.vue'))
const ConfiguracionHubView = vista(() => import('@/views/configuracion/ConfiguracionHubView.vue'))
const DatafonoConfiguracionView = vista(() => import('@/views/configuracion/DatafonoConfiguracionView.vue'))
const CarpetaCompartidaView = vista(() => import('@/views/configuracion/CarpetaCompartidaView.vue'))
const FidelizacionConfigView = vista(() => import('@/views/configuracion/FidelizacionConfigView.vue'))
const CorreoConfigView = vista(() => import('@/views/configuracion/CorreoConfigView.vue'))
const DocumentosPlantillasView = vista(() => import('@/views/configuracion/DocumentosPlantillasView.vue'))
const ImportacionDatosView = vista(() => import('@/views/configuracion/ImportacionDatosView.vue'))
const PreferenciasConfigView = vista(() => import('@/views/configuracion/PreferenciasConfigView.vue'))
const TpvVentaView = vista(() => import('@/views/tpv/TpvVentaView.vue'))
const ConsultaSinConexionView = vista(() => import('@/views/tpv/ConsultaSinConexionView.vue'))
const RestauranteMapaView = vista(() => import('@/views/restaurante/RestauranteMapaView.vue'))
const RestauranteConfigView = vista(() => import('@/views/restaurante/RestauranteConfigView.vue'))
const RestauranteCuentaView = vista(() => import('@/views/restaurante/RestauranteCuentaView.vue'))
const RestauranteCocinaView = vista(() => import('@/views/restaurante/RestauranteCocinaView.vue'))
const UtilidadesCatalogoExcelView = vista(() => import('@/views/utilidades/UtilidadesCatalogoExcelView.vue'))
const UtilidadesTecladoExcelView = vista(() => import('@/views/utilidades/UtilidadesTecladoExcelView.vue'))
const UtilidadesFactusolView = vista(() => import('@/views/utilidades/UtilidadesFactusolView.vue'))
const ListadosHubView = vista(() => import('@/views/listados/ListadosHubView.vue'))
const NovedadesView = vista(() => import('@/views/NovedadesView.vue'))
const StockListadoShell = vista(() => import('@/views/listados/StockListadoShell.vue'))
const StockMinimosListadoView = vista(() => import('@/views/listados/StockMinimosListadoView.vue'))
const InformeIvaListadoView = vista(() => import('@/views/listados/InformeIvaListadoView.vue'))
const InformeTicketsListadoView = vista(() => import('@/views/listados/InformeTicketsListadoView.vue'))
const ClientesListadoView = vista(() => import('@/views/listados/ClientesListadoView.vue'))
const ExtractoClientesListadoView = vista(() => import('@/views/listados/ExtractoClientesListadoView.vue'))
const DetalleVentasListadoView = vista(() => import('@/views/listados/DetalleVentasListadoView.vue'))
const SegmentacionClientesView = vista(() => import('@/views/listados/SegmentacionClientesView.vue'))
const StockAnalisisView = vista(() => import('@/views/listados/StockAnalisisView.vue'))
const ComparativaVentasView = vista(() => import('@/views/listados/ComparativaVentasView.vue'))
const CobrosPagosFormaPagoView = vista(() => import('@/views/listados/CobrosPagosFormaPagoView.vue'))
const ComparativaContableView = vista(() => import('@/views/listados/ComparativaContableView.vue'))
const ControlHorarioView = vista(() => import('@/views/listados/ControlHorarioView.vue'))
const CuadroMandoFinancieroView = vista(() => import('@/views/listados/CuadroMandoFinancieroView.vue'))
const ConciliacionNorma43View = vista(() => import('@/views/listados/ConciliacionNorma43View.vue'))
const AmortizacionesView = vista(() => import('@/views/listados/AmortizacionesView.vue'))
const ComisionesPedidoListadoView = vista(() => import('@/views/listados/ComisionesPedidoListadoView.vue'))
const ComisionesAlbaranListadoView = vista(() => import('@/views/listados/ComisionesAlbaranListadoView.vue'))
const PedidosPendientesEntregaView = vista(() => import('@/views/listados/PedidosPendientesEntregaView.vue'))

const articulosSeccionesPendientes = [
  { path: 'mantenimiento/secciones', name: 'secciones', titulo: 'Secciones' },
  { path: 'mantenimiento/subsecciones', name: 'subsecciones', titulo: 'Subsecciones' },
] as const

const InventarioRecuentoView = vista(() => import('@/views/inventario/InventarioRecuentoView.vue'))

const router = createRouter({
  history: createWebHistory(import.meta.env.BASE_URL),
  routes: [
    { path: '/login', name: 'login', component: LoginView, meta: { public: true } },
    { path: '/instalacion', name: 'instalacion', component: InstalacionView, meta: { public: true } },
    {
      path: '/',
      component: AppLayout,
      children: [
        { path: '', name: 'home', component: HomeView },
        {
          path: 'novedades',
          name: 'novedades',
          component: NovedadesView,
          meta: { titulo: 'Novedades' },
        },
        {
          path: 'configuracion',
          name: 'configuracion',
          component: ConfiguracionHubView,
          meta: { titulo: 'Configuración' },
        },
        {
          path: 'configuracion/base-datos',
          name: 'configuracion-base-datos',
          component: InstalacionView,
          meta: { titulo: 'Base de datos' },
        },
        {
          path: 'configuracion/datafono',
          name: 'configuracion-datafono',
          component: DatafonoConfiguracionView,
          meta: { titulo: 'Datáfono integrado' },
        },
        {
          path: 'configuracion/carpeta-compartida',
          name: 'configuracion-carpeta-compartida',
          component: CarpetaCompartidaView,
          meta: { titulo: 'Carpeta compartida' },
        },
        {
          path: 'configuracion/fidelizacion',
          name: 'configuracion-fidelizacion',
          component: FidelizacionConfigView,
          meta: { titulo: 'Fidelización', modulo: 'clientes', accion: 'ver' },
        },
        {
          path: 'configuracion/correo',
          name: 'configuracion-correo',
          component: CorreoConfigView,
          meta: { titulo: 'Correo' },
        },
        {
          path: 'configuracion/importacion',
          name: 'configuracion-importacion',
          component: ImportacionDatosView,
          meta: { titulo: 'Importación de datos' },
        },
        {
          path: 'configuracion/preferencias',
          name: 'configuracion-preferencias',
          component: PreferenciasConfigView,
          meta: { titulo: 'Idioma y color' },
        },
        {
          path: 'configuracion/documentos',
          redirect: '/configuracion/albaranes',
        },
        {
          path: 'configuracion/albaranes',
          name: 'configuracion-albaranes',
          component: DocumentosPlantillasView,
          meta: { titulo: 'Albaranes y facturas', plantillasScope: 'albaranes' },
        },
        {
          path: 'configuracion/tickets',
          name: 'configuracion-tickets',
          component: DocumentosPlantillasView,
          meta: { titulo: 'Tickets', plantillasScope: 'tickets' },
        },
        {
          path: 'configuracion/etiquetas',
          name: 'configuracion-etiquetas',
          component: DocumentosPlantillasView,
          meta: { titulo: 'Etiquetas', plantillasScope: 'etiquetas' },
        },
        {
          path: 'inventario',
          name: 'inventario',
          component: InventarioRecuentoView,
          meta: { titulo: 'Recuento de inventario', modulo: 'inventario', accion: 'ver' },
        },
        {
          path: 'listados',
          name: 'listados',
          component: ListadosHubView,
          meta: { titulo: 'Listados', modulo: 'listados', accion: 'ver' },
        },
        {
          path: 'listados/stock/:agruparPor?',
          name: 'listados-stock',
          component: StockListadoShell,
          meta: { titulo: 'Listado de stock', modulo: 'listados-stock', accion: 'ver' },
        },
        {
          path: 'listados/stock-minimos',
          name: 'listados-stock-minimos',
          component: StockMinimosListadoView,
          meta: { titulo: 'Stock bajo mínimos', modulo: 'listados-stock-minimos', accion: 'ver' },
        },
        {
          path: 'listados/informe-iva',
          name: 'listados-informe-iva',
          component: InformeIvaListadoView,
          meta: { titulo: 'Informe de IVA', modulo: 'listados-informe-iva', accion: 'ver' },
        },
        {
          path: 'listados/informe-tickets',
          name: 'listados-informe-tickets',
          component: InformeTicketsListadoView,
          meta: { titulo: 'Informe de tickets', modulo: 'listados-informe-tickets', accion: 'ver' },
        },
        {
          path: 'listados/clientes',
          name: 'listados-clientes',
          component: ClientesListadoView,
          meta: { titulo: 'Informe de clientes', modulo: 'listados-clientes', accion: 'ver' },
        },
        {
          path: 'listados/extracto-clientes',
          name: 'listados-extracto-clientes',
          component: ExtractoClientesListadoView,
          meta: { titulo: 'Extracto de clientes', modulo: 'listados-extracto-clientes', accion: 'ver' },
        },
        {
          path: 'listados/detalle-ventas',
          name: 'listados-detalle-ventas',
          component: DetalleVentasListadoView,
          meta: { titulo: 'Detalle de ventas', modulo: 'listados-detalle-ventas', accion: 'ver' },
        },
        {
          path: 'listados/clientes-segmentacion',
          name: 'listados-clientes-segmentacion',
          component: SegmentacionClientesView,
          meta: { titulo: 'Segmentación e inactivos', modulo: 'listados-clientes', accion: 'ver' },
        },
        {
          path: 'listados/stock-analisis',
          name: 'listados-stock-analisis',
          component: StockAnalisisView,
          meta: { titulo: 'Análisis de stock', modulo: 'listados-stock', accion: 'ver' },
        },
        {
          path: 'listados/comparativa-ventas',
          name: 'listados-comparativa-ventas',
          component: ComparativaVentasView,
          meta: { titulo: 'Comparativa de ventas', modulo: 'listados-detalle-ventas', accion: 'ver' },
        },
        {
          path: 'listados/cobros-pagos-forma-pago',
          name: 'listados-cobros-pagos-forma-pago',
          component: CobrosPagosFormaPagoView,
          meta: { titulo: 'Cobros por forma de pago', modulo: 'listados-informe-iva', accion: 'ver' },
        },
        {
          path: 'listados/comparativa-contable',
          name: 'listados-comparativa-contable',
          component: ComparativaContableView,
          meta: { titulo: 'Comparativa contable', modulo: 'listados-informe-iva', accion: 'ver' },
        },
        {
          path: 'listados/control-horario',
          name: 'listados-control-horario',
          component: ControlHorarioView,
          meta: { titulo: 'Control horario', modulo: 'listados', accion: 'ver' },
        },
        {
          path: 'listados/cuadro-mando-financiero',
          name: 'listados-cuadro-mando-financiero',
          component: CuadroMandoFinancieroView,
          meta: { titulo: 'Cuadro de mando financiero', modulo: 'listados-informe-iva', accion: 'ver' },
        },
        {
          path: 'listados/conciliacion-norma43',
          name: 'listados-conciliacion-norma43',
          component: ConciliacionNorma43View,
          meta: { titulo: 'Conciliación bancaria (Norma 43)', modulo: 'listados-informe-iva', accion: 'ver' },
        },
        {
          path: 'listados/amortizaciones',
          name: 'listados-amortizaciones',
          component: AmortizacionesView,
          meta: { titulo: 'Amortizaciones y periodificaciones', modulo: 'listados-informe-iva', accion: 'ver' },
        },
        {
          path: 'listados/comisiones-proveedor',
          name: 'listados-comisiones-proveedor',
          component: ComisionesPedidoListadoView,
          meta: { titulo: 'Comisiones de proveedor', modulo: 'listados-comisiones-proveedor', accion: 'ver' },
        },
        {
          path: 'listados/comisiones-trabajadores',
          name: 'listados-comisiones-trabajadores',
          component: ComisionesPedidoListadoView,
          meta: { titulo: 'Comisiones de trabajadores', modulo: 'listados-comisiones-trabajadores', accion: 'ver' },
        },
        {
          path: 'listados/comisiones-albaranes',
          name: 'listados-comisiones-albaranes',
          component: ComisionesAlbaranListadoView,
          meta: { titulo: 'Comisiones por albarán', modulo: 'listados-comisiones-albaranes', accion: 'ver' },
        },
        {
          path: 'listados/pedidos-pendientes-entrega',
          name: 'listados-pedidos-pendientes-entrega',
          component: PedidosPendientesEntregaView,
          meta: { titulo: 'Pedidos pendientes de entrega', modulo: 'listados-pendientes-entrega', accion: 'ver' },
        },
        {
          path: 'listados/abc-ventas/:dimension?',
          name: 'listados-abc-ventas',
          component: AbcVentasListadoShell,
          meta: { titulo: 'ABC de ventas', modulo: 'ventas-abc', accion: 'ver' },
        },
        {
          path: 'listados/abc-compras/:dimension?',
          name: 'listados-abc-compras',
          component: AbcComprasListadoShell,
          meta: { titulo: 'ABC de compras', modulo: 'compras-abc', accion: 'ver' },
        },
        {
          path: 'tpv',
          name: 'tpv',
          component: TpvVentaView,
          // tpvSinMenu: con el parámetro de puesto «Ocultar menú en el TPV» se muestra sin menú lateral.
          meta: { titulo: 'TPV', modulo: 'tpv', accion: 'ver', contentFlush: true, tpvSinMenu: true },
        },
        {
          path: 'tpv/consulta',
          name: 'tpv-consulta',
          component: ConsultaSinConexionView,
          meta: { titulo: 'Consulta de clientes y artículos', modulo: 'tpv', accion: 'ver' },
        },
        {
          path: 'restaurante',
          name: 'restaurante',
          component: RestauranteMapaView,
          meta: { titulo: 'Restaurante', modulo: 'restaurante', accion: 'ver', contentFlush: true, tpvSinMenu: true },
        },
        {
          path: 'restaurante/mesa/:mesa',
          name: 'restaurante-mesa',
          component: RestauranteCuentaView,
          meta: { titulo: 'Cuenta de mesa', modulo: 'restaurante', accion: 'editar', contentFlush: true, tpvSinMenu: true },
        },
        {
          path: 'restaurante/configuracion',
          name: 'restaurante-configuracion',
          component: RestauranteConfigView,
          meta: { titulo: 'Salas y mesas', modulo: 'restaurante', accion: 'editar' },
        },
        {
          path: 'utilidades',
          redirect: { name: 'utilidades-catalogo-excel' },
        },
        {
          path: 'utilidades/catalogo-excel',
          name: 'utilidades-catalogo-excel',
          component: UtilidadesCatalogoExcelView,
          meta: { titulo: 'Catálogo en Excel', modulo: 'articulos', accion: 'ver' },
        },
        {
          path: 'utilidades/teclado-excel',
          name: 'utilidades-teclado-excel',
          component: UtilidadesTecladoExcelView,
          meta: { titulo: 'Teclado en Excel', modulo: 'tpv', accion: 'ver' },
        },
        {
          path: 'utilidades/factusol',
          name: 'utilidades-factusol',
          component: UtilidadesFactusolView,
          meta: { titulo: 'Ventas para Factusol', modulo: 'ventas', accion: 'ver' },
        },
        {
          path: 'restaurante/cocina/:cocina',
          name: 'restaurante-cocina',
          component: RestauranteCocinaView,
          meta: { titulo: 'Pantalla de cocina', modulo: 'restaurante', accion: 'ver', contentFlush: true },
        },
        {
          path: 'compras',
          redirect: '/compras/albaranes',
        },
        {
          path: 'compras/albaranes',
          name: 'compras-albaranes',
          component: ComprasAlbaranesListView,
          meta: { titulo: 'Albaranes de compra', modulo: 'compras', accion: 'ver' },
        },
        {
          path: 'compras/pendientes-stock',
          name: 'compras-pendientes-stock',
          component: ComprasAlbaranesListView,
          props: { soloPendientesStock: true },
          meta: { titulo: 'Pendientes de stock', modulo: 'compras', accion: 'ver' },
        },
        {
          path: 'compras/pendientes-stock/:empresa/:albaran',
          name: 'compras-pendiente-stock-detalle',
          component: CompraAlbaranDetalleView,
          meta: { titulo: 'Pendientes de stock', modulo: 'compras', accion: 'ver' },
        },
        {
          path: 'compras/albaranes/nuevo',
          name: 'compras-albaran-nuevo',
          component: CompraAlbaranDetalleView,
          meta: { titulo: 'Nuevo albarán de compra', modulo: 'compras', accion: 'crear' },
        },
        {
          path: 'compras/albaranes/:empresa/:albaran',
          name: 'compras-albaran-detalle',
          component: CompraAlbaranDetalleView,
          meta: { titulo: 'Albarán de compra', modulo: 'compras', accion: 'ver' },
        },
        // Pedidos a proveedor (US3); facturas: shell hasta US5
        {
          path: 'compras/pedidos',
          name: 'compras-pedidos',
          component: ComprasPedidosListView,
          meta: { titulo: 'Pedidos a proveedor', modulo: 'compras', accion: 'ver' },
        },
        {
          path: 'compras/pedidos/nuevo',
          name: 'compras-pedido-nuevo',
          component: CompraPedidoDetalleView,
          meta: { titulo: 'Nuevo pedido a proveedor', modulo: 'compras', accion: 'crear' },
        },
        {
          path: 'compras/pedidos/:empresa/:pedido',
          name: 'compras-pedido-detalle',
          component: CompraPedidoDetalleView,
          meta: { titulo: 'Pedido a proveedor', modulo: 'compras', accion: 'ver' },
        },
        {
          path: 'compras/facturas',
          name: 'compras-facturas',
          component: ComprasFacturasListView,
          meta: { titulo: 'Facturas de proveedor', modulo: 'compras', accion: 'ver' },
        },
        {
          path: 'compras/facturas/:factura',
          name: 'compras-factura-detalle',
          component: CompraFacturaDetalleView,
          meta: { titulo: 'Factura de proveedor', modulo: 'compras', accion: 'ver' },
        },
        {
          path: 'etiquetas',
          name: 'etiquetas-cola',
          component: EtiquetasColaView,
          meta: { titulo: 'Etiquetas', modulo: 'etiquetas', accion: 'ver' },
        },
        {
          path: 'ventas',
          name: 'ventas',
          component: VentasListView,
          meta: { titulo: 'Ventas', modulo: 'ventas', accion: 'ver' },
        },
        {
          path: 'ventas/nuevo',
          name: 'ventas-nuevo',
          component: VentaDetalleView,
          meta: { titulo: 'Nueva venta', modulo: 'ventas', accion: 'crear' },
        },
        {
          path: 'ventas/situacion',
          name: 'ventas-situacion',
          component: SituacionVentasView,
          meta: { titulo: 'Situación de ventas', modulo: 'ventas-situacion', accion: 'ver' },
        },
        {
          path: 'ventas/arqueo',
          name: 'ventas-arqueo',
          component: ArqueoView,
          meta: { titulo: 'Arqueo', modulo: 'ventas-arqueo', accion: 'ver' },
        },
        {
          path: 'ventas/arqueo/desglose',
          name: 'ventas-arqueo-desglose',
          component: ArqueoDesgloseView,
          meta: { titulo: 'Desglose de arqueo', modulo: 'ventas-arqueo-desglose', accion: 'ver' },
        },
        {
          path: 'ventas/anulaciones',
          name: 'ventas-anulaciones',
          component: AnulacionesView,
          meta: { titulo: 'Anulaciones', modulo: 'ventas-anulaciones', accion: 'ver' },
        },
        {
          path: 'ventas/cobros-pagos',
          name: 'ventas-cobros-pagos',
          component: CobrosPagosView,
          meta: { titulo: 'Cobros y Pagos', modulo: 'ventas-cobros-pagos', accion: 'ver' },
        },
        {
          path: 'ventas/vales',
          name: 'ventas-vales',
          component: ValesView,
          meta: { titulo: 'Vales', modulo: 'ventas-vales', accion: 'ver' },
        },
        {
          path: 'ventas/pedidos',
          name: 'ventas-pedidos',
          component: PedidosClientesView,
          meta: { titulo: 'Pedidos', modulo: 'ventas-pedidos', accion: 'ver' },
        },
        {
          path: 'ventas/pedidos/nuevo',
          name: 'ventas-pedidos-nuevo',
          component: PedidoDetalleView,
          meta: { titulo: 'Nuevo pedido', modulo: 'ventas-pedidos', accion: 'ver' },
        },
        {
          path: 'ventas/pedidos/:empresa/:pedido',
          name: 'ventas-pedidos-detalle',
          component: PedidoDetalleView,
          meta: { titulo: 'Pedido', modulo: 'ventas-pedidos', accion: 'ver' },
        },
        {
          path: 'ventas/encargos',
          name: 'ventas-encargos',
          component: EncargosView,
          meta: { titulo: 'Encargos', modulo: 'ventas', accion: 'ver' },
        },
        {
          path: 'ventas/abc/:dimension?',
          redirect: (to) => ({
            path: to.params.dimension
              ? `/listados/abc-ventas/${String(to.params.dimension)}`
              : '/listados/abc-ventas',
          }),
        },
        {
          path: 'facturacion',
          redirect: '/facturacion/generacion',
        },
        {
          path: 'facturacion/generacion',
          name: 'facturacion-generacion',
          component: GeneracionFacturasView,
          meta: {
            titulo: 'Generación de facturas',
            modulo: 'facturacion-generacion',
            accion: 'ver',
          },
        },
        {
          path: 'facturacion/manual',
          name: 'facturacion-manual',
          component: GeneracionFacturasManualView,
          meta: {
            titulo: 'Generador de facturas Manual',
            modulo: 'facturacion-manual',
            accion: 'ver',
          },
        },
        {
          path: 'facturacion/contabilidad',
          name: 'facturacion-contabilidad',
          component: TraspasoContableView,
          meta: {
            titulo: 'Traspaso contable',
            modulo: 'facturacion-contabilidad',
            accion: 'ver',
          },
        },
        {
          path: 'facturacion/sii',
          name: 'facturacion-sii',
          component: SiiView,
          meta: {
            titulo: 'SII (XML de facturas emitidas)',
            modulo: 'facturacion-sii',
            accion: 'ver',
          },
        },
        {
          path: 'facturacion/impresion',
          name: 'facturacion-impresion',
          component: ImpresionFacturasView,
          meta: {
            titulo: 'Impresión de facturas',
            modulo: 'facturacion-impresion',
            accion: 'ver',
          },
        },
        {
          path: 'facturacion/recibos',
          name: 'facturacion-recibos',
          component: ImpresionRecibosView,
          meta: {
            titulo: 'Impresión de recibos',
            modulo: 'facturacion-impresion',
            accion: 'ver',
          },
        },
        {
          path: 'facturacion/diario',
          name: 'facturacion-diario',
          component: DiarioFacturacionView,
          meta: {
            titulo: 'Diario de facturación',
            modulo: 'facturacion-diario',
            accion: 'ver',
          },
        },
        {
          path: 'facturacion/albaranes-pendientes',
          name: 'facturacion-albaranes-pendientes',
          component: AlbaranesPendientesView,
          meta: {
            titulo: 'Albaranes pendientes de facturar',
            modulo: 'facturacion-albaranes-pendientes',
            accion: 'ver',
          },
        },
        {
          path: 'facturacion/retroceso',
          name: 'facturacion-retroceso',
          component: RetrocesoFacturaView,
          meta: {
            titulo: 'Retroceso de facturas',
            modulo: 'facturacion-retroceso',
            accion: 'ver',
          },
        },
        {
          path: 'ventas/:empresa/:tipo/:albaran',
          name: 'ventas-detalle',
          component: VentaDetalleView,
          meta: { titulo: 'Detalle venta', modulo: 'ventas', accion: 'ver' },
        },
        { path: 'mantenimiento/empresas', name: 'empresas', component: EmpresaClienteView },
        { path: 'mantenimiento/macrofamilias', name: 'macrofamilias', component: MacrofamiliasView },
        { path: 'mantenimiento/familias', name: 'familias', component: FamiliasView },
        { path: 'mantenimiento/subfamilias', name: 'subfamilias', component: SubfamiliasView },
        { path: 'mantenimiento/agrupaciones', name: 'agrupaciones', component: AgrupacionesView },
        { path: 'mantenimiento/actividades', name: 'actividades', component: ActividadesView },
        {
          path: 'mantenimiento/intereses-comerciales',
          name: 'intereses-comerciales',
          component: InteresesComercialesView,
        },
        {
          path: 'mantenimiento/oferta-clientes',
          name: 'oferta-clientes',
          component: OfertaClientesView,
        },
        {
          path: 'mantenimiento/campanas',
          name: 'campanas',
          component: CampanasView,
        },
        {
          path: 'mantenimiento/albaranes-periodicos',
          name: 'albaranes-periodicos',
          component: AlbaranesPeriodicosView,
          meta: {
            titulo: 'Albaranes periódicos',
            modulo: 'albaranes-periodicos',
            accion: 'ver',
          },
        },
        {
          path: 'mantenimiento/puestos/parametros',
          name: 'puestos-parametros',
          component: ParametrosPuestoView,
        },
        { path: 'mantenimiento/puestos-trabajo', name: 'puestos-trabajo', component: PuestosView },
        { path: 'mantenimiento/impuestos', name: 'impuestos', component: ImpuestosView },
        { path: 'mantenimiento/formas-pago', name: 'formas-pago', component: FormasPagoView },
        { path: 'mantenimiento/proveedores', name: 'proveedores', component: ProveedoresView },
        {
          path: 'mantenimiento/oferta-proveedores',
          name: 'oferta-proveedores',
          component: OfertaProveedoresView,
          meta: { titulo: 'Ofertas proveedores' },
        },
        ...articulosSeccionesPendientes.map((seccion) => ({
          path: seccion.path,
          name: seccion.name,
          component: ArticuloSeccionPlaceholder,
          meta: { titulo: seccion.titulo },
        })),
        {
          path: 'mantenimiento/tipos-calculo-fidelizacion',
          redirect: '/configuracion/fidelizacion',
        },
        {
          path: 'mantenimiento/tipos-descuento',
          name: 'tipos-descuento',
          component: TiposDescuentoView,
          meta: { titulo: 'Tipo de descuento', modulo: 'tipos-descuento', accion: 'ver' },
        },
        {
          path: 'ayuda',
          name: 'ayuda',
          component: () => import('@/views/ayuda/AyudaManualView.vue'),
          meta: { titulo: 'Manual de ayuda' },
        },
        { path: 'mantenimiento/:entidad', name: 'mantenimiento', component: EntidadView },
      ],
    },
  ],
})

router.beforeEach(async (to) => {
  if (to.name !== 'instalacion') {
    try {
      const estado = await getInstalacionEstado()
      // Web sin empresa elegida: va al login, que pide la empresa. Electron sin vínculo sí va a Instalación.
      const webSinEmpresa = !isElectronShell() && !vinculoEnMemoria()
      if (estado.requiereAccion && !webSinEmpresa) {
        return { name: 'instalacion', query: to.fullPath !== '/' ? { redirect: to.fullPath } : undefined }
      }
    } catch (error) {
      // Web: empresa sin sesión o sesión de otra empresa. Va al login, no a Conexión.
      const codigo = (error as { response?: { data?: { codigo?: string } } }).response?.data?.codigo
      const sinEmpresaWeb =
        !isElectronShell() && (codigo === 'INSTALACION_NO_AUTORIZADA' || codigo === 'SESION_OTRA_INSTALACION')
      if (to.name !== 'login' && !sinEmpresaWeb) {
        return { name: 'instalacion' }
      }
    }
  }

  if (to.meta.public) return true

  const auth = useAuthStore()
  if (!auth.cargado) {
    try {
      await auth.fetchMe()
    } catch {
      olvidarInstalacionEstado()
      return { name: 'login', query: { redirect: to.fullPath } }
    }
  }

  const { puede } = usePermisos()
  if (to.name === 'listados') {
    if (!puedeAccederHubListados(puede)) {
      return { name: 'home', query: { sinPermiso: 'listados' } }
    }
  } else if (to.name === 'listados-stock') {
    const agrupar = String(to.params.agruparPor ?? '').trim()
    if (agrupar) {
      if (!puede(stockListadoModuloPermiso(agrupar), 'ver')) {
        return { path: '/listados/stock', query: { sinPermiso: stockListadoModuloPermiso(agrupar) } }
      }
    } else if (!puedeAccederHubStock(puede)) {
      return { name: 'home', query: { sinPermiso: 'listados-stock' } }
    }
  } else if (to.name === 'listados-abc-ventas') {
    const dimension = String(to.params.dimension ?? '').trim()
    if (dimension) {
      if (!puede(abcVentasModuloPermiso(dimension), 'ver')) {
        return {
          path: '/listados/abc-ventas',
          query: { sinPermiso: abcVentasModuloPermiso(dimension) },
        }
      }
    } else if (!puedeAccederHubAbc(puede)) {
      return { name: 'home', query: { sinPermiso: 'ventas-abc' } }
    }
  } else if (to.name === 'listados-abc-compras') {
    const dimension = String(to.params.dimension ?? '').trim()
    if (dimension) {
      if (!puede(abcComprasModuloPermiso(dimension), 'ver')) {
        return {
          path: '/listados/abc-compras',
          query: { sinPermiso: abcComprasModuloPermiso(dimension) },
        }
      }
    } else if (!puedeAccederHubAbcCompras(puede)) {
      return { name: 'home', query: { sinPermiso: 'compras-abc' } }
    }
  } else {
    const modulo = to.meta.modulo as string | undefined
    const accion = (to.meta.accion as 'ver' | 'crear' | 'editar' | 'eliminar' | undefined) ?? 'ver'
    if (modulo && !puede(modulo, accion)) {
      return { name: 'home', query: { sinPermiso: modulo } }
    }
  }

  return true
})

/** Ruta anterior a la navegación actual (p. ej. reactivación KeepAlive). */
export const routeNavigationFrom = ref<string | undefined>(undefined)

/** Tras guardar cabecera en alta: foco en primera línea al abrir la ficha. */
export const albaranCompraFocusLineas = ref<{ empresa: string; albaran: number } | null>(null)

router.afterEach((to, from) => {
  routeNavigationFrom.value = from.fullPath
})

export default router
