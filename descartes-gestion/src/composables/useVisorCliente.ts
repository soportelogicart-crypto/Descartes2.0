import { watch } from 'vue'
import { getDescartesBridge } from '@/bridge/electron'
import { cargarPuesto } from '@/composables/impresionDocumentoA4Shared'
import type { TpvLineaBorrador } from '@/types/tpv'

type LineaVisor = string | { izq: string; der?: string }

/** Tras mostrar el cambio, el visor no se borra al vaciarse la venta durante este tiempo. */
const RETENER_MENSAJE_MS = 20000

/** Importe sin símbolo de moneda: el visor es de 7 bits y no representa «€». */
function importe(n: number): string {
  return (Math.round((Number(n) || 0) * 100) / 100).toFixed(2).replace('.', ',')
}

function unidades(n: number): string {
  const v = Number(n) || 0
  return Number.isInteger(v) ? String(v) : v.toFixed(3).replace(/0+$/, '').replace('.', ',')
}

function esNota(l: TpvLineaBorrador): boolean {
  return String(l.articulo ?? '').trim().toUpperCase() === 'NO'
}

/**
 * Visor de cliente del puesto (parámetro «Visor cliente»: COM1…).
 *
 * Solo escribe en el visor si ESTE equipo es Electron y el puesto de este equipo tiene puerto
 * configurado. Un puesto sin visor (p. ej. el móvil) no hace nada, y lo que se añade desde otro
 * puesto nunca llega aquí: cada pantalla avisa solo de lo que se teclea en ella.
 */
export function useVisorCliente(puestoCodigo: () => string) {
  let puestoResuelto = ''
  let puerto: string | null = null
  let cargando: Promise<void> | null = null
  let retenerHasta = 0

  async function resolverPuerto(): Promise<string> {
    const puesto = String(puestoCodigo() ?? '').trim()
    if (!puesto) return ''
    if (puesto !== puestoResuelto) {
      puestoResuelto = puesto
      puerto = null
      cargando = (async () => {
        try {
          const doc = await cargarPuesto(puesto)
          puerto = String(doc.display ?? '').trim().toUpperCase()
        } catch {
          puerto = ''
        }
      })()
    }
    if (cargando) await cargando
    return puerto ?? ''
  }

  async function enviar(lineas: LineaVisor[], limpiar = false): Promise<void> {
    const bridge = getDescartesBridge()
    if (!bridge?.displayPrice) return
    const com = await resolverPuerto()
    if (!com) return
    try {
      await bridge.displayPrice({ puerto: com, lineas, limpiar })
    } catch {
      /* el visor nunca debe interrumpir la venta */
    }
  }

  function bienvenida() {
    void enviar(['BIENVENIDO', ''])
  }

  /** Última línea vendida y total acumulado. */
  function mostrarLinea(l: TpvLineaBorrador, total: number) {
    void enviar([
      { izq: `${unidades(l.cantidad)}x ${l.descripcion || l.articulo}`, der: importe(l.importe) },
      { izq: 'TOTAL', der: importe(total) },
    ])
  }

  /** Al abrir el cobro: importe a pagar. */
  function mostrarCobro(total: number) {
    void enviar(['TOTAL A COBRAR', { izq: '', der: importe(total) }])
  }

  /** Tras cobrar: lo entregado y el cambio a devolver. */
  function mostrarCambio(entregado: number, cambio: number) {
    retenerHasta = Date.now() + RETENER_MENSAJE_MS
    void enviar([
      { izq: 'ENTREGADO', der: importe(entregado) },
      { izq: 'CAMBIO', der: importe(cambio) },
    ])
  }

  /** Tras cobrar sin cambio (tarjeta o importe exacto). */
  function mostrarPagado(total: number) {
    retenerHasta = Date.now() + RETENER_MENSAJE_MS
    void enviar([{ izq: 'TOTAL', der: importe(total) }, 'GRACIAS'])
  }

  /**
   * Sigue una venta que solo se edita en este puesto. `senal` cambia con cada edición local;
   * al vaciarse la venta se muestra la bienvenida, salvo que se acabe de enseñar el cambio.
   */
  function seguirVenta(
    senal: () => unknown,
    lineas: () => TpvLineaBorrador[],
    total: () => number,
    /** Falso en consulta de tickets ya cerrados: no es una venta en curso. */
    activo: () => boolean = () => true
  ) {
    watch(senal, () => {
      if (!activo()) return
      const vendibles = lineas().filter((l) => !esNota(l))
      const ultima = vendibles[vendibles.length - 1]
      if (!ultima) {
        if (Date.now() >= retenerHasta) bienvenida()
        return
      }
      retenerHasta = 0
      mostrarLinea(ultima, total())
    })
  }

  return {
    mostrarLinea,
    mostrarCobro,
    mostrarCambio,
    mostrarPagado,
    bienvenida,
    seguirVenta,
  }
}
