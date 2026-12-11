import { api } from '@/api/client'
import { obtenerContextoTpv } from '@/api/tpv'
import { puenteOffline } from '@/offline/estadoConexion'
import { crearVenta, eliminarVenta, reservarAlbaran } from '@/api/ventas'
import { useSkinTiendaStore } from '@/stores/skinTienda'
import type { VentaDetalle, VentaPayload } from '@/types/ventas'
import type {
  RestCuenta,
  RestArticuloCocina,
  RestComanda,
  RestComandaEstado,
  RestEnvioComanda,
  RestEnvioMensaje,
  RestImpresoraCocinaPuesto,
  RestMensajePredefinido,
  RestTipoMensaje,
  RestTrabajoImpresion,
  RestCocina,
  RestCocinaDatos,
  RestAdorno,
  RestAdornoDatos,
  RestMapa,
  RestMesaDatos,
  RestSala,
  RestSalaDatos,
} from '@/types/restaurante'

export async function listarCocinasRestaurante(empresa: string): Promise<RestCocina[]> {
  const { data } = await api.get<{ items: RestCocina[] }>('/api/restaurante/cocinas', { params: { empresa } })
  return data.items
}

export async function crearCocinaRestaurante(empresa: string, datos: RestCocinaDatos): Promise<RestCocina> {
  const { data } = await api.post<RestCocina>('/api/restaurante/cocinas', { ...datos, empresa })
  return data
}

export async function guardarCocinaRestaurante(
  empresa: string,
  codigo: number,
  datos: RestCocinaDatos
): Promise<RestCocina> {
  const { data } = await api.put<RestCocina>(`/api/restaurante/cocinas/${codigo}`, { ...datos, empresa })
  return data
}

export async function eliminarCocinaRestaurante(empresa: string, codigo: number): Promise<void> {
  await api.delete(`/api/restaurante/cocinas/${codigo}`, { params: { empresa } })
}

export async function obtenerMapaRestaurante(empresa: string): Promise<RestMapa> {
  // La sesión permite marcar las cuentas que usa otro terminal (las propias no se marcan).
  const { data } = await api.get<RestMapa>('/api/restaurante/mapa', { params: { empresa, sesion: sesionTerminal() } })
  await anadirCuentasLocales(empresa, data)
  useSkinTiendaStore().fijar(empresa, data.skin)
  return data
}

/**
 * Cuentas abiertas sin conexión que aún no se han cobrado: viven en el equipo (Electron) aunque ya
 * haya vuelto la conexión, así que se superponen al plano que contesta el servidor.
 */
async function anadirCuentasLocales(empresa: string, mapa: RestMapa): Promise<void> {
  const puente = puenteOffline()
  if (!puente || mapa.offline) return
  try {
    const r = await puente.peticion({ method: 'get', url: '/api/restaurante/mapa-local', params: { empresa } })
    const respuesta = r.data as {
      items?: (RestCuenta & { sustituye?: { tipo: string; albaran: number } | null })[]
      cerradas?: { tipo: string; albaran: number }[]
    }
    // Cuentas del servidor ya cobradas aquí cuya venta aún no ha llegado al servidor.
    for (const c of respuesta?.cerradas ?? []) {
      const mesa = mapa.mesas.find((m) => m.cuenta?.tipo === c.tipo && m.cuenta?.albaran === c.albaran)
      if (mesa) {
        mesa.cuenta = null
        mesa.ocupada = false
      }
    }
    for (const local of respuesta?.items ?? []) {
      const mesa = mapa.mesas.find((m) => m.mesa === local.mesa)
      if (!mesa) continue
      const delServidor = mesa.cuenta
      const sustituida =
        !!delServidor && !!local.sustituye && Number(local.sustituye.albaran) === Number(delServidor.albaran)
      mesa.cuenta = {
        ...local,
        ...(delServidor && !sustituida ? { conflicto: { tipo: delServidor.tipo, albaran: delServidor.albaran } } : {}),
      }
      mesa.ocupada = true
    }
  } catch {
    // Sin servidor local no hay cuentas locales que mostrar.
  }
}

export async function crearSalaRestaurante(empresa: string, datos: RestSalaDatos): Promise<RestSala> {
  const { data } = await api.post<RestSala>('/api/restaurante/salas', { ...datos, empresa })
  return data
}

export async function guardarSalaRestaurante(
  empresa: string,
  sala: number,
  datos: RestSalaDatos
): Promise<RestSala> {
  const { data } = await api.put<RestSala>(`/api/restaurante/salas/${empresa}/${sala}`, datos)
  return data
}

