import { api } from './client'

export type ImportacionEntidad =
  | 'impuestos'
  | 'formas-pago'
  | 'almacenes'
  | 'tiendas'
  | 'trabajadores'
  | 'puestos-trabajo'
  | 'macrofamilias'
  | 'familias'
  | 'subfamilias'
  | 'proveedores'
  | 'articulos'
  | 'teclados-tpv'
  | 'clientes'
  | 'contadores'
  /** Tablas completas del programa anterior (ventas, stock, barras...): "tabla-<nombre en minusculas>". */
  | `tabla-${string}`

export interface ImportacionColumna {
  clave: string
  cabecera: string
  obligatoria: boolean
  tipo: 'texto' | 'entero' | 'decimal' | 'booleano'
  max: number | null
  ejemplo: string
  ayuda: string
  ref?: string
}

export interface ImportacionHoja {
  entidad: ImportacionEntidad
  hoja: string
  titulo: string
  descripcion: string
  claveCodigo: string
  codigoAutomatico: boolean
  unicos: string[]
  columnas: ImportacionColumna[]
  /** Modulo de permisos que exige importar la hoja (crear por defecto; los contadores editan tiendas). */
  modulo: string
  permiso: 'crear' | 'editar'
  /** 'contadores': actualiza registros existentes. 'teclados': una fila por boton de teclado TPV.
   * 'tabla': una fila del Excel = una fila de la tabla (columnas leidas de la base de datos). */
  modo?: 'contadores' | 'teclados' | 'tabla'
  /** false = la hoja no va en la plantilla vacia (solo se importa si el archivo la trae). */
  enPlantilla?: boolean
  grupo?: string
  /** Campos que forman la clave única de una fila (si no, se usa claveCodigo). */
  clavesCompuestas?: string[]
}

export interface ImportacionDefinicion {
  hojas: ImportacionHoja[]
  instrucciones: string[]
}

export interface ImportacionFila {
  /** Número de fila en el Excel (la 1 es la cabecera). */
  fila: number
  datos: Record<string, unknown>
}

export interface ImportacionMensaje {
  hoja: string
  fila: number
  campo: string
  mensaje: string
}

export interface ImportacionResultadoLote {
  entidad: ImportacionEntidad
  hoja: string
  simulacro: boolean
  total: number
  creadas: number
  omitidas: number
  errores: ImportacionMensaje[]
  avisos: ImportacionMensaje[]
  /** Tabla sin clave primaria que ya tenia datos: no se carga y no hace falta enviar mas lotes. */
  tablaOmitida?: boolean
  /** Hojas de tabla: la tabla no tiene clave primaria (repetir un lote ya confirmado duplicaría filas). */
  sinClave?: boolean
}

/** Códigos del propio archivo que el simulacro necesita para validar referencias. */
export interface ImportacionContexto {
  impuestos?: string[]
  'formas-pago'?: string[]
  almacenes?: string[]
  tiendas?: string[]
  trabajadores?: string[]
  articulos?: string[]
  'teclados-tpv'?: string[]
  macrofamilias?: string[]
  familias?: { codigo: string; macroFamiliaCodigo: string }[]
  subfamilias?: string[]
  proveedores?: string[]
}

export async function obtenerDefinicionImportacion(): Promise<ImportacionDefinicion> {
  const { data } = await api.get<ImportacionDefinicion>('/api/importacion/columnas')
  return data
}

/** Errores de pasarela del hosting: la petición no llegó a ejecutarse o se cortó antes de responder. */
const ESTADOS_REINTENTABLES = [502, 503, 504]
/** Esperas entre reintentos (ms): si el hosting corta un lote suelto, se repite en vez de abortar toda la importación. */
const ESPERAS_REINTENTO_MS = [5000, 15000, 30000, 60000]

function esErrorReintentable(e: unknown): boolean {
  const err = e as { code?: string; response?: { status?: number } }
  const estado = err.response?.status
  if (estado !== undefined) return ESTADOS_REINTENTABLES.includes(estado)
  return err.code === 'ERR_NETWORK'
}

export async function importarLote(
  entidad: ImportacionEntidad,
  filas: ImportacionFila[],
  opciones: {
    simulacro: boolean
    contexto?: ImportacionContexto
    empresaCodigo?: string
    /** Hojas de tabla: columnas que trae el archivo y si es el primer lote de la hoja. */
    columnas?: string[]
    inicio?: boolean
    /**
     * Repetir el lote si el hosting responde 502/503/504 (por defecto sí). Poner false cuando repetir un lote ya
     * confirmado pudiera duplicar filas (tabla sin clave primaria a partir del segundo lote).
     */
    reintentar?: boolean
    /** Aviso a la pantalla antes de esperar para repetir el lote. */
    alReintentar?: (intento: number, estado: number | undefined) => void
  }
): Promise<ImportacionResultadoLote> {
  const cuerpo = {
    filas,
    simulacro: opciones.simulacro,
    contexto: opciones.contexto ?? {},
    empresaCodigo: opciones.empresaCodigo ?? '',
    columnas: opciones.columnas ?? [],
    inicio: opciones.inicio ?? false,
  }
  const esperas = opciones.reintentar === false ? [] : ESPERAS_REINTENTO_MS
  for (let intento = 0; ; intento++) {
    try {
      const { data } = await api.post<ImportacionResultadoLote>(`/api/importacion/${entidad}`, cuerpo, { timeout: 120000 })
      return data
    } catch (e) {
      if (intento >= esperas.length || !esErrorReintentable(e)) throw e
      opciones.alReintentar?.(intento + 1, (e as { response?: { status?: number } }).response?.status)
      await new Promise<void>((resolve) => setTimeout(resolve, esperas[intento]))
    }
  }
}
