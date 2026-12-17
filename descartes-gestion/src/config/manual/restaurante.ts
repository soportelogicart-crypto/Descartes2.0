import type { CapituloManual } from './types'

export const capituloRestaurante: CapituloManual = {
  id: 'restaurante',
  numero: '4',
  titulo: 'Restaurante',
  descripcion: 'Activación del módulo por tienda, mapa de salas y mesas, comandas a cocina, división de cuentas y pantallas de cocina.',
  guias: [
    {
      id: 'restaurante-activacion-y-mapa',
      titulo: 'Activación del módulo y mapa de mesas',
      resumen: 'Cómo activar las funciones de restaurante en cada tienda, elegir el aspecto visual y abrir mesas desde el plano de salas.',
      rutas: ['/restaurante'],
      etiquetas: [
        'restaurante',
        'activar restaurante',
        'mapa de mesas',
        'plano',
        'salas',
        'salon',
        'abrir mesa',
        'comensales',
        'skin',
        'tiendas',
      ],
      pasos: [
        {
          titulo: 'Activar el módulo en la ficha de la tienda',
          detalle:
            'Ve a Mantenimiento → Tiendas, abre la tienda que trabaja con sala y marca la casilla «Restaurante (mesas, cocinas y pedidos de sala)». Si quieres asignar cada plato a un comensal al tomar nota, marca también «Restaurante: pedir comensal en cada producto».',
        },
        {
          titulo: 'Elegir el aspecto visual (skin) de la tienda',
          detalle:
            'En la misma ficha de tienda puedes seleccionar el campo «Aspecto del TPV y las salas (skin)» (por ejemplo, Clásico o Bodegas Loxarel) para adaptar los colores del plano, las mesas y la barra superior del TPV.',
        },
        {
          titulo: 'Cambiar de sala y revisar el estado del plano',
          detalle:
            'Al entrar en Restaurante verás en la cabecera las pestañas de cada sala con el número de mesas abiertas. Pulsa una pestaña para cambiar de sala o pulsa «Actualizar» para refrescar el plano manualmente (además se actualiza solo cada 20 segundos).',
        },
        {
          titulo: 'Abrir una mesa libre o entrar en una ocupada',
          detalle:
            'Pulsa una mesa libre para abrir el cuadro «¿Cuántos comensales?» y elige el número de personas; la cuenta se crea con la tarifa de la sala y se abre al instante. Si la mesa ya está ocupada, al pulsarla entras directamente en su cuenta.',
        },
      ],
      ejemplos: [
        {
          titulo: 'Abrir una mesa de terraza para 4 comensales',
          escenario: 'Llegan cuatro clientes a la sala Terraza y la mesa 6 aparece libre en el plano.',
          resultado: 'Pulsa la pestaña Terraza, toca la mesa 6 y selecciona 4 en «¿Cuántos comensales?». La mesa pasa a ocupada con la tarifa configurada para Terraza y se abre la pantalla de comanda.',
        },
      ],
      consejos: [
        'La sección Restaurante del menú lateral solo aparece cuando la tienda activa tiene marcada la casilla de restaurante. Si al entrar aparece el aviso de que las funciones de restaurante no están activadas en esta tienda, revisa la ficha de la tienda y recarga el contexto.',
        'Si una mesa muestra la etiqueta «En uso», otro puesto está editando su cuenta en ese momento; al entrar podrás ver quién la tiene abierta y tomar el control si ese terminal se ha quedado bloqueado.',
        'Si trabajas sin conexión, el plano muestra un aviso con la hora de la última copia guardada; las cuentas abiertas en otros equipos pueden no estar al día.',
      ],
    },
    {
      id: 'restaurante-cuenta-y-comandas',
      titulo: 'Comanda y cuenta de mesa',
      resumen: 'Cómo tomar nota desde la carta táctil, añadir apartados y notas para cocina, enviar comandas y gestionar el bloqueo entre terminales.',
      rutas: ['/restaurante/mesa', '/restaurante/mesa/:mesa'],
      etiquetas: [
        'cuenta de mesa',
        'comanda',
        'carta',
        'a cocina',
        'apartado',
        'nota',
        'mensaje cocina',
        'liberar mesa',
        'anular todo',
        'tomar el control',
      ],
      pasos: [
        {
          titulo: 'Añadir productos desde la carta o el buscador',
          detalle:
            'Usa la pestaña «Carta» (o el panel izquierdo en pantallas grandes) para pulsar artículos de la botonera táctil y navegar entre niveles con «← Atrás». También puedes ajustar «Cant.», escribir un «Código, EAN o nombre» y pulsar «Añadir», o abrir el buscador con «Buscar».',
        },
        {
          titulo: 'Separar por apartados y asignar comensal',
          detalle:
            'Pulsa «Apartado» para insertar separadores en el ticket (como ENTRANTES, PRIMEROS o POSTRES). Si la tienda tiene activo el pedido por comensal, toca una silla de la mesa o los botones «C1», «C2»… antes de pulsar los productos para asignarlos a esa persona.',
        },
        {
          titulo: 'Editar líneas y añadir notas para cocina',
          detalle:
            'En la lista de la «Cuenta» puedes sumar o restar unidades con «+» y «−» o quitar una línea con «×». Pulsa una línea para abrir su barra de edición con «Precio», «Descuento», «Comensal C…» y «Nota» (para añadir indicaciones como «sin cebolla» o «poco hecho» antes de enviarla a cocina).',
        },
        {
          titulo: 'Enviar la comanda o un mensaje a cocina',
          detalle:
            'Pulsa «A cocina» para enviar las líneas pendientes a las impresoras y pantallas de cocina configuradas; las líneas enviadas quedan marcadas con «✓ Ya en cocina». Si necesitas mandar un aviso general de la mesa (por ejemplo, «marchen segundos»), pulsa «Mensaje».',
        },
        {
          titulo: 'Guardar y volver, liberar mesa o anular todo',
          detalle:
            'Pulsa «Guardar» o «← Mapa» para guardar los cambios y volver al plano. Si la mesa se abrió por error sin consumo, usa «Liberar mesa». Para vaciar toda la cuenta pulsa «Anular todo» y confirma con «Sí, anular todo»; si ya había platos en cocina, se enviará también la anulación.',
        },
      ],
      ejemplos: [
        {
          titulo: 'Tomar una comanda con entrantes y nota en un plato',
          escenario: 'La mesa 3 pide dos entrantes para compartir y un entrecot poco hecho.',
          resultado: 'Pulsa «Apartado» y elige ENTRANTES, añade los entrantes, toca la línea del entrecot, pulsa «Nota» y selecciona «poco hecho». Al pulsar «A cocina», la comanda llega ordenada por apartados y con la nota bajo el plato.',
        },
      ],
      consejos: [
        'Una vez que una línea tiene la marca «✓ Ya en cocina», el botón «Nota» se deshabilita; para avisar de un cambio posterior a cocina utiliza el botón «Mensaje».',
        'Si otro terminal tiene abierta la misma mesa aparecerá el aviso «Cuenta en uso». Usa «Tomar el control» solo si el otro puesto se ha quedado colgado, ya que perderá los cambios no guardados.',
      ],
    },
    {
      id: 'restaurante-dividir-y-cobrar',
      titulo: 'Dividir cuenta y cobro por comensal',
      resumen: 'Cómo repartir productos entre comensales, cobrar cuentas parciales o completas y emitir el ticket o factura.',
      rutas: ['/restaurante/mesa', '/restaurante/mesa/:mesa'],
      etiquetas: [
        'dividir cuenta',
        'cobrar',
        'comensal',
        'cobro parcial',
        'cliente',
        'ticket',
        'factura',
        'imprimir',
        'email',
      ],
      pasos: [
        {
          titulo: 'Asociar cliente si se necesita factura',
          detalle:
            'En la parte superior de la cuenta, pulsa «Cliente» (o «Cambiar» si ya hay uno) para buscar un cliente existente, o pulsa «Nuevo» para darlo de alta sin salir de la mesa. Si no seleccionas cliente, se emitirá un ticket anónimo.',
        },
        {
          titulo: 'Activar el modo Dividir cuenta',
          detalle:
            'Pulsa «Dividir cuenta» en el pie de la cuenta para abrir el panel de reparto por comensal (C1, C2…). Para volver a la vista normal sin cobrar, pulsa «Salir de dividir» u «Ocultar división».',
        },
        {
          titulo: 'Asignar productos y repartir unidades',
          detalle:
            'Marca las líneas que correspondan a una persona y pulsa «Asignar a C1», «Asignar a C2»… Si alguna línea marcada tiene más de una unidad, el sistema te preguntará cuántas unidades van a ese comensal y dejará el resto en la línea original.',
        },
        {
          titulo: 'Cobrar por comensal o cobrar la mesa completa',
          detalle:
            'En el modo división, pulsa «Cobrar C1», «Cobrar C2»… para cobrar cada parte con su propio ticket o factura. Para cobrar toda la cuenta de una sola vez, pulsa «Cobrar» en el pie de la pantalla.',
        },
        {
          titulo: 'Imprimir, enviar por correo y continuar',
          detalle:
            'Tras confirmar el cobro verás los botones «Imprimir» y «Enviar por email». Si ha sido un cobro parcial de un comensal, pulsa «Seguir con la cuenta» para continuar con el resto de la mesa; si la cuenta queda cerrada, pulsa «Volver al mapa».',
        },
      ],
      ejemplos: [
        {
          titulo: 'Repartir una botella compartida y cobrar a un comensal que se marcha antes',
          escenario: 'En una mesa de 3 personas hay 3 cafés en una misma línea y el comensal C1 quiere pagar solo su café y su plato.',
          resultado: 'Pulsa «Dividir cuenta», marca el plato y la línea de 3 cafés, pulsa «Asignar a C1» e indica 1 unidad de café. Después pulsa «Cobrar C1», entrega su ticket y pulsa «Seguir con la cuenta» para mantener abierta la mesa con C2 y C3.',
        },
      ],
      consejos: [
        'Comprueba el resumen de cada comensal (importe y número de productos) antes de pulsar «Cobrar C…» para verificar que no queda ningún producto sin asignar.',
      ],
    },
    {
      id: 'restaurante-configuracion',
      titulo: 'Configuración de salas, mesas, cocinas e impresoras',
      resumen: 'Cómo diseñar el plano de salas y mesas, dar de alta cocinas, asignar artículos a cada cocina y configurar impresoras y textos rápidos.',
      rutas: ['/restaurante/configuracion'],
      etiquetas: [
        'salas y mesas',
        'configuracion restaurante',
        'plano',
        'adornos',
        'cocinas',
        'articulos por cocina',
        'impresoras de cocina',
        'apartados',
        'mensajes',
        'notas rapidas',
      ],
      pasos: [
        {
          titulo: 'Crear y gestionar salas',
          detalle:
            'En la sección «Salas» escribe el nombre de la nueva sala, elige su «Tarifa» (del 1 al 9) y pulsa «Añadir sala». Puedes renombrar una sala, cambiar su tarifa o pulsar «Eliminar» en cualquier sala existente.',
        },
        {
          titulo: 'Diseñar el plano de mesas y adornos',
          detalle:
            'Selecciona una sala para ver su plano. Pulsa «Nueva mesa» (o «Editar» en la tabla) para definir número, nombre, asientos y forma (Cuadrada, Redonda o Rectangular) y pulsa «Guardar mesa». Arrastra las mesas para colocarlas en la rejilla de 10, arrastra su esquina para redimensionarlas o usa «Girar 90°». También puedes añadir adornos (planta, muro, barra, puerta, ventana, columna), girarlos con «Girar» o quitarlos con «Quitar adorno».',
        },
        {
          titulo: 'Configurar cocinas y accesos a pantallas',
          detalle:
            'En «Cocinas» pulsa «Nueva cocina» (o «Editar») para indicar «Descripción», «Impresora», «Impresora 2 (opcional)», «Líneas de salto» y «Corte de papel por plato», y pulsa «Guardar cocina». Justo debajo, en «Pantallas de cocina», tienes los enlaces directos para abrir cada monitor de cocina.',
        },
        {
          titulo: 'Asignar artículos a cada cocina',
          detalle:
            'En «Artículos por cocina» busca por código o descripción y filtra por familia, subfamilia o cocina. Elige la «Cocina» principal y, si procede, la «Cocina 2» de cada artículo y pulsa «Guardar». Los artículos sin cocina no se envían a comandas.',
        },
        {
          titulo: 'Definir impresoras del puesto y textos rápidos',
          detalle:
            'En «Impresoras de cocina de este puesto» indica qué impresora térmica usa este equipo para cada cocina (si se deja vacía, se usa la impresora general de la cocina) y pulsa «Guardar». Al final de la página puedes añadir o eliminar «Apartados del ticket», «Mensajes de mesa para cocina» y «Notas rápidas para productos».',
        },
      ],
      ejemplos: [
        {
          titulo: 'Separar bebidas para barra y platos calientes para cocina',
          escenario: 'El local tiene una impresora en barra y otra en cocina y quiere que cada comanda salga en su zona.',
          resultado: 'Crea las cocinas Barra y Cocina en la sección «Cocinas», asigna cada bebida a Barra y cada plato a Cocina en «Artículos por cocina» y configura las impresoras en «Impresoras de cocina de este puesto».',
        },
      ],
      consejos: [
        'Las cocinas son comunes a todas las tiendas, mientras que las salas, mesas e impresoras del puesto se ajustan a la tienda y al equipo activos.',
        'Las mesas no pueden solaparse entre sí en el plano, pero los adornos sí pueden colocarse junto a ellas.',
        'Si «Artículos por cocina» supera los 1000 resultados, utiliza el buscador o los filtros de columna para localizar los productos antes de guardar.',
      ],
    },
    {
      id: 'restaurante-pantalla-cocina',
      titulo: 'Pantallas de cocina y flujo de preparación',
      resumen: 'Cómo consultar las comandas abiertas en el monitor de cocina o barra y avanzar su estado hasta que se sirven.',
      rutas: ['/restaurante/cocina', '/restaurante/cocina/:cocina'],
      etiquetas: [
        'pantalla de cocina',
        'cocina',
        'barra',
        'kds',
        'comandas',
        'pendiente',
        'preparando',
        'listo',
        'servido',
        'anulacion',
      ],
      pasos: [
        {
          titulo: 'Abrir la pantalla de la cocina correspondiente',
          detalle:
            'Desde Restaurante → Salas y mesas, ve al bloque «Pantallas de cocina» y pulsa el botón de la cocina o barra que quieras mostrar en ese monitor.',
        },
        {
          titulo: 'Leer las tarjetas de comanda',
          detalle:
            'Cada tarjeta muestra la mesa de origen (o «Sin mesa»), la hora, el número de cuenta, el puesto y el estado actual. En las líneas verás el comensal («C1», «C2»…), la cantidad, el producto, los apartados y las notas marcadas con «»».',
        },
        {
          titulo: 'Identificar anulaciones y mensajes de sala',
          detalle:
            'Las comandas anuladas destacan con el aviso «ANULAR · no preparar estas unidades». Los mensajes generales enviados desde sala aparecen con el prefijo «MENSAJE:».',
        },
        {
          titulo: 'Avanzar el estado de preparación',
          detalle:
            'Pulsa el botón principal de cada tarjeta para avanzar su flujo: de «Pendiente» pulsa «Empezar» (pasa a «Preparando»), después pulsa «Listo» y, cuando salga a sala, pulsa «Servido» para retirarla de las comandas abiertas.',
        },
      ],
      ejemplos: [
        {
          titulo: 'Completar una comanda en cocina',
          escenario: 'Entra una comanda de la Mesa 4 con dos platos y la nota «sin cebolla».',
          resultado: 'Al empezar a cocinarla el cocinero pulsa «Empezar» (estado «Preparando»); al emplatar pulsa «Listo» y cuando el camarero la recoge pulsa «Servido», desapareciendo de la pantalla.',
        },
      ],
      consejos: [
        'La pantalla de cocina se actualiza automáticamente cada 5 segundos y muestra la hora de la última actualización en la cabecera.',
        'Puedes volver a la configuración del módulo en cualquier momento pulsando «Configuración» en la esquina superior derecha.',
      ],
    },
  ],
}
