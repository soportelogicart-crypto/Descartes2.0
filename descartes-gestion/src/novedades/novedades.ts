/**
 * Único sitio del listado de novedades.
 * Solo opciones nuevas o mejoras que nota quien usa el programa.
 * Para ampliarlo, añade una entrada aquí (fecha ISO y texto en ca, es y en).
 */
export type IdiomaNovedad = 'ca' | 'es' | 'en'

export type Novedad = {
  fecha: string
  titulo: Record<IdiomaNovedad, string>
  texto: Record<IdiomaNovedad, string>
}

export const novedades: Novedad[] = [
  {
    fecha: '2026-12-16',
    titulo: {
      ca: 'Nou apartat Estocs: moviments, mínims, òptims i recàrrega automàtica',
      es: 'Nuevo apartado Stocks: movimientos, mínimos, óptimos y recarga automática',
      en: 'New Stocks section: movements, minimums, optimums and automatic restocking',
    },
    texto: {
      ca: 'S\'incorpora el mòdul d\'Estocs per registrar moviments multiproducte valorats a preu de cost (amb possibilitat d\'origen o destí a magatzem exterior), consultar l\'històric i actualitzar les existències. També permet configurar l\'estoc mínim i òptim per magatzem, generar automàticament un moviment de recàrrega fins a l\'òptim i rebre avisos d\'articles sota mínims en entrar al programa o en fer una venda.',
      es: 'Se incorpora el módulo de Stocks para registrar movimientos multiproducto valorados a precio de coste (con posibilidad de origen o destino en almacén exterior), consultar el histórico y actualizar las existencias. También permite configurar el stock mínimo y óptimo por almacén, generar automáticamente un movimiento de recarga hasta el óptimo y recibir avisos de artículos bajo mínimos al entrar al programa o al realizar una venta.',
      en: 'Adds the Stocks module to record multi-product movements valued at cost price (including external warehouse origin or destination), browse history and update stock levels. You can also configure minimum and optimum stock per warehouse, automatically generate a restocking movement up to the optimum, and receive low-stock alerts on sign-in or after a sale.',
    },
  },
  {
    fecha: '2026-12-16',
    titulo: {
      ca: 'Entrada ràpida d\'inventari des de terminal o mòbil',
      es: 'Entrada rápida de inventario desde terminal o móvil',
      en: 'Quick inventory entry from terminal or mobile',
    },
    texto: {
      ca: 'Nova utilitat a Inventari pensada per introduir el recompte directament des del terminal o el mòbil. Mostra l\'estoc actual i les unitats entrades, permet filtrar entre Pendents i Tots (els articles inventariats desapareixen de Pendents) i, en acabar, actualitzar l\'estoc generant el moviment de regularització.',
      es: 'Nueva utilidad en Inventario pensada para introducir el recuento directamente desde el terminal o el móvil. Muestra el stock actual y las unidades entradas, permite filtrar entre Pendientes y Todos (los artículos inventariados desaparecen de Pendientes) y, al terminar, actualizar el stock generando el movimiento de regularización.',
      en: 'New utility in Inventory designed to enter stock counts directly from a terminal or mobile device. It shows current stock and counted quantities, lets you filter between Pending and All (counted items disappear from Pending), and updates stock at the end by generating the regularization movement.',
    },
  },
  {
    fecha: '2026-12-16',
    titulo: {
      ca: 'Millores al TPV, restaurant i navegació per pestanyes',
      es: 'Mejoras en TPV, restaurante y navegación por pestañas',
      en: 'Improvements to POS, restaurant and tab navigation',
    },
    texto: {
      ca: 'La pantalla de creació de nou client inclou ara el botó Teclat per escriure en pantalles tàctils. La finestra de cobrament amb dues formes de pagament s\'amplia per veure tots els pagaments parcials sense desplaçar-se. A més, tornar a prémer una opció del menú que ja té pestanya oberta activa directament aquella pestanya (amb una única pestanya per als comptes de taula).',
      es: 'La pantalla de creación de nuevo cliente incluye ahora el botón Teclado para escribir en pantallas táctiles. La ventana de cobro con dos formas de pago se amplía para ver todos los pagos parciales sin desplazarse. Además, volver a pulsar una opción del menú que ya tiene pestaña abierta activa directamente esa pestaña (con una única pestaña para las cuentas de mesa).',
      en: 'The new customer screen now includes the Keyboard button for touchscreens. The split-payment checkout window expands so all partial payments are visible without scrolling. In addition, clicking a menu option that is already open switches directly to its existing tab (with a single tab for table bills).',
    },
  },
  {
    fecha: '2026-11-19',
    titulo: {
      ca: 'Comissionistes a les comandes',
      es: 'Comisionistas en pedidos',
      en: 'Agents on orders',
    },
    texto: {
      ca: 'A la capçalera de la comanda hi ha una pestanya Comissions (no totes les comandes en porten). S\'hi pot indicar un proveïdor amb import i fins a dos treballadors amb percentatge; l\'import del treballador es calcula al costat de les seves dades. Hi ha llistats de comissions de proveïdor i de treballadors.',
      es: 'En la cabecera del pedido hay una pestaña Comisiones (no todos los pedidos la llevan). Se puede indicar un proveedor con importe y hasta dos trabajadores con porcentaje; el importe del trabajador se calcula al lado de sus datos. Hay listados de comisiones de proveedor y de trabajadores.',
      en: 'The order header has a Commissions tab (not every order has one). You can enter a supplier with an amount and up to two employees with a percentage; the employee amount is calculated next to their details. There are listings for supplier commissions and for employee commissions.',
    },
  },
  {
    fecha: '2026-11-19',
    titulo: {
      ca: 'Línies al manteniment de comandes i albarans',
      es: 'Líneas en el mantenimiento de pedidos y albaranes',
      en: 'Lines when maintaining orders and delivery notes',
    },
    texto: {
      ca: 'Es poden afegir i modificar línies, entrar línies NO i, a les comandes, ordenar per zona. Als albarans també s\'insereixen i es mouen línies i es marquen línies NO.',
      es: 'Se pueden añadir y modificar líneas, entrar líneas NO y, en pedidos, ordenar por zona. En albaranes también se insertan y se mueven líneas y se marcan líneas NO.',
      en: 'You can add and edit lines, enter NO lines and, on orders, sort by zone. On delivery notes you can also insert and move lines, and mark lines as NO.',
    },
  },
]
