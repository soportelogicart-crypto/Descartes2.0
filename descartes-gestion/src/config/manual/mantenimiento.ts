import type { CapituloManual } from './types'

export const capituloMantenimiento: CapituloManual = {
  id: 'mantenimiento',
  numero: '2',
  titulo: 'Mantenimiento',
  descripcion:
    'Gestión de fichas maestras: clientes, aseguradoras, centros administrativos, proveedores, artículos, clasificación, promociones, albaranes periódicos, tiendas, almacenes, puestos, formas de pago, impuestos, trabajadores, usuarios y roles.',
  guias: [
    {
      id: 'mant-clientes',
      titulo: 'Clientes: ficha, validación de NIF, cuenta contable e historial',
      resumen:
        'Cómo localizar, dar de alta y mantener clientes, validar su NIF e IBAN, sincronizar su cuenta contable y consultar su historial y consumos.',
      rutas: ['/mantenimiento/clientes', '/mantenimiento/empresas'],
      etiquetas: [
        'clientes',
        'empresas',
        'nif',
        'cif',
        'nie',
        'iban',
        'sepa',
        'cuenta contable',
        '430',
        'sincronizar',
        'historial',
        'comunicaciones',
        'rgpd',
        'factura-e',
        'dir3',
        'carpeta',
      ],
      pasos: [
        {
          titulo: 'Buscar en la rejilla o crear un cliente nuevo',
          detalle:
            'Escribe bajo las columnas Código, Razón social, NIF, Teléfono o Código postal para buscar en toda la base de datos (hasta 200 coincidencias; pulsa Intro para recargar). La columna Tienda filtra sobre lo cargado. Pulsa Nuevo para dar de alta un cliente o haz doble clic (o pulsa Ficha) sobre una fila para abrir el detalle.',
        },
        {
          titulo: 'Rellenar los datos obligatorios de cabecera',
          detalle:
            'En la cabecera de la ficha completa los cuatro campos obligatorios: Código, Razón social, N.I.F. y Forma pago. Al salir del campo N.I.F., la aplicación comprueba si ya existe otro cliente activo con el mismo NIF y valida el formato sin bloquearte el guardado si necesitas actualizar otro dato.',
        },
        {
          titulo: 'Completar Datos Generales, Marketing y Facturación',
          detalle:
            'En Datos Generales registra dirección fiscal y de envío, IBAN/mandato SEPA, teléfonos, correos específicos (E-Mail, E-mail. Com., E-mail. Fac., E-mail. Alb.) e idioma de documentos. En Marketing configura agentes, comisionistas, logística, fidelización, tarifas, descuentos, la casilla Autoriza comunicaciones comerciales y los códigos DIR3 si activa Factura-e. En Facturación define tratamiento fiscal, límite de riesgo, IVA/recargo/IRPF, aseguradora y cliente de facturación.',
        },
        {
          titulo: 'Crear y sincronizar la cuenta contable',
          detalle:
            'En la pestaña Facturación, junto a Cuenta contable, pulsa Crear cuenta si el cliente aún no tiene cuenta 430 asignada. Si después modificas razón social, NIF, dirección o forma de pago, pulsa Sincronizar para actualizar la cuenta en el plan contable.',
        },
        {
          titulo: 'Consultar historial y utilidades de la barra superior',
          detalle:
            'Abre la pestaña Historial para revisar documentos del cliente sin salir de la ficha. En la barra superior también dispones de Carpeta (en Descartes Electron, dentro de la carpeta compartida), Estadística, Consumo, Contactos, Intereses y Dirección (direcciones adicionales), además de los botones de navegación |< < > >|.',
        },
      ],
      ejemplos: [
        {
          titulo: 'Actualizar dirección fiscal y NIF con reflejo contable',
          escenario:
            'Un cliente cambia su domicilio fiscal y te pide que las próximas facturas y asientos salgan con los datos nuevos.',
          resultado:
            'Abres la ficha, pulsas Modificar, actualizas la dirección en Datos Generales, pulsas Guardar y, en Facturación, pulsas Sincronizar junto a Cuenta contable.',
        },
      ],
      consejos: [
        'Si el IBAN introducido no cumple el dígito de control o la longitud válida, la aplicación te avisará antes de guardar para evitar rechazos SEPA.',
        'La ruta /mantenimiento/empresas está reservada y actualmente aparece vacía; los datos fiscales de tu empresa y sucursales se gestionan en Mantenimiento > Tiendas.',
        'Si abres Clientes desde un encargo, aparece el botón Volver al encargo tras guardar el alta.',
      ],
    },
    {
      id: 'mant-aseguradoras-centros-admin',
      titulo: 'Aseguradoras y centros administrativos (DIR3 / Factura-e)',
      resumen:
        'Mantenimiento de compañías aseguradoras y de centros administrativos DIR3 necesarios para emitir Factura-e a administraciones públicas.',
      rutas: ['/mantenimiento/aseguradoras', '/mantenimiento/centros-administrativos'],
      etiquetas: [
        'aseguradoras',
        'seguro',
        'centros administrativos',
        'dir3',
        'factura-e',
        'oficina contable',
        'organo gestor',
        'unidad tramitadora',
        'organo proponente',
      ],
      pasos: [
        {
          titulo: 'Gestionar aseguradoras',
          detalle:
            'En Aseguradoras filtra bajo cada columna o cambia el selector Activos / Todos / Inactivos. Pulsa Nuevo o Ficha para abrir el formulario y completar Código, Nombre, CIF, Dirección, Código postal, Población, Provincia, Teléfono, Email y Activo. También puedes editar celdas en la rejilla y pulsar Guardar.',
        },
        {
          titulo: 'Dar de alta centros administrativos DIR3',
          detalle:
            'En Centros administrativos usa la caja de búsqueda o los filtros de columna para localizar un centro, o pulsa Nuevo para crear uno. Todos los campos son obligatorios: Código, Descripción, Dirección, C.Postal, Población, Provincia y País (código de 3 letras, por ejemplo ESP).',
        },
        {
          titulo: 'Aprovechar el autocompletado por código postal',
          detalle:
            'En la ficha de un centro administrativo, al escribir los 5 dígitos de C.Postal se rellenan automáticamente Población y Provincia; si no se encuentra, puedes escribirlos manualmente.',
        },
        {
          titulo: 'Vincularlos en la ficha del cliente',
          detalle:
            'Una vez creados, asigna la Aseguradora en la pestaña Facturación del cliente y los centros administrativos (Oficina contable, Órgano gestor, Unidad tramitadora y Órgano proponente) en la pestaña Marketing del cliente con Factura-e.',
        },
      ],
      ejemplos: [
        {
          titulo: 'Preparar un cliente organismo público para Factura-e',
          escenario:
            'Un ayuntamiento te facilita sus códigos DIR3 para recibir facturas electrónicas.',
          resultado:
            'Das de alta cada código en Centros administrativos y después los seleccionas con la lupa en la pestaña Marketing del cliente.',
        },
      ],
      consejos: [
        'En Centros administrativos el código no se puede modificar una vez guardado el registro; revísalo antes de pulsar Guardar.',
        'La aseguradora indicada en la ficha del cliente tiene prioridad sobre la aseguradora por defecto de la tienda en pedidos y albaranes nuevos.',
      ],
    },
    {
      id: 'mant-proveedores-y-ofertas',
      titulo: 'Proveedores y ofertas de proveedores',
      resumen:
        'Alta y mantenimiento de fichas de proveedores, sincronización de su cuenta contable y gestión de precios especiales y escalados de compra.',
      rutas: ['/mantenimiento/proveedores', '/mantenimiento/oferta-proveedores'],
      etiquetas: [
        'proveedores',
        'cuenta contable',
        '400',
        '410',
        'sincronizar',
        'ofertas proveedores',
        'escalados',
        'descuentos compra',
        'sii',
      ],
      pasos: [
        {
          titulo: 'Buscar o crear un proveedor',
          detalle:
            'En Proveedores escribe en las columnas Código, Razón social o NIF para buscar en toda la base (hasta 200 coincidencias). Pulsa Nuevo para abrir un alta; si la numeración automática está activa, el programa asigna el siguiente código disponible.',
        },
        {
          titulo: 'Rellenar Datos Generales, Parámetros y Comentarios',
          detalle:
            'En Datos Generales informa Razón social, NIF, Swift/IBAN, contacto, dirección fiscal y dirección de almacén, teléfonos y correos. En Parámetros configura Tratamiento Fiscal, Cod. SII, IVA/Recargo/Imp. Agrario, Forma Pago (obligatoria), Días Pago, los tres descuentos (Descuento, Dto 2, Dto 3), Mínimo Sin Port., Coef. Transporte, Cta. Ctb, Banco, A.E.C.O.C, Pas. Fitosanitario y Activo. Usa Comentarios para notas internas.',
        },
        {
          titulo: 'Sincronizar cuenta contable y consultar anexos',
          detalle:
            'Con una cuenta asignada en Cta. Ctb, pulsa Sincronizar para volcar los cambios de la ficha al plan contable. Desde la barra superior también puedes abrir Estadística, Contactos e Intereses.',
        },
        {
          titulo: 'Configurar ofertas y escalados en Oferta de proveedores',
          detalle:
            'En Ofertas proveedores filtra por Artículo, Proveedor, Fecha inicio o Fecha fin. Pulsa Nuevo o Ficha para elegir Artículo y Proveedor (con el botón lupa), definir el Periodo oferta (Fecha inicio y Fecha final), hasta tres descuentos (Descuento, Dto 2, Dto 3) y la tabla Escalados con el precio especial base y hasta 8 tramos de Unidades y Precio.',
        },
      ],
      ejemplos: [
        {
          titulo: 'Registrar una tarifa escalada de compra por volumen',
          escenario:
            'Un proveedor ofrece un precio especial a partir de 50 unidades y otro más bajo a partir de 200 unidades durante el trimestre.',
          resultado:
            'Creas el registro en Ofertas proveedores seleccionando artículo y proveedor, indicas Fecha inicio y Fecha final, y rellenas los tramos 50 y 200 en Escalados antes de pulsar Guardar.',
        },
      ],
      consejos: [
        'En Ofertas proveedores los campos Artículo y Proveedor son obligatorios y quedan bloqueados tras el alta; para cambiar la pareja crea una oferta nueva y borra la anterior.',
        'Valida que el IBAN y el Tratamiento Fiscal estén bien informados antes de emitir pagos o traspasos contables.',
      ],
    },
    {
      id: 'mant-articulos',
      titulo: 'Artículos: catálogo, tarifas, EAN, escandallo y stock',
      resumen:
        'Gestión completa del catálogo de productos, precios, códigos de barras, escandallos, impresión rápida de etiquetas y consulta de stock por almacén.',
      rutas: ['/mantenimiento/articulos'],
      etiquetas: [
        'articulos',
        'productos',
        'precios',
        'pvp',
        'tarifas',
        'costes',
        'codigo de barras',
        'ean',
        'escandallo',
        'etiquetas',
        'stock',
        'escanear',
        'sobres',
      ],
      pasos: [
        {
          titulo: 'Localizar artículos o abrir por escáner',
          detalle:
            'En la rejilla escribe bajo Código, Descripción, Familia, Impuesto o Proveedor habitual para buscar en toda la base (hasta 200 coincidencias; Precio filtra en pantalla). También puedes usar la caja Escanear (código o EAN + Intro) para abrir directamente la ficha del artículo.',
        },
        {
          titulo: 'Crear un artículo con sus campos obligatorios',
          detalle:
            'Pulsa Nuevo (o haz doble clic en la fila *) y completa los campos obligatorios: Código, Descripción, Macrofamilia, Familia, Subfamilia, Agrupación, Proveedor e Impuesto.',
        },
        {
          titulo: 'Configurar pestañas General, Tarifas, Parámetros y Observaciones',
          detalle:
            'Usa General para clasificación, resumen de stock, opciones de encargo y restaurante; Tarifas para precios de venta por tarifa, unidades/precios especiales y costes; Parámetros para medidas, empaquetado, bloqueos de compra/venta, estado y datos de planta/jardín; y Observaciones para notas.',
        },
        {
          titulo: 'Gestionar EAN, escandallo, etiquetas y ficha de planta',
          detalle:
            'Con el artículo guardado, usa la barra superior de la ficha: Escandallo (composición), Eans (múltiples códigos de barras), Etiquetas (impresión rápida), Ficha (datos botánicos), Consulta (listado para abrir otras fichas) y Bloqueo (acceso directo a los bloqueos de la pestaña Parámetros).',
        },
        {
          titulo: 'Revisar los paneles laterales y marcar sobres en bloque',
          detalle:
            'En el lateral de la ficha consulta Stock por almacén (stock, pendiente, mínimo, óptimo y estadística) y el resumen de Tarifas. En la rejilla, el botón Marcar sobres / Bloquear sobres habilita o bloquea la edición rápida de la casilla de sobre.',
        },
      ],
      ejemplos: [
        {
          titulo: 'Asociar un segundo código de barras e imprimir etiquetas',
          escenario:
            'Llega un lote del mismo producto con un EAN nuevo del fabricante y necesitas etiquetarlo.',
          resultado:
            'Buscas el artículo con Escanear o por descripción, abres Eans en la barra de la ficha para añadir el nuevo código de barras y pulsas Etiquetas para lanzar la impresión rápida.',
        },
      ],
      consejos: [
        'Guarda el artículo antes de abrir Escandallo, Eans, Etiquetas o Ficha (datos de planta), ya que requieren que el código exista en la base de datos.',
        'El botón Excepciones de la barra de ficha figura marcado como pendiente de confirmación y no ejecuta acciones por ahora.',
      ],
    },
    {
      id: 'mant-clasificacion-articulos',
      titulo: 'Clasificación de artículos: macrofamilias, familias, subfamilias, agrupaciones y actividades',
      resumen:
        'Estructura jerárquica de clasificación del catálogo de artículos y tabla de actividades comerciales con centro de coste.',
      rutas: [
        '/mantenimiento/macrofamilias',
        '/mantenimiento/familias',
        '/mantenimiento/subfamilias',
        '/mantenimiento/agrupaciones',
        '/mantenimiento/actividades',
        '/mantenimiento/secciones',
        '/mantenimiento/subsecciones',
      ],
      etiquetas: [
        'macrofamilias',
        'familias',
        'subfamilias',
        'agrupaciones',
        'actividades',
        'secciones',
        'subsecciones',
        'centro de coste',
        'cuenta contable',
        'id web',
      ],
      pasos: [
        {
          titulo: 'Crear la jerarquía de arriba abajo',
          detalle:
            'Da de alta primero las Macrofamilias (Código y Descripción), después las Familias vinculadas a su Macrofamilia y, por último, las Subfamilias vinculadas a su Familia. Crea también las Agrupaciones (Código y Descripción) que necesites.',
        },
        {
          titulo: 'Completar datos contables y web en Familias y Subfamilias',
          detalle:
            'En la ficha de Familias y Subfamilias, dentro de Datos adicionales, puedes informar Cuenta Ctb., Id WEB (hasta Id WEB 4 en Subfamilias), Cta. Traspaso Entrada y Cta. Traspaso Salida.',
        },
        {
          titulo: 'Mantener el catálogo de Actividades',
          detalle:
            'En Actividades gestiona los códigos de actividad comercial (asignables a clientes en su pestaña Marketing), incluyendo Código, Descripción y el Centro de coste asociado con búsqueda por lupa.',
        },
        {
          titulo: 'Filtrar, listar o navegar por fichas',
          detalle:
            'Todas estas pantallas comparten rejilla con filtros por columna, botón Listado para imprimir/exportar, botones Nuevo, Ficha y Eliminar, y barra de ficha con Modificar, Borrar, Buscar, Guardar, Cancelar y navegación |< < > >|.',
        },
      ],
      ejemplos: [
        {
          titulo: 'Añadir una nueva línea de producto al catálogo',
          escenario:
            'Vas a empezar a vender una gama nueva y quieres que los artículos queden bien clasificados en informes y traspasos.',
          resultado:
            'Creas la Macrofamilia (si no existe), das de alta la Familia con su Cuenta Ctb. y la Subfamilia correspondiente, y ya puedes seleccionarlas al crear los artículos.',
        },
      ],
      consejos: [
        'Las pantallas Secciones (/mantenimiento/secciones) y Subsecciones (/mantenimiento/subsecciones) muestran actualmente un aviso de sección pendiente de implementar próximamente.',
        'Macrofamilia, Familia, Subfamilia y Agrupación son obligatorias al dar de alta cualquier artículo.',
      ],
    },
    {
      id: 'mant-ofertas-campanas-descuentos',
      titulo: 'Ofertas a clientes, campañas, intereses comerciales y tipos de descuento',
      resumen:
        'Configuración de precios pactados por cliente, campañas de información o vales, etiquetas de intereses comerciales y reglas de descuento.',
      rutas: [
        '/mantenimiento/oferta-clientes',
        '/mantenimiento/campanas',
        '/mantenimiento/intereses-comerciales',
        '/mantenimiento/tipos-descuento',
        '/mantenimiento/tipos-calculo-fidelizacion',
      ],
      etiquetas: [
        'oferta clientes',
        'precios especiales',
        'campanas',
        'vales',
        'mailings',
        'dia sin iva',
        'intereses comerciales',
        'tipos de descuento',
        'regalo',
        'fidelizacion',
      ],
      pasos: [
        {
          titulo: 'Crear precios especiales en Oferta de clientes',
          detalle:
            'Pulsa Nuevo, elige Artículo y Cliente con la lupa e indica el Precio especial y, si aplica, hasta 8 tramos en Escalados (Unidades y Precio). En la ficha puedes consultar el bloque Precios artículo (tarifas y coste con y sin IVA) y excluir hasta 10 tiendas en Excluir la aplicación en las siguientes Empresas.',
        },
        {
          titulo: 'Configurar Campañas de información, vales o mailings',
          detalle:
            'En Campañas elige el Tipo de Campaña (Información, Vales o Mailings), define Descripción, Observaciones y los bloques Parámetros (Tipo de ámbito como Artículo, Familia, Macrofamilia, Subfamilia, Nuevo Cliente o Total ticket; Vale Múltiple y Aplicar al cliente varios), Fechas (Fecha Inicio, Fecha Final, Validez desde y Hasta), Importes (Importe Descuento, Importe, Importe mínimo y Día sin IVA) e Informar (Tipo aviso, Aviso múltiple y Literales).',
        },
        {
          titulo: 'Añadir clientes a una campaña',
          detalle:
            'En el bloque Clientes de la campaña pulsa Añadir línea (o Quitar) y selecciona cada cliente con la lupa para hacer seguimiento de Aviso, Emitido, Liquidado y Observación.',
        },
        {
          titulo: 'Definir reglas en Tipo descuento e Intereses comerciales',
          detalle:
            'En Tipo descuento crea reglas por código y Tipo (General, Artículos con árbol jerárquico Macrofamilia/Familia/Subfamilia/Artículo, Sección, Cliente, Proveedor o Subsección), indicando Periodo oferta, % Descuento, Intervalo de importe (mínimo y máximo), Regalo (Artículo regalo, Cantidad y Control de stock) y Tiendas excluidas (hasta 10). En Intereses comerciales mantén la lista de códigos y descripciones que se asignan a clientes y proveedores.',
        },
        {
          titulo: 'Acceder a tipos de cálculo de fidelización',
          detalle:
            'La ruta /mantenimiento/tipos-calculo-fidelizacion redirige automáticamente a Configuración > Fidelización (/configuracion/fidelizacion), donde se gestionan las reglas y motores de acumulación de fidelización.',
        },
      ],
      ejemplos: [
        {
          titulo: 'Lanzar un descuento por familia con exclusión de una tienda',
          escenario:
            'Quieres aplicar un 10 % de descuento en una familia concreta durante una semana, excepto en la tienda outlet.',
          resultado:
            'En Tipo descuento creas una ficha de tipo Artículos, marcas la familia en el árbol, rellenas Fecha inicio, Fecha final y % Descuento, añades la tienda outlet en Tiendas excluidas y pulsas Guardar.',
        },
      ],
      consejos: [
        'En Campañas, las opciones de Vale Múltiple, Aplicar al cliente varios y el selector de Tipo solo se activan cuando el Tipo de Campaña es Vales.',
        'Recuerda asignar el código de Tipo descuento en la pestaña Marketing de los clientes a los que quieras aplicarlo.',
      ],
    },
    {
      id: 'mant-albaranes-periodicos',
      titulo: 'Albaranes periódicos: plantillas y generación recurrente',
      resumen:
        'Programación de albaranes repetitivos a partir de documentos plantilla de Ventas, con control de periodicidad, pausa y generación manual.',
      rutas: ['/mantenimiento/albaranes-periodicos'],
      etiquetas: [
        'albaranes periodicos',
        'recurrentes',
        'cuotas',
        'mantenimientos',
        'plantilla',
        'periodicidad',
        'generar ahora',
      ],
      pasos: [
        {
          titulo: 'Revisar la tienda activa y las bases programadas',
          detalle:
            'La pantalla muestra la Tienda activa y la rejilla con cliente, razón social, documento plantilla, estado, periodicidad, última generación, próxima generación e importe. Usa la barra de búsqueda o los filtros bajo cada columna para localizar una cuota.',
        },
        {
          titulo: 'Dar de alta una nueva base periódica',
          detalle:
            'Pulsa Nueva plantilla para crear un documento nuevo en Ventas como base, o pulsa Documento existente para abrir el modal Registrar documento existente, buscar un Presupuesto o Albarán de Ventas (por Cliente, Tipo o Nº documento) y seleccionar la fila.',
        },
        {
          titulo: 'Definir periodicidad y fecha base',
          detalle:
            'Elige un Preset de periodicidad (Semanal 7 días, Mensual, Bimestral, Trimestral, Anual o Personalizado… en días) y la Fecha base (última generación). El programa calcula la Próxima generación sumando meses si el valor es múltiplo de 30, o días en caso contrario.',
        },
        {
          titulo: 'Editar, pausar, abrir plantilla o generar al instante',
          detalle:
            'Con una fila seleccionada puedes pulsar Editar (para cambiar periodicidad, fecha base o Activo), Pausar / Reanudar (detiene la generación sin eliminar la base), Abrir plantilla (abre el documento original en Ventas), Generar ahora (crea el albarán al momento y muestra el enlace Abrir en Ventas →) o Quitar.',
        },
      ],
      ejemplos: [
        {
          titulo: 'Programar una cuota mensual de mantenimiento',
          escenario:
            'A un cliente se le factura el mismo servicio todos los meses a partir de un albarán ya creado en Ventas.',
          resultado:
            'Pulsas Documento existente, seleccionas ese albarán, eliges Preset Mensual, ajustas la Fecha base y pulsas Guardar; cuando corresponda, puedes usar Generar ahora para emitir el albarán y abrirlo en Ventas.',
        },
      ],
      consejos: [
        'Generar ahora requiere permiso de creación en facturación manual y que el documento plantilla exista en Ventas.',
        'Si solo quieres detener temporalmente un servicio recurrente, usa Pausar en lugar de Quitar para conservar la configuración.',
      ],
    },
    {
      id: 'mant-tiendas-y-almacenes',
      titulo: 'Tiendas y almacenes',
      resumen:
        'Configuración fiscal, operativa y de contadores de cada tienda o sucursal, junto con el mantenimiento de almacenes de stock.',
      rutas: ['/mantenimiento/tiendas', '/mantenimiento/almacenes'],
      etiquetas: [
        'tiendas',
        'sucursales',
        'empresa',
        'sii',
        'contadores',
        'series',
        'logo',
        'registro mercantil',
        'almacenes',
        'stock web',
        'centro de coste',
      ],
      pasos: [
        {
          titulo: 'Filtrar y abrir la ficha de una tienda',
          detalle:
            'En Tiendas filtra por Código, Nombre, NIF, Población o Teléfono y selecciona Activos, Todos o Inactivos. Pulsa Nuevo o Ficha para abrir el detalle.',
        },
        {
          titulo: 'Configurar las cinco pestañas de Tienda',
          detalle:
            'Completa Datos Generales (identificación, NIF, dirección, contacto, literales de documentos y logotipos/artículo de encargo), Facturación (SII, impuestos, opciones de IVA, divisas, descuentos, series y tarifas), Parámetros (central, copias, compras y listados, stock y venta, generación automática de códigos, etiquetas y vales), Parámetros II (textos y rutas) y Literales.',
        },
        {
          titulo: 'Revisar y ajustar Contadores',
          detalle:
            'En la barra superior de la ficha de tienda pulsa Contadores para consultar o ajustar el último número utilizado en tickets, albaranes de compra y venta, traspasos, facturas, facturas diferidas, rectificativas, pedidos, códigos de barras, clientes y proveedores.',
        },
        {
          titulo: 'Crear y configurar Almacenes',
          detalle:
            'En Almacenes da de alta cada almacén con Código numérico y Descripción obligatorios. En su ficha marca las opciones que apliquen (Externo, Reserva directa, Central, Traspaso automático, Consolida stock web, Gastos, Activo) e informa el Centro de coste en la sección Contabilidad.',
        },
      ],
      ejemplos: [
        {
          titulo: 'Preparar una nueva tienda con su almacén principal',
          escenario:
            'Abres un segundo punto de venta con stock independiente.',
          resultado:
            'Primero creas el almacén en Almacenes, después das de alta la sucursal en Tiendas, le asignas ese almacén y revisas sus series y Contadores antes de empezar a vender.',
        },
      ],
      consejos: [
        'Toca los Contadores únicamente si sabes con seguridad el último número emitido, para evitar saltos o duplicados en la numeración.',
        'En Almacenes puedes dar de baja un almacén activo sin perder su histórico consultándolo después con el filtro Inactivos o Todos.',
      ],
    },
    {
      id: 'mant-puestos-y-parametros',
      titulo: 'Puestos de trabajo y parámetros de este equipo',
      resumen:
        'Definición de cajas y puestos con sus impresoras y periféricos, y vinculación del ordenador actual con su empresa, puesto y almacén.',
      rutas: ['/mantenimiento/puestos-trabajo', '/mantenimiento/puestos/parametros'],
      etiquetas: [
        'puestos',
        'puestos de trabajo',
        'cajas',
        'parametros puesto',
        'impresora',
        'tickets',
        'cajon',
        'balanza',
        'datafono',
        'visor',
        'equipo',
      ],
      pasos: [
        {
          titulo: 'Dar de alta o editar un puesto de trabajo',
          detalle:
            'En Puestos de trabajo filtra por Código, Descripción o Tienda arqueo y pulsa Nuevo o Ficha para abrir el detalle.',
        },
        {
          titulo: 'Configurar impresoras, ticket y periféricos en Datos Generales',
          detalle:
            'En la pestaña Datos Generales asigna Tienda arqueo, impresora de Tickets (impresora Windows), Slip / 2ª impresora y Etiquetas, salto final, columnas y copias. Ajusta Opciones ticket (Ticket automático, IVA incluido, Cajón activo), Periféricos (visor cliente, cajón portamonedas, puerto balanza, escáner, lector tarjetas, cajón electrónico), Asignación (tarifa, teclado, vendedor y usuario) y Literales ticket (1 al 9).',
        },
        {
          titulo: 'Ajustar impresoras por documento y opciones TPV en Datos Generales II',
          detalle:
            'En Datos Generales II configura la Asignación de impresoras para cada documento (albaranes, presupuestos, facturas, recibos, pedidos y etiquetas), las Opciones (Regreso a cajero, Cierre automático, Modo tableta, Ocultar menú en el TPV y el restaurante) y Datos adicionales (datáfono, nº terminal y Url QR).',
        },
        {
          titulo: 'Vincular este PC en Parámetros del puesto',
          detalle:
            'Abre Parámetros del puesto (/mantenimiento/puestos/parametros) para ver el Equipo, Empresa, Puesto y Almacén activos en este ordenador. Pulsa Configurar este equipo o Reconfigurar este equipo para cambiar la asignación.',
        },
      ],
      ejemplos: [
        {
          titulo: 'Cambiar un portátil de la tienda 01 a la caja de la tienda 02',
          escenario:
            'Trasladas un equipo de apoyo a otra tienda y necesitas que venda y descuente stock de la nueva sucursal.',
          resultado:
            'Entras en Parámetros del puesto, pulsas Reconfigurar este equipo, seleccionas la empresa/tienda 02 y el puesto correspondiente, y confirmas.',
        },
      ],
      consejos: [
        'En Descartes Electron la configuración del equipo se guarda en el disco del PC (limpiar la caché no la borra). En versión web se guarda en el servidor asociada al identificador de equipo.',
        'Si activas Ocultar menú en el TPV y el restaurante en Datos Generales II, la pantalla de TPV y restaurante se abrirá a pantalla completa sin menú lateral.',
      ],
    },
    {
      id: 'mant-formas-pago-impuestos',
      titulo: 'Formas de pago e impuestos',
      resumen:
        'Configuración de medios de cobro y pago, vencimientos, datos Factura-e e IBAN, así como tipos de IVA, recargo de equivalencia y cuentas contables.',
      rutas: ['/mantenimiento/formas-pago', '/mantenimiento/impuestos'],
      etiquetas: [
        'formas de pago',
        'cobro',
        'pago',
        'arqueo',
        'vencimientos',
        'factura-e',
        'iban',
        'impuestos',
        'iva',
        'recargo',
        'equivalencia',
        'exento',
      ],
      pasos: [
        {
          titulo: 'Crear o revisar Formas de pago',
          detalle:
            'En Formas de pago filtra por Código o Descripción y elige Activos, Todos o Inactivos. Pulsa Nuevo o Ficha e informa Código y Descripción (obligatorios).',
        },
        {
          titulo: 'Definir vencimientos, arqueo y clasificación',
          detalle:
            'En la pestaña Datos Generales ajusta Parámetros (Abreviación, Cambio, N. de Decimales, N. Vencimientos, Días Primer Vto., Días Entre Vtos, Copias Ticket y Orden), Opciones (como si cuenta para arqueo) y Clasificación (Tipo: Efectivo, Tarjeta, Cheque, Transferencia, Vale u Otros; Agrupación; Cobro o Pago C/P/A; Cuenta Contable y Nota).',
        },
        {
          titulo: 'Completar la pestaña Factura-e',
          detalle:
            'Si emites factura electrónica, abre la pestaña Factura-e y selecciona el código oficial de Forma Pago (del 01 Contado al 19 Pago mediante tarjeta) junto con el IBAN, entidad, oficina y dirección bancaria cuando proceda (por ejemplo, en transferencias).',
        },
        {
          titulo: 'Configurar tipos de IVA en Impuestos',
          detalle:
            'En Impuestos pulsa Nuevo o Ficha y completa en Datos Generales el Código, Descripción y % IVA (obligatorios), más % Rec (recargo de equivalencia), Cuentas contables (Cuenta Ctb., Intr. Soport., Intr. Reper., Id WEB) y las casillas R.E. A.G Y P., IVA EX. y Activo.',
        },
      ],
      ejemplos: [
        {
          titulo: 'Configurar transferencia bancaria para Factura-e',
          escenario:
            'Necesitas que las facturas electrónicas por transferencia incluyan el código 04 y la cuenta bancaria de tu empresa.',
          resultado:
            'Abres la forma de pago Transferencia, pasas a la pestaña Factura-e, seleccionas 04 - Transferencia (cuenta de la empresa), rellenas el IBAN y pulsas Guardar.',
        },
      ],
      consejos: [
        'Revisa que las formas de pago de caja (como efectivo o tarjeta) tengan marcada la opción de contar para arqueo para que cuadre el cierre diario.',
        'En Impuestos, si modificas porcentajes de un tipo ya usado en histórico, es preferible crear un código nuevo y dejar inactivo el antiguo.',
      ],
    },
    {
      id: 'mant-trabajadores-usuarios-roles',
      titulo: 'Trabajadores, usuarios y roles de permisos',
      resumen:
        'Gestión del personal de tienda y comerciales, definición de roles con su matriz de permisos por módulo y cuentas de usuario con acceso multitienda.',
      rutas: ['/mantenimiento/trabajadores', '/mantenimiento/usuarios', '/mantenimiento/roles'],
      etiquetas: [
        'trabajadores',
        'vendedores',
        'agentes',
        'operarios',
        'tecnicos',
        'comisiones',
        'horario',
        'usuarios',
        'contrasena',
        'roles',
        'permisos',
        'multitienda',
      ],
      pasos: [
        {
          titulo: 'Crear Roles y asignar su matriz de permisos',
          detalle:
            'En Roles pulsa Nuevo, introduce Código y Nombre, y guarda el rol. Con el rol ya creado, usa la matriz Permisos organizada por bloques (Mantenimiento, Compras, Etiquetas, Ventas, Facturación, Listados y TPV) para marcar las acciones permitidas o la casilla Todos, y pulsa Guardar permisos.',
        },
        {
          titulo: 'Dar de alta Usuarios y preferencias personales',
          detalle:
            'En Usuarios pulsa Nuevo o Ficha y rellena los campos obligatorios: Código, Nombre, Rol y Contraseña, más Activo. Puedes elegir Idioma, Color de tema, si muestra las Ayudas del menú y marcar las tiendas autorizadas en Otras tiendas.',
        },
        {
          titulo: 'Registrar Trabajadores vinculados a un usuario',
          detalle:
            'En Trabajadores pulsa Nuevo o Ficha y completa los campos obligatorios: Código, Descripción/Nombre, Usuario vinculado y al menos un tipo marcado (Agente, Vendedor, Operario o Técnico).',
        },
        {
          titulo: 'Completar comisiones, tarjeta y turnos del trabajador',
          detalle:
            'En la ficha del trabajador puedes añadir su porcentaje de Comisión, contraseña numérica en el alta, número de Tarjeta, concepto de descuadre (Con.Des), dos tramos de horario (Hora inicio / Hora final y Hora inicio 2 / Hora final 2) y Observaciones.',
        },
      ],
      ejemplos: [
        {
          titulo: 'Incorporar un nuevo cajero con acceso solo a TPV y ventas',
          escenario:
            'Entra una persona nueva en tienda que debe cobrar en caja pero no ver facturación ni configuración.',
          resultado:
            'Verificas o creas el rol Cajero en Roles con permisos en TPV y Ventas y pulsas Guardar permisos; después creas su cuenta en Usuarios con ese rol y, por último, su ficha en Trabajadores marcando Vendedor y vinculándola a ese usuario.',
        },
      ],
      consejos: [
        'En Roles, los cambios en la matriz de permisos se guardan con el botón Guardar permisos (independiente del botón Guardar de los datos básicos del rol).',
        'En Trabajadores la contraseña introducida en el alta debe ser exclusivamente numérica.',
      ],
    },
  ],
}
