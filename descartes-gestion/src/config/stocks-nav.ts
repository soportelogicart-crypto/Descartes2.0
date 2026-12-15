export type StockMenuItem = {
  id: string
  titulo: string
  ruta: string
  modulo: string
}

/** Apartado Stocks: movimientos, mínimos/óptimos y listados de existencias. */
export const stocksMenuItems: StockMenuItem[] = [
  {
    id: 'stocks-movimientos',
    titulo: 'Movimientos de stock',
    ruta: '/stocks/movimientos',
    modulo: 'inventario',
  },
  {
    id: 'stocks-minimos',
    titulo: 'Mínimos y óptimos',
    ruta: '/stocks/minimos',
    modulo: 'inventario',
  },
  {
    id: 'stocks-listado',
    titulo: 'Listado de stocks',
    ruta: '/listados/stock',
    modulo: 'listados-stock',
  },
  {
    id: 'stocks-bajo-minimo',
    titulo: 'Productos bajo mínimos',
    ruta: '/listados/stock-minimos',
    modulo: 'listados-stock',
  },
]
