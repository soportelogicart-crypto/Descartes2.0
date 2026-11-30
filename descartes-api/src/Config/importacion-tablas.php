<?php

declare(strict_types=1);

/**
 * Tablas completas que se pueden importar desde el Excel (migracion desde Descartes 1.0): ventas, stock,
 * codigos de barras, Verifactu y tablas de configuracion. No van en la plantilla: las genera el programa de migracion.
 *
 * tabla  = nombre de la tabla (y de la hoja del Excel). Las columnas y la clave primaria se leen de la base de datos.
 * titulo = nombre que se muestra en pantalla.
 * El orden es el de carga (configuracion, stock y barras, ventas, compras y traspasos, fiscal).
 *
 * @return list<array{tabla: string, titulo: string}>
 */
return [
  // Configuracion
  ['tabla' => 'Actividades', 'titulo' => 'Actividades'],
  ['tabla' => 'Auxiliar', 'titulo' => 'Tablas auxiliares'],
  ['tabla' => 'ClasificacionesComerciales', 'titulo' => 'Clasificaciones comerciales'],
  ['tabla' => 'CodigosIntrastat', 'titulo' => 'Codigos Intrastat'],
  ['tabla' => 'Comunicacion1', 'titulo' => 'Comunicaciones'],
  ['tabla' => 'ControlHorario', 'titulo' => 'Control horario'],
  ['tabla' => 'EmpImportes', 'titulo' => 'Importes por empresa y mes'],
  ['tabla' => 'FormatosEtiquetas', 'titulo' => 'Formatos de etiquetas'],
  ['tabla' => 'InteresesComerciales', 'titulo' => 'Intereses comerciales'],
  ['tabla' => 'MargenesVenta', 'titulo' => 'Margenes de venta'],
  ['tabla' => 'OpcAppWeb', 'titulo' => 'Opciones de la aplicacion web'],
  ['tabla' => 'Paises', 'titulo' => 'Paises'],
  ['tabla' => 'Parametros', 'titulo' => 'Parametros'],
  ['tabla' => 'Poblaciones', 'titulo' => 'Poblaciones'],
  ['tabla' => 'Provincias', 'titulo' => 'Provincias'],
  ['tabla' => 'Sesiones', 'titulo' => 'Sesiones de caja'],
  ['tabla' => 'Tipologias', 'titulo' => 'Tipologias'],
  ['tabla' => 'TiposDescuentos', 'titulo' => 'Tipos de descuentos'],
  ['tabla' => 'VendImpComis', 'titulo' => 'Importes y comisiones de vendedores'],

  // Stock y codigos de barras
  ['tabla' => 'ArtBarras', 'titulo' => 'Codigos de barras'],
  ['tabla' => 'Stock', 'titulo' => 'Stock'],

  // Ventas
  ['tabla' => 'AlbaranesVentasCab', 'titulo' => 'Albaranes de venta (cabeceras)'],
  ['tabla' => 'AlbaranesVentasCab_R', 'titulo' => 'Albaranes de venta archivados (cabeceras)'],
  ['tabla' => 'AlbaranesVentasLin', 'titulo' => 'Albaranes de venta (lineas)'],
  ['tabla' => 'AlbaranesVentasLin_R', 'titulo' => 'Albaranes de venta archivados (lineas)'],
  ['tabla' => 'Arqueo', 'titulo' => 'Arqueos de caja'],
  ['tabla' => 'CliImpVentas', 'titulo' => 'Importes de ventas por cliente y mes'],
  ['tabla' => 'CopiasEtiqueta', 'titulo' => 'Copias de etiquetas'],
  ['tabla' => 'Cuentas', 'titulo' => 'Cuentas de clientes'],
  ['tabla' => 'Desconexion', 'titulo' => 'Desconexiones'],
  ['tabla' => 'Facturas', 'titulo' => 'Facturas'],
  ['tabla' => 'LogAnulaciones', 'titulo' => 'Registro de anulaciones'],
  ['tabla' => 'LogPuntosFidelizacion', 'titulo' => 'Registro de puntos de fidelizacion'],
  ['tabla' => 'Recibos', 'titulo' => 'Recibos'],
  ['tabla' => 'Vales', 'titulo' => 'Vales'],

  // Compras y traspasos
  ['tabla' => 'AlbaranesCompraCab', 'titulo' => 'Albaranes de compra (cabeceras)'],
  ['tabla' => 'AlbaranesComprasLin', 'titulo' => 'Albaranes de compra (lineas)'],
  ['tabla' => 'AlbaranesTraspasoCab', 'titulo' => 'Albaranes de traspaso (cabeceras)'],
  ['tabla' => 'AlbaranesTraspasoLin', 'titulo' => 'Albaranes de traspaso (lineas)'],

  // Fiscal
  ['tabla' => 'TicketSI', 'titulo' => 'Ticket Software Inteligente'],
  ['tabla' => 'Verifactu_Errores', 'titulo' => 'Verifactu: errores'],
  ['tabla' => 'Verifactu_UltimoEncadenamiento', 'titulo' => 'Verifactu: ultimo encadenamiento'],
  ['tabla' => 'Verifactu_UltimoEnvio', 'titulo' => 'Verifactu: ultimo envio'],
];