export async function eliminarSalaRestaurante(empresa: string, sala: number): Promise<void> {
  await api.delete(`/api/restaurante/salas/${empresa}/${sala}`)
}

export async function guardarMesaRestaurante(
  empresa: string,
  mesa: number,
  datos: RestMesaDatos
): Promise<void> {
  await api.put(`/api/restaurante/mesas/${empresa}/${mesa}`, datos)
}

export async function eliminarMesaRestaurante(empresa: string, mesa: number): Promise<void> {
  await api.delete(`/api/restaurante/mesas/${empresa}/${mesa}`)
}

export async function crearAdornoRestaurante(empresa: string, datos: RestAdornoDatos): Promise<RestAdorno> {
  const { data } = await api.post<RestAdorno>('/api/restaurante/adornos', { ...datos, empresa })
  return data
}

export async function guardarAdornoRestaurante(
  empresa: string,
  id: number,
  datos: Pick<RestAdornoDatos, 'x' | 'y' | 'ancho' | 'alto'>
): Promise<void> {
  await api.put(`/api/restaurante/adornos/${empresa}/${id}`, datos)
}

export async function eliminarAdornoRestaurante(empresa: string, id: number): Promise<void> {
  await api.delete(`/api/restaurante/adornos/${empresa}/${id}`)
}

/**
 * Abre la mesa: crea un ticket sin líneas con el flujo de ventas normal y lo asigna a la mesa.
 * Si la asignación falla, el ticket queda sin mesa y se puede liberar desde la mesa.
 */
export async function abrirMesaRestaurante(
  empresa: string,
  puesto: string,
  mesa: number,
  comensales: number,
  /** Tarifa de la sala de la mesa (1 a 9); sin ella se usa la de la caja. */
  tarifaSala?: number
): Promise<VentaDetalle> {
  const contexto = await obtenerContextoTpv(empresa, puesto)
  const tarifaSalaOk = Math.round(Number(tarifaSala))
  const tarifa = tarifaSalaOk >= 1 && tarifaSalaOk <= 9 ? tarifaSalaOk : contexto.tarifa > 0 ? contexto.tarifa : 1
  const reserva = await reservarAlbaran({ empresa, puesto })
  const vendedor = reserva.vendedor || contexto.vendedor
  const payload = {
    empresa,
    tipo: 'A',
    albaran: reserva.albaran,
    puesto,
    cliente: '',
    razonSocial: '',
    razonSocial2: '',
    nif: '',
    telefono: '',
    email: '',
    tarifa,
    vendedor,
    vendedorApertura: vendedor,
    almacen: reserva.almacen,
    representante: ' ',
    transporte: ' ',
    fpago1: ' ',
    fpago2: '',
    actividad: 0,
    agente: ' ',
    facturaTipo: 'R',
    empresaFacturacion: empresa,
    pjeIva1: 21,
    lineas: [],
  } as unknown as VentaPayload

  const venta = await crearVenta(payload)
  // Sin conexión el ticket es local (tipo L) y la mesa se anota en el servidor local.
  const tipoVenta = venta.tipo || 'A'
  try {
    await api.post(`/api/restaurante/mesas/${empresa}/${mesa}/ticket`, {
      tipo: tipoVenta,
      albaran: venta.albaran,
      puesto,
      comensales,
    })
  } catch (e: unknown) {
    // No dejar un ticket abierto sin mesa (p. ej. la mesa ya tenía cuenta en otro equipo).
    try {
      await eliminarVenta(empresa, tipoVenta, venta.albaran)
    } catch {
      /* si no se puede borrar, queda un ticket vacío sin mesa */
    }
    throw e
  }
  return venta
}

export async function liberarMesaRestaurante(
  empresa: string,
  puesto: string,
  tipo: string,
  albaran: number
): Promise<void> {
  await api.post(`/api/restaurante/mesas/${empresa}/liberar-ticket`, { tipo, albaran, puesto })
}

export async function buscarArticulosCocina(empresa: string, q: string): Promise<RestArticuloCocina[]> {
  const { data } = await api.get<{ items: RestArticuloCocina[] }>('/api/restaurante/articulos/cocina', {
    params: { empresa, q },
  })
  return data.items
}

export async function guardarCocinasArticulo(
  empresa: string,
  codigo: string,
  cocina: number,
  cocina2: number
): Promise<void> {
  await api.put(`/api/restaurante/articulos/${encodeURIComponent(codigo)}/cocinas`, { empresa, cocina, cocina2 })
}

