<?php

declare(strict_types=1);

/**
 * Importacion de datos desde Excel: unica fuente de columnas (plantilla y validacion).
 *
 * Cada hoja = una entidad de mantenimiento. Las claves de columna son las mismas
 * que usa MantenimientoService::create() (campos API de entities.php).
 *
 * Columna:
 *  - clave:       campo API (entities.php)
 *  - cabecera:    texto de la cabecera en el Excel (sin tildes: se compara sin ellas)
 *  - obligatoria: la fila falla si va vacia
 *  - tipo:        texto | entero | decimal | booleano (Si/No)
 *  - max:         longitud maxima (texto)
 *  - ejemplo:     ejemplo para la hoja de instrucciones
 *  - ayuda:       explicacion corta
 *  - ref:         catalogo donde debe existir el valor (ver ImportacionService::REFERENCIAS)
 *
 * Hoja:
 *  - codigoAutomatico: el codigo puede ir vacio si la tienda tiene numeracion automatica
 *  - unicos:          otros campos que no pueden repetirse dentro del archivo (ademas del codigo)
 */
$cfg = [
  /** Orden de importacion (cada hoja depende de las anteriores). */
  'orden' => [
    'impuestos', 'formas-pago', 'almacenes', 'tiendas', 'trabajadores',
    'macrofamilias', 'familias', 'subfamilias', 'proveedores', 'articulos',
    'teclados-tpv', 'puestos-trabajo', 'clientes',
    // Los contadores van los ultimos: solo suben, asi nunca pisan una numeracion ya usada.
    'contadores',
  ],

  'hojas' => [
    'impuestos' => [
      'hoja' => 'Impuestos',
      'titulo' => 'Impuestos',
      'descripcion' => 'Tipos de IVA. Vaya primero en el archivo: los articulos los usan.',
      'claveCodigo' => 'codigo',
      'codigoAutomatico' => false,
      'unicos' => [],
      'columnas' => [
        [
          'clave' => 'codigo', 'cabecera' => 'Codigo', 'obligatoria' => true, 'tipo' => 'texto',
          'max' => 2, 'ejemplo' => 'IG', 'ayuda' => 'Codigo del impuesto (hasta 2 caracteres).',
        ],
        [
          'clave' => 'descripcion', 'cabecera' => 'Descripcion', 'obligatoria' => true, 'tipo' => 'texto',
          'max' => 40, 'ejemplo' => 'IVA general', 'ayuda' => 'Nombre del impuesto.',
        ],
        [
          'clave' => 'porcentajeIVA', 'cabecera' => '% IVA', 'obligatoria' => true, 'tipo' => 'decimal',
          'max' => null, 'ejemplo' => '21', 'ayuda' => 'Porcentaje de IVA (0 si es exento).',
        ],
        [
          'clave' => 'porcentajeRec', 'cabecera' => '% Recargo', 'obligatoria' => false, 'tipo' => 'decimal',
          'max' => null, 'ejemplo' => '5,2', 'ayuda' => 'Recargo de equivalencia. Vacio = 0.',
        ],
        [
          'clave' => 'ivaExento', 'cabecera' => 'IVA exento', 'obligatoria' => false, 'tipo' => 'booleano',
          'max' => null, 'ejemplo' => 'No', 'ayuda' => 'Si o No. Vacio = No.',
        ],
        [
          'clave' => 'regimenEspecialAGYP', 'cabecera' => 'Regimen especial AGYP', 'obligatoria' => false,
          'tipo' => 'booleano', 'max' => null, 'ejemplo' => 'No',
          'ayuda' => 'Regimen especial agricultura, ganaderia y pesca. Si o No. Vacio = No.',
        ],
      ],
    ],

    'formas-pago' => [
      'hoja' => 'Formas de pago',
      'titulo' => 'Formas de pago',
      'descripcion' => 'Las usan los clientes y proveedores. Vaya al principio del archivo.',
      'claveCodigo' => 'codigo',
      'codigoAutomatico' => false,
      'unicos' => [],
      'columnas' => [
        [
          'clave' => 'codigo', 'cabecera' => 'Codigo', 'obligatoria' => true, 'tipo' => 'texto',
          'max' => 2, 'ejemplo' => 'EU', 'ayuda' => 'Codigo de la forma de pago (hasta 2 caracteres).',
        ],
        [
          'clave' => 'descripcion', 'cabecera' => 'Descripcion', 'obligatoria' => true, 'tipo' => 'texto',
          'max' => 40, 'ejemplo' => 'Efectivo', 'ayuda' => 'Nombre de la forma de pago.',
        ],
        [
          'clave' => 'abreviacion', 'cabecera' => 'Abreviacion', 'obligatoria' => false, 'tipo' => 'texto',
          'max' => 3, 'ejemplo' => 'Eu', 'ayuda' => 'Hasta 3 caracteres.',
        ],
        [
          'clave' => 'cobroDeArqueo', 'cabecera' => 'Cobro de arqueo', 'obligatoria' => false, 'tipo' => 'booleano',
          'max' => null, 'ejemplo' => 'Si',
          'ayuda' => 'Si es un cobro al contado que entra en el arqueo de caja. Si o No. Vacio = No.',
        ],
        [
          'clave' => 'abrirCajon', 'cabecera' => 'Abrir cajon', 'obligatoria' => false, 'tipo' => 'booleano',
          'max' => null, 'ejemplo' => 'Si', 'ayuda' => 'Abre el cajon al cobrar. Si o No. Vacio = No.',
        ],
        [
          'clave' => 'numVtos', 'cabecera' => 'Num. vencimientos', 'obligatoria' => false, 'tipo' => 'entero',
          'max' => null, 'ejemplo' => '2', 'ayuda' => 'Numero de vencimientos. Vacio = 0 (pago al momento).',
        ],
        [
          'clave' => 'dias1erVto', 'cabecera' => 'Dias 1er vencimiento', 'obligatoria' => false, 'tipo' => 'entero',
          'max' => null, 'ejemplo' => '30', 'ayuda' => 'Dias hasta el primer vencimiento. Vacio = 0.',
        ],
        [
          'clave' => 'diasEntreVtos', 'cabecera' => 'Dias entre vencimientos', 'obligatoria' => false,
          'tipo' => 'entero', 'max' => null, 'ejemplo' => '30', 'ayuda' => 'Dias entre un vencimiento y el siguiente. Vacio = 0.',
        ],
      ],
    ],

    'macrofamilias' => [
      'hoja' => 'MacroFamilias',
      'titulo' => 'MacroFamilias',
      'descripcion' => 'Agrupan las familias. Vaya primero en el archivo.',
      'claveCodigo' => 'codigo',
      'codigoAutomatico' => false,
      'unicos' => [],
      'columnas' => [
        [
          'clave' => 'codigo', 'cabecera' => 'Codigo', 'obligatoria' => true, 'tipo' => 'texto',
          'max' => 6, 'ejemplo' => '01', 'ayuda' => 'Codigo de la macrofamilia (numero).',
        ],
        [
          'clave' => 'descripcion', 'cabecera' => 'Descripcion', 'obligatoria' => true, 'tipo' => 'texto',
          'max' => 40, 'ejemplo' => 'Plantas', 'ayuda' => 'Nombre de la macrofamilia.',
        ],
      ],
    ],

    'familias' => [
      'hoja' => 'Familias',
      'titulo' => 'Familias',
      'descripcion' => 'Agrupan los articulos. La macrofamilia debe existir ya o venir en la hoja MacroFamilias.',
      'claveCodigo' => 'codigo',
      'codigoAutomatico' => false,
      'unicos' => [],
      'columnas' => [
        [
          'clave' => 'codigo', 'cabecera' => 'Codigo', 'obligatoria' => true, 'tipo' => 'texto',
          'max' => 6, 'ejemplo' => '001', 'ayuda' => 'Codigo de la familia (hasta 6 caracteres).',
        ],
        [
          'clave' => 'descripcion', 'cabecera' => 'Descripcion', 'obligatoria' => true, 'tipo' => 'texto',
          'max' => 40, 'ejemplo' => 'Plantas de interior', 'ayuda' => 'Nombre de la familia.',
        ],
        [
          'clave' => 'macroFamiliaCodigo', 'cabecera' => 'Macrofamilia', 'obligatoria' => true, 'tipo' => 'texto',
          'max' => 6, 'ejemplo' => '01', 'ayuda' => 'Codigo de una macrofamilia (existente o de la hoja MacroFamilias).',
          'ref' => 'macrofamilias',
        ],
      ],
    ],

    'subfamilias' => [
      'hoja' => 'SubFamilias',
      'titulo' => 'SubFamilias',
      'descripcion' => 'Subdividen una familia. La familia debe existir ya o venir en la hoja Familias.',
      'claveCodigo' => 'codigo',
      'codigoAutomatico' => false,
      'unicos' => [],
      'columnas' => [
        [
          'clave' => 'codigo', 'cabecera' => 'Codigo', 'obligatoria' => true, 'tipo' => 'texto',
          'max' => 6, 'ejemplo' => '001', 'ayuda' => 'Numero de la subfamilia (no puede repetirse).',
        ],
        [
          'clave' => 'descripcion', 'cabecera' => 'Descripcion', 'obligatoria' => true, 'tipo' => 'texto',
          'max' => 40, 'ejemplo' => 'Cactus', 'ayuda' => 'Nombre de la subfamilia.',
        ],
        [
          'clave' => 'familiaCodigo', 'cabecera' => 'Familia', 'obligatoria' => true, 'tipo' => 'texto',
          'max' => 6, 'ejemplo' => '001', 'ayuda' => 'Codigo de la familia a la que pertenece (existente o de la hoja Familias).',
          'ref' => 'familias',
        ],
      ],
    ],

    'proveedores' => [
      'hoja' => 'Proveedores',
      'titulo' => 'Proveedores',
      'descripcion' => 'Si deja el codigo vacio se numera solo (si la tienda tiene "Generar proveedor").',
      'claveCodigo' => 'codigo',
      'codigoAutomatico' => true,
      'unicos' => [],
      'columnas' => [
        [
          'clave' => 'codigo', 'cabecera' => 'Codigo', 'obligatoria' => false, 'tipo' => 'texto',
          'max' => 6, 'ejemplo' => '25',
          'ayuda' => 'Hasta 6 caracteres. Vacio = numeracion automatica (solo si la tienda la tiene activa).',
        ],
        [
          'clave' => 'nombre', 'cabecera' => 'Razon social', 'obligatoria' => true, 'tipo' => 'texto',
          'max' => 50, 'ejemplo' => 'Viveros Garcia S.L.', 'ayuda' => 'Nombre o razon social.',
        ],
        [
          'clave' => 'formaPago', 'cabecera' => 'Forma de pago', 'obligatoria' => true, 'tipo' => 'texto',
          'max' => 2, 'ejemplo' => '01', 'ayuda' => 'Codigo de una forma de pago que ya exista.',
          'ref' => 'formas-pago',
        ],
        [
          'clave' => 'nif', 'cabecera' => 'NIF', 'obligatoria' => false, 'tipo' => 'texto',
          'max' => 16, 'ejemplo' => 'B12345678', 'ayuda' => 'NIF o CIF.',
        ],
        [
          'clave' => 'personaContacto', 'cabecera' => 'Persona de contacto', 'obligatoria' => false,
          'tipo' => 'texto', 'max' => 50, 'ejemplo' => 'Ana Lopez', 'ayuda' => '',
        ],
        [
          'clave' => 'direccion', 'cabecera' => 'Direccion', 'obligatoria' => false, 'tipo' => 'texto',
          'max' => 50, 'ejemplo' => 'Camino Real 12', 'ayuda' => '',
        ],
        [
          'clave' => 'poblacion', 'cabecera' => 'Poblacion', 'obligatoria' => false, 'tipo' => 'texto',
          'max' => 50, 'ejemplo' => 'Girona', 'ayuda' => '',
        ],
        [
          'clave' => 'codigoPostal', 'cabecera' => 'Codigo postal', 'obligatoria' => false, 'tipo' => 'texto',
          'max' => 8, 'ejemplo' => '17001', 'ayuda' => '',
        ],
        [
          'clave' => 'provincia', 'cabecera' => 'Provincia', 'obligatoria' => false, 'tipo' => 'texto',
          'max' => 50, 'ejemplo' => 'Girona', 'ayuda' => '',
        ],
        [
          'clave' => 'pais', 'cabecera' => 'Pais', 'obligatoria' => false, 'tipo' => 'texto',
          'max' => 30, 'ejemplo' => 'España', 'ayuda' => '',
        ],
        [
          'clave' => 'telefono1', 'cabecera' => 'Telefono', 'obligatoria' => false, 'tipo' => 'texto',
          'max' => 15, 'ejemplo' => '972000000', 'ayuda' => '',
        ],
        [
          'clave' => 'telefono2', 'cabecera' => 'Telefono 2', 'obligatoria' => false, 'tipo' => 'texto',
          'max' => 15, 'ejemplo' => '600000000', 'ayuda' => '',
        ],
        [
          'clave' => 'email', 'cabecera' => 'Email', 'obligatoria' => false, 'tipo' => 'texto',
          'max' => 50, 'ejemplo' => 'compras@viveros.com', 'ayuda' => '',
        ],
        [
          'clave' => 'iban', 'cabecera' => 'IBAN', 'obligatoria' => false, 'tipo' => 'texto',
          'max' => 34, 'ejemplo' => 'ES9121000418450200051332', 'ayuda' => 'Se valida el IBAN si se rellena.',
        ],
      ],
    ],

    'articulos' => [
      'hoja' => 'Articulos',
      'titulo' => 'Articulos',
      'descripcion' => 'La familia, subfamilia, agrupacion, proveedor e impuesto deben existir (o venir en este mismo archivo).',
      'claveCodigo' => 'codigo',
      'codigoAutomatico' => true,
      'unicos' => [],
      'columnas' => [
        [
          'clave' => 'codigo', 'cabecera' => 'Codigo', 'obligatoria' => false, 'tipo' => 'texto',
          'max' => 18, 'ejemplo' => '8410000000017',
          'ayuda' => 'Hasta 18 caracteres. Vacio = numeracion automatica (solo si la tienda la tiene activa).',
        ],
        [
          'clave' => 'descripcion', 'cabecera' => 'Descripcion', 'obligatoria' => true, 'tipo' => 'texto',
          'max' => 50, 'ejemplo' => 'Ficus benjamina 20 cm', 'ayuda' => 'Nombre del articulo.',
        ],
        [
          'clave' => 'familia', 'cabecera' => 'Familia', 'obligatoria' => true, 'tipo' => 'texto',
          'max' => 6, 'ejemplo' => '001', 'ayuda' => 'Codigo de familia (existente o de la hoja Familias).',
          'ref' => 'familias',
        ],
        [
          'clave' => 'subfamilia', 'cabecera' => 'Subfamilia', 'obligatoria' => true, 'tipo' => 'texto',
          'max' => 6, 'ejemplo' => '001', 'ayuda' => 'Codigo de una subfamilia (existente o de la hoja SubFamilias).',
          'ref' => 'subfamilias',
        ],
        [
          'clave' => 'agrupacion', 'cabecera' => 'Agrupacion', 'obligatoria' => true, 'tipo' => 'texto',
          'max' => 6, 'ejemplo' => '1', 'ayuda' => 'Codigo de una agrupacion que ya exista.',
          'ref' => 'agrupaciones',
        ],
        [
          'clave' => 'proveedorHabitual', 'cabecera' => 'Proveedor', 'obligatoria' => true, 'tipo' => 'texto',
          'max' => 6, 'ejemplo' => '25', 'ayuda' => 'Codigo de proveedor (existente o de la hoja Proveedores).',
          'ref' => 'proveedores',
        ],
        [
          'clave' => 'impuestoCodigo', 'cabecera' => 'Impuesto', 'obligatoria' => true, 'tipo' => 'texto',
          'max' => 2, 'ejemplo' => '01', 'ayuda' => 'Codigo de un impuesto que ya exista.',
          'ref' => 'impuestos',
        ],
        [
          'clave' => 'precioVen1', 'cabecera' => 'Precio venta', 'obligatoria' => false, 'tipo' => 'decimal',
          'max' => null, 'ejemplo' => '12,50', 'ayuda' => 'Precio de venta (tarifa 1).',
        ],
        [
          'clave' => 'precioUltimo', 'cabecera' => 'Precio coste', 'obligatoria' => false, 'tipo' => 'decimal',
          'max' => null, 'ejemplo' => '6,00', 'ayuda' => 'Precio de coste.',
        ],
        [
          'clave' => 'alternativo', 'cabecera' => 'Codigo alternativo', 'obligatoria' => false, 'tipo' => 'texto',
          'max' => 18, 'ejemplo' => 'FIC-20', 'ayuda' => 'Referencia alternativa.',
        ],
      ],
    ],

    'clientes' => [
      'hoja' => 'Clientes',
      'titulo' => 'Clientes',
      'descripcion' => 'Si deja el codigo vacio se numera solo (si la tienda tiene "Generar clientes").',
      'claveCodigo' => 'codigo',
      'codigoAutomatico' => true,
      'unicos' => ['nif'],
      'columnas' => [
        [
          'clave' => 'codigo', 'cabecera' => 'Codigo', 'obligatoria' => false, 'tipo' => 'texto',
          'max' => 9, 'ejemplo' => '001000123',
          'ayuda' => 'Hasta 9 caracteres. Vacio = numeracion automatica (solo si la tienda la tiene activa).',
        ],
        [
          'clave' => 'nombre', 'cabecera' => 'Razon social', 'obligatoria' => true, 'tipo' => 'texto',
          'max' => 50, 'ejemplo' => 'Maria Perez Soler', 'ayuda' => 'Nombre o razon social.',
        ],
        [
          'clave' => 'nif', 'cabecera' => 'NIF', 'obligatoria' => true, 'tipo' => 'texto',
          'max' => 16, 'ejemplo' => '12345678Z', 'ayuda' => 'NIF, NIE o CIF. No puede repetirse entre clientes activos.',
        ],
        [
          'clave' => 'formaPago', 'cabecera' => 'Forma de pago', 'obligatoria' => true, 'tipo' => 'texto',
          'max' => 2, 'ejemplo' => '01', 'ayuda' => 'Codigo de una forma de pago que ya exista.',
          'ref' => 'formas-pago',
        ],
        [
          'clave' => 'personaContacto', 'cabecera' => 'Persona de contacto', 'obligatoria' => false,
          'tipo' => 'texto', 'max' => 50, 'ejemplo' => 'Maria', 'ayuda' => '',
        ],
        [
          'clave' => 'direccion', 'cabecera' => 'Direccion', 'obligatoria' => false, 'tipo' => 'texto',
          'max' => 50, 'ejemplo' => 'Carrer Major 5', 'ayuda' => '',
        ],
        [
          'clave' => 'poblacion', 'cabecera' => 'Poblacion', 'obligatoria' => false, 'tipo' => 'texto',
          'max' => 50, 'ejemplo' => 'Girona', 'ayuda' => '',
        ],
        [
          'clave' => 'codigoPostal', 'cabecera' => 'Codigo postal', 'obligatoria' => false, 'tipo' => 'texto',
          'max' => 8, 'ejemplo' => '17001', 'ayuda' => '',
        ],
        [
          'clave' => 'provincia', 'cabecera' => 'Provincia', 'obligatoria' => false, 'tipo' => 'texto',
          'max' => 50, 'ejemplo' => 'Girona', 'ayuda' => '',
        ],
        [
          'clave' => 'pais', 'cabecera' => 'Pais', 'obligatoria' => false, 'tipo' => 'texto',
          'max' => 50, 'ejemplo' => 'España', 'ayuda' => 'Vacio = España.',
        ],
        [
          'clave' => 'telefono1', 'cabecera' => 'Telefono', 'obligatoria' => false, 'tipo' => 'texto',
          'max' => 15, 'ejemplo' => '600000000', 'ayuda' => '',
        ],
        [
          'clave' => 'telefono2', 'cabecera' => 'Telefono 2', 'obligatoria' => false, 'tipo' => 'texto',
          'max' => 15, 'ejemplo' => '972000000', 'ayuda' => '',
        ],
        [
          'clave' => 'email', 'cabecera' => 'Email', 'obligatoria' => false, 'tipo' => 'texto',
          'max' => 100, 'ejemplo' => 'maria@correo.com', 'ayuda' => '',
        ],
        [
          'clave' => 'tarjetaFidelizacion', 'cabecera' => 'Tarjeta fidelizacion', 'obligatoria' => false,
          'tipo' => 'texto', 'max' => 20, 'ejemplo' => 'XPR71015',
          'ayuda' => 'Numero de tarjeta de fidelizacion. Vacio = el cliente no tiene fidelizacion.',
        ],
        [
          'clave' => 'fechaAltaFidelizacion', 'cabecera' => 'Fecha alta fidelizacion', 'obligatoria' => false,
          'tipo' => 'texto', 'max' => 10, 'ejemplo' => '01/01/1995',
          'ayuda' => 'Fecha de alta de la tarjeta (dd/mm/aaaa). Si tiene tarjeta y no hay fecha, se usa 01/01/1995.',
        ],
        [
          'clave' => 'observaciones', 'cabecera' => 'Observaciones', 'obligatoria' => false, 'tipo' => 'texto',
          'max' => 500, 'ejemplo' => '', 'ayuda' => 'Notas libres.',
        ],
      ],
    ],

    'almacenes' => [
      'hoja' => 'Almacenes',
      'titulo' => 'Almacenes',
      'descripcion' => 'Almacenes de stock. Van antes que las tiendas: cada tienda trabaja con un almacen.',
      'claveCodigo' => 'codigo',
      'codigoAutomatico' => false,
      'unicos' => [],
      'columnas' => [
        [
          'clave' => 'codigo', 'cabecera' => 'Codigo', 'obligatoria' => true, 'tipo' => 'entero',
          'max' => null, 'ejemplo' => '1', 'ayuda' => 'Codigo numerico del almacen (mayor que 0).',
        ],
        [
          'clave' => 'descripcion', 'cabecera' => 'Descripcion', 'obligatoria' => true, 'tipo' => 'texto',
          'max' => 40, 'ejemplo' => 'Almacen central', 'ayuda' => 'Nombre del almacen.',
        ],
        [
          'clave' => 'central', 'cabecera' => 'Central', 'obligatoria' => false, 'tipo' => 'booleano',
          'max' => null, 'ejemplo' => 'No', 'ayuda' => 'Almacen central. Si o No. Vacio = No.',
        ],
        [
          'clave' => 'externo', 'cabecera' => 'Externo', 'obligatoria' => false, 'tipo' => 'booleano',
          'max' => null, 'ejemplo' => 'No', 'ayuda' => 'Almacen externo. Si o No. Vacio = No.',
        ],
        [
          'clave' => 'reservaDirecta', 'cabecera' => 'Reserva directa', 'obligatoria' => false,
          'tipo' => 'booleano', 'max' => null, 'ejemplo' => 'No', 'ayuda' => 'Si o No. Vacio = No.',
        ],
        [
          'clave' => 'traspasoAutomatico', 'cabecera' => 'Traspaso automatico', 'obligatoria' => false,
          'tipo' => 'booleano', 'max' => null, 'ejemplo' => 'No', 'ayuda' => 'Si o No. Vacio = No.',
        ],
        [
          'clave' => 'gastos', 'cabecera' => 'Gastos', 'obligatoria' => false, 'tipo' => 'booleano',
          'max' => null, 'ejemplo' => 'No', 'ayuda' => 'Almacen de gastos / mermas. Si o No. Vacio = No.',
        ],
        [
          'clave' => 'consolidaStockWeb', 'cabecera' => 'Consolida stock web', 'obligatoria' => false,
          'tipo' => 'booleano', 'max' => null, 'ejemplo' => 'No', 'ayuda' => 'Si o No. Vacio = No.',
        ],
        [
          'clave' => 'centroCoste', 'cabecera' => 'Centro de coste', 'obligatoria' => false, 'tipo' => 'texto',
          'max' => 10, 'ejemplo' => '', 'ayuda' => 'Codigo de centro de coste. Vacio = ninguno.',
        ],
      ],
    ],

    'tiendas' => [
      'hoja' => 'Tiendas',
      'titulo' => 'Tiendas',
      'descripcion' => 'Empresas / tiendas. El almacen debe existir ya o venir en la hoja Almacenes. Los contadores van en la hoja Contadores.',
      'claveCodigo' => 'codigo',
      'codigoAutomatico' => false,
      'unicos' => [],
      'columnas' => [
        [
          'clave' => 'codigo', 'cabecera' => 'Codigo', 'obligatoria' => true, 'tipo' => 'texto',
          'max' => 3, 'ejemplo' => '1', 'ayuda' => 'Codigo de la tienda (hasta 3 caracteres).',
        ],
        [
          'clave' => 'nombre', 'cabecera' => 'Nombre', 'obligatoria' => true, 'tipo' => 'texto',
          'max' => 50, 'ejemplo' => 'Garden Centre', 'ayuda' => 'Nombre comercial.',
        ],
        [
          'clave' => 'nombreFiscal', 'cabecera' => 'Nombre fiscal', 'obligatoria' => false, 'tipo' => 'texto',
          'max' => 200, 'ejemplo' => 'Garden Centre SL', 'ayuda' => 'Razon social que sale en las facturas.',
        ],
        [
          'clave' => 'nif', 'cabecera' => 'NIF', 'obligatoria' => false, 'tipo' => 'texto',
          'max' => 16, 'ejemplo' => 'B12345678', 'ayuda' => '',
        ],
        [
          'clave' => 'direccion', 'cabecera' => 'Direccion', 'obligatoria' => false, 'tipo' => 'texto',
          'max' => 50, 'ejemplo' => 'Carrer Major 5', 'ayuda' => '',
        ],
        [
          'clave' => 'codigoPostal', 'cabecera' => 'Codigo postal', 'obligatoria' => false, 'tipo' => 'texto',
          'max' => 8, 'ejemplo' => '17001', 'ayuda' => '',
        ],
        [
          'clave' => 'poblacion', 'cabecera' => 'Poblacion', 'obligatoria' => false, 'tipo' => 'texto',
          'max' => 50, 'ejemplo' => 'Girona', 'ayuda' => '',
        ],
        [
          'clave' => 'provincia', 'cabecera' => 'Provincia', 'obligatoria' => false, 'tipo' => 'texto',
          'max' => 50, 'ejemplo' => 'Girona', 'ayuda' => '',
        ],
        [
          'clave' => 'pais', 'cabecera' => 'Pais', 'obligatoria' => false, 'tipo' => 'texto',
          'max' => 30, 'ejemplo' => 'España', 'ayuda' => '',
        ],
        [
          'clave' => 'telefono1', 'cabecera' => 'Telefono', 'obligatoria' => false, 'tipo' => 'texto',
          'max' => 10, 'ejemplo' => '972000000', 'ayuda' => '',
        ],
        [
          'clave' => 'telefono2', 'cabecera' => 'Telefono 2', 'obligatoria' => false, 'tipo' => 'texto',
          'max' => 10, 'ejemplo' => '600000000', 'ayuda' => '',
        ],
        [
          'clave' => 'email', 'cabecera' => 'Email', 'obligatoria' => false, 'tipo' => 'texto',
          'max' => 50, 'ejemplo' => 'tienda@correo.com', 'ayuda' => '',
        ],
        [
          'clave' => 'almacenCodigo', 'cabecera' => 'Almacen', 'obligatoria' => true, 'tipo' => 'entero',
          'max' => null, 'ejemplo' => '1', 'ayuda' => 'Codigo de un almacen (existente o de la hoja Almacenes).',
          'ref' => 'almacenes',
        ],
        [
          'clave' => 'codIvaNormal', 'cabecera' => 'IVA normal', 'obligatoria' => false, 'tipo' => 'texto',
          'max' => 3, 'ejemplo' => 'IG', 'ayuda' => 'Codigo del impuesto normal (existente o de la hoja Impuestos).',
          'ref' => 'impuestos',
        ],
        [
          'clave' => 'codIvaReducido', 'cabecera' => 'IVA reducido', 'obligatoria' => false, 'tipo' => 'texto',
          'max' => 3, 'ejemplo' => 'IR', 'ayuda' => 'Codigo del impuesto reducido.', 'ref' => 'impuestos',
        ],
        [
          'clave' => 'codIvaSuperReducido', 'cabecera' => 'IVA superreducido', 'obligatoria' => false,
          'tipo' => 'texto', 'max' => 3, 'ejemplo' => 'IS', 'ayuda' => 'Codigo del impuesto superreducido.',
          'ref' => 'impuestos',
        ],
        [
          'clave' => 'codIvaIncrementado', 'cabecera' => 'IVA incrementado', 'obligatoria' => false,
          'tipo' => 'texto', 'max' => 3, 'ejemplo' => '', 'ayuda' => 'Codigo del impuesto incrementado.',
          'ref' => 'impuestos',
        ],
        [
          'clave' => 'recargo', 'cabecera' => 'Recargo de equivalencia', 'obligatoria' => false,
          'tipo' => 'booleano', 'max' => null, 'ejemplo' => 'No', 'ayuda' => 'Si o No. Vacio = No.',
        ],
        [
          'clave' => 'regimenCanario', 'cabecera' => 'Regimen canario', 'obligatoria' => false,
          'tipo' => 'booleano', 'max' => null, 'ejemplo' => 'No', 'ayuda' => 'Si o No. Vacio = No.',
        ],
        [
          'clave' => 'serieFacturas', 'cabecera' => 'Serie facturas', 'obligatoria' => false, 'tipo' => 'texto',
          'max' => 3, 'ejemplo' => 'A', 'ayuda' => 'Serie de la numeracion de facturas. Vacio = sin serie.',
        ],
        [
          'clave' => 'serieAbonos', 'cabecera' => 'Serie abonos', 'obligatoria' => false, 'tipo' => 'texto',
          'max' => 3, 'ejemplo' => 'R', 'ayuda' => 'Serie de la numeracion de abonos. Vacio = sin serie.',
        ],
        [
          'clave' => 'tarifa', 'cabecera' => 'Tarifa', 'obligatoria' => false, 'tipo' => 'entero',
          'max' => null, 'ejemplo' => '1', 'ayuda' => 'Tarifa de venta de la tienda (1 a 9). Vacio = 1.',
        ],
        [
          'clave' => 'genClientes', 'cabecera' => 'Numeracion auto. clientes', 'obligatoria' => false,
          'tipo' => 'booleano', 'max' => null, 'ejemplo' => 'No',
          'ayuda' => 'Numerar los clientes nuevos con el contador de la tienda. Si o No. Vacio = No.',
        ],
        [
          'clave' => 'genProveedores', 'cabecera' => 'Numeracion auto. proveedores', 'obligatoria' => false,
          'tipo' => 'booleano', 'max' => null, 'ejemplo' => 'No',
          'ayuda' => 'Numerar los proveedores nuevos con el contador de la tienda. Si o No. Vacio = No.',
        ],
        [
          'clave' => 'genArticulos', 'cabecera' => 'Numeracion auto. articulos', 'obligatoria' => false,
          'tipo' => 'booleano', 'max' => null, 'ejemplo' => 'No',
          'ayuda' => 'Numerar los articulos nuevos con el contador de la tienda. Si o No. Vacio = No.',
        ],
        [
          'clave' => 'genBarras', 'cabecera' => 'Generar EAN automaticos', 'obligatoria' => false,
          'tipo' => 'booleano', 'max' => null, 'ejemplo' => 'No',
          'ayuda' => 'Generar codigos de barras propios para los articulos nuevos. Si o No. Vacio = No.',
        ],
        [
          'clave' => 'esCentral', 'cabecera' => 'Tienda central', 'obligatoria' => false, 'tipo' => 'booleano',
          'max' => null, 'ejemplo' => 'No', 'ayuda' => 'Si o No. Vacio = No.',
        ],
        [
          'clave' => 'tipoCalculoFidelizacion', 'cabecera' => 'Plan de fidelizacion', 'obligatoria' => false,
          'tipo' => 'texto', 'max' => 20, 'ejemplo' => 'EUROS',
          'ayuda' => 'Codigo de un plan de fidelizacion existente (Configuracion > Fidelizacion). Vacio = ninguno.',
          'ref' => 'tipos-calculo-fidelizacion',
        ],
        [
          'clave' => 'centroCoste', 'cabecera' => 'Centro de coste', 'obligatoria' => false, 'tipo' => 'texto',
          'max' => 10, 'ejemplo' => '', 'ayuda' => '',
        ],
        [
          'clave' => 'codigoExterno', 'cabecera' => 'Codigo externo', 'obligatoria' => false, 'tipo' => 'texto',
          'max' => 10, 'ejemplo' => '', 'ayuda' => 'Codigo de la tienda en otros sistemas.',
        ],
      ],
    ],

    'trabajadores' => [
      'hoja' => 'Vendedores',
      'titulo' => 'Vendedores',
      'descripcion' => 'Vendedores, agentes, operarios y tecnicos (Mantenimiento > Trabajadores).',
      'claveCodigo' => 'codigo',
      'codigoAutomatico' => false,
      'unicos' => [],
      'columnas' => [
        [
          'clave' => 'codigo', 'cabecera' => 'Codigo', 'obligatoria' => true, 'tipo' => 'texto',
          'max' => 4, 'ejemplo' => '01', 'ayuda' => 'Codigo del vendedor (hasta 4 caracteres).',
        ],
        [
          'clave' => 'nombre', 'cabecera' => 'Nombre', 'obligatoria' => true, 'tipo' => 'texto',
          'max' => 50, 'ejemplo' => 'Maria Garcia', 'ayuda' => '',
        ],
        [
          'clave' => 'usuarioCodigo', 'cabecera' => 'Usuario', 'obligatoria' => true, 'tipo' => 'texto',
          'max' => 6, 'ejemplo' => 'MARIA',
          'ayuda' => 'Codigo del usuario de acceso (hasta 6 caracteres). Si todavia no existe se avisa, pero la fila se importa.',
          'refAviso' => 'usuarios',
        ],
        [
          'clave' => 'vendedor', 'cabecera' => 'Vendedor', 'obligatoria' => false, 'tipo' => 'booleano',
          'max' => null, 'ejemplo' => 'Si', 'ayuda' => 'Marque al menos uno de los cuatro tipos. Si o No.',
        ],
        [
          'clave' => 'agente', 'cabecera' => 'Agente', 'obligatoria' => false, 'tipo' => 'booleano',
          'max' => null, 'ejemplo' => 'No', 'ayuda' => 'Si o No.',
        ],
        [
          'clave' => 'operario', 'cabecera' => 'Operario', 'obligatoria' => false, 'tipo' => 'booleano',
          'max' => null, 'ejemplo' => 'No', 'ayuda' => 'Si o No.',
        ],
        [
          'clave' => 'tecnico', 'cabecera' => 'Tecnico', 'obligatoria' => false, 'tipo' => 'booleano',
          'max' => null, 'ejemplo' => 'No', 'ayuda' => 'Si o No.',
        ],
        [
          'clave' => 'comision', 'cabecera' => '% Comision', 'obligatoria' => false, 'tipo' => 'decimal',
          'max' => null, 'ejemplo' => '2,5', 'ayuda' => 'Comision sobre ventas. Vacio = 0.',
        ],
        [
          'clave' => 'tarjeta', 'cabecera' => 'Tarjeta', 'obligatoria' => false, 'tipo' => 'entero',
          'max' => null, 'ejemplo' => '', 'ayuda' => 'Numero de tarjeta del vendedor. Vacio = 0.',
        ],
        [
          'clave' => 'password', 'cabecera' => 'Contrasena', 'obligatoria' => false, 'tipo' => 'texto',
          'max' => 9, 'ejemplo' => '1234', 'ayuda' => 'Clave numerica del vendedor. Vacio = sin clave.',
        ],
        [
          'clave' => 'observaciones', 'cabecera' => 'Observaciones', 'obligatoria' => false, 'tipo' => 'texto',
          'max' => 500, 'ejemplo' => '', 'ayuda' => 'Notas libres.',
        ],
      ],
    ],

    'puestos-trabajo' => [
      'hoja' => 'Puestos de trabajo',
      'titulo' => 'Puestos de trabajo',
      'descripcion' => 'Cajas / terminales. La tienda debe existir ya o venir en la hoja Tiendas.',
      'claveCodigo' => 'codigo',
      'codigoAutomatico' => false,
      'unicos' => [],
      'columnas' => [
        [
          'clave' => 'codigo', 'cabecera' => 'Codigo', 'obligatoria' => true, 'tipo' => 'texto',
          'max' => 2, 'ejemplo' => '01', 'ayuda' => 'Codigo del puesto (hasta 2 caracteres).',
        ],
        [
          'clave' => 'descripcion', 'cabecera' => 'Descripcion', 'obligatoria' => true, 'tipo' => 'texto',
          'max' => 50, 'ejemplo' => 'Caja 1', 'ayuda' => 'Nombre del puesto.',
        ],
        [
          'clave' => 'tiendaCodigo', 'cabecera' => 'Tienda', 'obligatoria' => true, 'tipo' => 'texto',
          'max' => 3, 'ejemplo' => '1', 'ayuda' => 'Codigo de una tienda (existente o de la hoja Tiendas).',
          'ref' => 'tiendas',
        ],
        [
          'clave' => 'trabajadorCodigo', 'cabecera' => 'Vendedor', 'obligatoria' => false, 'tipo' => 'texto',
          'max' => 4, 'ejemplo' => '01',
          'ayuda' => 'Vendedor por defecto del puesto (existente o de la hoja Vendedores). Vacio = ninguno.',
          'ref' => 'trabajadores',
        ],
        [
          'clave' => 'nivelBar', 'cabecera' => 'Teclado tactil', 'obligatoria' => false, 'tipo' => 'texto',
          'max' => 3, 'ejemplo' => '001',
          'ayuda' => 'Teclado tactil del puesto (existente o de la hoja Teclados TPV). Vacio = el puesto no tiene teclado tactil.',
          'ref' => 'teclados-tpv',
        ],
        [
          'clave' => 'usuarioCodigo', 'cabecera' => 'Usuario', 'obligatoria' => false, 'tipo' => 'texto',
          'max' => 6, 'ejemplo' => '', 'ayuda' => 'Usuario por defecto del puesto. Si no existe se avisa.',
          'refAviso' => 'usuarios',
        ],
        [
          'clave' => 'tarifa', 'cabecera' => 'Tarifa', 'obligatoria' => false, 'tipo' => 'entero',
          'max' => null, 'ejemplo' => '1', 'ayuda' => 'Tarifa de venta del puesto (1 a 9). Vacio = la de la tienda.',
        ],
        [
          'clave' => 'cajon', 'cabecera' => 'Cajon portamonedas', 'obligatoria' => false, 'tipo' => 'booleano',
          'max' => null, 'ejemplo' => 'Si', 'ayuda' => 'Si o No. Vacio = No.',
        ],
        [
          'clave' => 'copiasTicket', 'cabecera' => 'Copias de ticket', 'obligatoria' => false, 'tipo' => 'entero',
          'max' => null, 'ejemplo' => '1', 'ayuda' => 'Vacio = 0.',
        ],
        [
          'clave' => 'impresoraTickets', 'cabecera' => 'Impresora de tickets', 'obligatoria' => false,
          'tipo' => 'texto', 'max' => 100, 'ejemplo' => '',
          'ayuda' => 'Nombre de la impresora en Windows. Suele ser distinta en cada ordenador: revisela despues.',
        ],
        [
          'clave' => 'ultSesion', 'cabecera' => 'Ultima sesion de caja', 'obligatoria' => false, 'tipo' => 'entero',
          'max' => null, 'ejemplo' => '125',
          'ayuda' => 'Contador de sesiones (arqueos) del puesto: la proxima sera la siguiente. Vacio = 0.',
        ],
      ],
    ],

    /**
     * Teclados tactiles del TPV (DefPlusC + DefPlus): una fila por boton. Modo "teclados": lo trata
     * ImportacionService::importarTeclados() con la misma logica que el editor del TPV (TpvTecladoService).
     */
    'teclados-tpv' => [
      'hoja' => 'Teclados TPV',
      'titulo' => 'Teclados TPV',
      'descripcion' => 'Teclados tactiles del TPV, una fila por boton. Vaya despues de los articulos.',
      'modo' => 'teclados',
      'modulo' => 'tpv',
      'permiso' => 'editar',
      'claveCodigo' => 'teclado',
      'clavesCompuestas' => ['teclado', 'nivel', 'posicion'],
      'codigoAutomatico' => false,
      'unicos' => [],
      'columnas' => [
        [
          'clave' => 'teclado', 'cabecera' => 'Teclado', 'obligatoria' => true, 'tipo' => 'texto',
          'max' => 3, 'ejemplo' => '001', 'ayuda' => 'Codigo del teclado tactil (3 cifras). Se crea la primera vez que aparece.',
        ],
        [
          'clave' => 'nombreTeclado', 'cabecera' => 'Nombre del teclado', 'obligatoria' => false, 'tipo' => 'texto',
          'max' => 25, 'ejemplo' => 'Bar', 'ayuda' => 'Solo se usa al crear el teclado. Vacio = "Teclado 001".',
        ],
        [
          'clave' => 'nivel', 'cabecera' => 'Nivel', 'obligatoria' => true, 'tipo' => 'texto',
          'max' => 9, 'ejemplo' => '000',
          'ayuda' => '000 = primera pantalla (grupos). Los demas niveles: vea las instrucciones.',
        ],
        [
          'clave' => 'posicion', 'cabecera' => 'Posicion', 'obligatoria' => true, 'tipo' => 'entero',
          'max' => null, 'ejemplo' => '0',
          'ayuda' => 'En el nivel 000: 0 a 7. En el resto de niveles: 0 a 13.',
        ],
        [
          'clave' => 'tipo', 'cabecera' => 'Tipo', 'obligatoria' => true, 'tipo' => 'texto',
          'max' => 8, 'ejemplo' => 'articulo', 'ayuda' => 'articulo, texto o grupo. En el nivel 000 solo grupo.',
        ],
        [
          'clave' => 'articulo', 'cabecera' => 'Articulo', 'obligatoria' => false, 'tipo' => 'texto',
          'max' => 18, 'ejemplo' => 'ART001',
          'ayuda' => 'Obligatorio si el tipo es articulo (existente o de la hoja Articulos).', 'ref' => 'articulos',
        ],
        [
          'clave' => 'texto', 'cabecera' => 'Texto', 'obligatoria' => false, 'tipo' => 'texto',
          'max' => 18, 'ejemplo' => 'Propina', 'ayuda' => 'Obligatorio si el tipo es texto: lo que escribe el boton.',
        ],
        [
          'clave' => 'etiqueta1', 'cabecera' => 'Etiqueta 1', 'obligatoria' => false, 'tipo' => 'texto',
          'max' => 12, 'ejemplo' => 'Cafe', 'ayuda' => 'Lineas del boton (hasta 12 caracteres). Vacia = se usa el articulo o el texto.',
        ],
        [
          'clave' => 'etiqueta2', 'cabecera' => 'Etiqueta 2', 'obligatoria' => false, 'tipo' => 'texto',
          'max' => 12, 'ejemplo' => '', 'ayuda' => '',
        ],
        [
          'clave' => 'etiqueta3', 'cabecera' => 'Etiqueta 3', 'obligatoria' => false, 'tipo' => 'texto',
          'max' => 12, 'ejemplo' => '', 'ayuda' => '',
        ],
        [
          'clave' => 'icono', 'cabecera' => 'Imagen', 'obligatoria' => false, 'tipo' => 'texto',
          'max' => 100, 'ejemplo' => '', 'ayuda' => 'Ruta de la imagen del boton (opcional).',
        ],
        [
          'clave' => 'colorFondo', 'cabecera' => 'Color fondo', 'obligatoria' => false, 'tipo' => 'texto',
          'max' => 7, 'ejemplo' => '#ff8800', 'ayuda' => '#RRGGBB. Vacio = color del sistema.',
        ],
        [
          'clave' => 'colorTexto', 'cabecera' => 'Color texto', 'obligatoria' => false, 'tipo' => 'texto',
          'max' => 7, 'ejemplo' => '#ffffff', 'ayuda' => '#RRGGBB. Vacio = automatico.',
        ],
        [
          'clave' => 'pedirPrecio', 'cabecera' => 'Pedir precio', 'obligatoria' => false, 'tipo' => 'booleano',
          'max' => null, 'ejemplo' => 'No',
          'ayuda' => 'Si o No. Si, el TPV pide el precio al pulsar el boton (solo articulos).',
        ],
      ],
    ],

    /**
     * Contadores de documentos de cada tienda (tabla Empresas_Ges). No crea nada: actualiza la tienda
     * indicada y solo SUBE el contador (si el actual ya es igual o mayor, no se toca).
     */
    'contadores' => [
      'hoja' => 'Contadores',
      'titulo' => 'Contadores de documentos',
      'descripcion' => 'Ultimo numero usado de cada documento, por tienda. Actualiza la tienda y solo sube el contador (nunca lo baja).',
      'modo' => 'contadores',
      'modulo' => 'tiendas',
      'permiso' => 'editar',
      'claveCodigo' => 'codigo',
      'codigoAutomatico' => false,
      'unicos' => [],
      'columnas' => [
        [
          'clave' => 'codigo', 'cabecera' => 'Tienda', 'obligatoria' => true, 'tipo' => 'texto',
          'max' => 3, 'ejemplo' => '1', 'ayuda' => 'Codigo de la tienda (existente o de la hoja Tiendas).',
        ],
        [
          'clave' => 'ultAlbaranVen', 'cabecera' => 'Ult. albaran de venta', 'obligatoria' => false,
          'tipo' => 'entero', 'max' => null, 'ejemplo' => '15230',
          'ayuda' => 'Ultimo numero usado. El proximo documento sera este + 1.',
        ],
        [
          'clave' => 'ultFactura', 'cabecera' => 'Ult. factura', 'obligatoria' => false, 'tipo' => 'entero',
          'max' => null, 'ejemplo' => '4120', 'ayuda' => 'Facturas (numeracion de la serie de facturas de la tienda).',
        ],
        [
          'clave' => 'ultFacturaDiferida', 'cabecera' => 'Ult. factura diferida', 'obligatoria' => false,
          'tipo' => 'entero', 'max' => null, 'ejemplo' => '', 'ayuda' => 'Facturas generadas desde albaranes.',
        ],
        [
          'clave' => 'ultAbono', 'cabecera' => 'Ult. abono', 'obligatoria' => false, 'tipo' => 'entero',
          'max' => null, 'ejemplo' => '85', 'ayuda' => 'Facturas rectificativas / abonos.',
        ],
        [
          'clave' => 'ultAbonoDiferido', 'cabecera' => 'Ult. abono diferido', 'obligatoria' => false,
          'tipo' => 'entero', 'max' => null, 'ejemplo' => '', 'ayuda' => '',
        ],
        [
          'clave' => 'ultTicket', 'cabecera' => 'Ult. ticket', 'obligatoria' => false, 'tipo' => 'entero',
          'max' => null, 'ejemplo' => '', 'ayuda' => 'Tickets de la tienda.',
        ],
        [
          'clave' => 'ultPedidoCli', 'cabecera' => 'Ult. pedido de cliente', 'obligatoria' => false,
          'tipo' => 'entero', 'max' => null, 'ejemplo' => '310', 'ayuda' => 'Pedidos y encargos de clientes.',
        ],
        [
          'clave' => 'ultPreFactura', 'cabecera' => 'Ult. prefactura', 'obligatoria' => false,
          'tipo' => 'entero', 'max' => null, 'ejemplo' => '', 'ayuda' => '',
        ],
        [
          'clave' => 'ultPedidoCom', 'cabecera' => 'Ult. pedido a proveedor', 'obligatoria' => false,
          'tipo' => 'entero', 'max' => null, 'ejemplo' => '640', 'ayuda' => 'Pedidos de compra.',
        ],
        [
          'clave' => 'ultAlbaranCom', 'cabecera' => 'Ult. albaran de compra', 'obligatoria' => false,
          'tipo' => 'entero', 'max' => null, 'ejemplo' => '980', 'ayuda' => 'Albaranes de proveedor.',
        ],
        [
          'clave' => 'ultAlbaranDevCom', 'cabecera' => 'Ult. albaran dev. compra', 'obligatoria' => false,
          'tipo' => 'entero', 'max' => null, 'ejemplo' => '', 'ayuda' => 'Devoluciones a proveedor.',
        ],
        [
          'clave' => 'ultAlbaranTra', 'cabecera' => 'Ult. albaran de traspaso', 'obligatoria' => false,
          'tipo' => 'entero', 'max' => null, 'ejemplo' => '', 'ayuda' => 'Traspasos entre almacenes.',
        ],
        [
          'clave' => 'ultEnvio', 'cabecera' => 'Ult. envio', 'obligatoria' => false, 'tipo' => 'entero',
          'max' => null, 'ejemplo' => '', 'ayuda' => '',
        ],
        [
          'clave' => 'ultCliente', 'cabecera' => 'Ult. codigo de cliente', 'obligatoria' => false,
          'tipo' => 'entero', 'max' => null, 'ejemplo' => '7312',
          'ayuda' => 'Para la numeracion automatica de clientes (el siguiente sera este + 1).',
        ],
        [
          'clave' => 'ultProveedor', 'cabecera' => 'Ult. codigo de proveedor', 'obligatoria' => false,
          'tipo' => 'entero', 'max' => null, 'ejemplo' => '215', 'ayuda' => 'Numeracion automatica de proveedores.',
        ],
        [
          'clave' => 'ultEan', 'cabecera' => 'Ult. EAN generado', 'obligatoria' => false, 'tipo' => 'entero',
          'max' => null, 'ejemplo' => '', 'ayuda' => 'Contador de codigos de barras propios.',
        ],
        [
          'clave' => 'ultOrdenFabricacion', 'cabecera' => 'Ult. orden de fabricacion', 'obligatoria' => false,
          'tipo' => 'entero', 'max' => null, 'ejemplo' => '', 'ayuda' => '',
        ],
      ],
    ],
  ],

  'instrucciones' => [
    'Rellene una hoja por tipo de dato. Las columnas marcadas con * son obligatorias.',
    'No cambie los nombres de las hojas ni de las cabeceras. Puede dejar hojas vacias.',
    'Orden de carga: Impuestos, Formas de pago, Almacenes, Tiendas, Vendedores, MacroFamilias, Familias, SubFamilias, Proveedores, Articulos, Teclados TPV, Puestos de trabajo, Clientes y Contadores. Cada hoja puede usar codigos de las anteriores.',
    'Teclados TPV: una fila por boton. Tipo articulo (indique el articulo), texto (indique el texto) o grupo (abre otro nivel). El nivel 000 es la primera pantalla de grupos y solo admite grupos. Si un boton ya existe en ese teclado y posicion, se omite.',
    'Grupos de Teclados TPV: en el nivel 000, el grupo de la posicion 0 abre el nivel 001, el de la 1 abre el 002, etc. En los demas niveles, un grupo abre el nivel del grupo mas su numero de tecla: posicion 0=301, 1=303, 2=305, 3=307, 4=309, 5=311, 6=313, 7=381, 8=383, 9=385, 10=387, 11=389, 12=391, 13=393. Ejemplo: un grupo en el nivel 001, posicion 0, abre el nivel 001301.',
    'Contadores: indique el ULTIMO numero usado de cada documento (el siguiente sera ese + 1). Esta hoja no crea tiendas, actualiza las existentes (o las de la hoja Tiendas) y solo sube el contador: si el actual ya es igual o mayor, no se toca.',
    'Vendedores y Puestos de trabajo piden un usuario. Los usuarios no se importan: si el codigo todavia no existe se avisa, pero la fila se importa.',
    'Las columnas Si/No admiten Si, No, 1, 0 o vacio (vacio = No).',
    'No se modifica nada que ya exista (salvo los contadores, que solo suben): si un codigo ya esta en la base de datos, esa fila se omite.',
    'Antes de importar use "Simular": revisa todo sin guardar y avisa de los errores por fila.',
    'Los codigos van como texto (por ejemplo 001). Los precios con coma o punto decimal.',
    'Si deja el codigo vacio (clientes, proveedores, articulos) se numera solo, pero solo si la tienda tiene la numeracion automatica activada.',
    'Datos historicos (ventas, facturas con Verifactu, stock, codigos de barras, vales, arqueos...): van en hojas con el nombre de cada tabla, despues de las anteriores. Solo estan en la plantilla de migracion (las genera el programa de migracion). Se copian tal cual (una fila = una fila de la tabla), sin sobrescribir lo que ya exista. Una hoja grande puede repartirse en varias ("AlbaranesVentasLin", "AlbaranesVentasLin 2"...). Celda vacia = sin valor; \'\' = texto vacio. Las tablas sin clave unica solo se cargan si estan vacias.',
  ],
];

