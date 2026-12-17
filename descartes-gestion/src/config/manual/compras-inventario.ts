import type { CapituloManual } from './types'

export const capituloComprasInventario: CapituloManual = {
  id: 'compras-inventario',
  numero: '5',
  titulo: 'Compras, Inventario y Etiquetas',
  descripcion:
    'Gestión de albaranes de compra, recepción de stock pendiente, pedidos a proveedor, consulta de facturas, recuento de inventario y cola de etiquetas.',
  guias: [
    {
      id: 'compras-albaranes-listado',
      titulo: 'Albaranes de compra: búsqueda y consulta',
      resumen:
        'Cómo localizar albaranes de compra en el listado general, filtrar por proveedor o número y distinguir su estado de stock o contabilidad.',
      rutas: ['/compras', '/compras/albaranes'],
      etiquetas: [
        'compras',
        'albaranes',
        'albaran de compra',
        'entradas',
        'mercancia',
        'proveedor',
        'su albaran',
        'flags',
        'devolucion',
        'stock',
      ],
      pasos: [
        {
          titulo: 'Acceder al listado de albaranes',
          detalle:
            'Al entrar en Compras se abre directamente Albaranes de compra con la tienda de tu puesto preseleccionada y el rango de fechas del año en vigor.',
        },
        {
          titulo: 'Aplicar filtros en el panel Búsqueda',
          detalle:
            'En el panel izquierdo puedes filtrar por Tienda, fechas Desde y Hasta, Proveedor (escribiendo código o nombre, o usando la lupa para abrir Buscar proveedor), Almacén, Albarán y Su albarán, y pulsar Buscar.',
        },
        {
          titulo: 'Filtrar y ordenar desde las columnas de la tabla',
          detalle:
            'Escribe en la casilla bajo cada cabecera para afinar resultados y pulsa el título de una columna para ordenar. Las columnas Albarán, Su alb. y Proveedor consultan toda la base de datos; el resto filtra las filas ya cargadas. Pulsa Limpiar filtros para restablecerlas.',
        },
        {
          titulo: 'Interpretar la columna Flags y abrir la ficha',
          detalle:
            'En la columna Flags verás los indicadores del documento: Dev (albarán de devolución o abono), Stock (existencias ya actualizadas) y Ctb (traspasado a contabilidad). Haz clic en el número de albarán o doble clic en la fila para abrir su ficha, o pulsa Nuevo albarán para registrar una entrada.',
        },
      ],
      ejemplos: [
        {
          titulo: 'Localizar un albarán por la referencia del proveedor',
          escenario:
            'Un proveedor te reclama el documento ALB-2026-884 y no recuerdas la fecha exacta de entrada.',
          resultado:
            'Vacía o amplía las fechas si es de otro ejercicio, escribe 884 en Su albarán o directamente en el filtro de la columna Su alb. y pulsa en el número de albarán para abrir la ficha.',
        },
      ],
      consejos: [
        'Si el albarán que buscas es de otro ejercicio, revisa los campos Desde y Hasta porque por defecto muestran del 1 de enero al 31 de diciembre del año en curso.',
        'Los albaranes con el indicador Ctb ya están traspasados a contabilidad y se abrirán en modo solo lectura.',
      ],
    },
    {
      id: 'compras-albaran-ficha',
      titulo: 'Crear, editar y gestionar un albarán de compra',
      resumen:
        'Alta guiada de albaranes de compra, importación de líneas desde PDF o CSV, trazabilidad del empleado, transporte, actualización de stock, abonos y generación de etiquetas.',
      rutas: ['/compras/albaranes/nuevo'],
      etiquetas: [
        'nuevo albaran',
        'albaran compra',
        'empleado',
        'cajero',
        'importar pdf',
        'csv',
        'transporte',
        'margen',
        'pvp',
        'actualizar stock',
        'recuperar',
        'abonar',
        'devolucion',
        'venta cliente',
        'etiquetas',
      ],
      pasos: [
        {
          titulo: 'Completar el alta guiada en tres pasos',
          detalle:
            'Al pulsar Nuevo albarán sigue los pasos de la barra superior: 1. Tienda (confirma la tienda y pulsa Continuar), 2. Proveedor (escribe el código o pulsa Buscar proveedor / F4) y 3. Líneas. El número de albarán se asigna al pulsar Guardar.',
        },
        {
          titulo: 'Rellenar la cabecera y el empleado responsable',
          detalle:
            'Completa Fecha, Su albarán, Almacén, Proyecto y Observaciones. En el campo Empleado indica quién recepciona la mercancía (puedes buscarlo con la lupa) para mantener la trazabilidad. En Más datos de la compra puedes introducir Transporte, Bruto + trans. o Coef. transporte y revisar Imp. + transporte, Total a PVP y % Margen.',
        },
        {
          titulo: 'Introducir líneas manualmente o importar PDF / CSV',
          detalle:
            'Pulsa F3 para saltar a las líneas o usa + Línea. En Artículo escribe el código o EAN y pulsa Intro (o F4 para buscar); si no existe, la app te ofrecerá darlo de alta. Completa Almacén de línea, Lote, Cant., Precio y descuentos (Dto1, Dto2, Dto3). También puedes arrastrar un PDF digital o CSV a la zona Arrastre el albarán del proveedor aquí para validar y volcar las líneas.',
        },
        {
          titulo: 'Revisar avisos de coste, PVP y guardar',
          detalle:
            'Si el proveedor no coincide con el habitual del artículo o si cambia el coste respecto a la referencia, el sistema te preguntará si deseas actualizar el proveedor habitual o modificar el precio de venta (PVP). En edición, cada línea se graba al completarla y el botón Guardar actualiza la cabecera.',
        },
        {
          titulo: 'Actualizar stock, recuperar o realizar acciones posteriores',
          detalle:
            'Con el albarán guardado, pulsa Actualizar para aplicar las entradas (o salidas si es devolución) en el stock del almacén y del mes de la fecha del albarán. Si necesitas corregirlo después, usa Recuperar para revertir el stock y desbloquearlo (siempre que no esté en TrasCtb).',
        },
        {
          titulo: 'Imprimir, abonar, generar venta o enviar a etiquetas',
          detalle:
            'Desde la barra superior puedes Imprimir en A4, pulsar Abonar para crear un albarán de devolución seleccionando las líneas, o Borrar si aún no está actualizado ni contabilizado. Cuando el albarán está actualizado también puedes pulsar Venta cliente para generar una venta a PVP de tarifa, y desde el bloque de líneas pulsar Etiquetas para encolar sus artículos y Ver cola para abrir Etiquetas.',
        },
      ],
      ejemplos: [
        {
          titulo: 'Recepcionar un albarán con portes e imprimir sus etiquetas',
          escenario:
            'Recibes un envío de 15 referencias con un PDF del proveedor y 18,50 EUR de transporte.',
          resultado:
            'Tras indicar tienda, proveedor y empleado, arrastras el PDF a la zona de importación, revisas las líneas volcadas, anotas 18,50 en Transporte dentro de Más datos de la compra, guardas y pulsas Actualizar para sumar el stock y Etiquetas para enviar los artículos a la cola de impresión.',
        },
      ],
      consejos: [
        'Antes de arrastrar un PDF o CSV de proveedor debes haber seleccionado el proveedor en la cabecera; de lo contrario la zona de importación no estará disponible.',
        'Al guardar un albarán de compra el stock no cambia automáticamente: debes pulsar Actualizar en la ficha o hacerlo desde Pendientes de stock.',
        'Si activas transporte en cabecera, el sistema te avisará de que el coste del transporte se repercutirá en el Precio CT de todas las líneas al guardar.',
      ],
    },
    {
      id: 'compras-pendientes-stock',
      titulo: 'Recepción de albaranes pendientes de stock',
      resumen:
        'Bandeja dedicada a los albaranes de compra registrados que todavía no han sumado o restado existencias en el almacén.',
      rutas: ['/compras/pendientes-stock'],
      etiquetas: [
        'pendientes de stock',
        'pendientes stock',
        'actualizar stock',
        'recepcion',
        'entradas pendientes',
        'almacen',
        'stock',
      ],
      pasos: [
        {
          titulo: 'Abrir la bandeja Pendientes de actualizar stock',
          detalle:
            'Accede a Pendientes de stock dentro de Compras. La vista muestra únicamente los albaranes sin stock aplicado y deja los campos Desde y Hasta vacíos para que no queden documentos antiguos ocultos.',
        },
        {
          titulo: 'Filtrar por tienda, almacén o proveedor',
          detalle:
            'Utiliza el panel Búsqueda o los filtros de columna para localizar los albaranes pendientes de una tienda, un almacén o un proveedor concreto.',
        },
        {
          titulo: 'Revisar la ficha antes de aplicar stock si es necesario',
          detalle:
            'Haz clic en el número de albarán o doble clic en la fila para abrir la ficha en modo revisión. Si necesitas ajustar cantidades, precios o almacén, pulsa Modificar, guarda los cambios y después aplica el stock.',
        },
        {
          titulo: 'Confirmar la actualización de stock',
          detalle:
            'Pulsa el botón Actualizar en la columna Stock del listado (o en la barra superior de la ficha) y confirma el aviso. El stock se aplica en el almacén de cada línea y en el mes de la fecha del albarán, y el documento desaparece de la bandeja de pendientes.',
        },
      ],
      ejemplos: [
        {
          titulo: 'Validar la mercancía recepcionada al final de la jornada',
          escenario:
            'Durante la mañana se han dado de alta tres albaranes en borrador mientras se comprobaban las cajas físicamente.',
          resultado:
            'Entras en Pendientes de stock, abres el albarán que tenía una diferencia de cantidad para corregirlo y luego pulsas Actualizar en los tres documentos para incorporar las existencias al almacén.',
        },
      ],
      consejos: [
        'Una vez actualizado el stock, el albarán queda bloqueado en situación ACTUALIZADO; si detectas un error después, ábrelo desde Albaranes de compra y pulsa Recuperar.',
        'Si un albarán aparece marcado como Ctb (traspasado a contabilidad), el botón Actualizar queda deshabilitado.',
      ],
    },
    {
      id: 'compras-pedidos-proveedor',
      titulo: 'Pedidos a proveedor y recepción de mercancía',
      resumen:
        'Cómo crear y consultar pedidos a proveedor, controlar su situación (pendiente, parcial o servido) y generar albaranes de compra al recibir la mercancía.',
      rutas: ['/compras/pedidos', '/compras/pedidos/nuevo'],
      etiquetas: [
        'pedidos',
        'pedido a proveedor',
        'compras pedidos',
        'recibir pedido',
        'recepcion parcial',
        'pendiente',
        'parcial',
        'servido',
      ],
      pasos: [
        {
          titulo: 'Consultar y filtrar pedidos a proveedor',
          detalle:
            'En Pedidos a proveedor utiliza el panel Búsqueda para filtrar por Tienda, Desde, Hasta, Proveedor, Almacén, Pedido y Situación (Pendiente, Parcial o Servido). En la tabla, las columnas Pedido y Proveedor buscan en toda la base de datos.',
        },
        {
          titulo: 'Crear un nuevo pedido guiado',
          detalle:
            'Pulsa Nuevo pedido y completa los tres pasos: 1. Tienda (Continuar), 2. Proveedor (Buscar proveedor o F4) y 3. Líneas. En la cabecera puedes indicar Fecha, F. máx. recep., Almacén, Vendedor, Observaciones y, en Más datos del pedido, Observaciones internas.',
        },
        {
          titulo: 'Añadir artículos y guardar el pedido',
          detalle:
            'Al pasar a las líneas la cabecera se pliega para dejar más espacio (puedes reabrirla con Cabecera u Ocultar cabecera). Introduce cada artículo con código + Intro o F4, la cantidad Pedida, Precio y % Dto, y pulsa Guardar para asignar el número de pedido. También puedes usar Imprimir para sacar el documento en A4.',
        },
        {
          titulo: 'Recibir mercancía y generar el albarán de compra',
          detalle:
            'En un pedido Pendiente o Parcial (fuera del modo edición), pulsa Recibir para abrir Generar albarán de compra. Indica Fecha albarán, Su albarán y Almacén, ajusta la columna A recibir (o usa Todo el pendiente / Limpiar) y pulsa Crear albarán.',
        },
      ],
      ejemplos: [
        {
          titulo: 'Recepción parcial de un pedido',
          escenario:
            'Pediste 20 unidades de un artículo y el proveedor entrega hoy solo 12.',
          resultado:
            'Pulsas Recibir en el pedido, escribes 12 en A recibir y pulsas Crear albarán. Se genera el albarán de compra por esas 12 unidades y el pedido pasa a situación Parcial con 8 unidades pendientes para una próxima recepción.',
        },
      ],
      consejos: [
        'La cantidad Servida solo se actualiza mediante el botón Recibir; no se edita a mano en las líneas.',
        'Las líneas que ya tienen cantidad servida mayor que cero no se pueden eliminar ni cambiar de artículo, y cuando el pedido pasa a Servido queda en modo solo lectura.',
        'Recuerda que el albarán de compra creado al recibir el pedido debe actualizar su stock para incrementar las existencias del almacén.',
      ],
    },
    {
      id: 'compras-facturas-proveedor',
      titulo: 'Facturas de proveedor (consulta)',
      resumen:
        'Cómo buscar facturas de proveedor registradas y revisar su cabecera, desglose de bases imponibles e IVA y calendario de vencimientos.',
      rutas: ['/compras/facturas'],
      etiquetas: [
        'facturas compra',
        'facturas proveedor',
        'bases',
        'iva',
        'recargo',
        'vencimientos',
        'su factura',
        'pagos proveedor',
      ],
      pasos: [
        {
          titulo: 'Filtrar el listado de facturas de proveedor',
          detalle:
            'En Facturas de proveedor define el intervalo de fechas Desde y Hasta (por defecto muestra la fecha de hoy) y, si lo necesitas, filtra por Proveedor (con lupa), Factura, Su factura o Estado. Pulsa Buscar para consultar.',
        },
        {
          titulo: 'Revisar el resumen del listado',
          detalle:
            'La tabla muestra Fecha, Factura, Su factura, Proveedor, Estado, F.Pago y la suma de Base. Usa la paginación inferior si hay varias páginas de resultados.',
        },
        {
          titulo: 'Abrir el detalle de una factura',
          detalle:
            'Haz clic en el número de factura o doble clic en la fila para abrir su ficha en modo solo lectura. Verás tres bloques: Cabecera (números, fecha, estado, proveedor y forma de pago), Bases e IVA (Base imponible, % IVA, % Recargo y Cuota IVA) y Vencimientos (fecha, importe y estado de hasta seis vencimientos). Pulsa Listado para volver.',
        },
      ],
      ejemplos: [
        {
          titulo: 'Comprobar los vencimientos de una factura recibida',
          escenario:
            'Necesitas confirmar en qué fechas y por qué importes vencen los pagos de la factura 1045 de un proveedor.',
          resultado:
            'Amplías el rango de fechas en Facturas de proveedor, buscas 1045 en el campo Factura, abres la ficha y consultas la tabla Vencimientos con cada fecha, importe y estado.',
        },
      ],
      consejos: [
        'Esta pantalla es de consulta (solo lectura): permite verificar bases, cuotas de IVA y vencimientos, pero no crear ni modificar facturas de proveedor.',
        'Al abrir el listado, Desde y Hasta toman por defecto el día actual; amplía las fechas si no aparecen facturas de días anteriores.',
      ],
    },
    {
      id: 'inventario-recuento',
      titulo: 'Recuento de inventario y regularización de stock',
      resumen:
        'Cómo congelar el stock de un almacén, contar unidades manualmente, en papel o con lectura por foto/PDF, revisar diferencias en vista previa y regularizar las existencias.',
      rutas: ['/inventario'],
      etiquetas: [
        'inventario',
        'recuento',
        'stock',
        'regularizar',
        'congelar stock',
        'hoja de recuento',
        'ocr',
        'foto',
        'pdf',
        'diferencias',
        'almacen',
      ],
      pasos: [
        {
          titulo: 'Seleccionar almacén y filtros de congelación',
          detalle:
            'En Recuento de inventario elige el Almacén de la tienda activa. En Opciones configura Excluir bajas (Sí o No) y Reservas (No añadir o Añadir como inventariadas). Si solo quieres inventariar una parte del catálogo, acota los Intervalos (Familia, Subfamilia, Agrupación, Artículo o Proveedor) usando los campos Desde y Hasta con su lupa.',
        },
        {
          titulo: 'Congelar el stock del almacén',
          detalle:
            'Pulsa Congelar stock y confirma el aviso. El sistema toma la foto del stock actual de los artículos incluidos en el filtro para empezar el recuento.',
        },
        {
          titulo: 'Anotar cantidades manualmente o imprimir la hoja de recuento',
          detalle:
            'Para contar directo en pantalla o con lector, introduce Artículo / EAN y Cantidad y pulsa Añadir. Si prefieres contar en papel, pulsa Hoja de recuento, elige si quieres Mostrar stock teórico y cómo ordenar dentro de cada familia (Código o Descripción) y pulsa Imprimir hoja.',
        },
        {
          titulo: 'Cargar una hoja rellenada a mano con foto o PDF',
          detalle:
            'Pulsa Leer hoja (foto / PDF) para abrir el asistente de lectura. Usa Seleccionar fotos o PDF o Hacer foto con cámara (hasta 20 páginas), pulsa Interpretar y revisa las filas detectadas (las dudosas quedan marcadas). Elige si deseas Fijar cantidad contada o Sumar a lo ya contado y aplica el lote al recuento.',
        },
        {
          titulo: 'Corregir líneas y revisar la Vista previa',
          detalle:
            'Marca Solo con diferencia para centrarte en los descuadres o usa el botón Corregir en una fila (Guardar, Sin contar o Cancelar). Antes de cerrar, pulsa Vista previa para calcular los cambios frente al stock real actual (Congelado, Stock real, Contado, Diferencia e Importe a precio medio); desde ahí puedes Imprimir informe o Exportar CSV.',
        },
        {
          titulo: 'Regularizar el stock o descartar el recuento',
          detalle:
            'Pulsa Actualizar stock: el sistema recalculará la vista previa del momento y te pedirá confirmación indicando cuántos artículos cambian y cuántos sin contar pasarán a cero. Al confirmar se regulariza el stock y se cierra el recuento. Si quieres cancelar sin tocar el stock, pulsa Descartar.',
        },
      ],
      ejemplos: [
        {
          titulo: 'Inventario parcial de una familia con hoja en papel y foto',
          escenario:
            'Quieres regularizar únicamente la familia 04 del almacén principal sin interrumpir el trabajo del resto de secciones.',
          resultado:
            'Indicas 04 en Familia Desde y Hasta, pulsas Congelar stock, imprimes la Hoja de recuento a ciegas, subes la foto de la hoja rellenada con Leer hoja (foto / PDF), revisas la Vista previa y confirmas Actualizar stock.',
        },
      ],
      consejos: [
        'Todo artículo congelado que quede sin contar pasará a stock cero al pulsar Actualizar stock.',
        'Si ya tienes un recuento en marcha en ese almacén y vuelves a pulsar Congelar stock, el recuento anterior se sustituye y se pierden las cantidades ya anotadas.',
        'Cualquier cambio en el recuento invalida la Vista previa anterior; conviene consultarla de nuevo justo antes de confirmar Actualizar stock.',
      ],
    },
    {
      id: 'etiquetas-cola',
      titulo: 'Cola de impresión de etiquetas',
      resumen:
        'Cómo añadir artículos a la cola de etiquetas, ajustar copias, previsualizar el formato del puesto y lanzar la impresión en lote.',
      rutas: ['/etiquetas'],
      etiquetas: [
        'etiquetas',
        'cola de etiquetas',
        'codigo de barras',
        'ean',
        'imprimir etiquetas',
        'plantilla',
        'formato',
        'copias',
        'puesto',
      ],
      pasos: [
        {
          titulo: 'Comprobar el filtro de puesto y tienda',
          detalle:
            'La cola de etiquetas es compartida en la base de datos y cada línea guarda el puesto que la generó (por ejemplo desde un albarán de compra). Por defecto están marcadas Solo puesto y Solo tienda para mostrar solo tus etiquetas; desmárcalas si necesitas ver las de otros puestos.',
        },
        {
          titulo: 'Añadir artículos manualmente o con escáner',
          detalle:
            'En la barra superior introduce el código, código alternativo o EAN en Artículo / EAN (el campo recupera el foco automáticamente para escáner, y dispone de lupa para Buscar artículo), indica el número de Copias y pulsa Añadir o Intro.',
        },
        {
          titulo: 'Ajustar copias y depurar la cola',
          detalle:
            'Puedes cambiar la Cantidad de copias directamente en cada fila de la tabla. Usa las casillas de selección para trabajar con varias líneas, Quitar para borrar una fila concreta, o Quitar selección y Quitar página para limpiar en lote.',
        },
        {
          titulo: 'Elegir formato, previsualizar e imprimir',
          detalle:
            'Selecciona el Formato (plantilla de etiqueta disponible para tu puesto) y comprueba la Impresora mostrada. Pulsa Preview en una fila o Vista previa en la barra para revisar el diseño real, y utiliza Imprimir selección o Imprimir todas (página) para confirmar y enviar el lote a la impresora.',
        },
      ],
      ejemplos: [
        {
          titulo: 'Etiquetar mercancía recién entrada desde compras',
          escenario:
            'Acabas de pulsar Etiquetas dentro de un albarán de compra y quieres imprimir solo algunos artículos con 2 copias cada uno.',
          resultado:
            'Abres Cola de etiquetas (o pulsas Ver cola desde el albarán), ajustas la columna Cantidad a 2 en las filas deseadas, marcas sus casillas, eliges el Formato de estantería y pulsas Imprimir selección.',
        },
      ],
      consejos: [
        'Si este equipo no tiene un puesto configurado, el filtro Solo puesto mostrará un aviso y no podrás imprimir hasta configurar el puesto.',
        'Puedes enviar automáticamente todas las líneas de un albarán de compra a esta cola usando el botón Etiquetas dentro de la ficha del albarán.',
      ],
    },
  ],
}