export async function listarImpresorasCocinaPuesto(
  empresa: string,
  puesto: string
): Promise<RestImpresoraCocinaPuesto[]> {
  const { data } = await api.get<{ items: RestImpresoraCocinaPuesto[] }>(
    `/api/restaurante/puestos/${encodeURIComponent(puesto)}/impresoras-cocina`,
    { params: { empresa } }
  )
  return data.items
}

export async function guardarImpresorasCocinaPuesto(
  empresa: string,
  puesto: string,
  cocina: number,
  datos: { impresora: string; impresora2: string }
): Promise<void> {
  await api.put(`/api/restaurante/puestos/${encodeURIComponent(puesto)}/impresoras-cocina/${cocina}`, {
    empresa,
    ...datos,
  })
}

/** `mesa`: mensaje general de la cuenta; `producto`: nota para una línea. Sin tipo, todos. */
export async function listarMensajesCocina(
  empresa: string,
  tipo?: RestTipoMensaje
): Promise<RestMensajePredefinido[]> {
  const { data } = await api.get<{ items: RestMensajePredefinido[] }>('/api/restaurante/mensajes', {
    params: tipo ? { empresa, tipo } : { empresa },
  })
  return data.items
}

export async function crearMensajeCocina(
  empresa: string,
  texto: string,
  tipo: RestTipoMensaje = 'mesa'
): Promise<RestMensajePredefinido> {
  const { data } = await api.post<RestMensajePredefinido>('/api/restaurante/mensajes', { empresa, texto, tipo })
  return data
}

export async function eliminarMensajeCocina(empresa: string, id: number): Promise<void> {
  await api.delete(`/api/restaurante/mensajes/${id}`, { params: { empresa } })
}

/**
 * Envía a cocina las líneas de la cuenta aún no enviadas.
 * Con `soloSiHay` no es un error que no haya nada pendiente (es lo que usa «Guardar»).
 */
export async function enviarComandaCuenta(
  empresa: string,
  tipo: string,
  albaran: number,
  puesto: string,
  soloSiHay = false
): Promise<RestEnvioComanda> {
  const { data } = await api.post<RestEnvioComanda>(
    `/api/restaurante/cuentas/${empresa}/${tipo}/${albaran}/comanda`,
    { puesto, soloSiHay, sesion: sesionTerminal() }
  )
  return data
}

const CLAVE_SESION_TERMINAL = 'descartes.restaurante.terminal'

/**
 * Identifica este dispositivo/pestaña (no el puesto: dos aparatos con el mismo puesto
 * también deben excluirse). Se conserva al recargar la página.
 */
export function sesionTerminal(): string {
  try {
    let id = sessionStorage.getItem(CLAVE_SESION_TERMINAL)
    if (!id) {
      id =
        typeof crypto !== 'undefined' && 'randomUUID' in crypto
          ? crypto.randomUUID()
          : `t${Date.now().toString(36)}${Math.random().toString(36).slice(2, 10)}`
      sessionStorage.setItem(CLAVE_SESION_TERMINAL, id)
    }
    return id
  } catch {
    return `t${Math.random().toString(36).slice(2, 12)}`
  }
}

/**
 * Reserva la cuenta para este terminal, o la renueva. Responde 409 si otro terminal la está usando
 * (salvo con `forzar`, que se la quita).
 */
export async function bloquearCuentaRestaurante(
  empresa: string,
  tipo: string,
  albaran: number,
  puesto: string,
  usuario: string,
  forzar = false
): Promise<void> {
  await api.post(`/api/restaurante/cuentas/${empresa}/${tipo}/${albaran}/bloqueo`, {
    sesion: sesionTerminal(),
    puesto,
    usuario,
    forzar,
  })
}

export async function liberarCuentaRestaurante(empresa: string, tipo: string, albaran: number): Promise<void> {
  await api.delete(`/api/restaurante/cuentas/${empresa}/${tipo}/${albaran}/bloqueo`, {
    params: { sesion: sesionTerminal() },
  })
}

/** Anula en cocina unidades de una línea ya enviada (comanda «ANULACION» a sus cocinas). */
export async function anularLineaCocina(
  empresa: string,
  tipo: string,
  albaran: number,
  puesto: string,
  nroLin: number,
  cantidad: number
): Promise<RestEnvioComanda> {
  const { data } = await api.post<RestEnvioComanda>(
    `/api/restaurante/cuentas/${empresa}/${tipo}/${albaran}/anular-linea`,
    { puesto, nroLin, cantidad, sesion: sesionTerminal() }
  )
  return data
}

