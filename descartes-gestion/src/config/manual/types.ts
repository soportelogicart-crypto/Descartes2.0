export interface CapturaManual {
  src: string
  alt: string
  pie: string
}

export interface PasoManual {
  titulo: string
  detalle: string
}

export interface EjemploManual {
  titulo: string
  escenario: string
  resultado: string
}

export interface GuiaManual {
  id: string
  titulo: string
  resumen: string
  /** Prefijos de ruta de la app para abrir esta guia automaticamente con F1 / Ayuda. */
  rutas: string[]
  etiquetas: string[]
  pasos: PasoManual[]
  ejemplos?: EjemploManual[]
  consejos?: string[]
  capturas?: CapturaManual[]
}

export interface CapituloManual {
  id: string
  numero: string
  titulo: string
  descripcion: string
  guias: GuiaManual[]
}
