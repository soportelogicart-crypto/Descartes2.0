import type { RestTipoAdorno } from '@/types/restaurante'

/** Adornos que se pueden colocar en el plano, con el tamaño con el que se crean. */
export const ADORNOS_PLANO: { tipo: RestTipoAdorno; etiqueta: string; ancho: number; alto: number }[] = [
  { tipo: 'planta', etiqueta: 'Planta', ancho: 54, alto: 54 },
  { tipo: 'muro', etiqueta: 'Muro', ancho: 200, alto: 18 },
  { tipo: 'barra', etiqueta: 'Barra', ancho: 240, alto: 48 },
  { tipo: 'puerta', etiqueta: 'Puerta', ancho: 52, alto: 20 },
  { tipo: 'ventana', etiqueta: 'Ventana', ancho: 100, alto: 18 },
  { tipo: 'columna', etiqueta: 'Columna', ancho: 40, alto: 40 },
]