/**
 * Anula en cocina varias líneas ya enviadas de una vez («Anular todo»): el servidor agrupa por cocina y
 * genera un solo ticket de anulación por cocina con todas sus líneas.
 */
export async function anularLineasCocina(
  empresa: string,
  tipo: string,
  albaran: number,
  puesto: string,
  lineas: { nroLin: number; cantidad: number }[]
): Promise<RestEnvioComanda> {
  const { data } = await api.post<RestEnvioComanda>(
    `/api/restaurante/cuentas/${empresa}/${tipo}/${albaran}/anular-lineas`,
    { puesto, lineas, sesion: sesionTerminal() }
  )
  return data
}

/** Resultado de cobrar un comensal: el ticket o factura cerrado y la cuenta que queda abierta. */
export interface RestCobroComensal {
  cerrada: VentaDetalle
  cuenta: VentaDetalle
}

/**
 * Cobra solo las líneas indicadas (nroLin) como ticket o factura propio. La cuenta restante queda abierta
 * en la mesa; si esas líneas son todas las que quedan, el servidor lo rechaza (usar el cobro normal).
 */
export async function cobrarComensalCuenta(
  empresa: string,
  tipo: string,
  albaran: number,
  datos: {
    lineas: number[]
    tipo: string
    fpago1: string
    huellaBase?: string
    valeCodigo?: number
    fpago2?: string
    impFpago1?: number
    impFpago2?: number
  }
): Promise<RestCobroComensal> {
  const { data } = await api.post<RestCobroComensal>(
    `/api/restaurante/cuentas/${empresa}/${tipo}/${albaran}/cobrar-comensal`,
    { ...datos, sesion: sesionTerminal() }
  )
  return data
}

/** Mensaje libre de la mesa a las cocinas elegidas (lista vacía = todas). */
export async function enviarMensajeCuenta(
  empresa: string,
  tipo: string,
  albaran: number,
  puesto: string,
  cocinas: number[],
  texto: string
): Promise<RestEnvioMensaje> {
  const { data } = await api.post<RestEnvioMensaje>(
    `/api/restaurante/cuentas/${empresa}/${tipo}/${albaran}/mensaje`,
    { puesto, cocinas, texto, sesion: sesionTerminal() }
  )
  return data
}

export async function listarComandasCocina(empresa: string, cocina: number): Promise<RestComanda[]> {
  const { data } = await api.get<{ items: RestComanda[] }>(`/api/restaurante/cocina/${empresa}/${cocina}/comandas`)
  return data.items
}

export async function cambiarEstadoComanda(empresa: string, id: number, estado: RestComandaEstado): Promise<void> {
  await api.put(`/api/restaurante/comandas/${empresa}/${id}/estado`, { estado })
}

export async function listarColaImpresion(empresa: string, puesto: string): Promise<RestTrabajoImpresion[]> {
  const { data } = await api.get<{ items: RestTrabajoImpresion[] }>(
    `/api/restaurante/cola-impresion/${empresa}/${encodeURIComponent(puesto)}`
  )
  return data.items
}

export async function confirmarTrabajoImpresion(
  empresa: string,
  id: number,
  resultado: { ok: boolean; error?: string }
): Promise<void> {
  await api.post(`/api/restaurante/cola-impresion/${empresa}/${id}/resultado`, resultado)
}

/**
 * Comandas generadas sin conexión: están en la cola del propio equipo (Electron), también cuando
 * vuelve la conexión, y solo se imprimen desde aquí. Sin Electron no hay cola local.
 */
export async function listarColaImpresionLocal(empresa: string, puesto: string): Promise<RestTrabajoImpresion[]> {
  const puente = puenteOffline()
  if (!puente) return []
  const r = await puente.peticion({
    method: 'get',
    url: `/api/restaurante/cola-impresion-local/${empresa}/${encodeURIComponent(puesto)}`,
  })
  return r.status === 200 ? ((r.data as { items?: RestTrabajoImpresion[] })?.items ?? []) : []
}

export async function confirmarTrabajoImpresionLocal(
  empresa: string,
  id: number,
  resultado: { ok: boolean; error?: string }
): Promise<void> {
  await puenteOffline()?.peticion({
    method: 'post',
    url: `/api/restaurante/cola-impresion-local/${empresa}/${id}/resultado`,
    data: resultado,
  })
}
