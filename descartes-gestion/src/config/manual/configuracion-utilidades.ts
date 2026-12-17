import type { CapituloManual } from './types'

export const capituloConfiguracionUtilidades: CapituloManual = {
  id: 'configuracion-utilidades',
  numero: '8',
  titulo: 'Configuración, Utilidades e Incidencias',
  descripcion:
    'Preferencias, plantillas de documentos, conexión a base de datos, datáfono, carpeta compartida, fidelización, correo SMTP, importación/exportación Excel, Factusol y resolución de incidencias frecuentes.',
  guias: [
    {
      id: 'configuracion-y-utilidades',
      titulo: 'Panel de configuración, idioma y color',
      resumen:
        'Accede a todas las pantallas de configuración del sistema y personaliza el idioma, el color de la barra de menú y las ayudas de tu usuario.',
      rutas: ['/configuracion', '/configuracion/preferencias'],
      etiquetas: [
        'configuracion',
        'preferencias',
        'idioma',
        'color',
        'tema',
        'barra de menu',
        'ayudas del menu',
        'catalan',
        'castellano',
        'ingles',
      ],
      pasos: [
        {
          titulo: 'Abre el panel de Configuración',
          detalle:
            'Entra en Configuración para ver las tarjetas disponibles: Idioma y color, Albaranes y facturas, Tickets, Etiquetas, Base de datos, Datáfono integrado, Carpeta compartida, Correo, Importación de datos y Fidelización. Las tarjetas marcadas como Próximamente (Impresoras y periféricos, Equipo / puesto) todavía no están activas.',
        },
        {
          titulo: 'Entra en Idioma y color',
          detalle:
            'Pulsa en la tarjeta Idioma y color para abrir tus preferencias personales. Los cambios se guardan en tu usuario y se aplican al momento.',
        },
        {
          titulo: 'Selecciona el idioma de la interfaz',
          detalle:
            'En el bloque Idioma pulsa sobre Català, Castellano o English para cambiar los textos de la aplicación.',
        },
        {
          titulo: 'Elige el color de la barra de menú',
          detalle:
            'En Color de la barra de menú selecciona uno de los temas disponibles: Azul, Verde, Granate, Violeta, Ámbar o Grafito.',
        },
        {
          titulo: 'Activa o desactiva las ayudas del menú',
          detalle:
            'Marca o desmarca la casilla Ayudas del menú según quieras ver o ocultar las descripciones breves al pasar el ratón por las opciones del menú.',
        },
      ],
      ejemplos: [
        {
          titulo: 'Diferenciar visualmente dos usuarios o puestos',
          escenario:
            'Un encargado quiere distinguir rápidamente su sesión de gestión de la del cajero habitual.',
          resultado:
            'Entra en Configuración -> Idioma y color, selecciona el color Granate y su sesión cambia de inmediato sin afectar al resto de usuarios.',
        },
      ],
      consejos: [
        'Las preferencias de idioma, color y ayudas del menú se guardan por usuario, no por equipo.',
        'Desde cualquier subpantalla de configuración puedes volver al panel principal pulsando «← Configuración».',
      ],
    },
    {
      id: 'configuracion-plantillas-documentos',
      titulo: 'Plantillas de albaranes, facturas, tickets y etiquetas',
      resumen:
        'Diseña, duplica, activa, importa y exporta las plantillas de documentos A4, tickets térmicos de 80 mm y etiquetas de artículo o encargo por empresa.',
      rutas: [
        '/configuracion/documentos',
        '/configuracion/albaranes',
        '/configuracion/tickets',
        '/configuracion/etiquetas',
      ],
      etiquetas: [
        'plantillas',
        'documentos',
        'albaranes',
        'facturas',
        'tickets',
        'etiquetas',
        'etiqueta encargo',
        'disenador',
        'esqueleto base',
        'imprimir ticket',
        'json',
      ],
      pasos: [
        {
          titulo: 'Elige el ámbito de plantillas',
          detalle:
            'Desde Configuración abre Albaranes y facturas (formatos A4: Albarán, Factura contado, Factura crédito, Rectificativa, Presupuesto, Pedido de compras, Albarán de compras, Pedido de cliente y Recibo), Tickets (Ticket 80 mm) o Etiquetas (Etiqueta de artículo y Etiqueta de encargo (sobre)).',
        },
        {
          titulo: 'Selecciona o crea una plantilla',
          detalle:
            'En la lista izquierda selecciona una plantilla existente o pulsa «＋ Nueva plantilla» (o «Nueva» arriba). Al crear elige el Tipo, el Diseño base si hay varios disponibles y, en etiquetas, el Tamaño en milímetros. También puedes duplicar la actual con «Guardar como…» sin sobrescribir la original.',
        },
        {
          titulo: 'Edita el diseño y comprueba la vista previa',
          detalle:
            'Modifica Nombre y Descripción y usa las pestañas Diseño, Vista previa y JSON para ajustar bloques y comprobar el resultado. Cuando haya modificaciones pendientes verás el aviso «Cambios sin guardar».',
        },
        {
          titulo: 'Guarda y activa la plantilla',
          detalle:
            'Pulsa «Guardar» para actualizar la plantilla en el servidor de la empresa actual y «Activar» para marcarla como diseño predeterminado de su tipo. Con «Eliminar» borras la plantilla seleccionada previa confirmación.',
        },
        {
          titulo: 'Prueba la impresión en tickets de 80 mm',
          detalle:
            'En Configuración -> Tickets, selecciona una impresora Windows en el desplegable Impresora y pulsa «Probar ticket» para enviar una impresión de prueba a la térmica desde Descartes Electron.',
        },
        {
          titulo: 'Importa, exporta o restaura el esqueleto base',
          detalle:
            'Usa «Exportar» para descargar la plantilla actual en JSON y «Importar» para cargar un fichero JSON en la empresa del puesto (si el paquete trae una sola plantilla puedes marcar «Activar tras importar»). Si aparece un aviso de diseño base más reciente, pulsa «Esqueleto base» y luego «Guardar» para adoptarlo.',
        },
      ],
      ejemplos: [
        {
          titulo: 'Crear una nueva etiqueta de artículo de 50x30 mm',
          escenario:
            'Necesitas un formato de etiqueta distinto para una campaña sin perder el diseño actual.',
          resultado:
            'Entras en Configuración -> Etiquetas, pulsas «Nueva», eliges Tipo «Etiqueta de artículo», Tamaño «50×30», pones un nombre y pulsas «Crear». Ajustas los bloques en Diseño, guardas y pulsas «Activar» si quieres dejarla por defecto para la empresa.',
        },
      ],
      consejos: [
        'Las plantillas se guardan por empresa; es imprescindible tener configurada la empresa del puesto.',
        'Pulsar «Esqueleto base» y guardar sustituye los ajustes personalizados hechos sobre esa plantilla por el diseño estándar.',
        'En etiquetas, «Activar» marca la plantilla predeterminada de la empresa; puedes asignar una específica por puesto en Puestos -> Generales II -> Etiquetas artículo o Puestos -> Impresoras -> Etiquetas encargo.',
        'Para probar un ticket térmico necesitas ejecutar Descartes Electron y elegir una impresora real de Windows.',
      ],
    },
    {
      id: 'configuracion-base-datos',
      titulo: 'Conexión a la base de datos e instalaciones',
      resumen:
        'Vincula el PC a una instalación o empresa concreta, configura la conexión SQL Server o MySQL y actualiza la estructura de tablas cuando sea necesario.',
      rutas: ['/configuracion/base-datos'],
      etiquetas: [
        'base de datos',
        'conexion',
        'instalacion',
        'sql server',
        'mysql',
        'servidor',
        'identificador',
        'clave',
        'esquema',
        'tablas',
      ],
      pasos: [
        {
          titulo: 'Vincula este PC a su instalación',
          detalle:
            'En el bloque Este PC escribe el Identificador de este PC y la Clave de la empresa, y pulsa «Guardar en este PC». Cambiar este vínculo solo afecta al ordenador actual.',
        },
        {
          titulo: 'Configura el motor y el servidor',
          detalle:
            'Selecciona el Motor de la base (SQL Server o MySQL). Si eliges SQL Server, indica también el Tipo de conexión (Servidor local / red o Base de datos en la nube) y si deseas marcar «Confiar en certificado del servidor».',
        },
        {
          titulo: 'Introduce credenciales de la base de datos',
          detalle:
            'Rellena el servidor o URL, el Nombre de la base de datos, el usuario y la contraseña. Si la conexión ya funcionaba con los mismos datos, puedes dejar la contraseña vacía para mantener la guardada en el servidor (en XAMPP con MySQL, root suele ir sin contraseña).',
        },
        {
          titulo: 'Comprueba la conexión y prepara las tablas',
          detalle:
            'Pulsa «Comprobar» para verificar el acceso y revisar «Detalle de conexión». Si falta actualizar la estructura de tablas o es la primera instalación, pulsa «Conectar y preparar»; al terminar en una instalación nueva se mostrarán las credenciales iniciales y el botón «Ir al login».',
        },
        {
          titulo: 'Crea una instalación adicional si la necesitas',
          detalle:
            'Para dar de alta una segunda base en el mismo servidor API, escribe un Identificador en el bloque Nueva instalación, rellena los datos de conexión del formulario y pulsa «Crear instalación».',
        },
      ],
      ejemplos: [
        {
          titulo: 'Actualizar tablas tras una actualización del programa',
          escenario:
            'Al abrir Configuración -> Base de datos aparece el aviso «Faltan cambios de tablas. Pulse «Conectar y preparar».».',
          resultado:
            'Revisa que el servidor y la base de datos sean los correctos y pulsa «Conectar y preparar». El sistema aplica los cambios de esquema pendientes y confirma que la base de datos está preparada.',
        },
      ],
      consejos: [
        'Si «Este PC» no tiene identificador asignado, los botones «Comprobar» y «Conectar y preparar» modifican la configuración general usada por los equipos sin identificador.',
        'Al guardar un nuevo vínculo en «Este PC» se cierra la sesión actual y se recarga la aplicación para entrar en la empresa elegida.',
      ],
    },
    {
      id: 'configuracion-datafono',
      titulo: 'Datáfono integrado',
      resumen:
        'Configura el cobro integrado con datáfono Sermepa/Redsys TPV-PC o mediante DLL de comunicación en el equipo actual de Descartes Electron.',
      rutas: ['/configuracion/datafono'],
      etiquetas: [
        'datafono',
        'tef',
        'redsys',
        'sermepa',
        'tpv-pc',
        'pinpad',
        'tarjeta',
        'dll',
        'puerto',
        'modo demo',
      ],
      pasos: [
        {
          titulo: 'Activa el datáfono y define el modo de trabajo',
          detalle:
            'Abre Configuración -> Datáfono integrado en Descartes Electron. Marca «Activar cobro mediante datáfono integrado» y, si vas a hacer pruebas sin cargo real, marca «Modo demo (TefDemo): no realiza el cargo real».',
        },
        {
          titulo: 'Configura los parámetros de Comunicación',
          detalle:
            'Selecciona el Tipo de comunicación (TefCentro): 0 · BS, 1 · 4B, 2 · BS EMV, 3 · DRS, 4 · Clear One o 6 · Sermepa / Redsys TPV-PC. El campo Conector se rellena automáticamente. Completa Versión (TefVersion), Terminal TPV-PC (TefTerminal) y Tiempo máximo de respuesta (30, 60, 120 o 180 segundos).',
        },
        {
          titulo: 'Introduce credenciales de Redsys o la ruta de la DLL',
          detalle:
            'Si usas Sermepa / Redsys TPV-PC, rellena Número de comercio (TefComercio) y Clave del TPV (TefClave). Si usas otro centro, indica la Ruta de la DLL de comunicación.',
        },
        {
          titulo: 'Rellena los datos del Pinpad físico',
          detalle:
            'Indica Proveedor, Marca, Modelo y Puerto (TefPuerto), con el formato serie o USB correspondiente al terminal.',
        },
        {
          titulo: 'Comprueba la conexión y guarda',
          detalle:
            'Pulsa «Comprobar conexión» para verificar que el datáfono responde correctamente y después pulsa «Guardar» para almacenar la configuración en este equipo.',
        },
      ],
      ejemplos: [
        {
          titulo: 'Probar un terminal Redsys antes de pasar a cobros reales',
          escenario:
            'Has instalado un pinpad USB en caja y quieres verificar la comunicación sin cobrar a una tarjeta real.',
          resultado:
            'Activas el datáfono, marcas «Modo demo (TefDemo)», introduces TefComercio, TefClave, TefTerminal y TefPuerto, pulsas «Comprobar conexión» y guardas. Cuando todo responda bien, desmarcas el modo demo y vuelves a guardar.',
        },
      ],
      consejos: [
        'Esta pantalla solo funciona en Descartes Electron; los datos se guardan en el JSON local del puesto, por lo que debes configurarlos en cada PC con datáfono.',
        'Por seguridad, la Clave del TPV no se vuelve a mostrar al recargar la pantalla: déjala vacía si no quieres modificarla.',
        'Las direcciones de producción y pruebas de Redsys son internas y cambian automáticamente al activar o desactivar el modo demo.',
      ],
    },
    {
      id: 'configuracion-carpeta-compartida',
      titulo: 'Carpeta compartida en red local',
      resumen:
        'Define una carpeta compartida en red para documentos e imágenes de toda la instalación y gestiona sus archivos desde el explorador integrado.',
      rutas: ['/configuracion/carpeta-compartida'],
      etiquetas: [
        'carpeta compartida',
        'red local',
        'unc',
        'documentos',
        'imagenes',
        'explorador',
        'archivos',
        'subir archivos',
      ],
      pasos: [
        {
          titulo: 'Prepara la carpeta compartida en Windows',
          detalle:
            'En el PC anfitrión, comparte una carpeta en Windows con permiso de escritura para los puestos de la red local.',
        },
        {
          titulo: 'Indica la ruta de red',
          detalle:
            'Abre Configuración -> Carpeta compartida desde Descartes Electron. En el PC anfitrión puedes pulsar «Elegir carpeta de este PC…»; en el resto de equipos escribe directamente la ruta de red UNC (por ejemplo, \\\\PC-CAJA\\Descartes).',
        },
        {
          titulo: 'Prueba el acceso antes de guardar',
          detalle:
            'Pulsa «Probar» para comprobar que el equipo tiene acceso de lectura y escritura. El botón «Guardar» solo se habilita cuando la ruta ha superado la prueba.',
        },
        {
          titulo: 'Guarda o retira la configuración',
          detalle:
            'Pulsa «Guardar» para aplicar la ruta a toda la instalación. Si más adelante quieres quitar la carpeta compartida, borra el texto de la ruta y pulsa «Guardar».',
        },
        {
          titulo: 'Gestiona archivos desde el Explorador',
          detalle:
            'Una vez guardada la ruta aparece el panel Explorador, donde puedes navegar por subcarpetas, pulsar «Subir archivos…», crear subcarpetas con «Crear carpeta», abrir documentos con «Abrir», borrar elementos con «Eliminar» y refrescar con «Actualizar».',
        },
      ],
      ejemplos: [
        {
          titulo: 'Compartir presupuestos e imágenes entre caja y oficina',
          escenario:
            'Quieres que tanto el PC de caja como el de administración accedan a la misma carpeta de documentos.',
          resultado:
            'En el PC anfitrión compartes la carpeta en Windows, la seleccionas con «Elegir carpeta de este PC…», pulsas «Probar» y luego «Guardar». Ambos equipos ven los mismos archivos en el Explorador.',
        },
      ],
      consejos: [
        'Esta pantalla solo funciona en Descartes Electron en el PC del puesto.',
        'No uses letras de unidad mapeadas como Z: porque solo existen en un equipo; utiliza siempre rutas de red UNC (\\\\EQUIPO\\Carpeta).',
        'El botón «Eliminar» solo borra una carpeta si está vacía; los archivos eliminados no se pueden recuperar.',
      ],
    },
    {
      id: 'configuracion-fidelizacion',
      titulo: 'Fidelización: programas, exclusiones y vales semestrales',
      resumen:
        'Elige el modelo de fidelización activo de la tienda, excluye tiendas o artículos concretos y gestiona el cálculo de puntos, club saldo o emisión de vales semestrales.',
      rutas: ['/configuracion/fidelizacion', '/mantenimiento/tipos-calculo-fidelizacion'],
      etiquetas: [
        'fidelizacion',
        'puntos',
        'vale semestral',
        'club saldo',
        'exclusiones',
        'promociones club',
        'emitir vales',
        'tipos de calculo',
      ],
      pasos: [
        {
          titulo: 'Selecciona el modelo activo para tu tienda',
          detalle:
            'En Configuración -> Fidelización marca el círculo en la columna Usar del programa que quieras aplicar en las ventas: Vale semestral, Puntos, saldo en euros o Club saldo.',
        },
        {
          titulo: 'Configura las tiendas que no suman puntos',
          detalle:
            'En la tabla de tiendas marca la casilla «No hace puntos» en aquellos locales que no deban acumular puntos ni entrar en el vale semestral. Esto no borra el modelo seleccionado.',
        },
        {
          titulo: 'Ajusta el modelo Puntos (1 / €)',
          detalle:
            'Si eliges Puntos, pulsa «Modificar» para editar el bloque Cálculo (% sobre la venta e Importe mínimo venta), el bloque Canje (Múltiplo de canje y Valor de cada punto (€)) y el árbol de Artículos excluidos. Revisa el bloque Resumen y pulsa «Guardar».',
        },
        {
          titulo: 'Configura y emite el Vale semestral',
          detalle:
            'Si eliges Vale semestral, pulsa «Modificar» para ajustar % del vale y Artículos excluidos y guarda. Para liquidar un periodo manualmente, revisa Empresa, Desde y Hasta, pulsa «Previsualizar» para comprobar el listado de clientes e importes y luego pulsa «Emitir vales» (marca «Forzar si este periodo ya se generó» solo si necesitas repetir un periodo ya liquidado).',
        },
        {
          titulo: 'Gestiona Club saldo, promociones e informe mensual',
          detalle:
            'Si usas Club saldo, pulsa «Modificar exclusiones» y «Guardar» para el árbol de artículos excluidos. En «Promociones caja» puedes dar de alta promociones (Nombre, %, Desde, Hasta y «Añadir / guardar») o borrarlas con «Eliminar», y en «Informe mensual» pulsa «Actualizar mes actual» para ver socios nuevos, saldo generado, canjeado y caducado.',
        },
      ],
      ejemplos: [
        {
          titulo: 'Previsualizar y emitir vales de fin de semestre',
          escenario:
            'Trabajas con Vale semestral al 3 % y quieres revisar cuánto corresponde a cada cliente antes de crear los vales.',
          resultado:
            'Compruebas las fechas Desde y Hasta del semestre, pulsas «Previsualizar» para revisar la tabla de clientes, puntos e importe de vale, y cuando todo cuadra pulsas «Emitir vales».',
        },
      ],
      consejos: [
        'El modelo Puntos acumula en la ficha del cliente y se canjea como descuento directo en venta; no crea registros en la pantalla Vales. Solo Vale semestral genera vales de fidelización (tipo M).',
        'En el árbol de Artículos excluidos, marcar un nivel superior excluye automáticamente todo lo que cuelga de él.',
        'Los vales semestrales también se generan de forma automática una vez al abrir el programa en la ventana de inicio de enero y julio.',
        'Para modificar la configuración necesitas permiso de edición en clientes, y para pulsar «Emitir vales» necesitas permiso de creación en vales de ventas.',
      ],
    },
    {
      id: 'configuracion-correo',
      titulo: 'Correo SMTP para enviar documentos',
      resumen:
        'Configura la cuenta de correo SMTP de tu usuario para enviar pedidos, albaranes y facturas directamente desde Descartes sin abrir otro programa.',
      rutas: ['/configuracion/correo'],
      etiquetas: [
        'correo',
        'email',
        'smtp',
        'ssl',
        'starttls',
        'puerto',
        'remitente',
        'copia',
        'enviar facturas',
      ],
      pasos: [
        {
          titulo: 'Activa el uso de la cuenta',
          detalle:
            'Abre Configuración -> Correo y marca la casilla «Usar esta cuenta al enviar facturas y documentos» en la sección Uso.',
        },
        {
          titulo: 'Rellena los datos del Servidor',
          detalle:
            'Introduce el Servidor SMTP, el Puerto (por ejemplo, 25, 465 o 587 según tu proveedor) y marca SSL o STARTTLS si tu servidor de correo lo requiere.',
        },
        {
          titulo: 'Completa los datos de la Cuenta',
          detalle:
            'Escribe Usuario, Contraseña, Nombre del remitente, Email del remitente y, si quieres recibir una copia automática de lo enviado, una dirección en Copia (CC).',
        },
        {
          titulo: 'Prueba el envío y guarda',
          detalle:
            'Pulsa «Probar envío» en la barra superior para verificar que la conexión SMTP funciona y, cuando confirme el envío, pulsa «Guardar».',
        },
      ],
      ejemplos: [
        {
          titulo: 'Configurar el correo corporativo de administración',
          escenario:
            'Una persona de administración quiere enviar facturas en PDF desde su propia cuenta corporativa con copia al departamento.',
          resultado:
            'Introduce su servidor SMTP, puerto con STARTTLS, usuario, contraseña, email remitente y dirección de Copia (CC), pulsa «Probar envío» y guarda.',
        },
      ],
      consejos: [
        'Cada usuario guarda su propia configuración SMTP; los cambios aquí no afectan a otros usuarios.',
        'La contraseña no se vuelve a mostrar tras guardarla: déjala vacía cuando modifiques otros campos si no deseas cambiarla.',
        'Si utilizas el puerto 25 sin cifrado, deja sin marcar tanto SSL como STARTTLS.',
      ],
    },
    {
      id: 'configuracion-importacion',
      titulo: 'Importación masiva de datos desde Excel',
      resumen:
        'Carga maestros de una empresa nueva o tablas completas de una migración desde un archivo Excel .xlsx con simulación previa obligatoria.',
      rutas: ['/configuracion/importacion'],
      etiquetas: [
        'importacion',
        'excel',
        'xlsx',
        'plantilla',
        'migracion',
        'simulacion',
        'carga masiva',
        'csv',
        'informe errores',
      ],
      pasos: [
        {
          titulo: 'Descarga la plantilla adecuada',
          detalle:
            'En Configuración -> Importación de datos, bloque «1. Descargar plantilla», pulsa «Plantilla para empresa nueva (.xlsx)» (maestros: impuestos, formas de pago, almacenes, tiendas, vendedores, puestos de trabajo, macrofamilias, familias, subfamilias, proveedores, artículos, teclados TPV, clientes y contadores) o «Plantilla de migración (.xlsx)» (añade tablas completas como ventas, facturas con Verifactu, stock y códigos de barras).',
        },
        {
          titulo: 'Rellena el Excel respetando la estructura',
          detalle:
            'Consulta la hoja «Instrucciones» del libro descargado. Las columnas marcadas con * son obligatorias y no deben repetirse códigos ni valores únicos dentro de la misma hoja.',
        },
        {
          titulo: 'Sube el archivo .xlsx y revisa la vista previa',
          detalle:
            'En «2. Subir el Excel rellenado» selecciona tu archivo .xlsx. Verás el recuento de filas leídas, avisos si falta permiso en alguna hoja y un desplegable con la vista previa de las 5 primeras filas por hoja.',
        },
        {
          titulo: 'Ejecuta la simulación obligatoria',
          detalle:
            'En «3. Simular e importar» pulsa «Simular (no guarda)». El sistema valida por lotes sin escribir nada y muestra la tabla Resultado de la simulación (Hoja, Filas, Se crearían, Omitidas y Con error).',
        },
        {
          titulo: 'Revisa errores e importa los datos',
          detalle:
            'Si aparecen errores o avisos, pulsa «Descargar informe (CSV)» para revisarlos todos. Corrige el Excel y repite la simulación, o pulsa «Importar» (o «Importar solo las filas correctas» si prefieres cargar únicamente las filas válidas).',
        },
      ],
      ejemplos: [
        {
          titulo: 'Alta inicial de catálogo y clientes',
          escenario:
            'Vas a poner en marcha una tienda nueva con 600 artículos y 200 clientes preparados en Excel.',
          resultado:
            'Descargas «Plantilla para empresa nueva (.xlsx)», rellenas las hojas necesarias, subes el archivo, pulsas «Simular (no guarda)», corriges 3 códigos duplicados detectados en el CSV y finalmente pulsas «Importar».',
        },
      ],
      consejos: [
        'Solo se aceptan archivos .xlsx (no .xls ni .csv).',
        'Lo que ya existe en la base de datos se omite y no se modifica; en la hoja Contadores solo se actualizan si el número del Excel es superior.',
        'Si alguna hoja no se procesa, revisa el aviso de permisos: necesitas permiso de creación en el módulo correspondiente (o edición en tiendas para Contadores).',
        'Las migraciones con tablas completas se envían en lotes y pueden tardar varios minutos; no cierres la ventana mientras avanza el progreso.',
      ],
    },
    {
      id: 'utilidades-excel',
      titulo: 'Utilidades Excel: catálogo de artículos y teclado TPV',
      resumen:
        'Exporta a Excel el catálogo de artículos o el diseño del teclado táctil del TPV para editarlos masivamente y vuelve a importarlos tras comprobarlos.',
      rutas: ['/utilidades', '/utilidades/catalogo-excel', '/utilidades/teclado-excel'],
      etiquetas: [
        'utilidades',
        'catalogo excel',
        'teclado excel',
        'exportar excel',
        'importar excel',
        'articulos',
        'familias',
        'teclado tpv',
        'teclas',
      ],
      pasos: [
        {
          titulo: 'Exporta el Catálogo en Excel',
          detalle:
            'En Utilidades -> Catálogo en Excel pulsa «Exportar a Excel» para descargar un libro .xlsx con las hojas Macrofamilias, Familias, Subfamilias y Artículos.',
        },
        {
          titulo: 'Edita el catálogo respetando las reglas',
          detalle:
            'Cada fila se identifica por su código: si existe se modifica y si no existe se crea. Una celda vacía no borra el valor actual, las columnas con cabecera gris son informativas y se ignoran, las fechas van en formato AAAA-MM-DD y los campos Sí/No como SI o NO. No cambies los nombres de cabeceras ni de hojas.',
        },
        {
          titulo: 'Comprueba y aplica la importación del catálogo',
          detalle:
            'En el bloque «2. Importar» elige el archivo .xlsx (puedes quitarlo con «Quitar»), pulsa «Comprobar» y revisa la tabla de Nuevos, Modificados y Errores. Si hay 0 errores, pulsa «Aplicar importación» y confirma el aviso.',
        },
        {
          titulo: 'Exporta e importa el Teclado en Excel',
          detalle:
            'En Utilidades -> Teclado en Excel selecciona «Todos los teclados» o un teclado concreto en el desplegable Teclado y pulsa «Exportar a Excel». El libro incluye las hojas Teclas, Teclados e Instrucciones.',
        },
        {
          titulo: 'Edita teclas y aplícalas tras comprobar',
          detalle:
            'Cada fila de Teclas identifica teclado, nivel y posición con los tipos Artículo, Texto, Grupo, Familia, Subfamilia o Borrar (lo que no esté en el libro no se toca). Sube el .xlsx, pulsa «Comprobar» y, si no hay errores, pulsa «Aplicar importación».',
        },
      ],
      ejemplos: [
        {
          titulo: 'Actualizar precios de una familia de artículos desde Excel',
          escenario:
            'Quieres subir el precio de 150 artículos y crear 10 referencias nuevas de una sola vez.',
          resultado:
            'Exportas el catálogo en Utilidades -> Catálogo en Excel, modificas los precios de las filas existentes, añades las 10 filas nuevas al final, compruebas con «Comprobar» y guardas con «Aplicar importación».',
        },
      ],
      consejos: [
        'Si la comprobación detecta aunque sea un solo error, no se guarda ningún cambio; corrige las filas indicadas en el informe y vuelve a pulsar «Comprobar».',
        'Para importar el catálogo necesitas permiso de edición en artículos; para importar el teclado necesitas permiso de edición en TPV.',
        'En Teclado en Excel, las teclas de tipo Familia o Subfamilia se actualizan solas con los productos del catálogo. Los complementos de platos no se importan desde este libro.',
      ],
    },
    {
      id: 'utilidades-factusol',
      titulo: 'Exportación de ventas para Factusol',
      resumen:
        'Genera un archivo ZIP con FAC.xlsx y LFA.xlsx listo para importar ventas en Factusol, llevando control de ventas ya exportadas y lotes anteriores.',
      rutas: ['/utilidades/factusol'],
      etiquetas: [
        'factusol',
        'utilidades',
        'exportar ventas',
        'zip',
        'fac.xlsx',
        'lfa.xlsx',
        'lotes',
        'regenerar',
      ],
      pasos: [
        {
          titulo: 'Consulta el periodo y las ventas pendientes',
          detalle:
            'En Utilidades -> Ventas para Factusol indica las fechas Desde y Hasta (opcionales) y pulsa «Actualizar» para ver las tarjetas Ventas, Exportadas y Pendientes con su importe.',
        },
        {
          titulo: 'Elige qué ventas incluir',
          detalle:
            'En el bloque Exportar selecciona «Solo ventas no exportadas» (recomendado para no duplicar ventas ya enviadas) o «Todas las ventas del periodo» si necesitas un fichero completo.',
        },
        {
          titulo: 'Genera el ZIP para Factusol',
          detalle:
            'Pulsa «Generar ZIP» para descargar el archivo comprimido con FAC.xlsx (cabeceras) y LFA.xlsx (líneas). Las ventas incluidas quedan marcadas como exportadas y se registra un nuevo lote.',
        },
        {
          titulo: 'Consulta o regenera lotes anteriores',
          detalle:
            'En «Lotes generados» revisa el histórico (Lote, Fecha, Usuario, Tipo, Periodo, Documentos, Líneas e Importe). Si necesitas volver a descargar un envío anterior sin cambiar el estado de las ventas, pulsa «Regenerar» en su fila.',
        },
        {
          titulo: 'Importa los ficheros en Factusol',
          detalle:
            'Descomprime el ZIP en una carpeta; en Factusol entra en Utilidades › Importaciones › Ficheros .XLSX, indica esa carpeta, establece Fila inicial 2 y activa Comprobar la estructura.',
        },
      ],
      ejemplos: [
        {
          titulo: 'Exportación semanal sin duplicar tickets',
          escenario:
            'Cada lunes envías a Factusol las ventas de la semana anterior y el miércoles necesitas repetir el mismo archivo porque se borró por error.',
          resultado:
            'El lunes generas el ZIP con «Solo ventas no exportadas». El miércoles entras en Lotes generados y pulsas «Regenerar» en el lote del lunes para obtener exactamente el mismo ZIP sin alterar el estado de las ventas.',
        },
      ],
      consejos: [
        'Todos los clientes se envían con el código 1 en los ficheros generados para Factusol.',
        'Si la fecha Desde es posterior a Hasta, el botón «Generar ZIP» se desactiva y aparece un aviso de error.',
      ],
    },
    {
      id: 'incidencias-frecuentes',
      titulo: 'Manual de ayuda y resolución de incidencias frecuentes',
      resumen:
        'Cómo usar el manual de ayuda integrado y soluciones verificadas para los avisos más habituales de conexión, sesión, restaurante, NIF y cierre de caja.',
      rutas: ['/ayuda'],
      etiquetas: [
        'incidencias',
        'errores',
        'problemas',
        'ayuda',
        'manual',
        'api',
        'sin conexion',
        'offline',
        'sesion',
        'restaurante',
        'nif',
        'arqueo',
        'cierre',
        'sin permiso',
      ],
      pasos: [
        {
          titulo: 'Usa el Manual de ayuda integrado',
          detalle:
            'En Ayuda escribe palabras clave en el buscador superior para filtrar guías, pulsa «Ir a ayuda de tu pantalla» si llegaste desde otra vista, usa «Abrir pantalla →» para saltar al módulo correspondiente o pulsa «Imprimir / PDF (esta guia)» / «Imprimir / PDF (manual completo)» para guardar en PDF.',
        },
        {
          titulo: 'Aviso: «No se pudo contactar con la API. Compruebe que Apache (XAMPP) está en marcha.» o «No hay conexión con el servidor»',
          detalle:
            'Causa: el equipo no alcanza el servidor API (sin internet, fallo de red local o servicio Apache detenido). Solución: comprueba la red del equipo y, si trabajas con servidor local XAMPP, verifica que Apache esté iniciado antes de reintentar.',
        },
        {
          titulo: 'Modo sin conexión («SIN CONEXIÓN — Trabajando en modo local. Solo TPV en efectivo y consultas.»)',
          detalle:
            'En Descartes Electron, si se corta la red y el puesto tiene datos locales descargados (y la tienda no usa TicketBAI), puedes seguir cobrando en TPV en efectivo o cerrando albaranes de crédito con número provisional (OFF-…). Al volver la red las ventas se envían solas; si alguna falla o aparece «Vuelva a iniciar sesión para enviarlas.», pulsa «Ventas pendientes» en la banda superior para usar «Reintentar», «Reintentar todas» o «Exportar».',
        },
        {
          titulo: 'Aviso: «La sesión es de otra instalación. Vuelva a entrar.»',
          detalle:
            'Causa: la sesión activa del servidor corresponde a otro identificador de empresa/instalación distinto al configurado en este equipo. Solución: cierra sesión y vuelve a entrar con tu usuario, o comprueba el identificador en Configuración -> Base de datos.',
        },
        {
          titulo: 'Aviso: «Las funciones de restaurante no están activadas en esta tienda»',
          detalle:
            'Causa: la tienda seleccionada no tiene habilitado el módulo de restaurante. Solución: entra en Mantenimiento -> Tiendas, abre la ficha de la tienda y activa la casilla de restaurante.',
        },
        {
          titulo: 'Aviso amarillo en el NIF del cliente',
          detalle:
            'Causa: en la ficha de cliente se valida el dígito de control de NIF, NIE y CIF («NIF con letra de control incorrecta…», «CIF con dígito de control incorrecto…» o formato no válido). Solución: corrige el posible error tipográfico; el aviso no bloquea guardar otros cambios de la ficha. Ten en cuenta que si otro cliente activo tiene el mismo NIF verás «NIF duplicado», y para emitir facturas sí se exige un NIF válido y razón social.',
        },
        {
          titulo: 'Bloqueos al arquear o cerrar caja y opciones «Sin permiso»',
          detalle:
            'Si al cerrar caja aparece «Debe arquear la sesion antes de cerrarla», introduce primero el arqueo. Si sale «Sesion sin movimientos. Confirme el cierre con forzar=true si desea continuar.», marca la casilla «Forzar cierre (sesión sin movimientos)» que aparecerá en el formulario y pulsa «Confirmar cierre». Si ves «Sesion ya arqueada: no se permiten entradas/salidas hasta el cierre», cierra la sesión o repite el arqueo si tienes permiso. Para opciones desactivadas con «Sin permiso», pide a un administrador que revise los permisos de tu rol.',
        },
      ],
      ejemplos: [
        {
          titulo: 'Corte de internet en mitad del turno de caja',
          escenario:
            'Se cae el router de la tienda y aparece el aviso «Se ha perdido la conexión con el servidor» con la banda roja «SIN CONEXIÓN».',
          resultado:
            'Pulsas «Ir al TPV» y sigues vendiendo en efectivo con tickets provisionales OFF-. Al restablecerse el router, la banda azul «Conexión recuperada. Enviando ventas» sincroniza las ventas automáticamente; si alguna queda con error, la reintentas desde «Ventas pendientes».',
        },
      ],
      consejos: [
        'Si una tienda usa TicketBAI verás el aviso «Esta tienda usa TicketBAI: no se puede vender sin conexión.» y deberás esperar a recuperar la red para cobrar.',
        'Si en el modal de corte aparece «El reloj de este equipo no coincide con el del servidor. Revise la fecha y la hora.», corrige la hora de Windows antes de seguir vendiendo.',
        'En modo sin conexión no están disponibles el datáfono del propio equipo, vales, fidelización, tickets en espera ni los menús de gestión que no estén en la copia local.',
      ],
    },
  ],
}
