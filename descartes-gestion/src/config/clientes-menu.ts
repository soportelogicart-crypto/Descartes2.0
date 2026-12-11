export type ClientesMenuItem = {
  slug: string
  titulo: string
  ruta: string
}

export const clientesMenuItems: ClientesMenuItem[] = [
  { slug: 'actividades', titulo: 'Actividades', ruta: '/mantenimiento/actividades' },
  {
    slug: 'intereses-comerciales',
    titulo: 'Intereses comerciales',
    ruta: '/mantenimiento/intereses-comerciales',
  },
  { slug: 'aseguradoras', titulo: 'Aseguradoras', ruta: '/mantenimiento/aseguradoras' },
  {
    slug: 'centros-administrativos',
    titulo: 'Centros administrativos',
    ruta: '/mantenimiento/centros-administrativos',
  },
  { slug: 'clientes', titulo: 'Clientes', ruta: '/mantenimiento/clientes' },
  { slug: 'oferta-clientes', titulo: 'Oferta de clientes', ruta: '/mantenimiento/oferta-clientes' },
  { slug: 'campanas', titulo: 'Campañas', ruta: '/mantenimiento/campanas' },
  {
    slug: 'albaranes-periodicos',
    titulo: 'Albaranes periódicos',
    ruta: '/mantenimiento/albaranes-periodicos',
  },
]

export const clientesMenuRutas = clientesMenuItems.map((item) => item.ruta)

export function esRutaClientes(ruta: string): boolean {
  return clientesMenuRutas.some((path) => ruta === path || ruta.startsWith(`${path}/`))
}
