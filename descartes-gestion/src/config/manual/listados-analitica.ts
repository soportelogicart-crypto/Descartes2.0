import type { CapituloManual } from './types'

export const capituloListadosAnalitica: CapituloManual = {
  id: 'listados-analitica',
  numero: '7',
  titulo: 'Listados, Analítica y Control Horario',
  descripcion:
    'Catálogo de informes, análisis de stock y ABC, listados de ventas y clientes, comisiones, finanzas, Norma 43, amortizaciones y control horario.',
  guias: [
    {
      id: 'listados-hub',
      titulo: 'Catálogo de listados e informes',
      resumen:
        'Punto de entrada central a todos los informes de Descartes 2.0 y a los accesos rápidos hacia pantallas operativas de otros módulos.',
      rutas: ['/listados'],
      etiquetas: [
        'listados',
        'informes',
        'hub',
        'catálogo',
        'buscador',
        'recientes',
        'permisos',
        'accesos',
      ],
      pasos: [
        {
          titulo: 'Buscar un informe por nombre o palabra clave',
          detalle:
            'Escribe en el buscador superior («Buscar informe: stock, abc, iva…») para filtrar las tarjetas en tiempo real por título, descripción o palabras clave sin distinguir acentos.',
        },
        {
          titulo: 'Usar la barra de Recientes',
          detalle:
            'Cuando el buscador está vacío, en la parte superior aparece el bloque Recientes con los últimos informes que has abierto para volver a ellos con un clic.',
        },
        {
          titulo: 'Navegar por categorías y tipo de tarjeta',
          detalle:
            'Las tarjetas se agrupan en Maestros, Ventas, Compras, Stock y Fiscal y cobros. La etiqueta Informe indica una consulta que se genera en pantalla; la etiqueta Acceso abre una pantalla operativa de Ventas, Compras, Facturación o Mantenimiento.',
        },
        {
          titulo: 'Abrir un informe o revisar permisos',
          detalle:
            'Pulsa sobre cualquier tarjeta con estado Abrir para entrar en el informe. Si una tarjeta aparece atenuada con el aviso Sin permiso, tu rol no tiene activado el permiso de lectura para ese listado en Mantenimiento → Roles.',
        },
      ],
      ejemplos: [
        {
          titulo: 'Localizar rápidamente el informe de clientes inactivos',
          escenario:
            'Necesitas sacar un listado de clientes que llevan meses sin comprar y no recuerdas en qué categoría está.',
          resultado:
            'Escribe «inactivos» en el buscador del catálogo; quedará visible la tarjeta Segmentación e inactivos lista para pulsar Abrir.',
        },
      ],
      consejos: [
        'Desde cualquier informe puedes volver al catálogo con el enlace «← Listados» de la cabecera.',
        'Los informes se generan primero en pantalla para que verifiques los datos antes de pulsar Excel o Imprimir.',
      ],
    },
    {
      id: 'listados-stock-inventario',
      titulo: 'Listado de stock, stock bajo mínimos y análisis de inventario',
      resumen:
        'Consulta existencias valoradas por almacén y agrupación, detecta artículos por debajo del stock mínimo y analiza productos sin ventas, con exceso de cobertura o con anomalías.',
      rutas: ['/listados/stock', '/listados/stock-minimos', '/listados/stock-analisis'],
      etiquetas: [
        'stock',
        'existencias',
        'inventario',
        'almacén',
        'mínimos',
        'reposición',
        'sin ventas',
        'exceso stock',
        'cobertura',
        'anomalías',
      ],
      pasos: [
        {
          titulo: 'Elegir la agrupación en Listado de stock',
          detalle:
            'En /listados/stock selecciona cómo agrupar las existencias: Macrofamilias, Subfamilias, Familias, Artículos, Agrupaciones o Proveedores. Desde el formulario puedes volver al selector con «← Listado de stock».',
        },
        {
          titulo: 'Configurar Opciones e Intervalos en Listado de stock',
          detalle:
            'Ajusta las opciones de filtrado de existencias (Tipo de búsqueda en Artículos o Stock en agrupados: TODOS, STOCK SUPERIOR 0, STOCK MENOR 0, STOCK DIFERENTE 0, STOCK IGUAL 0 o BLOQUEADO VENTA), Im. artículos, Tarifa/Precio, Almacenes y Formato. En Intervalos puedes acotar Año, Mes, Almacén, familia, artículo o proveedor usando los botones de lupa; en Artículos también dispones de Última venta, Fecha alta, Ult. compra y Ubicación.',
        },
        {
          titulo: 'Generar, exportar o imprimir existencias',
          detalle:
            'Pulsa Generar (o recorre los campos con Intro hasta el último para lanzar la consulta). Si se muestra el detalle de artículos verás P.Medio, Stock, Uni, Emp. Uni, Valor PM y Valor PU con totales por grupo y TOTAL ALMACEN. Después puedes pulsar Excel o Imprimir.',
        },
        {
          titulo: 'Revisar Stock bajo mínimos',
          detalle:
            'Abre Stock bajo mínimos (/listados/stock-minimos), selecciona un Almacén concreto o Todos y pulsa Generar. La tabla muestra Stock, Mínimo, Óptimo, las unidades que Faltan resaltadas en rojo y el proveedor, con opciones de Excel y Vista previa / Imprimir.',
        },
        {
          titulo: 'Detectar artículos parados, exceso o anomalías en Análisis de inventario',
          detalle:
            'En Análisis de inventario (/listados/stock-analisis) elige el modo en Análisis: Sin ventas (con stock), Exceso de stock (cobertura) o Anomalías de inventario. Define la Ventana (días), la Cobertura máx. si eliges exceso y opcionalmente una Familia con la lupa; pulsa Generar informe para revisar stock, unidades vendidas, compradas, cobertura y motivo, y exporta con Excel (CSV) o Imprimir.',
        },
      ],
      ejemplos: [
        {
          titulo: 'Detectar artículos con stock sin ventas en los últimos 180 días',
          escenario:
            'Quieres preparar una liquidación de una familia concreta que acumula existencias sin rotación.',
          resultado:
            'En Análisis de inventario selecciona «Sin ventas (con stock)», indica 180 en Ventana (días), busca la familia con la lupa y pulsa Generar informe; obtendrás los artículos con stock positivo sin salidas en ese periodo listos para exportar a Excel (CSV).',
        },
      ],
      consejos: [
        'En Listado de stock, al elegir o escribir un valor «Desde» en un intervalo con lupa, el campo «Hasta» toma el mismo código automáticamente; cámbialo si necesitas un rango amplio.',
        'Si dejas Año y Mes vacíos en Listado de stock no se acota el periodo del registro de stock.',
        'El listado guarda los filtros y el último resultado en sesión mientras cambias de pestaña; si aparece el aviso de límite de filas, acota los intervalos.',
      ],
    },
    {
      id: 'listados-abc-ventas-compras',
      titulo: 'ABC de ventas y ABC de compras',
      resumen:
        'Análisis ABC de ventas y compras con múltiples dimensiones de agrupación, cálculo de importes, costes, márgenes, porcentajes sobre total y exportación a Excel o impresión.',
      rutas: ['/listados/abc-ventas', '/listados/abc-compras'],
      etiquetas: [
        'abc',
        'abc ventas',
        'abc compras',
        'margen',
        'rentabilidad',
        'ranking',
        'horas',
        'semanal',
        'días semana',
        'proveedores',
        'familias',
      ],
      pasos: [
        {
          titulo: 'Seleccionar la dimensión en ABC de ventas',
          detalle:
            'En /listados/abc-ventas (también accesible desde /ventas/abc) elige una de las 14 dimensiones disponibles: Días de la semana, Semanal, Horas, Macrofamilias, Subfamilias, Familias, Artículos, Agrupaciones, Clientes, Proveedores, Secciones, Subsecciones, Perfiles o Vendedor.',
        },
        {
          titulo: 'Ajustar Opciones e Intervalos en ABC de ventas',
          detalle:
            'Configura Orden, Divisa, Iva, Im. artículos, Valor y Tipo venta. Según la dimensión aparecen controles adicionales como Agrupación, Formato, Día semana, Desglose, Intervalo, Gráfico por o Tipo gestión (por ejemplo, matriz de Venta horaria o gráfico de barras por horas/días). En Intervalos indica Fecha desde/hasta y los filtros específicos de la dimensión usando las lupas.',
        },
        {
          titulo: 'Consultar y exportar el informe ABC de ventas',
          detalle:
            'Pulsa Generar (si dejas las fechas vacías consulta sin límite temporal). Revisa unidades, descuentos, importe, coste, margen, %Margen y %Sob.Tot, y utiliza Excel (CSV) o Imprimir. Para cambiar de dimensión pulsa «← ABC de ventas».',
        },
        {
          titulo: 'Seleccionar la dimensión en ABC de compras',
          detalle:
            'En /listados/abc-compras elige entre las 9 dimensiones: Macrofamilias, Subfamilias, Familias, Artículos, Agrupaciones, Proveedores, Secciones, Subsecciones o Almacenes.',
        },
        {
          titulo: 'Filtrar y generar el ABC de compras',
          detalle:
            'En Opciones define Orden, Divisa, Im. artículos y, cuando corresponda, Formato, Valor y Solo actualizado stock. Completa Fecha y los intervalos disponibles (proveedor, almacén, familia, artículo, lote, etc.), pulsa Generar y exporta con Excel (CSV) o Imprimir.',
        },
      ],
      ejemplos: [
        {
          titulo: 'Analizar qué franjas horarias generan más ventas',
          escenario:
            'Quieres ajustar los turnos de tienda sabiendo en qué horas se concentra la facturación del último mes.',
          resultado:
            'Abre ABC de ventas → Horas, indica el mes en Fecha desde/hasta, selecciona Gráfico por Importe y pulsa Generar; verás el desglose por hora con tickets, unidades, importe, margen y el gráfico de barras debajo de la tabla.',
        },
      ],
      consejos: [
        'En ABC de ventas, cada dimensión muestra únicamente las opciones e intervalos que le aplican; al cambiar de dimensión se limpian los intervalos anteriores.',
        'Recuerda que los permisos de cada dimensión de ABC de ventas y ABC de compras se pueden conceder o restringir de forma individual en Mantenimiento → Roles.',
      ],
    },
    {
      id: 'listados-ventas-tickets-comparativa',
      titulo: 'Informe de tickets, detalle de ventas y comparativa de periodos',
      resumen:
        'Consulta el diario de tickets de mostrador en distintos formatos, revisa cada línea vendida agrupada por cliente y compara la evolución de ventas entre dos periodos.',
      rutas: ['/listados/informe-tickets', '/listados/detalle-ventas', '/listados/comparativa-ventas'],
      etiquetas: [
        'tickets',
        'diario de ventas',
        'detalle de ventas',
        'quién compró',
        'albaranes',
        'comparativa ventas',
        'evolución',
        'periodos',
        'variación',
      ],
      pasos: [
        {
          titulo: 'Generar el Informe de tickets',
          detalle:
            'En /listados/informe-tickets selecciona Divisa y Formato (Desglosado, Resumido, Super Resumido o Exportar). Acota los Intervalos (Tienda, Puesto, Sesión, Fecha, Agente, Representante, Cliente, Ticket, Origen, Vendedor) y pulsa Generar para ver la vista previa en formato página; luego usa Excel (CSV) o Imprimir.',
        },
        {
          titulo: 'Filtrar el Detalle de ventas por cliente y artículo',
          detalle:
            'En /listados/detalle-ventas indica Desde, Hasta, Tienda y Ventas (Todas (albaranes y tickets), Solo albaranes o Solo tickets). Despliega Más filtros para acotar rangos desde/hasta por Artículo o Cliente (con lupa), Familia, Subfamilia, MacroFamilia, Agrupación, Puesto, Vendedor, Proveedor, Sección, Subsección, Actividad, Código postal, Tipo de descuento, Factura o Lote.',
        },
        {
          titulo: 'Revisar subtotales por cliente en Detalle de ventas',
          detalle:
            'Pulsa Generar para ver cada albarán o ticket agrupado por cliente con Fecha, Documento, Artículo, Descripción, Precio, Unidades, Dto., Importe, Total cliente y Total general. Exporta con Excel o imprime con Vista previa / Imprimir.',
        },
        {
          titulo: 'Comparar dos rangos de fechas en Comparativa de ventas',
          detalle:
            'En /listados/comparativa-ventas elige Agrupar por (Familia, Artículo, Cliente o Empleado) y define Periodo A desde/hasta y Periodo B desde/hasta (por defecto compara lo que va del año actual frente al mismo rango del año anterior).',
        },
        {
          titulo: 'Analizar variaciones en importe y porcentaje',
          detalle:
            'Pulsa Generar informe para consultar la barra superior con los totales de ambos periodos y la tabla con Importe A, Uds A, Importe B, Uds B, Diferencia y Var. %. Utiliza Excel (CSV) o Imprimir para compartir el análisis.',
        },
      ],
      ejemplos: [
        {
          titulo: 'Comprobar qué clientes han comprado un artículo concreto este año',
          escenario:
            'Necesitas avisar a todos los clientes que compraron una referencia específica para ofrecerles un repuesto o mejora.',
          resultado:
            'En Detalle de ventas despliega Más filtros, selecciona el artículo en Artículo desde y hasta con la lupa y pulsa Generar; verás cada cliente con sus documentos, fechas y unidades compradas.',
        },
      ],
      consejos: [
        'En Informe de tickets, el formato Exportar desglosa cada ticket por porcentaje de IVA (Base, IVA, Recargo e Importe), útil para entregar a gestoría.',
        'En Detalle de ventas e Informe de tickets la fecha inicial no puede ser posterior a la fecha final.',
      ],
    },
    {
      id: 'listados-clientes-crm',
      titulo: 'Informe de clientes, extracto y segmentación e inactivos',
      resumen:
        'Filtra tu cartera de clientes por datos comerciales y fidelización, revisa el extracto de movimientos y saldo de un cliente y segmenta compradores activos o inactivos.',
      rutas: ['/listados/clientes', '/listados/extracto-clientes', '/listados/clientes-segmentacion'],
      etiquetas: [
        'clientes',
        'informe clientes',
        'fidelización',
        'tarjeta',
        'puntos',
        'extracto',
        'saldo',
        'riesgo',
        'segmentación',
        'inactivos',
        'crm',
      ],
      pasos: [
        {
          titulo: 'Buscar clientes en el Informe de clientes',
          detalle:
            'En /listados/clientes utiliza la búsqueda libre (código, nombre, NIF, teléfono, email, tarjeta…) y los desplegables Fidelización (Todos, Con fidelización, Sin fidelización), Estado (Activos, De baja, Todos), Tienda y Ordenar por. Pulsa Limpiar filtros si deseas reiniciar todos los campos.',
        },
        {
          titulo: 'Aplicar criterios avanzados de zona, compras y fidelización',
          detalle:
            'Abre Más filtros para combinar Población, Provincia, C. postal, País, Vendedor, Actividad, Forma de pago, Tipología, rangos de fechas de alta o última compra, Sin comprar desde, Nº tarjeta fidelización, Puntos mínimos, Acepta publicidad, Con email y Con teléfono. Pulsa Generar y luego Excel o Vista previa / Imprimir.',
        },
        {
          titulo: 'Consultar el Extracto de clientes',
          detalle:
            'En /listados/extracto-clientes selecciona el Cliente (obligatorio, por código o con la lupa), indica Desde, Hasta y opcionalmente Tienda, y pulsa Generar. En la cabecera verás Saldo anterior, Saldo final periodo y Riesgo acumulado.',
        },
        {
          titulo: 'Revisar el detalle de Debe, Haber y Saldo',
          detalle:
            'La tabla muestra cronológicamente facturas, albaranes sin facturar y cobros registrados en la fecha de cobro del albarán, arrastrando el saldo desde el saldo anterior. Exporta el extracto con Excel o imprime con Vista previa / Imprimir.',
        },
        {
          titulo: 'Segmentar cartera y localizar inactivos',
          detalle:
            'En Segmentación de clientes e inactivos (/listados/clientes-segmentacion) define Días inactivo (90 por defecto), Mín. compras, Mín. importe (€), un rango Desde/Hasta opcional, una Familia con la lupa y marca Solo inactivos si quieres centrarte únicamente en clientes sin compras recientes. Pulsa Generar informe para ver Segmento, Compras, Importe, Ticket medio, Última compra, Días sin comprar y Contacto.',
        },
      ],
      ejemplos: [
        {
          titulo: 'Obtener un listado de clientes habituales inactivos para campaña de reactivación',
          escenario:
            'Quieres contactar con clientes que hayan hecho al menos 3 compras pero lleven más de 120 días sin volver.',
          resultado:
            'En Segmentación de clientes e inactivos escribe 120 en Días inactivo, 3 en Mín. compras, marca Solo inactivos y pulsa Generar informe; exporta la tabla a Excel (CSV) con teléfono y email para la campaña.',
        },
      ],
      consejos: [
        'En el Informe de clientes, «Con fidelización» filtra los clientes que tienen asignado un número de tarjeta de fidelización.',
        'En el Extracto de clientes no se incluyen liquidaciones de recibos sin fecha en la base de datos; comprueba siempre el dato de Riesgo acumulado para ver el saldo actual.',
      ],
    },
    {
      id: 'listados-comisiones-pedidos-pendientes',
      titulo: 'Comisiones de pedidos y albaranes y pedidos pendientes de entrega',
      resumen:
        'Calcula comisiones de proveedores y trabajadores sobre pedidos o sobre albaranes ya servidos y controla los pedidos con mercancía pendiente de entregar.',
      rutas: [
        '/listados/comisiones-proveedor',
        '/listados/comisiones-trabajadores',
        '/listados/comisiones-albaranes',
        '/listados/pedidos-pendientes-entrega',
      ],
      etiquetas: [
        'comisiones',
        'comisionistas',
        'proveedor',
        'trabajadores',
        'albaranes',
        'liquidación',
        'pedidos pendientes',
        'entrega parcial',
        'sin albarán',
      ],
      pasos: [
        {
          titulo: 'Consultar Comisiones de proveedor o de trabajadores sobre pedidos',
          detalle:
            'Abre /listados/comisiones-proveedor o /listados/comisiones-trabajadores, selecciona Desde, Hasta y Tienda, y despliega Más filtros si necesitas acotar por rango de Pedido, Cliente o Proveedor/Trabajador. Pulsa Generar para ver el importe del pedido y la comisión calculada.',
        },
        {
          titulo: 'Distinguir cómo se muestran ambos listados de pedido',
          detalle:
            'Comisiones de proveedor muestra una línea por pedido con la comisión fija guardada en el pedido. Comisiones de trabajadores muestra una línea por cada comisión de trabajador (si un pedido tiene dos comisionistas, aparece dos veces) indicando el % y la comisión sobre el total del pedido.',
        },
        {
          titulo: 'Liquidar desde Comisiones por albarán',
          detalle:
            'En /listados/comisiones-albaranes filtra por Desde, Hasta, Empresa emisora del albarán y, en Más filtros, por Cliente, Proveedor o Trabajador. Al pulsar Generar verás dos bloques separados —Comisiones de proveedor y Comisiones de comisionistas (Comisionista 1 y Comisionista 2)— con la Condición (Importe fijo o %) y una tabla resumen final para liquidar sin mezclar ambas partes.',
        },
        {
          titulo: 'Controlar Pedidos pendientes de entrega',
          detalle:
            'En /listados/pedidos-pendientes-entrega filtra por Desde, Hasta, Empresa creadora, Situación (Todos los pendientes, Entregado en parte o Sin albarán) y Referencia del cliente. En Más filtros puedes acotar por Fecha prevista, Cliente y Pedido, y pulsar Generar.',
        },
        {
          titulo: 'Abrir el detalle por producto de un pedido pendiente',
          detalle:
            'En la tabla de pedidos pendientes pulsa el botón Detalle de cualquier fila para ver debajo todas sus líneas con Producto, Descripción, Zona, cantidad Pedida, Entregada, Pendiente e Importe pendiente. Desde ese panel puedes pulsar Imprimir detalle o Cerrar.',
        },
      ],
      ejemplos: [
        {
          titulo: 'Preparar la liquidación mensual de comisionistas por albaranes servidos',
          escenario:
            'A final de mes necesitas pagar las comisiones de los albaranes entregados sin duplicar pedidos servidos en varios envíos.',
          resultado:
            'En Comisiones por albarán selecciona el mes en Desde y Hasta y pulsa Generar; cada albarán se cuenta una sola vez, separado en bloque de proveedores y bloque de comisionistas, listo para exportar a Excel o imprimir.',
        },
      ],
      consejos: [
        'Todos estos informes comparten la barra superior con Generar, Excel y Vista previa / Imprimir.',
        'En Pedidos pendientes de entrega el cálculo tiene en cuenta todos los albaranes asociados al pedido para obtener la cantidad realmente pendiente.',
      ],
    },
    {
      id: 'listados-fiscal-iva-cobros-contable',
      titulo: 'Informe de IVA, cobros por forma de pago y comparativa contable',
      resumen:
        'Obtén el desglose fiscal de bases y cuotas de IVA por documento, revisa los cobros agrupados por forma de pago y compara saldos contables entre dos ejercicios o periodos.',
      rutas: [
        '/listados/informe-iva',
        '/listados/cobros-pagos-forma-pago',
        '/listados/comparativa-contable',
      ],
      etiquetas: [
        'iva',
        'informe iva',
        'bases',
        'cuotas',
        'pdf',
        'lrod',
        'cobros',
        'forma de pago',
        'comparativa contable',
        'cuentas',
        'saldos',
      ],
      pasos: [
        {
          titulo: 'Configurar el Informe de IVA',
          detalle:
            'En /listados/informe-iva selecciona en Opciones el Estado (Todos, Contabilizados, No contabilizados, -, +, No enviadas LROD) y el Formato (Normal, Extendido, Cliente o Extendido ctb.). En Intervalos indica Fecha desde/hasta y, si lo necesitas, Tienda, Cliente (con lupa), Origen, Cierre ses., Puesto (con lupa), Sesión o Nº factura.',
        },
        {
          titulo: 'Generar, previsualizar en PDF y revisar el resumen por tipo de IVA',
          detalle:
            'Pulsa Generar para cargar la tabla con columnas dinámicas de Base y Cuota para cada tipo de IVA presente en el periodo y el bloque inferior Resumen por % IVA. Puedes pulsar Vista previa para abrir el PDF en una ventana emergente, Excel para descargar el CSV o Imprimir.',
        },
        {
          titulo: 'Consultar Cobros y pagos por forma de pago',
          detalle:
            'En /listados/cobros-pagos-forma-pago indica Desde, Hasta y opcionalmente una Forma pago (código o lupa) y pulsa Generar informe. Verás una barra superior con el total del periodo y el subtotal de cada forma de pago, seguida del listado por documento, exportable con Excel (CSV) o Imprimir.',
        },
        {
          titulo: 'Comparar saldos entre periodos en Comparativa contable',
          detalle:
            'En /listados/comparativa-contable elige cómo Agrupar (Grupo (3 dígitos), Subgrupo (4 dígitos) o Cuenta completa), escribe opcionalmente un Prefijo (por ejemplo 6, 7 o 430), selecciona Periodo A desde/hasta y Periodo B desde/hasta, y pulsa Generar informe.',
        },
        {
          titulo: 'Revisar diferencias contables y exportar',
          detalle:
            'Comprueba en la tabla Debe A, Haber A, Saldo A, Saldo B, Diferencia y Var. % junto a la barra de totales superiores, y exporta el cuadro con Excel (CSV) o Imprimir.',
        },
      ],
      ejemplos: [
        {
          titulo: 'Preparar el cierre trimestral de IVA repercutido',
          escenario:
            'Necesitas entregar a la asesoría el detalle de facturas y tickets del trimestre separados por tipo de IVA.',
          resultado:
            'En Informe de IVA introduce las fechas del trimestre, pulsa Generar para comprobar el Resumen por % IVA y pulsa Vista previa para obtener el PDF o Excel para enviar el fichero CSV.',
        },
      ],
      consejos: [
        'Para usar el botón Vista previa en Informe de IVA debes permitir las ventanas emergentes en el navegador.',
        'En Informe de IVA, al indicar Cliente «Desde», el campo «Hasta» adopta automáticamente el mismo código.',
      ],
    },
    {
      id: 'listados-cuadro-mando-norma43-amortizaciones',
      titulo: 'Cuadro de mando financiero, conciliación Norma 43 y amortizaciones',
      resumen:
        'Supervisa los principales indicadores económicos del negocio, cruza extractos bancarios en formato CSB43 / Norma 43 con facturas y calcula cuadros de amortización lineal con asientos sugeridos.',
      rutas: [
        '/listados/cuadro-mando-financiero',
        '/listados/conciliacion-norma43',
        '/listados/amortizaciones',
      ],
      etiquetas: [
        'cuadro de mando',
        'financiero',
        'kpi',
        'margen',
        'top clientes',
        'norma 43',
        'csb43',
        'conciliación bancaria',
        'extracto',
        'amortizaciones',
        'periodificaciones',
      ],
      pasos: [
        {
          titulo: 'Consultar el Cuadro de mando financiero',
          detalle:
            'Al abrir /listados/cuadro-mando-financiero se carga automáticamente el periodo desde el inicio del año hasta hoy. Cambia las fechas Desde y Hasta y pulsa Generar informe para actualizar la barra de KPIs (Facturado, Compras, Margen est. y Ticket medio), la tabla de Evolución mensual, la Distribución por forma de pago y el Top 10 clientes.',
        },
        {
          titulo: 'Exportar la evolución mensual del cuadro de mando',
          detalle:
            'Usa Excel (CSV) para descargar la tabla de evolución mensual (Mes, Facturado, Compras y Margen estimado) o pulsa Imprimir para obtener el informe en papel con los KPIs en cabecera.',
        },
        {
          titulo: 'Importar un extracto bancario en Conciliación bancaria (Norma 43)',
          detalle:
            'En /listados/conciliacion-norma43 selecciona tu fichero bancario en Archivo CSB43 / Norma 43 (.n43, .txt, .csb o .43) o pulsa Cargar ejemplo para probar el formato. Ajusta Margen de días (±) entre 0 y 60 días (5 por defecto) y pulsa Conciliar.',
        },
        {
          titulo: 'Revisar movimientos conciliados y pendientes',
          detalle:
            'La pantalla muestra los datos de la cuenta, el resumen de Movimientos, Conciliados, Pendientes, Abonos y Cargos, y la tabla con el estado de cada apunte y la Factura coincidente encontrada. Puedes exportar el resultado con Excel (CSV) o Imprimir.',
        },
        {
          titulo: 'Calcular cuadros en Amortizaciones y periodificaciones',
          detalle:
            'En /listados/amortizaciones completa los Parámetros del bien: Descripción, Fecha inicio, Valor adquisición (€), Valor residual (€), Vida útil (años), Periodicidad (Anual o Mensual), Cuenta gasto y Cuenta acumulada. Pulsa Calcular cuadro para obtener la Base amortizable, el Tipo anual y cada cuota con su Acumulada, Valor neto y Asiento sugerido; exporta con Excel (CSV) o Imprimir.',
        },
      ],
      ejemplos: [
        {
          titulo: 'Conciliar los abonos bancarios de la semana con las facturas emitidas',
          escenario:
            'Descargas el fichero .n43 de tu banco con las transferencias recibidas de clientes.',
          resultado:
            'En Conciliación bancaria (Norma 43) cargas el archivo, dejas el margen en 5 días y pulsas Conciliar; los abonos que coinciden con facturas aparecen marcados como Conciliado con el número de factura y cliente asociados.',
        },
      ],
      consejos: [
        'Si el fichero Norma 43 no contiene registros de movimiento (tipo 22), la tabla avisará de que no se encontraron movimientos.',
        'En Amortizaciones y periodificaciones los asientos mostrados son una propuesta orientativa con las cuentas que indiques en el formulario; revísalos antes de contabilizarlos.',
      ],
    },
    {
      id: 'listados-control-horario',
      titulo: 'Control horario y registro de jornada',
      resumen:
        'Registra las entradas y salidas diarias de los empleados con observaciones opcionales y consulta, imprime o exporta las jornadas trabajadas en un periodo.',
      rutas: ['/listados/control-horario'],
      etiquetas: [
        'control horario',
        'fichaje',
        'fichar entrada',
        'fichar salida',
        'jornada',
        'empleados',
        'horas trabajadas',
      ],
      pasos: [
        {
          titulo: 'Seleccionar el empleado para fichar',
          detalle:
            'En la barra superior de /listados/control-horario se precarga el código de vendedor del puesto si está configurado. También puedes escribir otro código en Empleado o seleccionarlo con el botón de lupa; el distintivo indicará si está Fuera de jornada o En jornada desde la hora de entrada.',
        },
        {
          titulo: 'Registrar entrada o salida',
          detalle:
            'Añade si lo deseas un comentario en Observaciones (hasta 50 caracteres, por ejemplo «turno mañana») y pulsa Fichar entrada si el empleado está fuera de jornada, o Fichar salida si ya tiene una entrada abierta. El sistema confirmará el registro y actualizará el estado.',
        },
        {
          titulo: 'Consultar el registro de jornadas',
          detalle:
            'En el panel izquierdo Consulta de jornadas indica el rango Desde y Hasta (por defecto desde el día 1 del mes hasta hoy), deja Empleado vacío para ver todos o busca uno concreto con la lupa, y pulsa Generar informe.',
        },
        {
          titulo: 'Revisar totales y exportar el parte horario',
          detalle:
            'Comprueba el número de jornadas, el Total tiempo trabajado y cada fila con Entrada, Salida (o «En curso» si aún no ha fichado salida), Duración, Obs. entrada y Obs. salida. Usa Excel (CSV) o Imprimir para archivar o entregar el registro.',
        },
      ],
      ejemplos: [
        {
          titulo: 'Sacar el parte mensual de horas de un empleado',
          escenario:
            'Al cerrar el mes necesitas imprimir el registro de entradas, salidas y total de horas trabajadas de un vendedor.',
          resultado:
            'En Consulta de jornadas selecciona el mes en Desde y Hasta, busca al empleado con la lupa, pulsa Generar informe y después Imprimir para obtener el Registro de Control Horario con el total de horas al pie.',
        },
      ],
      consejos: [
        'Si ya tenías una consulta visible en pantalla al pulsar Fichar entrada o Fichar salida, el listado se refresca automáticamente con el nuevo fichaje.',
        'Revisa que no queden jornadas en estado «En curso» al finalizar el día para que el cálculo de duración y del total de horas sea exacto.',
      ],
    },
  ],
}
