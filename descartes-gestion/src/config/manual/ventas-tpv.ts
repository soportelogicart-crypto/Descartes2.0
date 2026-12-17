import type { CapituloManual } from './types'

export const capituloVentasTpv: CapituloManual = {
  id: 'ventas-tpv',
  numero: '3',
  titulo: 'Ventas y TPV',
  descripcion:
    'Operativa diaria de caja, cobros, fidelización, reimpresión, consulta rápida, albaranes, pedidos, arqueos, vales, encargos y análisis ABC.',
  guias: [
    {
      id: 'tpv-venta-cobro',
      titulo: 'TPV: venta rápida, cobro, fidelización y funciones de caja',
      resumen:
        'Flujo completo de venta en el terminal punto de venta: alta de líneas con teclado táctil o lector, cliente, cobro con efectivo, tarjeta o vales, fidelización y utilidades de caja.',
      rutas: ['/tpv'],
      etiquetas: [
        'tpv',
        'caja',
        'venta rápida',
        'ticket',
        'cobrar',
        'datáfono',
        'tarjeta',
        'efectivo',
        'cambio',
        'pago partido',
        'reimprimir',
        'fidelización',
        'puntos',
        'club',
        'vale regalo',
        'abono',
        'devolución',
        'ticket a factura',
        'espera',
        'cajón',
        'configurar botones',
      ],
      pasos: [
        {
          titulo: 'Abrir una venta y añadir artículos',
          detalle:
            'Pulsa NUEVA VENTA (si no hay ya una VENTA ABIERTA). Añade artículos tocando las teclas de grupos y productos del teclado táctil (usa ◄ ATRÁS o el icono de inicio para volver de grupo), pasando la pistola por el campo CODIGO / DESCRIPCION o pulsando BUSCAR o TECLADO. Si el artículo tiene complementos obligatorios u opcionales, el teclado te guiará con SIGUIENTE ► y SALIDA.',
        },
        {
          titulo: 'Ajustar cantidades, precios, descuentos y notas',
          detalle:
            'Antes de pulsar un artículo puedes marcar la CANTIDAD en el teclado numérico. Sobre cualquier línea seleccionada del panel izquierdo usa CANT +, CANT −, PRECIO, DTO., DESCRIPCIÓN, NOTA o BORRAR LÍNEA. Pulsa VER TICKET para revisar el ticket completo en pantalla o ANULAR VENTA para cancelar el ticket abierto.',
        },
        {
          titulo: 'Identificar al cliente (opcional)',
          detalle:
            'Pulsa CLIENTE para asignar un cliente habitual en lugar de la venta rápida. Si el cliente tiene carpeta compartida configurada aparecerá el botón CARPETA. Cuando hay cliente identificado y conexión activa, al cobrar el TPV comprueba automáticamente si dispone de vales de fidelización, puntos canjeables o saldo/vales del club (y ofrece el alta en el club si procede).',
        },
        {
          titulo: 'Cobrar, pagar a medias, usar vales o cobrar en datáfono',
          detalle:
            'Pulsa COBRAR. Selecciona el tipo de documento (TICKET, PRESUPUESTO, FACTURA o ALBARÁN si el cliente es de crédito) y la FORMA DE PAGO. Puedes pulsar EXACTO o teclear el importe entregado para calcular el cambio; si escribes un importe menor que el total se activa el pago partido y eliges la SEGUNDA FORMA DE PAGO. Si pagas con vale, introduce el Nº VALE y pulsa Comprobar (si falta diferencia, elige la forma de pago restante). Con forma de pago asociada a datáfono integrado, al pulsar COBRAR Y FINALIZAR el importe se envía al pinpad.',
        },
        {
          titulo: 'Imprimir, enviar por correo y reimprimir tickets',
          detalle:
            'Tras cerrar el cobro puedes imprimir o enviar el documento por correo desde la ventana VENTA FINALIZADA, o usar el botón REIMPRIMIR de la barra de confirmación para sacar de nuevo el último ticket. Desde OTRAS FUNCIONES → CONSULTA TICKETS puedes buscar tickets, facturas, albaranes, presupuestos o tickets sin conexión (OFF-) para verlos, pulsar REPETIR VENTA o abrir IMPRIMIR / EMAIL.',
        },
        {
          titulo: 'Usar OTRAS FUNCIONES en caja',
          detalle:
            'Abre OTRAS FUNCIONES para: guardar o recuperar ventas con TICKET EN ESPERA y RECUPERAR TICKET EN ESPERA; tramitar devoluciones con ABONO (y devolver al pinpad indicando AUT y los 4 últimos dígitos CLR del ticket original si se pagó con datáfono); emitir un VALE REGALO; convertir un ticket cobrado con TICKET A FACTURA; abrir el cajón con ABRIR CAJÓN; o personalizar el teclado táctil con CONFIGURAR BOTONES y NUEVO TECLADO.',
        },
      ],
      ejemplos: [
        {
          titulo: 'Cobro partido con vale de fidelización y tarjeta',
          escenario:
            'Un cliente habitual realiza una compra de 45,00 €, dispone de un vale de fidelización de 5,00 € y quiere pagar 20,00 € en efectivo y el resto con tarjeta.',
          resultado:
            'Al pulsar COBRAR, selecciona la forma de efectivo, escribe 20 en el teclado numérico y elige tarjeta como SEGUNDA FORMA DE PAGO. Al pulsar COBRAR Y FINALIZAR, acepta el aviso del vale de fidelización de 5,00 €; se cobra el resto en el datáfono y se emite el ticket con el descuento aplicado.',
        },
        {
          titulo: 'Poner una venta en espera para atender al siguiente cliente',
          escenario:
            'El cliente se olvida un producto en la tienda con 6 líneas ya pasadas en el ticket.',
          resultado:
            'Pulsa OTRAS FUNCIONES → TICKET EN ESPERA para liberar la caja, cobra al siguiente cliente y después entra en OTRAS FUNCIONES → RECUPERAR TICKET EN ESPERA para retomar la venta guardada.',
        },
      ],
      consejos: [
        'Sin conexión a internet no se puede cobrar con el datáfono integrado ni aplicar descuentos de fidelización o club; los tickets generados sin conexión llevan numeración provisional OFF- y pueden consultarse luego desde CONSULTA TICKETS.',
        'Si vas a hacer una devolución con tarjeta en datáfono, ten a mano el resguardo original para introducir el código AUT y los 4 últimos dígitos (CLR) cuando lo solicite el asistente.',
        'Para entrar en CONFIGURAR BOTONES o emitir un VALE REGALO necesitas tener permiso de edición en TPV.',
      ],
    },
    {
      id: 'tpv-consulta-rapida',
      titulo: 'TPV: consulta rápida de artículos y clientes',
      resumen:
        'Búsqueda rápida de precios de artículos por tarifa y datos de clientes desde el TPV, operativa tanto con conexión al servidor como con los datos locales del puesto.',
      rutas: ['/tpv/consulta'],
      etiquetas: [
        'tpv',
        'consulta',
        'sin conexión',
        'offline',
        'precios',
        'tarifa',
        'artículos',
        'clientes',
        'ean',
        'nif',
      ],
      pasos: [
        {
          titulo: 'Elegir la pestaña de consulta',
          detalle:
            'Selecciona la pestaña Artículos para consultar referencias, familias, IVA y precios, o la pestaña Clientes para buscar fichas por código, nombre, NIF, población, teléfono y tarifa asignada.',
        },
        {
          titulo: 'Escribir el texto de búsqueda',
          detalle:
            'Introduce al menos 2 caracteres en el buscador superior: código, EAN o descripción en Artículos; código, nombre, NIF o teléfono en Clientes. Los resultados aparecen automáticamente mientras escribes.',
        },
        {
          titulo: 'Cambiar la tarifa de precios',
          detalle:
            'En la pestaña Artículos puedes cambiar el selector Tarifa (de 1 a 9) para comprobar al instante el precio correspondiente a cada tarifa. Los artículos bloqueados se muestran atenuados en el listado.',
        },
        {
          titulo: 'Comprobar el origen de los datos',
          detalle:
            'Revisa el aviso bajo la cabecera: indica si estás consultando Datos del servidor o Datos locales (con fecha y hora de la última copia del puesto cuando trabajas sin conexión).',
        },
      ],
      ejemplos: [
        {
          titulo: 'Consultar un precio de tarifa 2 durante un corte de red',
          escenario:
            'Un cliente pregunta el precio de un artículo con tarifa 2 mientras el puesto trabaja sin conexión.',
          resultado:
            'Abre Consulta de clientes y artículos, deja activa la pestaña Artículos, cambia Tarifa a 2 y escanea o teclea el EAN. Verás el precio guardado en la última copia local del puesto.',
        },
      ],
      consejos: [
        'Si trabajas sin conexión, ten en cuenta que los datos locales corresponden a la última sincronización y pueden no reflejar cambios de precios recién hechos en el servidor.',
      ],
    },
    {
      id: 'ventas-listado-albaranes',
      titulo: 'Ventas: listado, nueva venta, ficha y finalización',
      resumen:
        'Consulta y filtrado de documentos de venta, creación de albaranes, presupuestos, tickets o facturas desde gestión, abonos y conversión de ticket a factura.',
      rutas: ['/ventas', '/ventas/nuevo', '/ventas/:empresa/:tipo/:albaran'],
      etiquetas: [
        'ventas',
        'albarán',
        'albaranes',
        'nueva venta',
        'presupuesto',
        'ticket',
        'factura',
        'finalizar',
        'tipificar',
        'a factura',
        'abonar',
        'comisiones',
        'pagos a cuenta',
        'código de barras',
        'venta rápida',
      ],
      pasos: [
        {
          titulo: 'Buscar ventas en el listado',
          detalle:
            'En Ventas usa el panel izquierdo Búsqueda para filtrar por Código de barras (lector tienda + albarán, que abre el documento directamente si pertenece a tu tienda), Tienda, Empresa creadora del pedido, fechas Desde/Hasta, Puesto (caja/TPV), Vendedor, Cliente, Tipo documento (Albarán, Presupuesto, Factura, Ticket) y Estado (B, D, F, G). También puedes escribir en la fila de filtros bajo cada columna (Albarán, Cliente y Factura consultan en toda la base de datos), ordenar clicando la cabecera y pulsar Limpiar filtros.',
        },
        {
          titulo: 'Crear una venta en 3 pasos',
          detalle:
            'Pulsa Nueva venta (o Nuevo en la barra de la ficha). Sigue el asistente: 1. Tienda, 2. Cliente (elige Buscar cliente, Nuevo cliente o Venta rápida con cliente ZZZZZZZZZ, donde nombre, NIF, teléfono y dirección se guardan solo en el documento) y 3. Artículos.',
        },
        {
          titulo: 'Añadir líneas, comisiones y pagos a cuenta',
          detalle:
            'Introduce códigos de artículo con Intro (o F4 para buscar), añade filas con + Linea, usa Ordenar por zona si las líneas llevan zona y teclea NO en el código para líneas de comentario. Si aplica, despliega Comisiones del documento para ajustar proveedor o comisionistas, registra pagos a cuenta en la cabecera y selecciona Entrega (Recogida o Mensajero) si el documento lleva sobre de encargo.',
        },
        {
          titulo: 'Finalizar y tipificar el documento',
          detalle:
            'Pulsa Guardar para conservar el borrador o Guardar y finalizar / Finalizar para tipificar el documento en la ventana Finalizar documento como Albarán, Presupuesto, Ticket o Factura. Si corresponde, indica un Adelanto parcial, selecciona la Forma de pago o cobra con vale usando Nº vale y Comprobar.',
        },
        {
          titulo: 'Consultar, duplicar, imprimir, abonar o pasar ticket a factura',
          detalle:
            'Desde una venta abierta usa la barra superior para navegar (|<, <, >, >|), Modificar, Borrar, Imprimir, duplicar el contenido en un albarán nuevo con Otra venta o generar una devolución con Abonar. En un ticket cerrado, pulsa Modificar para completar cliente, NIF y razón social si faltan y después A factura para crear el ticket negativo compensatorio y la factura de contado.',
        },
      ],
      ejemplos: [
        {
          titulo: 'Pasar un ticket de caja a factura de contado',
          escenario:
            'Un cliente vuelve al día siguiente con su ticket y pide factura con sus datos fiscales.',
          resultado:
            'Busca el ticket en Ventas (por código de barras o filtro Factura), ábrelo y pulsa A factura. Completa o selecciona cliente, NIF y razón social y confirma: se conserva el ticket original, se crea un ticket negativo que lo compensa y se emite la factura de contado sin volver a cobrar ni mover stock.',
        },
      ],
      consejos: [
        'Para clientes de contado (forma de pago con cobro de arqueo) no se permite cerrar como albarán salvo documentos de encargo con sobre; el sistema avisará en el diálogo Finalizar documento.',
        'Si el cliente no tiene NIF y razón social válidos, solo podrás finalizar como Ticket o Presupuesto hasta completar los datos fiscales.',
        'Al pasar el lector de código de barras en Ventas, si el albarán pertenece a otra tienda la app te avisará en pantalla en lugar de abrirlo por error.',
      ],
    },
    {
      id: 'ventas-pedidos-clientes',
      titulo: 'Pedidos de clientes: alta, pies, pagos a cuenta y paso a albarán',
      resumen:
        'Gestión del ciclo de pedidos de clientes: búsqueda, creación con reserva de número, textos de pie reutilizables, comisiones, pagos a cuenta y generación de albaranes.',
      rutas: ['/ventas/pedidos', '/ventas/pedidos/nuevo', '/ventas/pedidos/:empresa/:pedido'],
      etiquetas: [
        'pedidos',
        'pedido cliente',
        'nuevo pedido',
        'pies',
        'pies de presupuesto',
        'observaciones',
        'pagos a cuenta',
        'a servir',
        'generar albarán',
        'todo pendiente',
        'comisiones',
        'csv',
      ],
      pasos: [
        {
          titulo: 'Filtrar pedidos y exportar listados',
          detalle:
            'En Pedidos filtra por Tienda, fechas Desde/Hasta, Puesto (caja/TPV), Vendedor, Cliente, Referencia, Referencia del cliente, Código postal, Situación (Abierto o Cerrado) o marca la casilla Pendientes de servir. Pulsa Buscar, haz doble clic en una fila para abrirla o usa Listado y Comisiones para descargar los datos en CSV.',
        },
        {
          titulo: 'Crear un pedido reservando número',
          detalle:
            'Pulsa Nuevo pedido. En el paso 1. Tienda elige la tienda y pulsa Intro o Reservar nº para asignar el número de pedido. En 2. Cliente pulsa Intro o Buscar cliente y luego pasa a 3. Líneas para introducir los artículos.',
        },
        {
          titulo: 'Configurar cabecera, pies reutilizables, comisiones y pagos a cuenta',
          detalle:
            'En la pestaña Datos completa observaciones y gestiona textos de pie frecuentes con Guardar pie (indicando un nombre) y Eliminar. Una vez guardado el pedido, añade entregas en el panel de pagos a cuenta para ver el importe A cuenta y el Pendiente cobro. Si intervienen comisionistas, abre la pestaña Comisiones para indicar proveedor e importe fijo o hasta dos trabajadores con porcentaje o importe.',
        },
        {
          titulo: 'Editar líneas y preparar las cantidades a servir',
          detalle:
            'En modo edición utiliza Nueva línea, Ordenar por zona y Rellenar a servir (o edita manualmente la columna A servir en cada fila). También puedes exportar el detalle del pedido con Excel y guardar los cambios con Grabar pedido.',
        },
        {
          titulo: 'Generar el albarán de venta',
          detalle:
            'Con el pedido guardado y abierto, pulsa Generar albarán (o Albarán en la barra superior) para servir las cantidades indicadas en la columna A servir, o pulsa Todo pendiente para generar el albarán con todo lo que quede por servir. Cuando exista una venta generada verás el enlace en Última venta.',
        },
      ],
      ejemplos: [
        {
          titulo: 'Servir un pedido en dos entregas parciales',
          escenario:
            'Un pedido tiene 10 unidades solicitadas, pero hoy solo se entregan 4 y el cliente dejó 100,00 € a cuenta.',
          resultado:
            'Anota 4 en la columna A servir, pulsa Grabar pedido y luego Generar albarán. El pedido sigue ABIERTO con 6 unidades pendientes; cuando llegue el resto, pulsa Todo pendiente para generar el segundo albarán.',
        },
      ],
      consejos: [
        'Guarda siempre el pedido antes de pulsar Generar albarán; mientras estés en modo edición el botón de paso a albarán permanece deshabilitado.',
        'Un pedido en estado CERRADO no permite generar nuevos albaranes.',
      ],
    },
    {
      id: 'ventas-arqueo-caja',
      titulo: 'Arqueo de caja y desglose de arqueo',
      resumen:
        'Recuento de caja por puesto y sesión, registro de entradas y salidas de efectivo, cierre con fondo inicial y consulta detallada o resumida del desglose de arqueo.',
      rutas: ['/ventas/arqueo', '/ventas/arqueo/desglose'],
      etiquetas: [
        'arqueo',
        'cierre de caja',
        'sesión',
        'entrado',
        'acumulado',
        'descuadre',
        'entrada de caja',
        'salida de caja',
        'fondo inicial',
        'salida a banco',
        'cajón',
        'desglose de arqueo',
        'térmica',
      ],
      pasos: [
        {
          titulo: 'Consultar la sesión de caja',
          detalle:
            'En Arqueo de caja selecciona el Puesto (la Tienda arqueo se toma automáticamente del puesto) y el número de Sesión, y pulsa Consultar. Verás el estado (Abierta, Abierta (arqueada) o Cerrada), fechas de inicio y fin, cajero y contadores de tickets, facturas, entradas y salidas.',
        },
        {
          titulo: 'Registrar entradas o salidas de caja durante el turno',
          detalle:
            'Con la sesión abierta pulsa Entrada de caja para registrar una Entrada efectivo o un Vale regalo, o Salida de caja para anotar Pagos o una Salida de efectivo (imprime comprobante en la impresora de tickets). También dispones de Abrir cajón para el cajón físico conectado a la impresora.',
        },
        {
          titulo: 'Introducir el recuento físico',
          detalle:
            'Pulsa Introducir arqueo (o Repetir arqueo si necesitas corregirlo antes del cierre) y teclea el importe real en la columna Entrado para cada forma de pago. Si usas cajón electrónico compatible (Cashlogy, PayDesk u OPOS), pulsa Leer cajón. Revisa Acumulado (teórico), Entrado (recuento) y Diferencia (Entrado − Acumulado) y pulsa Confirmar Entrado.',
        },
        {
          titulo: 'Cerrar la sesión de caja',
          detalle:
            'Pulsa Cerrar sesión. En el diálogo Cerrar sesión de caja revisa el descuadre de efectivo, elige la Forma de pago efectivo e indica la Salida a banco y la Salida a siguiente sesión (fondo inicial), que pasará automáticamente como entrada en la nueva sesión.',
        },
        {
          titulo: 'Imprimir y exportar el arqueo o consultar el desglose',
          detalle:
            'Desde Arqueo de caja puedes sacar Imprimir pantalla, Informe PDF, Excel o Imprimir térmica. Para auditoría detallada entra en Desglose de arqueo, configura Opciones (Formato Desglosado o Resumido, Subtotal por Fecha, Puesto, Sesión o Vendedor, Reservas y Albaranes) e Intervalos (tienda, puesto, sesión, fecha, vendedor, cliente, albarán y forma de pago), pulsa Consultar y exporta con Imprimir (térmica), PDF / A4 o Excel.',
        },
      ],
      ejemplos: [
        {
          titulo: 'Cierre diario dejando fondo para el día siguiente',
          escenario:
            'Al terminar la jornada el acumulado en efectivo es 650,00 €, el recuento físico coincide y se dejan 150,00 € de cambio en caja retirando 500,00 € para banco.',
          resultado:
            'Pulsa Introducir arqueo, confirma 650,00 € en efectivo con Confirmar Entrado y luego pulsa Cerrar sesión indicando 500,00 en Salida a banco y 150,00 en Salida a siguiente sesión (fondo inicial). La siguiente sesión arranca con 150,00 € registrados como entrada.',
        },
      ],
      consejos: [
        'Las formas de pago que no cuentan para arqueo aparecen atenuadas y no se suman en los totales de Acumulado, Entrado ni Diferencia.',
        'Las acciones Introducir arqueo, Repetir arqueo, Entrada/Salida de caja y Cerrar sesión dependen de tus permisos en el módulo de arqueo y del estado de la sesión.',
      ],
    },
    {
      id: 'ventas-situacion-control',
      titulo: 'Situación de ventas, cobros y pagos y diario de anulaciones',
      resumen:
        'Pantallas de control y seguimiento diario: totales rápidos de caja por sesión o fechas, listado de movimientos de cobro y pago y registro de líneas anuladas en TPV.',
      rutas: ['/ventas/situacion', '/ventas/cobros-pagos', '/ventas/anulaciones'],
      etiquetas: [
        'situación de ventas',
        'totales caja',
        'efectivo',
        'cobros y pagos',
        'movimientos',
        'anulaciones',
        'diario de anulaciones',
        'cajero',
        'motivo',
      ],
      pasos: [
        {
          titulo: 'Consultar la situación de ventas',
          detalle:
            'En Situación de ventas elige Buscar por Sesión o Fechas, selecciona un Puesto concreto o Todos e indica el número de Sesión o el rango Desde/Hasta. Pulsa Consultar para ver el resumen de Tickets, Facturas, el primer Total, Albaranes, el segundo Total, el Efectivo acumulado y la tabla de sesiones o puestos.',
        },
        {
          titulo: 'Revisar el listado de Cobros y Pagos',
          detalle:
            'En Cobros y Pagos filtra por Tipo (Todos, Cobro o Pago), Forma pago, Puesto y fechas Desde/Hasta y pulsa Buscar. La tabla clasifica los movimientos según la configuración de la forma de pago (C = cobro, P = pago) y muestra importe, fecha, puesto, empresa, tipo de documento y albarán.',
        },
        {
          titulo: 'Auditar el Diario de anulaciones',
          detalle:
            'En Diario de anulaciones filtra por fechas Desde/Hasta, código de Cajero y Motivo y pulsa Buscar. Esta pantalla es de solo consulta y muestra las líneas anuladas desde el TPV con fecha, artículo, cantidad, importe, motivo, cajero, puesto, mesa y sesión.',
        },
      ],
      ejemplos: [
        {
          titulo: 'Comprobar la recaudación de todos los puestos en un fin de semana',
          escenario:
            'Quieres saber cuántos tickets, facturas y efectivo han sumado todas las cajas del viernes al domingo.',
          resultado:
            'Abre Situación de ventas, cambia Buscar por a Fechas, selecciona Puesto: Todos, fija Desde y Hasta en esas fechas y pulsa Consultar. Obtendrás los totales consolidados y el desglose por cada sesión iniciada en ese periodo.',
        },
      ],
      consejos: [
        'En Situación de ventas por fechas se suman las sesiones que empiezan dentro del rango seleccionado (mostrando hasta las 300 más recientes en la tabla de detalle).',
        'Si en Cobros y Pagos aparece el aviso de límite de resultados, acota el rango de fechas o selecciona un puesto o forma de pago concretos.',
      ],
    },
    {
      id: 'ventas-vales-encargos',
      titulo: 'Liquidación de vales y seguimiento de encargos',
      resumen:
        'Control, reimpresión y liquidación por lote de vales pendientes, y seguimiento de encargos generados en ventas con etiquetas de sobre y transporte.',
      rutas: ['/ventas/vales', '/ventas/encargos'],
      etiquetas: [
        'vales',
        'liquidación de vales',
        'vale regalo',
        'vale compra',
        'fidelización',
        'saldo pendiente',
        'encargos',
        'sobre',
        'etiquetas',
        'transporte',
        'entregar',
      ],
      pasos: [
        {
          titulo: 'Buscar y reimprimir vales pendientes',
          detalle:
            'En Liquidación de vales filtra por fechas Desde/Hasta, Empresa y Cliente y pulsa Buscar. Se listan únicamente los vales pendientes (regalo, compra y fidelización). Pulsa Imprimir en una fila o marca varios vales y usa Imprimir seleccionados para reimprimirlos en la impresora de tickets del puesto con su saldo pendiente actual.',
        },
        {
          titulo: 'Liquidar vales por lote',
          detalle:
            'Marca las casillas de los vales pendientes que quieras dar por liquidados y pulsa Liquidar seleccionados. En la ventana Liquidar vales escribe el Motivo operador obligatorio, revisa la Fecha liquidación y confirma.',
        },
        {
          titulo: 'Buscar encargos y revisar su situación',
          detalle:
            'En Seguimiento de encargos pasa el lector por la etiqueta del sobre o escribe albarán, cliente o teléfono en Buscar, y filtra con Todos, Pendientes o Entregados. Cada fila muestra el código de barras, sobres, cliente, importe, A cuenta, Pendiente, tipo de trabajo (Revelado o Impresión y Recogida o Mensajero) y situación.',
        },
        {
          titulo: 'Abrir el albarán, reimprimir etiquetas o entregar el encargo',
          detalle:
            'Usa los botones de acción de cada encargo: Albarán abre la venta asociada para cobrar o revisar; Etiquetas permite seleccionar y reimprimir etiquetas de sobres; Entregar marca el encargo como entregado al cliente tras confirmación; y Transporte imprime la etiqueta de envío cuando la modalidad es Mensajero y está pendiente de entrega.',
        },
      ],
      ejemplos: [
        {
          titulo: 'Entregar un encargo con pago pendiente',
          escenario:
            'Un cliente acude a recoger su sobre de revelado, que aún tiene importe pendiente de cobro.',
          resultado:
            'Escanea la etiqueta en Seguimiento de encargos, pulsa Albarán para finalizar y cobrar el pendiente en la venta, y vuelve a Seguimiento de encargos para pulsar Entregar y dejarlo cerrado.',
        },
      ],
      consejos: [
        'En Liquidación de vales no aparecen los movimientos internos de caja (I/S/P), solo vales pendientes de regalo, compra y fidelización; los vales ya liquidados o caducados no se pueden seleccionar.',
        'Si necesitas reimprimir un vale, asegúrate de que el equipo tiene un puesto configurado con impresora de tickets.',
        'Los encargos nacen siempre desde una venta con artículos marcados con sobre; si escaneas en Seguimiento de encargos una etiqueta de otra tienda, el sistema te avisará de que el sobre no pertenece a esta tienda.',
      ],
    },
    {
      id: 'ventas-abc-analisis',
      titulo: 'ABC de ventas por dimensión',
      resumen:
        'Informes de análisis ABC de ventas agrupados por vendedores, artículos, familias, clientes, proveedores, horas, días de la semana, semanas y otras dimensiones.',
      rutas: ['/ventas/abc', '/ventas/abc/:dimension', '/listados/abc-ventas', '/listados/abc-ventas/:dimension'],
      etiquetas: [
        'abc',
        'abc ventas',
        'análisis ventas',
        'ranking',
        'margen',
        'vendedores',
        'artículos',
        'familias',
        'clientes',
        'horas',
        'semanal',
        'días de la semana',
        'excel',
      ],
      pasos: [
        {
          titulo: 'Seleccionar la dimensión de análisis',
          detalle:
            'Accede a ABC de ventas y elige la dimensión que quieras analizar: Días de la semana, Semanal, Horas, Macrofamilias, Familias, Subfamilias, Artículos, Agrupaciones, Clientes, Proveedores, Secciones, Subsecciones, Perfiles o Vendedor. Puedes volver al selector en cualquier momento con ← ABC de ventas.',
        },
        {
          titulo: 'Configurar opciones de cálculo y presentación',
          detalle:
            'En el bloque Opciones ajusta el Orden, Divisa, Iva, Valor, Tipo venta y las opciones específicas de la dimensión elegida (por ejemplo, Agrupación y Formato en artículos o clientes, Intervalo y Gráfico por en horas, o Desglose y Día semana en informes temporales).',
        },
        {
          titulo: 'Acotar los intervalos de filtrado',
          detalle:
            'Rellena los intervalos Desde/Hasta disponibles para esa dimensión (fechas de venta o facturación, tiendas, artículos, familias, clientes, vendedores, puestos, sesiones, tarifas o importes) y genera el informe.',
        },
        {
          titulo: 'Imprimir o exportar a Excel',
          detalle:
            'Cuando el informe tenga datos, utiliza Excel (CSV) para descargarlo en hoja de cálculo o Imprimir para obtener la versión imprimible.',
        },
      ],
      ejemplos: [
        {
          titulo: 'Analizar los artículos con mayor margen de una familia en el último mes',
          escenario:
            'Quieres identificar los artículos más rentables de una familia concreta durante el mes pasado.',
          resultado:
            'Entra en ABC de ventas → Artículos, selecciona Orden por margen, acota las fechas Desde/Hasta y el intervalo de Familia, genera el informe y expórtalo con Excel (CSV).',
        },
      ],
      consejos: [
        'Las rutas antiguas /ventas/abc redirigen automáticamente al hub de /listados/abc-ventas conservando la dimensión elegida.',
        'Cada dimensión del ABC de ventas tiene su propio permiso de consulta; si no ves alguna opción, revisa los permisos de tu rol.',
      ],
    },
  ],
}
