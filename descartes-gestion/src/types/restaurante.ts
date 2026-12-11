export type RestCuenta = {
  mesa: number
  tipo: string
  albaran: number
  puesto: string
  fecha: string | null
  comensales: number
  cliente: string
  razonSocial: string
  importe: number
  lineas: number
  /** Otro terminal está usando esta cuenta ahora (null si libre o si la usa este mismo terminal). */
  enUso?: { puesto: string; usuario: string } | null
  /** Cuenta local (sin conexión) en una mesa donde el servidor tiene otra cuenta distinta: hay que revisarlo. */
  conflicto?: { tipo: string; albaran: number } | null
}

export type RestSala = {
  sala: number
  nombre: string
  orden: number
  ancho: number
  alto: number
  /** Tarifa de precios de la sala (1 a 9). */
  tarifa: number
}

export type RestMesa = {
  mesa: number
  sala: number
  nombre: string
  asientos: number
  x: number
  y: number
  ancho: number
  alto: number
  forma: 'cuadrada' | 'redonda' | 'rectangular' | string
  ocupada: boolean
  cuenta: RestCuenta | null
}

/** Decoración del plano. No tiene cuenta y puede solaparse con las mesas. */
export type RestTipoAdorno = 'planta' | 'muro' | 'barra' | 'puerta' | 'ventana' | 'columna'

export type RestAdorno = {
  id: number
  sala: number
  tipo: RestTipoAdorno | string
  x: number
  y: number
  ancho: number
  alto: number
}

export type RestAdornoDatos = {
  sala: number
  tipo: RestTipoAdorno
  x: number
  y: number
  ancho: number
  alto: number
}

export type RestMapa = {
  salas: RestSala[]
  mesas: RestMesa[]
  adornos?: RestAdorno[]
  /** Aspecto de la tienda («clasico», «loxarel»…). */
  skin?: string
  /** Plano servido por el equipo sin conexión: las cuentas de otros terminales pueden estar desfasadas. */
  offline?: boolean
  /** Momento de los datos del plano cuando va sin conexión (ISO). */
  actualizado?: string
}

export type RestCocina = {
  codigo: number
  descripcion: string
  impresora: string
  impresora2: string
  lineasSalto: number
  cortePorPlato: boolean
}

export type RestCocinaDatos = Omit<RestCocina, 'codigo'>

export type RestSalaDatos = {
  nombre: string
  orden?: number
  ancho?: number
  alto?: number
  tarifa?: number
}

export type RestMesaDatos = {
  sala: number
  nombre?: string
  asientos?: number
  x?: number
  y?: number
  ancho?: number
  alto?: number
  forma?: string
}

export type RestArticuloCocina = {
  codigo: string
  descripcion: string
  /** Código de familia ('' si el artículo no tiene). */
  familia: string
  familiaDescripcion: string
  /** Código de subfamilia ('' si el artículo no tiene). */
  subfamilia: string
  subfamiliaDescripcion: string
  cocina: number
  cocina2: number
}

/** Impresoras de una cocina en el puesto actual. Vacío = sin impresora en este puesto. */
export type RestImpresoraCocinaPuesto = {
  cocina: number
  descripcion: string
  impresora: string
  impresora2: string
}

export type RestMensajePredefinido = {
  id: number
  texto: string
  tipo?: RestTipoMensaje
}

/** mesa: mensaje general de la cuenta. producto: nota de una línea. apartado: separador del ticket (ENTRANTES…). */
export type RestTipoMensaje = 'mesa' | 'producto' | 'apartado'

export type RestComandaEstado = 'pendiente' | 'preparando' | 'listo' | 'servido'

export type RestComandaLinea = {
  nroLin: number
  articulo: string
  descripcion: string
  cantidad: number
  /** Nota del camarero sobre este producto («sin cebolla»). */
  anotacion?: string
  /** Comensal que pidió el producto (solo si la tienda lo pide). */
  comensal?: number | null
}

export type RestComanda = {
  id: number
  tipo: 'producto' | 'mensaje' | string
  mesa: number | null
  mesaNombre: string
  albaran: number | null
  puesto: string
  mensaje: string
  estado: RestComandaEstado
  creado: string
  actualizado: string
  lineas: RestComandaLinea[]
}

export type RestSinCocina = {
  nroLin: number
  articulo: string
  descripcion: string
}

export type RestEnvioComanda = {
  comandas: { id: number; cocina: number; cocinaDescripcion: string; lineas: number }[]
  impresiones: number
  sinImpresora: string[]
  sinCocina: RestSinCocina[]
}

export type RestEnvioMensaje = {
  envios: { id: number; cocina: number; cocinaDescripcion: string }[]
  impresiones: number
  sinImpresora: string[]
}

export type RestTrabajoImpresion = {
  id: number
  tipo: string
  impresora: string
  texto: string
}
