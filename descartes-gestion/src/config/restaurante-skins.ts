/**
 * Skins del TPV y de las salas del restaurante. La tienda elige uno en su ficha (Empresas_Ges.RestSkin) y se
 * aplica con variables CSS: el dibujo de las mesas y el suelo del plano leen `--skin-*`, y la barra superior de
 * las pantallas TPV usa las variables del tema (`--tema-barra-*`).
 *
 * Para añadir un skin: definirlo aquí, añadir su identificador en `RestauranteSkin::VALIDOS` (API) y, si lleva
 * imágenes, dejarlas en `public/skins/<id>/`.
 */
export type SkinId = 'clasico' | 'loxarel'

export type SkinRestaurante = {
  id: SkinId
  nombre: string
  descripcion: string
  /** Logo para la barra superior y la cabecera del plano. null: sin logo. */
  logo: string | null
  /** Separador decorativo bajo la cabecera del plano. null: sin separador. */
  separador: string | null
  /** Variables CSS para las pantallas de restaurante (suelo, mesas, sillas, color principal). */
  vars: Record<string, string>
  /** Variables del tema que cambian la barra superior en las pantallas TPV. null: la barra del tema. */
  barra: Record<string, string> | null
}

const BASE = import.meta.env.BASE_URL || '/'
const recurso = (ruta: string) => `${BASE}skins/${ruta}`

export const SKIN_POR_DEFECTO: SkinId = 'clasico'

export const SKINS: SkinRestaurante[] = [
  {
    id: 'clasico',
    nombre: 'Clásico',
    descripcion: 'Suelo de madera y mesas de madera con sillas grises.',
    logo: null,
    separador: null,
    vars: {},
    barra: null,
  },
  {
    // Identidad de Bodegas Loxarel (loxarel.com): naranja del logo, gris cálido, carbón y azul grisáceo.
    id: 'loxarel',
    nombre: 'Bodegas Loxarel',
    descripcion: 'Colores y logo de Bodegas Loxarel: naranja, piedra clara y mesas con mantel de lino.',
    logo: recurso('loxarel/logo.png'),
    separador: recurso('loxarel/lunas-naranja.png'),
    vars: {
      '--color-primario': '#df8134',
      '--skin-suelo-color': '#ece8e3',
      '--skin-suelo-imagen':
        'linear-gradient(rgba(57, 57, 57, 0.07) 1px, transparent 1px), linear-gradient(90deg, rgba(57, 57, 57, 0.07) 1px, transparent 1px)',
      '--skin-suelo-tamano': '56px 56px',
      '--skin-marco': '#393939',
      '--skin-marco-interior': '#df8134',
      '--skin-marca-url': `url("${recurso('loxarel/lunas-grises.png')}")`,
      '--skin-marca-opacidad': '0.22',
      '--skin-tablero-1': '#ffffff',
      '--skin-tablero-2': '#f4f0ea',
      '--skin-tablero-3': '#e0d9cf',
      '--skin-tablero-borde': '#df8134',
      '--skin-libre': '#67768e',
      '--skin-ocupada': '#df8134',
      '--skin-texto': '#393939',
      '--skin-silla-1': '#6b6b6b',
      '--skin-silla-2': '#2f2f2f',
      '--skin-silla-borde': '#1f1f1f',
      '--skin-silla-texto': '#ffffff',
      '--skin-pedido-1': '#ffe08f',
      '--skin-pedido-2': '#f0b429',
      '--skin-pedido-borde': '#b7791f',
      '--skin-pedido-texto': '#3b2a05',
      '--skin-activa': '#df8134',
      '--skin-activa-claro': '#f6b57a',
      '--skin-activa-borde': '#8a4a12',
    },
    barra: {
      '--tema-barra-1': '#df8134',
      '--tema-barra-2': '#c4691f',
      '--tema-borde-barra': '#f1b985',
      '--tema-acento': '#df8134',
      '--tema-acento-oscuro': '#b8651f',
      '--tema-fondo': '#f7f4f0',
    },
  },
]

export function skinPorId(id: string | null | undefined): SkinRestaurante {
  const limpio = String(id ?? '').trim().toLowerCase()
  return SKINS.find((s) => s.id === limpio) ?? SKINS[0]
}

/** Opciones para el desplegable de la ficha de tienda. */
export const SKIN_OPCIONES = SKINS.map((s) => ({ value: s.id, label: s.nombre }))
