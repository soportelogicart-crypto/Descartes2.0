import type { CapituloManual } from './types'

export const capituloPrimerosPasos: CapituloManual = {
  id: 'primeros-pasos',
  numero: '1',
  titulo: 'Primeros pasos',
  descripcion:
    'Instalación inicial, inicio de sesión, pantalla principal, barra superior, pestañas, ayuda contextual (F1), novedades y modo sin conexión.',
  guias: [
    {
      id: 'primeros-pasos-instalacion',
      titulo: 'Instalación inicial y conexión a la base de datos',
      resumen:
        'Cómo vincular el equipo a una empresa y configurar la conexión con la base de datos SQL Server o MySQL al arrancar por primera vez.',
      rutas: ['/instalacion', '/configuracion/base-datos'],
      etiquetas: [
        'instalacion',
        'base de datos',
        'sql server',
        'mysql',
        'conexion',
        'empresa',
        'clave',
        'vincular pc',
        'servidor',
      ],
      pasos: [
        {
          titulo: 'Vincular este PC a una empresa',
          detalle:
            'En el bloque «Este PC», introduce el «Identificador de este PC» (identificador de la empresa) y la «Clave» facilitada al crear la instalación, y pulsa «Guardar en este PC». Cambiar este vínculo solo afecta a ese equipo.',
        },
        {
          titulo: 'Elegir el motor y el tipo de conexión',
          detalle:
            'En «Motor de la base» selecciona «SQL Server» o «MySQL». Si eliges SQL Server, indica en «Tipo de conexión» si es «Servidor local / red» o «Base de datos en la nube».',
        },
        {
          titulo: 'Rellenar los datos del servidor',
          detalle:
            'Completa el servidor o URL (por ejemplo, localhost, .\\SQLEXPRESS o la dirección de red), el «Nombre de la base de datos», el usuario y la contraseña. En SQL Server puedes marcar «Confiar en certificado del servidor».',
        },
        {
          titulo: 'Comprobar la conexión',
          detalle:
            'Pulsa «Comprobar» para verificar que la API conecta correctamente con el servidor. Si la prueba tiene éxito, se muestra el bloque «Detalle de conexión» con el servidor y la base de datos detectados.',
        },
        {
          titulo: 'Conectar y preparar las tablas',
          detalle:
            'Pulsa «Conectar y preparar» para actualizar las tablas necesarias y preparar el acceso administrador. Al terminar, verás las credenciales iniciales (por defecto ADM / admin123) y el botón «Ir al login».',
        },
        {
          titulo: 'Crear una segunda instalación (opcional)',
          detalle:
            'Si necesitas una segunda base de datos en el mismo servidor API, indica un identificador en el bloque «Nueva instalación» y pulsa «Crear instalación» para generar su clave y vincular el equipo.',
        },
      ],
      ejemplos: [
        {
          titulo: 'Primer arranque en un equipo de tienda',
          escenario:
            'Abres Descartes 2.0 en un PC nuevo que aún no está vinculado a ninguna empresa ni tiene conexión configurada.',
          resultado:
            'El programa te lleva automáticamente a la pantalla de instalación. Introduces el identificador de empresa, los datos de SQL Server, pulsas «Conectar y preparar» y, al finalizar, accedes al login con el botón «Ir al login».',
        },
      ],
      consejos: [
        'Si «Este PC» está vacío, pulsar «Comprobar» o «Conectar y preparar» modifica la base de producción común de los equipos sin identificador.',
        'Si ya hay una conexión válida y no cambias servidor, base de datos ni usuario, puedes dejar la contraseña vacía para mantener la guardada en el servidor.',
        'Si aparece el aviso de que faltan cambios de tablas, pulsa «Conectar y preparar» antes de intentar entrar.',
      ],
    },
    {
      id: 'primeros-pasos-login',
      titulo: 'Inicio de sesión y configuración del equipo',
      resumen:
        'Cómo acceder con tu usuario y contraseña y asignar la empresa y el puesto de trabajo la primera vez que entras desde un equipo.',
      rutas: ['/login'],
      etiquetas: [
        'login',
        'entrar',
        'usuario',
        'contrasena',
        'clave',
        'empresa',
        'puesto',
        'equipo',
        'sesion',
      ],
      pasos: [
        {
          titulo: 'Indicar la empresa (solo en navegador web)',
          detalle:
            'Si accedes desde el navegador web, escribe en el campo «Empresa» el identificador que te ha dado tu proveedor. En la aplicación de escritorio (Electron) este campo no aparece porque el equipo ya está vinculado.',
        },
        {
          titulo: 'Introducir usuario y contraseña',
          detalle:
            'Escribe tu «Usuario» y tu «Contraseña» y pulsa «Entrar». En la aplicación de escritorio, el programa propone automáticamente el último usuario con el que entraste en esa instalación.',
        },
        {
          titulo: 'Configurar el equipo la primera vez',
          detalle:
            'Si el equipo aún no tiene puesto asignado, al entrar se abre la ventana «Configuración de este equipo». En navegador, escribe un «Identificador de este equipo» fijo (por ejemplo, CAIXA21); en escritorio se detecta automáticamente el nombre del PC.',
        },
        {
          titulo: 'Seleccionar Empresa y Puesto',
          detalle:
            'Elige la «Empresa» (tienda) y el «Puesto» en los desplegables y pulsa «Guardar». Si en navegador ya existía ese identificador en el servidor, al salir del campo se recupera su configuración automáticamente.',
        },
      ],
      ejemplos: [
        {
          titulo: 'Cambiar de empresa en el navegador web',
          escenario:
            'Has trabajado en la empresa A desde el navegador y necesitas entrar ahora en la empresa B.',
          resultado:
            'En la pantalla de acceso escribes el identificador de la empresa B y tus credenciales; el programa cierra antes la sesión de la empresa A y abre la nueva sesión.',
        },
      ],
      consejos: [
        'En la aplicación de escritorio, la configuración del puesto se guarda en el disco del PC y no se pierde aunque se limpie la caché.',
        'En el navegador web, si borras los datos del navegador, vuelve a escribir el mismo «Identificador de este equipo» para recuperar la empresa y el puesto guardados en el servidor.',
      ],
    },
    {
      id: 'primeros-pasos-entorno',
      titulo: 'Pantalla principal, barra superior y menú lateral',
      resumen:
        'Cómo orientarte en la pantalla de inicio, usar el menú lateral y aprovechar los controles de la barra superior.',
      rutas: ['/'],
      etiquetas: [
        'inicio',
        'pantalla principal',
        'menu lateral',
        'barra superior',
        'carpeta compartida',
        'administrador',
        'salir',
        'configuracion',
        'menu abreviado',
      ],
      pasos: [
        {
          titulo: 'Revisar la barra superior',
          detalle:
            'En la parte izquierda verás el título de la pantalla actual. En la parte derecha aparecen la tienda activa (o selector de tienda), el icono de «Carpeta compartida» si está configurada, el nombre de la base de datos, el botón «? Ayuda» y tu nombre de usuario junto con tu rol (por ejemplo, Administrador).',
        },
        {
          titulo: 'Abrir módulos desde el menú lateral',
          detalle:
            'Usa el menú de la izquierda para desplegar las secciones disponibles según tus permisos: Mantenimiento, Compras, Etiquetas, Ventas, Facturación, Inventario, Listados, Novedades, TPV, Restaurante (si está activo) y Utilidades. Al pasar el ratón por las opciones se muestran ayudas flotantes si las tienes activadas.',
        },
        {
          titulo: 'Usar Carpeta compartida desde la barra superior',
          detalle:
            'Si la empresa tiene configurada una carpeta compartida, pulsa el icono amarillo de carpeta en la barra superior para abrir el explorador de archivos en una ventana emergente. Pulsa la «×» o la tecla Escape para cerrarla.',
        },
        {
          titulo: 'Acceder a Configuración y cerrar sesión',
          detalle:
            'En la parte inferior del menú lateral tienes los botones «Configuración» y «Salir». Pulsar «Salir» cierra tu sesión, limpia las pestañas abiertas y vuelve a la pantalla de inicio de sesión.',
        },
        {
          titulo: 'Menú abreviado y modo pantalla completa en TPV',
          detalle:
            'Si la tienda tiene activado el «Menú abreviado», el menú lateral se recoge en una franja de iconos y puedes desplegarlo con el botón «☰». En TPV o Restaurante, si el puesto tiene «Ocultar menú en el TPV», el menú lateral se oculta y la barra superior muestra los botones «☰ Menú» (para volver al inicio) y «Salir».',
        },
      ],
      ejemplos: [
        {
          titulo: 'Comprobar si un usuario tiene permiso para un módulo',
          escenario:
            'Un cajero intenta abrir un listado o sección para la que su rol no tiene permiso.',
          resultado:
            'Las opciones sin permiso aparecen desactivadas en el menú lateral. Si intenta acceder directamente por enlace, vuelve a la pantalla de inicio con un aviso en rojo y el botón «Entendido».',
        },
      ],
      consejos: [
        'Si una sección del menú aparece atenuada y no se puede pulsar, significa que tu rol no tiene permiso de visualización para ese módulo.',
        'La opción de SII dentro de Facturación solo aparece si la tienda activa tiene marcado «Declara SII» en su ficha.',
      ],
    },
    {
      id: 'primeros-pasos-pestanas',
      titulo: 'Navegación con pestañas y cambio de tienda',
      resumen:
        'Cómo alternar entre varias pantallas abiertas con la barra de pestañas y cambiar de tienda activa cuando trabajas en multi-tienda.',
      rutas: ['/'],
      etiquetas: [
        'pestanas',
        'tabs',
        'cambiar tienda',
        'multi-tienda',
        'selector tienda',
        'cerrar pestana',
        'puesto',
      ],
      pasos: [
        {
          titulo: 'Abrir y alternar pestañas',
          detalle:
            'Cada pantalla que abres desde el menú se añade automáticamente a la barra de pestañas situada bajo la cabecera, hasta un máximo de 8 pestañas abiertas a la vez. Pulsa cualquier pestaña para volver a ella sin perder el estado de la consulta.',
        },
        {
          titulo: 'Agrupación de listados y fichas',
          detalle:
            'Los módulos de Ventas, Compras (albaranes, pedidos, facturas, pendientes de stock), Artículos, Clientes y Listado de stock reutilizan una única pestaña para su listado y sus fichas, evitando llenar la barra con pestañas repetidas.',
        },
        {
          titulo: 'Cerrar pestañas de forma segura',
          detalle:
            'Solo la pestaña activa muestra la aspa «×» para cerrarla, lo que evita cierres accidentales en pantallas táctiles. En puestos con ratón, hacer doble clic sobre una pestaña cierra todas las demás.',
        },
        {
          titulo: 'Cambiar de tienda desde la barra superior',
          detalle:
            'Si tu puesto tiene más de una tienda asignada, en la barra superior verás un desplegable con el nombre de las tiendas. Selecciona otra tienda para cambiar el contexto de trabajo y actualizar las pantallas a esa tienda.',
        },
      ],
      ejemplos: [
        {
          titulo: 'Consultar otra tienda sin cerrar sesión',
          escenario:
            'Un encargado está revisando ventas en la Tienda 01 y quiere consultar la situación de la Tienda 02.',
          resultado:
            'Selecciona la Tienda 02 en el desplegable de la barra superior y las vistas se actualizan automáticamente para mostrar los datos de la Tienda 02.',
        },
      ],
      consejos: [
        'Cuando ya hay 8 pestañas abiertas y abres una novena, el programa cierra automáticamente la pestaña más antigua que no sea la activa.',
        'Si solo tienes una tienda asignada al puesto, la barra superior muestra el nombre de la tienda como texto fijo en lugar de un desplegable.',
      ],
    },
    {
      id: 'primeros-pasos-ayuda-novedades',
      titulo: 'Manual de ayuda (F1) y Novedades',
      resumen:
        'Cómo abrir la ayuda contextual desde cualquier pantalla, buscar guías o imprimir el manual en PDF, y consultar las últimas novedades del programa.',
      rutas: ['/ayuda', '/novedades'],
      etiquetas: [
        'ayuda',
        'manual',
        'f1',
        'buscar ayuda',
        'imprimir pdf',
        'novedades',
        'cambios',
        'actualizaciones',
      ],
      pasos: [
        {
          titulo: 'Abrir la ayuda contextual con F1 o el botón Ayuda',
          detalle:
            'Desde cualquier pantalla, pulsa la tecla F1 o el botón «? Ayuda» de la barra superior. El manual se abre directamente en la guía relacionada con la pantalla en la que estabas trabajando.',
        },
        {
          titulo: 'Buscar en el manual y navegar por capítulos',
          detalle:
            'Escribe palabras clave en el buscador superior (por ejemplo: factura, sincronizar, NIF, stock, ticket) o recorre el índice de capítulos de la izquierda. Si cambias de guía, puedes volver a la de tu pantalla con el botón «Ir a ayuda de tu pantalla».',
        },
        {
          titulo: 'Ir a la pantalla o imprimir en PDF',
          detalle:
            'Usa el botón «Abrir pantalla →» en la parte superior de una guía para ir directamente al módulo explicado. Si quieres guardar o imprimir la documentación, pulsa «Imprimir / PDF (esta guía)» o «Imprimir / PDF (manual completo)».',
        },
        {
          titulo: 'Consultar las novedades del programa',
          detalle:
            'En el menú lateral, pulsa «Novedades» para ver el historial de mejoras y cambios recientes ordenados del más nuevo al más antiguo.',
        },
      ],
      ejemplos: [
        {
          titulo: 'Resolver una duda rápida sin salir del módulo',
          escenario:
            'Estás en una pantalla de facturación y quieres revisar los pasos antes de lanzar un proceso.',
          resultado:
            'Pulsas F1, se abre el manual en una nueva pestaña con la guía de esa pantalla y, al terminar de leerla, vuelves a tu pestaña anterior sin perder los datos introducidos.',
        },
      ],
      consejos: [
        'Si una guía incluye capturas de pantalla, puedes pulsar sobre la imagen para ampliarla.',
        'La sección «Novedades» se muestra en el idioma configurado en tu sesión (español, catalán o inglés).',
      ],
    },
    {
      id: 'primeros-pasos-sin-conexion',
      titulo: 'Trabajo sin conexión y ventas pendientes',
      resumen:
        'Cómo avisa la aplicación de escritorio cuando se pierde internet, qué operaciones siguen disponibles en modo local y cómo revisar las ventas pendientes de enviar.',
      rutas: ['/'],
      etiquetas: [
        'sin conexion',
        'offline',
        'modo local',
        'ventas pendientes',
        'sincronizar',
        'reintentar',
        'exportar',
        'electron',
      ],
      pasos: [
        {
          titulo: 'Identificar el estado de conexión en la banda superior',
          detalle:
            'En la aplicación de escritorio (Electron), si hay un problema de red aparece una banda en la parte superior de la ventana: roja («SIN CONEXIÓN — Trabajando en modo local»), amarilla («Conexión inestable con el servidor»), azul mientras se envían ventas al recuperar internet o naranja si hay ventas pendientes con error o que requieren iniciar sesión.',
        },
        {
          titulo: 'Leer el aviso de corte de conexión',
          detalle:
            'Al perderse la conexión se muestra una ventana indicando qué funciona en modo local: venta en el TPV cobrando en efectivo, cierre como albarán para clientes de crédito (con número provisional hasta enviarse) y consulta de artículos y clientes en solo lectura. Pulsa «Entendido» o «Ir al TPV».',
        },
        {
          titulo: 'Revisar la cola de ventas pendientes',
          detalle:
            'Cuando haya ventas pendientes o con error, pulsa el botón «Ventas pendientes» en la banda superior para abrir la ventana «Ventas pendientes de enviar» con el número provisional, fecha, importe y estado de cada operación.',
        },
        {
          titulo: 'Reintentar o exportar ventas pendientes',
          detalle:
            'Al volver la conexión, las ventas se envían solas y se muestra un aviso con los tickets asignados. Si alguna falla, usa «Reintentar» en su fila, «Reintentar todas» o «Exportar» para guardar una copia de respaldo.',
        },
      ],
      ejemplos: [
        {
          titulo: 'Corte de internet en hora punta en el TPV',
          escenario:
            'Se cae la línea de internet de la tienda mientras cobras en caja desde la aplicación de escritorio.',
          resultado:
            'Aparece la banda roja y el aviso de modo local. Sigues cobrando en efectivo con numeración provisional; al volver internet, la banda pasa a azul, envía los tickets automáticamente y te confirma el rango de números oficiales asignados.',
        },
      ],
      consejos: [
        'En modo local no están disponibles el cobro con tarjeta del propio equipo, vales, fidelización, tickets en espera ni el resto de menús de gestión.',
        'Si la tienda utiliza TicketBAI, el aviso te indicará que no se puede vender sin conexión.',
        'Si aparece el aviso de que el reloj del equipo no coincide con el del servidor, revisa la fecha y hora de Windows para evitar incidencias al sincronizar.',
      ],
    },
  ],
}
