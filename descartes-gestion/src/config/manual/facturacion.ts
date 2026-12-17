import type { CapituloManual } from './types'

export const capituloFacturacion: CapituloManual = {
  id: 'facturacion',
  numero: '6',
  titulo: 'Facturación y Contabilidad',
  descripcion:
    'Generación automática y manual de facturas, albaranes pendientes, impresión de facturas y recibos, diario, retroceso rectificativo, traspaso contable, Factura-e y SII.',
  guias: [
    {
      id: 'facturacion-generacion',
      titulo: 'Generación automática de facturas',
      resumen:
        'Cómo facturar en lote los albaranes de crédito pendientes, revisar la previsión antes de emitir y enviar el PDF por correo a los clientes configurados.',
      rutas: ['/facturacion', '/facturacion/generacion'],
      etiquetas: [
        'facturación',
        'generación de facturas',
        'facturar albaranes',
        'albaranes pendientes',
        'lote',
        'prefacturas',
        'series',
        'numeración',
        'email',
      ],
      pasos: [
        {
          titulo: 'Configura las opciones de facturación',
          detalle:
            'En el panel izquierdo, dentro de Facturación, elige la Empresa, la F. factur., la Agrupación (Separar fact./abonos o Agrupar fact. y abonos), el Tipo fact. (Facturas o Pre-Facturas), el Tipo cliente (Normales, Facturación manual o Todos), la Selección (Todos, Con Prefactura o Sin Prefactura) y, si lo necesitas, un Imp. mínimo, un Texto en la factura o el Idioma de los rótulos.',
        },
        {
          titulo: 'Acota los intervalos de albaranes',
          detalle:
            'En Intervalos indica los rangos Desde / Hasta de Tienda, Puesto, Fecha, Vendedor, Cliente, Albarán y F.Pago. Puedes usar la lupa junto a Vendedor, Cliente y F.Pago para buscar códigos; si solo eliges el valor Desde, se replica en Hasta para evitar facturar de más.',
        },
        {
          titulo: 'Comprueba la previsión con Consultar',
          detalle:
            'Pulsa Consultar para calcular los albaranes pendientes y las facturas previstas sin emitir todavía ningún documento. Revisa el resumen de Albaranes, Facturas e Importe y filtra las columnas de la tabla si quieres verificar un cliente concreto.',
        },
        {
          titulo: 'Emite las facturas con Ejecutar',
          detalle:
            'Cuando la previsión sea correcta, pulsa Ejecutar en la barra superior y confirma el aviso. El sistema numera y genera las facturas (o pre-facturas) según la empresa seleccionada y envía el PDF por email a los clientes que lo tengan configurado.',
        },
      ],
      ejemplos: [
        {
          titulo: 'Facturación mensual de clientes a crédito',
          escenario:
            'Al cierre de mes necesitas facturar todos los albaranes de crédito normales de tu tienda con fecha hasta fin de mes.',
          resultado:
            'Seleccionas tu Empresa, indicas F. factur. y Fecha Hasta de fin de mes, dejas Tipo cliente en Normales, pulsas Consultar para revisar el total previsto y finalmente Ejecutar.',
        },
      ],
      consejos: [
        'Si marcas Albaranes de todas las empresas, se incluirán albaranes emitidos por otras tiendas, pero las facturas saldrán emitidas y numeradas con la Empresa elegida.',
        'La opción Imp. mínimo omite los grupos cuya suma no alcance ese importe y te informa de cuántos grupos quedaron bajo mínimo.',
        'Acceder a /facturacion redirige directamente a esta pantalla de Generación de facturas.',
      ],
    },
    {
      id: 'facturacion-manual',
      titulo: 'Generación de facturas manual y albaranes periódicos',
      resumen:
        'Cómo seleccionar manualmente qué albaranes pendientes facturar, forzar número o forma de cobro y generar albaranes periódicos.',
      rutas: ['/facturacion/manual'],
      etiquetas: [
        'facturación manual',
        'generador manual',
        'seleccionar albaranes',
        'albaranes periódicos',
        'gen.alb',
        'prefactura',
        'número de factura',
      ],
      pasos: [
        {
          titulo: 'Define las opciones y filtros de búsqueda',
          detalle:
            'En Facturación indica Empresa, F. factur., Agrupación, Tipo (Facturas o Pre-Facturas), Tipo cliente y Selección. Opcionalmente puedes indicar un número concreto en Factura (o dejar Auto) y una F. cobro distinta a la del cliente.',
        },
        {
          titulo: 'Busca los albaranes pendientes',
          detalle:
            'En Filtros búsqueda acota por Fecha, Albarán o Cliente (con lupa) y pulsa Buscar. En la tabla puedes ordenar por cabecera y escribir en los filtros de columna para localizar albaranes concretos.',
        },
        {
          titulo: 'Marca los albaranes y ejecuta la facturación',
          detalle:
            'Selecciona las filas que quieras facturar (o marca la casilla de cabecera para seleccionar todas las visibles), comprueba el contador de Albaranes e Importe y pulsa Ejecutar.',
        },
        {
          titulo: 'Imprime o envía por correo las facturas generadas',
          detalle:
            'Al emitir facturas (no pre-facturas), se abre la vista para imprimir o enviar por correo electrónico indicando el destinatario si hace falta.',
        },
        {
          titulo: 'Genera albaranes periódicos con Gen.Alb',
          detalle:
            'Si trabajas con cuotas o albaranes periódicos, pulsa Gen.Alb en la barra superior, indica el periodo de fechas y genera los albaranes pendientes antes de facturarlos.',
        },
      ],
      ejemplos: [
        {
          titulo: 'Facturar dos albaranes concretos de un cliente',
          escenario:
            'Un cliente te pide factura solo de dos entregas de la semana y quiere que aparezca una nota en la factura.',
          resultado:
            'Buscas por ese Cliente, escribes el texto en Texto en la factura, marcas únicamente esos dos albaranes en la tabla y pulsas Ejecutar.',
        },
      ],
      consejos: [
        'Si no aparecen albaranes en el listado, revisa el filtro Tipo cliente (por defecto Todos) y comprueba que la venta esté finalizada como albarán.',
        'Los filtros de columna acotan qué filas quedan visibles y, por tanto, cuáles se marcan al seleccionar todas.',
      ],
    },
    {
      id: 'facturacion-albaranes-pendientes',
      titulo: 'Consulta de albaranes pendientes de facturar',
      resumen:
        'Cómo revisar los albaranes aún sin facturar, ver su detalle completo, imprimir un albarán individual o previsualizar el listado.',
      rutas: ['/facturacion/albaranes-pendientes'],
      etiquetas: [
        'albaranes pendientes',
        'pendientes de facturar',
        'sin facturar',
        'listado albaranes',
        'prefactura',
      ],
      pasos: [
        {
          titulo: 'Aplica los intervalos y opciones',
          detalle:
            'En Intervalos selecciona Tienda (Desde / Hasta), Fecha, Cliente (con lupa) y Albarán. En Opciones elige si quieres ver Todos, Con Prefactura o Sin Prefactura.',
        },
        {
          titulo: 'Consulta el listado',
          detalle:
            'Pulsa Buscar para cargar los albaranes pendientes. Puedes ordenar por cualquier columna y usar las cajas de búsqueda bajo cada cabecera para filtrar al instante; pulsa Limpiar filtros para restablecerlos.',
        },
        {
          titulo: 'Abre el detalle de un albarán',
          detalle:
            'Haz clic sobre cualquier fila para abrir el detalle del albarán con sus datos y líneas. Desde esa ventana puedes pulsar Ver / imprimir para previsualizarlo o imprimirlo en formato A4 o ticket según la configuración del puesto.',
        },
        {
          titulo: 'Previsualiza el listado completo',
          detalle:
            'Pulsa Previsualizar listado en la barra superior para obtener un documento imprimible con los albaranes pendientes del filtro actual.',
        },
      ],
      consejos: [
        'Esta pantalla es de consulta y control: para emitir las facturas de estos albaranes debes usar Generación de facturas o Generador de facturas Manual.',
      ],
    },
    {
      id: 'facturacion-impresion',
      titulo: 'Impresión de facturas, envío por email y Factura-e (FACe)',
      resumen:
        'Cómo buscar facturas emitidas, imprimirlas en A4, enviarlas por correo electrónico, marcarlas como impresas y descargar el XML de Factura-e.',
      rutas: ['/facturacion/impresion'],
      etiquetas: [
        'impresión de facturas',
        'reimprimir factura',
        'pdf',
        'email',
        'correo',
        'facturae',
        'factura-e',
        'face',
        'xml',
        'abonos',
        'sujeto pasivo',
      ],
      pasos: [
        {
          titulo: 'Filtra las facturas que necesitas',
          detalle:
            'En Opciones elige Estado (Pendientes de Imprimir, Impresas o Todas), Tipo cobro (Todas, Diferidas crédito / Est. G o Contado Est. F), Tipo Factura (Todas, Facturas F o Abonos A), Facturación (Normal o Sujeto pasivo), Canal (Impresora o Pendientes email) y Clientes. Completa los Intervalos de Tienda, Fecha, Cliente y Factura y pulsa Buscar.',
        },
        {
          titulo: 'Personaliza rótulos si es necesario',
          detalle:
            'Antes de imprimir puedes rellenar Texto en la factura y elegir Idioma de los rótulos (Según el país, Español, Francés o Inglés).',
        },
        {
          titulo: 'Selecciona e imprime o envía por correo',
          detalle:
            'Marca las facturas en la tabla y pulsa Imprimir. Se abrirá la previsualización A4 (con la plantilla configurada en el puesto) y te preguntará si deseas enviarlas por email. Al confirmar la impresión, la columna Imp. pasa a Sí.',
        },
        {
          titulo: 'Marca como impresas sin generar PDF',
          detalle:
            'Si ya entregaste las facturas por otro medio y solo quieres actualizar su estado, selecciónalas y pulsa Marcar impresa.',
        },
        {
          titulo: 'Descarga el XML de Factura-e (FACe)',
          detalle:
            'En las facturas habilitadas para Factura-e aparece el botón XML en la columna FACe. Púlsalo para descargar el archivo XML sin firmar y firmarlo externamente antes de subirlo a FACe.',
        },
      ],
      ejemplos: [
        {
          titulo: 'Reimprimir una factura de contado ya impresa',
          escenario:
            'Un cliente te pide una copia de una factura de contado de la semana pasada.',
          resultado:
            'Pones Estado en Todas (o Impresas), Tipo cobro en Contado (Est. F), buscas por Cliente o nº de Factura, marcas la fila y pulsas Imprimir.',
        },
      ],
      consejos: [
        'Si eliges Clientes = Clientes seleccionados, debes indicar Cliente Desde o Hasta antes de pulsar Buscar.',
        'La opción Canal = Pendientes email te ayuda a localizar facturas pendientes de envío por correo.',
        'Previsualizar no cambia el estado de la columna Imp.; solo se marca como impresa al imprimir o al pulsar Marcar impresa.',
      ],
    },
    {
      id: 'facturacion-recibos',
      titulo: 'Impresión de recibos',
      resumen:
        'Cómo consultar e imprimir los recibos generados a partir de las facturas a crédito.',
      rutas: ['/facturacion/recibos'],
      etiquetas: [
        'recibos',
        'impresión de recibos',
        'vencimientos',
        'efectos',
        'crédito',
        'remesado',
        'liquidado',
      ],
      pasos: [
        {
          titulo: 'Filtra los recibos a consultar',
          detalle:
            'Selecciona la Tienda, el Estado (Pendientes, Liquidados o Todos), el rango de Vencimiento desde / Vencimiento hasta y, si quieres, un Cliente (con lupa) o nº de Factura. Pulsa Buscar.',
        },
        {
          titulo: 'Revisa y acota la lista',
          detalle:
            'Comprueba en la tabla el Vencimiento, Factura, Recibo, Cliente, Razón social, Forma de pago, Importe y Estado (Pendiente, Remesado o Liquidado). Puedes filtrar por cualquiera de las columnas.',
        },
        {
          titulo: 'Selecciona e imprime los recibos',
          detalle:
            'Marca los recibos que quieras emitir y pulsa Imprimir en la cabecera. Se abrirá la ventana de previsualización A4 con la plantilla de recibos del puesto para confirmar la impresión.',
        },
      ],
      consejos: [
        'Permite las ventanas emergentes en el navegador si la previsualización A4 no se abre al pulsar Imprimir.',
        'El puesto debe tener configurada una plantilla de recibos para poder generar la vista A4.',
      ],
    },
    {
      id: 'facturacion-diario',
      titulo: 'Diario de facturación',
      resumen:
        'Cómo consultar el listado de auditoría de facturas emitidas con desglose de bases, IVA, recargo e IRPF, previsualizarlo o exportarlo a Excel.',
      rutas: ['/facturacion/diario'],
      etiquetas: [
        'diario de facturación',
        'listado facturas',
        'auditoría',
        'iva',
        'base imponible',
        'irpf',
        'recargo',
        'exportar excel',
        'csv',
      ],
      pasos: [
        {
          titulo: 'Indica los intervalos y opciones',
          detalle:
            'En Intervalos selecciona Tienda (Desde / Hasta), Fecha, Cliente y Factura. En Opciones filtra por Tipo (Todas, Facturas F o Abonos A) y Estado (Todos, G — Diferida crédito o F — Contado).',
        },
        {
          titulo: 'Consulta el diario',
          detalle:
            'Pulsa Buscar para cargar el informe tabular con cada factura y su desglose de impuestos (Base, % Iva, Iva, % Rec, Recargo, % IRPF, IRPF, Importe, Cobro y F.P.) más la fila de TOTAL GENERAL.',
        },
        {
          titulo: 'Previsualiza o exporta a Excel',
          detalle:
            'Pulsa Previsualizar para abrir el diario tabular listo para imprimir, o Exportar Excel para descargar el fichero CSV con el desglose completo.',
        },
      ],
      ejemplos: [
        {
          titulo: 'Cuadre trimestral de IVA repercutido',
          escenario:
            'Necesitas revisar todas las facturas y abonos emitidos en el trimestre y pasarlos a hoja de cálculo.',
          resultado:
            'Seleccionas el rango de fechas del trimestre, dejas Tipo en Todas y Estado en Todos, pulsas Buscar para comprobar el TOTAL GENERAL y descargas el archivo con Exportar Excel.',
        },
      ],
      consejos: [
        'Previsualizar en el Diario genera el listado tabular de auditoría, no la reimpresión individual de facturas (para eso usa Impresión de facturas).',
      ],
    },
    {
      id: 'facturacion-retroceso',
      titulo: 'Retroceso / factura rectificativa (abono)',
      resumen:
        'Cómo anular una factura emitida generando un abono rectificativo (tipo A) sin borrar la factura original ni provocar saltos de numeración.',
      rutas: ['/facturacion/retroceso'],
      etiquetas: [
        'retroceso',
        'rectificativa',
        'abono',
        'anular factura',
        'deshacer factura',
        'numeración',
      ],
      pasos: [
        {
          titulo: 'Identifica la factura a rectificar',
          detalle:
            'Selecciona Tipo (Factura F), elige la Tienda e introduce en Nº factura o albarán el número de la factura F o el de un albarán ya facturado. Pulsa Consultar.',
        },
        {
          titulo: 'Revisa la vista previa y los avisos',
          detalle:
            'Comprueba los datos del cliente, el importe, los albaranes asociados y el importe negativo del abono A que se va a crear. Revisa si aparece algún aviso contable o de bloqueo que impida rectificarla.',
        },
        {
          titulo: 'Confirma la rectificativa',
          detalle:
            'Si la factura puede retrocederse, pulsa Confirmar rectificativa y acepta la confirmación. El sistema crea el abono (A), conserva la factura original y mantiene los albaranes enlazados a ella.',
        },
        {
          titulo: 'Accede al resultado',
          detalle:
            'Tras crearse el abono, puedes pulsar Rectificar otra, Ver diario para comprobar el apunte en el diario o Ir a impresión para imprimir o enviar el abono.',
        },
      ],
      ejemplos: [
        {
          titulo: 'Anular una factura emitida con importe erróneo',
          escenario:
            'Se emitió la factura F-26000440 con un error y necesitas anularla correctamente sin perder la correlación numérica.',
          resultado:
            'Introduces 26000440 en Nº factura o albarán, pulsas Consultar, verificas el abono previsto y pulsas Confirmar rectificativa; queda creado el abono A correspondiente y la factura F original se conserva.',
        },
      ],
      consejos: [
        'La factura original nunca se borra y los albaranes de la factura no se liberan para evitar saltos de numeración.',
        'Si solo recuerdas el número de albarán, puedes escribirlo igualmente: la pantalla resolverá a qué factura pertenece.',
      ],
    },
    {
      id: 'facturacion-contabilidad',
      titulo: 'Traspaso contable de facturas y tickets',
      resumen:
        'Cómo traspasar facturas emitidas a contabilidad (libro de emitidas, asientos y efectos de cobro) y recuperar tickets de cajas cerradas pendientes de traspaso.',
      rutas: ['/facturacion/contabilidad'],
      etiquetas: [
        'traspaso contable',
        'contabilidad',
        'asientos',
        'efectos de cobro',
        'libro emitidas',
        'tickets pendientes',
        'cajas cerradas',
        'cajas abiertas',
      ],
      pasos: [
        {
          titulo: 'Selecciona la empresa y el rango de fechas',
          detalle:
            'En el panel izquierdo, indica la Empresa (puedes usar la lupa), el Tipo (Todos, Facturas o Abonos) y el intervalo Desde / Hasta. Pulsa Buscar para listar las facturas pendientes de traspasar.',
        },
        {
          titulo: 'Revisa tickets de cajas cerradas sin traspasar',
          detalle:
            'En el bloque superior Tickets de cajas cerradas sin traspasar, pulsa Simular para comprobar si existen sesiones cerradas pendientes de contabilizar para esa tienda y periodo. Revisa si hay avisos de tickets en cajas abiertas o errores por sesión.',
        },
        {
          titulo: 'Traspasa los tickets pendientes si procede',
          detalle:
            'Si la simulación detecta sesiones cerradas pendientes y la tienda tiene contabilidad propia activada, pulsa Traspasar tickets para contabilizarlos.',
        },
        {
          titulo: 'Selecciona y traspasa las facturas',
          detalle:
            'En la tabla inferior marca las facturas a contabilizar (puedes usar los filtros de columna para acotarlas), revisa el contador y el Importe seleccionado y pulsa Traspasar. Confirma el aviso para generar el libro de emitidas, los asientos contables y los efectos de cobro.',
        },
      ],
      ejemplos: [
        {
          titulo: 'Contabilizar las facturas de la semana',
          escenario:
            'Quieres pasar a contabilidad todas las facturas y abonos emitidos esta semana en tu tienda.',
          resultado:
            'Indicas tu Empresa y las fechas Desde / Hasta de la semana, pulsas Buscar, marcas todas las facturas de la tabla y pulsas Traspasar; el sistema informa del total de facturas, asientos y efectos creados.',
        },
      ],
      consejos: [
        'Si el simulador avisa de tickets en cajas abiertas, debes cerrar primero esas cajas desde Arqueo antes de poder traspasarlos.',
        'Si una tienda no tiene contabilidad propia activada, el botón Traspasar tickets permanecerá deshabilitado y se mostrará el aviso correspondiente.',
        'Al cerrar caja en Arqueo los tickets se traspasan automáticamente cuando la tienda tiene contabilidad activa; el bloque superior sirve para recuperar sesiones que quedaron pendientes.',
      ],
    },
    {
      id: 'facturacion-sii',
      titulo: 'SII: generación y validación de XML de facturas emitidas',
      resumen:
        'Cómo revisar las facturas emitidas de una empresa y periodo, corregir errores de validación, generar el XML del SII y descargar el lote del mes o un registro individual.',
      rutas: ['/facturacion/sii'],
      etiquetas: [
        'sii',
        'aeat',
        'hacienda',
        'xml',
        'facturas emitidas',
        'validación',
        'lote sii',
      ],
      pasos: [
        {
          titulo: 'Elige empresa, ejercicio y periodo',
          detalle:
            'En Empresa y periodo selecciona una sola Empresa, el Ejercicio y el Mes (o Todo el año para consulta). Marca Regenerar también las ya generadas solo si necesitas rehacer XML ya creados. Pulsa Buscar.',
        },
        {
          titulo: 'Comprueba el titular y las validaciones',
          detalle:
            'Revisa el recuadro de Titular (nombre, NIF y posibles errores) y la tabla Facturas pendientes de generar. La columna Comprobación indica Correcta en las válidas o detalla los errores que impiden generar el XML.',
        },
        {
          titulo: 'Genera y valida el XML',
          detalle:
            'Marca las facturas válidas que quieras preparar (o no marques ninguna para incluir todas las válidas) y pulsa Generar XML (o Generar XML de todas las válidas). Confirma el aviso para generar y validar el XML contra el esquema oficial de la AEAT.',
        },
        {
          titulo: 'Descarga el XML del mes o por factura',
          detalle:
            'Para descargar el lote completo, asegúrate de tener un Mes concreto seleccionado y pulsa Descargar XML del mes. En Registro de facturas preparadas también puedes descargar el archivo individual de cada factura con su botón XML.',
        },
      ],
      ejemplos: [
        {
          titulo: 'Preparar el lote mensual del SII',
          escenario:
            'Al terminar el mes quieres generar el fichero XML de facturas emitidas de tu empresa para revisarlo antes de presentarlo.',
          resultado:
            'Eliges tu Empresa, el Ejercicio y el Mes, pulsas Buscar, verificas que no haya errores en Titular ni en las facturas, pulsas Generar XML de todas las válidas y luego Descargar XML del mes.',
        },
      ],
      consejos: [
        'Esta pantalla solo genera y valida el XML contra el esquema oficial de la AEAT: no envía nada a la AEAT. Que una factura figure como XML generado no significa que esté presentada en Hacienda.',
        'Si el titular tiene errores (por ejemplo, falta de NIF), el botón de generación permanecerá deshabilitado hasta corregir los datos de la empresa.',
        'Cada lote del SII corresponde a un único mes: con Mes = Todo el año no podrás usar Descargar XML del mes.',
      ],
    },
  ],
}