// Tablas completas (datos historicos): una hoja por tabla, al final. Las columnas las lee ImportacionTablaService.
foreach (require __DIR__ . '/importacion-tablas.php' as $t) {
  $id = 'tabla-' . strtolower($t['tabla']);
  $cfg['orden'][] = $id;
  $cfg['hojas'][$id] = [
    'hoja' => $t['tabla'],
    'titulo' => $t['titulo'],
    'descripcion' => 'Datos historicos: copia de la tabla ' . $t['tabla'] . ' sin sobrescribir lo que ya exista.',
    'modo' => 'tabla',
    'tabla' => $t['tabla'],
    'grupo' => 'historico',
    'enPlantilla' => false,
    'modulo' => 'tiendas',
    'permiso' => 'editar',
    'claveCodigo' => '',
    'codigoAutomatico' => false,
    'unicos' => [],
    'columnas' => [],
  ];
}

// En Descartes 1.0 los contadores estan en la tabla Empresas (campos UltXxx): se indica en la ayuda de cada columna.
foreach ($cfg['hojas']['contadores']['columnas'] as $i => $col) {
  if ($col['clave'] === 'codigo') {
    $cfg['hojas']['contadores']['columnas'][$i]['ayuda'] .= ' En Descartes 1.0: campo Codigo de la tabla Empresas.';
    continue;
  }
  $campo = 'U' . substr($col['clave'], 1);
  $ayuda = rtrim((string) $col['ayuda']);
  $cfg['hojas']['contadores']['columnas'][$i]['ayuda'] =
    ($ayuda !== '' ? $ayuda . ' ' : '') . "En Descartes 1.0: Empresas.{$campo}.";
}

return $cfg;
