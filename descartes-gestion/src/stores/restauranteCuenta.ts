import { computed, ref } from 'vue'
import { acceptHMRUpdate, defineStore } from 'pinia'
import { anularLineaCocina, anularLineasCocina, cobrarComensalCuenta } from '@/api/restaurante'
import { buscarArticulosTpv, obtenerContextoTpv, obtenerPrecioArticuloTpv, resolverArticuloTpv } from '@/api/tpv'
import { actualizarVenta, finalizarVenta, obtenerVenta, ofertasLinea } from '@/api/ventas'
import { extractApiError, isApiNotFound } from '@/composables/extractApiError'
import { necesitaPreguntarPrecio, resolverPrecioArticulo } from '@/utils/articuloSinPrecio'
import { ARTICULO_MENSAJE, MAX_MENSAJE_TICKET, esLineaMensaje } from '@/composables/restauranteNotas'
import {
  CLIENTE_RAPIDO_TPV,
  type TpvArticuloPrecio,
  type TpvCliente,
  type TpvContexto,
  type TpvLineaBorrador,
} from '@/types/tpv'
import type { VentaDetalle, VentaLinea, VentaPayload } from '@/types/ventas'

function importeLinea(cantidad: number, precio: number, pjeDto = 0): number {
  const bruto = cantidad * precio
  return Math.round((bruto - bruto * (pjeDto / 100)) * 100) / 100
}

/**
 * Cuenta de una mesa del restaurante. Es independiente del store del TPV: el ticket ya existe
 * (se creó al abrir la mesa) y cada cambio se graba con la misma API de ventas.
 */
/** Cuántas líneas se resumen en la tira «Últimas líneas» de la carta. */
const ULTIMAS_LINEAS = 3

export const useRestauranteCuentaStore = defineStore('restauranteCuenta', () => {
  const contexto = ref<TpvContexto | null>(null)
  const venta = ref<VentaDetalle | null>(null)
  const cliente = ref<TpvCliente | null>(null)
  const lineas = ref<TpvLineaBorrador[]>([])
  const cargando = ref(false)
  const guardando = ref(false)
  /** Cambios de línea en curso (añadir, quitar…): mientras los hay no se recarga desde el servidor. */
  const operaciones = ref(0)
  /**
   * Cambios de línea hechos y guardados desde este puesto. No sube cuando la cuenta se actualiza
   * con lo que otro terminal (p. ej. el móvil) ha añadido: el visor del cliente solo sigue este contador.
   */
  const cambiosLocales = ref(0)
  const error = ref<string | null>(null)
  const aviso = ref<string | null>(null)
  /** Mensaje para mostrar en el mapa al volver (p. ej. «enviado a cocina»); el mapa lo recoge y lo borra. */
  const avisoMapa = ref<string | null>(null)

  const total = computed(() => lineas.value.reduce((sum, l) => sum + l.importe, 0))
  /** Productos de la cuenta: los mensajes del ticket («ENTRANTES») no cuentan. */
  const productos = computed(() => lineas.value.filter((l) => !esLineaMensaje(l)).length)

  /** Parámetro de la tienda: cada producto lleva el comensal que lo pide. */
  const pideComensal = computed(() => contexto.value?.pedirComensal === true)
  /** Comensales a elegir: los de la mesa (al menos 1). */
  const comensalesMesa = computed(() => Math.max(1, Number(venta.value?.cubiertos) || 1))
  /** Comensal al que van los productos que se añaden. Por defecto el 1. */
  const comensalActivo = ref(1)

  function fijarComensal(n: number) {
    const entero = Math.round(Number(n))
    comensalActivo.value = Math.min(comensalesMesa.value, Math.max(1, Number.isFinite(entero) ? entero : 1))
  }

  /** Comensal que se asigna a un producto nuevo (null si la tienda no pide comensal). */
  function comensalDeAlta(): number | null {
    return pideComensal.value ? comensalActivo.value : null
  }

  /** Claves (artículo|precio) de las últimas líneas añadidas o modificadas, la más reciente primero. */
  const recientes = ref<string[]>([])

  function claveLinea(l: { articulo: string; precio: number }): string {
    return `${l.articulo}|${l.precio}`
  }

  function marcarReciente(l: { articulo: string; precio: number }) {
    const k = claveLinea(l)
    recientes.value = [k, ...recientes.value.filter((x) => x !== k)].slice(0, ULTIMAS_LINEAS)
  }

  /**
   * Las últimas líneas con las que se ha trabajado (máx. 3), la más reciente primero. Si hay menos
   * de tres recientes (cuenta recién abierta), se completa con las últimas de la lista.
   */
  const ultimasLineas = computed(() => {
    const salida: TpvLineaBorrador[] = []
    for (const k of recientes.value) {
      const l = lineas.value.find((x) => !esLineaMensaje(x) && claveLinea(x) === k)
      if (l && !salida.includes(l)) salida.push(l)
    }
    for (let i = lineas.value.length - 1; i >= 0 && salida.length < ULTIMAS_LINEAS; i--) {
      const l = lineas.value[i]
      if (!esLineaMensaje(l) && !salida.includes(l)) salida.push(l)
    }
    return salida
  })

  const codigoCliente = computed(() => {
    const asignado = String(cliente.value?.codigo ?? '').trim()
    if (asignado) return asignado
    return String(contexto.value?.clienteRapido ?? '').trim() || CLIENTE_RAPIDO_TPV
  })

  /** Se puede cobrar si hay productos y no hay un guardado en curso. */
  const puedeCobrar = computed(() => productos.value > 0 && !guardando.value && !!venta.value)

  /** Factura simplificada/completa: solo con cliente real con NIF y razón social. */
  const permiteFactura = computed(() => {
    const c = cliente.value
    return Boolean(c?.codigo && c.razonSocial.trim() && c.nif.trim().length >= 7)
  })

  function limpiarAvisos() {
    error.value = null
    aviso.value = null
  }

  function clienteDesdeDetalle(detalle: VentaDetalle): TpvCliente | null {
    const codigo = String(detalle.cliente ?? '').trim()
    if (!codigo || codigo === (contexto.value?.clienteRapido || CLIENTE_RAPIDO_TPV)) return null
    return {
      codigo,
      razonSocial: String(detalle.razonSocial ?? ''),
      razonSocial2: String(detalle.razonSocial2 ?? ''),
      nif: String(detalle.nif ?? ''),
      direccion: String(detalle.direccionEnvio ?? ''),
      poblacion: String(detalle.poblacionEnvio ?? ''),
      codigoPostal: String(detalle.codigoPostalEnvio ?? ''),
      provincia: String(detalle.provinciaEnvio ?? ''),
      pais: String(detalle.paisEnvio ?? ''),
      telefono: String(detalle.telefono ?? ''),
      email: String(detalle.email ?? ''),
      formaPago: String(detalle.formasPago?.[0]?.codigo ?? ''),
      tarifa: Number(detalle.tarifa ?? contexto.value?.tarifa ?? 0),
    }
  }

  function aplicarDetalle(detalle: VentaDetalle) {
    venta.value = detalle
    lineas.value = (detalle.lineas ?? []).map((l) => ({
      nroLin: Number(l.nroLin) || 0,
      impresaCocina: l.impresaCocina === true,
      anotacion: String(l.anotacion ?? '').trim(),
      comensal: l.comensal ?? null,
      articulo: String(l.articulo ?? '').trim(),
      descripcion: String(l.descripcion ?? '').trim(),
      cantidad: Number(l.cantidad) || 0,
      precio: Number(l.precio) || 0,
      pjeDto: Number(l.pjeDto) || 0,
      importe: Number(l.importe) || 0,
      pjeIva: Number(l.pjeIva) || 0,
    }))
    cliente.value = clienteDesdeDetalle(detalle)
  }

  /** Abre la cuenta de una mesa: contexto de caja del puesto y ticket ya creado. */
  async function abrir(empresa: string, puesto: string, tipo: string, albaran: number, tarifaSala?: number) {
    cargando.value = true
    limpiarAvisos()
    venta.value = null
    lineas.value = []
    recientes.value = []
    cliente.value = null
    try {
      contexto.value = await obtenerContextoTpv(empresa, puesto)
      // Los precios de la mesa son los de la tarifa de su sala (1 a 9), no los de la caja.
      const tarifa = Math.round(Number(tarifaSala))
      if (tarifa >= 1 && tarifa <= 9) contexto.value = { ...contexto.value, tarifa }
      comensalActivo.value = 1
      aplicarDetalle(await obtenerVenta(empresa, tipo, albaran))
    } catch (e: unknown) {
      error.value = extractApiError(e, 'No se pudo abrir la cuenta')
      throw e
    } finally {
      cargando.value = false
    }
  }

  function cerrar() {
    venta.value = null
    lineas.value = []
    recientes.value = []
    cliente.value = null
    limpiarAvisos()
  }

  function lineasParaPayload(): VentaLinea[] {
    return lineas.value.map((l) => ({
      // Se conservan el nº de línea y el estado de cocina: el servidor reemplaza las líneas enteras.
      nroLin: l.nroLin ?? 0,
      impresaCocina: l.impresaCocina === true,
      anotacion: (l.anotacion ?? '').trim(),
      comensal: l.comensal ?? null,
      articulo: l.articulo,
      descripcion: l.descripcion,
      cantidad: l.cantidad,
      precio: l.precio,
      pjeDto: l.pjeDto,
      importe: importeLinea(l.cantidad, l.precio, l.pjeDto),
      pjeIva: l.pjeIva,
    }))
  }

  function payloadDesdeVenta(): VentaPayload {
    const v = venta.value!
    return {
      empresa: v.empresa,
      tipo: v.tipo || 'A',
      albaran: v.albaran,
      huellaBase: v.huellaLineas,
      puesto: v.puesto,
      cliente: codigoCliente.value,
      razonSocial: cliente.value?.razonSocial ?? '',
      razonSocial2: cliente.value?.razonSocial2 ?? '',
      nif: cliente.value?.nif ?? '',
      fecha: v.fecha || undefined,
      vendedor: v.vendedor,
      vendedorApertura: v.vendedor,
      representante: v.representante ?? ' ',
      transporte: v.transporte ?? ' ',
      direccionEnvio: v.direccionEnvio,
      poblacionEnvio: v.poblacionEnvio,
      codigoPostalEnvio: v.codigoPostalEnvio,
      provinciaEnvio: v.provinciaEnvio,
      paisEnvio: v.paisEnvio,
      telefono: cliente.value?.telefono ?? '',
      telefono2: v.telefono2,
      fax: v.fax,
      email: cliente.value?.email ?? '',
      almacen: v.almacen,
      pedido: v.pedido,
      referencia1: v.referencia1,
      referencia2: v.referencia2,
      numeroDeSerie: v.numeroDeSerie,
      sujetoPasivo: !!v.sujetoPasivo,
      portes: v.portes,
      pjeIva1: Number(v.pjeIva1) > 0 ? Number(v.pjeIva1) : 21,
      fpago1: v.formasPago?.[0]?.codigo ?? ' ',
      fpago2: v.formasPago?.[1]?.codigo ?? '',
      impFpago1: Number(v.formasPago?.[0]?.importe ?? 0),
      impFpago2: Number(v.formasPago?.[1]?.importe ?? 0),
      tarifa: contexto.value?.tarifa || v.tarifa || 1,
      facturaTipo: v.facturaTipo ?? 'R',
      empresaFacturacion: v.empresa,
      actividad: 0,
      agente: ' ',
      lineas: lineasParaPayload(),
    } as VentaPayload
  }

  async function persistir() {
    const v = venta.value
    if (!v) return
    guardando.value = true
    try {
      const detalle = await actualizarVenta(v.empresa, v.tipo, v.albaran, payloadDesdeVenta())
      venta.value = detalle
      sincronizarLineasConServidor(detalle)
    } finally {
      guardando.value = false
    }
  }

  /**
   * Tras guardar, las líneas nuevas ya tienen su número en el servidor. Se copia (por posición,
   * el orden no cambia) para que el siguiente guardado no las renumere ni pierda su estado de cocina.
   */
  function sincronizarLineasConServidor(detalle: VentaDetalle) {
    const srv = detalle.lineas ?? []
    if (srv.length !== lineas.value.length) {
      aplicarDetalle(detalle)
      return
    }
    lineas.value.forEach((l, i) => {
      l.nroLin = Number(srv[i].nroLin) || 0
      l.impresaCocina = srv[i].impresaCocina === true
    })
  }

  /** Vuelve a leer la cuenta del servidor (p. ej. tras enviar a cocina, que marca las líneas). */
  async function recargar(): Promise<boolean> {
    const v = venta.value
    if (!v) return false
    try {
      aplicarDetalle(await obtenerVenta(v.empresa, v.tipo, v.albaran))
      return true
    } catch (e: unknown) {
      error.value = extractApiError(e, 'No se pudo actualizar la cuenta')
      return false
    }
  }

  /**
   * Consulta si otro terminal ha cambiado la cuenta y, solo en ese caso, la recarga.
   * No hace nada mientras hay un guardado en curso. Devuelve true si se actualizó.
   */
  async function comprobarCambios(): Promise<boolean> {
    const v = venta.value
    if (!v || guardando.value || cargando.value || operaciones.value > 0) return false
    try {
      const fresca = await obtenerVenta(v.empresa, v.tipo, v.albaran)
      // Puede haber empezado un guardado mientras se consultaba: esa respuesta ya no sirve.
      if (guardando.value || operaciones.value > 0 || venta.value !== v) return false
      if (fresca.huellaLineas && fresca.huellaLineas === v.huellaLineas) return false
      aplicarDetalle(fresca)
      return true
    } catch {
      return false
    }
  }

  /** Ejecuta un cambio sobre las líneas; si falla al guardar, recarga lo que hay en BD. */
  async function conCambio(mensajeError: string, cambio: () => void | Promise<void>): Promise<boolean> {
    if (!venta.value) return false
    limpiarAvisos()
    operaciones.value++
    try {
      await cambio()
      await persistir()
      cambiosLocales.value++
      return true
    } catch (e: unknown) {
      error.value = extractApiError(e, mensajeError)
      try {
        aplicarDetalle(await obtenerVenta(venta.value.empresa, venta.value.tipo, venta.value.albaran))
      } catch {
        /* se mantiene el estado en pantalla */
      }
      return false
    } finally {
      operaciones.value--
    }
  }

  async function descuentoOferta(articulo: string): Promise<number> {
    const empresa = String(contexto.value?.empresa ?? '').trim()
    const cli = codigoCliente.value
    if (!empresa || !cli || cli === CLIENTE_RAPIDO_TPV) return 0
    try {
      const map = await ofertasLinea({ cliente: cli, empresa, articulos: [articulo] })
      return map[articulo.trim()]?.pjeDto ?? 0
    } catch {
      return 0
    }
  }

  /**
   * Línea a la que se suma una unidad más del artículo. Solo una que aún no ha ido a cocina: si ya
   * se envió, la unidad nueva es una línea aparte para que la siguiente comanda la lleve.
   * Con comensal, solo una línea del mismo comensal; y solo dentro del apartado actual, porque tras
   * un mensaje del ticket («PRIMEROS») empieza otro grupo. Con `precio`, solo si coincide.
   */
  function buscarLineaSumable(codigo: string, precio?: number): TpvLineaBorrador | undefined {
    const comensal = comensalDeAlta()
    let inicioApartado = 0
    for (let i = lineas.value.length - 1; i >= 0; i--) {
      if (esLineaMensaje(lineas.value[i])) {
        inicioApartado = i + 1
        break
      }
    }
    return lineas.value
      .slice(inicioApartado)
      .find(
        (l) =>
          l.articulo === codigo &&
          (precio === undefined || l.precio === precio) &&
          !l.impresaCocina &&
          !l.anotacion &&
          (l.comensal ?? null) === comensal
      )
  }

  async function anadirResuelto(art: TpvArticuloPrecio, unidades: number, precioManual?: number) {
    if (art.bloqueado) {
      error.value = `Artículo ${art.codigo} no disponible`
      return false
    }
    let precio = precioManual ?? art.precio
    if (precioManual !== undefined) {
      if (!(precio > 0)) {
        error.value = 'Introduzca un precio mayor que cero'
        return false
      }
    } else if (necesitaPreguntarPrecio(art)) {
      // Si ya hay una línea de este artículo a la que sumar, su precio ya se decidió: no se pregunta.
      const previa = buscarLineaSumable(art.codigo)
      if (previa) {
        precio = previa.precio
      } else {
        // Sin precio en la tarifa de la sala: se enseña la tarifa 1 o se pide el precio, y se
        // puede guardar en la tarifa de la sala.
        const tarifaSala = contexto.value && contexto.value.tarifa > 0 ? contexto.value.tarifa : 1
        const resuelto = await resolverPrecioArticulo(art, tarifaSala)
        if (!resuelto) return false
        precio = resuelto.precio
        if (resuelto.aviso) aviso.value = resuelto.aviso
      }
    }
    return conCambio('No se pudo añadir el artículo', async () => {
      const comensal = comensalDeAlta()
      const existente = buscarLineaSumable(art.codigo, precio)
      if (existente) {
        existente.cantidad += unidades
        existente.importe = importeLinea(existente.cantidad, existente.precio, existente.pjeDto)
        marcarReciente(existente)
        return
      }
      const dto = await descuentoOferta(art.codigo)
      const nueva: TpvLineaBorrador = {
        impresaCocina: false,
        anotacion: '',
        comensal,
        nroLin: 0,
        articulo: art.codigo,
        descripcion: art.descripcion,
        cantidad: unidades,
        precio,
        pjeDto: dto,
        importe: importeLinea(unidades, precio, dto),
        pjeIva: art.iva ?? 21,
      }
      lineas.value.push(nueva)
      marcarReciente(nueva)
    })
  }

  /** Alta por código, Alternativo o EAN. Devuelve 'elegir' si hay varias coincidencias por texto. */
  async function anadirPorCodigo(query: string, cantidad = 1): Promise<'anadido' | 'elegir' | 'error'> {
    const q = String(query ?? '').trim()
    if (!q || !contexto.value || !venta.value) return 'error'
    limpiarAvisos()
    const tarifa = contexto.value.tarifa > 0 ? contexto.value.tarifa : 1
    try {
      const art = await resolverArticuloTpv(q, { tarifa })
      const unidades = (cantidad > 0 ? cantidad : 1) * (art.unidadesPaquete || 1)
      return (await anadirResuelto(art, unidades)) ? 'anadido' : 'error'
    } catch (e: unknown) {
      if (!isApiNotFound(e) || /^\d{8,}$/.test(q) || q.length < 2) {
        error.value = extractApiError(e, `No se pudo añadir el artículo "${q}"`)
        return 'error'
      }
    }
    try {
      const items = await buscarArticulosTpv(q, { tarifa, limite: 30, ambito: 'articulo' })
      if (items.length === 1) {
        return (await anadirResuelto(items[0], cantidad > 0 ? cantidad : 1)) ? 'anadido' : 'error'
      }
      if (items.length > 1) return 'elegir'
      error.value = `No se ha encontrado ningún artículo con "${q}"`
    } catch (e: unknown) {
      error.value = extractApiError(e, 'No se pudo buscar el artículo')
    }
    return 'error'
  }

  /** Alta de un artículo conocido (botón de la carta o resultado de búsqueda). */
  async function anadirArticulo(codigo: string, cantidad = 1, precioManual?: number): Promise<boolean> {
    if (!contexto.value || !venta.value) return false
    limpiarAvisos()
    try {
      const tarifa = contexto.value.tarifa > 0 ? contexto.value.tarifa : 1
      const art = await obtenerPrecioArticuloTpv(codigo, { tarifa, empresa: contexto.value.empresa })
      return await anadirResuelto(art, cantidad > 0 ? cantidad : 1, precioManual)
    } catch (e: unknown) {
      error.value = extractApiError(e, 'No se pudo añadir el artículo')
      return false
    }
  }

  async function anadirResultado(art: TpvArticuloPrecio, cantidad = 1): Promise<boolean> {
    return anadirResuelto(art, cantidad > 0 ? cantidad : 1)
  }

  async function cambiarCantidad(indice: number, delta: number): Promise<boolean> {
    const lin = lineas.value[indice]
    if (!lin) return false
    const nueva = lin.cantidad + delta
    if (nueva < 1) {
      aviso.value = 'Cantidad mínima 1. Use el botón de borrar para quitar el producto.'
      return false
    }
    return conCambio('No se pudo actualizar la línea', async () => {
      if (delta > 0 && lin.impresaCocina) {
        // La línea ya está en cocina: las unidades que se suman son una línea nueva, pendiente de enviar.
        const extra: TpvLineaBorrador = {
          articulo: lin.articulo,
          descripcion: lin.descripcion,
          cantidad: delta,
          precio: lin.precio,
          pjeDto: lin.pjeDto,
          importe: importeLinea(delta, lin.precio, lin.pjeDto),
          pjeIva: lin.pjeIva,
          impresaCocina: false,
          anotacion: lin.anotacion ?? '',
          comensal: lin.comensal ?? null,
          nroLin: 0,
        }
        lineas.value.push(extra)
        marcarReciente(extra)
        return
      }
      // Quitar unidades de una línea ya enviada: cocina debe saber que esas ya no se preparan.
      if (delta < 0) await anularUnidadesCocina(lin, -delta)
      lin.cantidad = nueva
      lin.importe = importeLinea(lin.cantidad, lin.precio, lin.pjeDto)
      marcarReciente(lin)
    })
  }

  /**
   * Envía a cocina la anulación de unidades de una línea que ya se había enviado. Si la línea nunca
   * fue a cocina no hace nada. Si falla lanza el error: el llamador (conCambio) no cambia la cuenta.
   */
  async function anularUnidadesCocina(lin: TpvLineaBorrador, unidades: number): Promise<void> {
    if (!lin.impresaCocina || esLineaMensaje(lin) || !(unidades > 0) || !venta.value) return
    const puesto = String(contexto.value?.puesto ?? venta.value.puesto ?? '').trim()
    await anularLineaCocina(
      venta.value.empresa,
      venta.value.tipo || 'A',
      venta.value.albaran,
      puesto,
      Number(lin.nroLin) || 0,
      unidades
    )
    aviso.value = `Anulado en cocina: ${unidades} × ${lin.descripcion || lin.articulo}.`
  }

  async function cambiarPrecio(indice: number, precio: number): Promise<boolean> {
    const lin = lineas.value[indice]
    if (!lin) return false
    if (!(precio > 0)) {
      error.value = 'Introduzca un precio mayor que cero'
      return false
    }
    return conCambio('No se pudo cambiar el precio', () => {
      lin.precio = precio
      lin.importe = importeLinea(lin.cantidad, lin.precio, lin.pjeDto)
      marcarReciente(lin)
    })
  }

  async function cambiarDescuento(indice: number, pjeDto: number): Promise<boolean> {
    const lin = lineas.value[indice]
    if (!lin) return false
    if (!Number.isFinite(pjeDto) || pjeDto < 0 || pjeDto > 100) {
      error.value = 'El descuento debe estar entre 0 y 100'
      return false
    }
    return conCambio('No se pudo aplicar el descuento', () => {
      lin.pjeDto = Math.round(pjeDto * 100) / 100
      lin.importe = importeLinea(lin.cantidad, lin.precio, lin.pjeDto)
      marcarReciente(lin)
    })
  }

  /**
   * Nota para cocina sobre un producto («sin cebolla»). Solo se edita mientras la línea no se ha
   * enviado a cocina: la comanda ya impresa no puede cambiar; para eso está el mensaje de mesa.
   */
  async function cambiarAnotacion(indice: number, texto: string): Promise<boolean> {
    const lin = lineas.value[indice]
    if (!lin) return false
    if (lin.impresaCocina) {
      error.value = 'Este producto ya está en cocina. Use «Mensaje» para avisar a cocina.'
      return false
    }
    const limpio = texto.trim().slice(0, 80)
    return conCambio('No se pudo guardar la nota', () => {
      lin.anotacion = limpio
      marcarReciente(lin)
    })
  }

  /**
   * Mensaje del ticket («ENTRANTES»): se guarda como una línea más, sin importe. Al enviar a cocina sale
   * encabezando los productos que se añadan detrás, para separarlos por apartados.
   */
  async function anadirMensaje(texto: string): Promise<boolean> {
    const limpio = String(texto ?? '').trim().slice(0, MAX_MENSAJE_TICKET)
    if (!limpio) {
      error.value = 'Escriba el mensaje'
      return false
    }
    return conCambio('No se pudo añadir el mensaje', () => {
      lineas.value.push({
        impresaCocina: false,
        anotacion: '',
        comensal: null,
        nroLin: 0,
        articulo: ARTICULO_MENSAJE,
        descripcion: limpio,
        cantidad: 0,
        precio: 0,
        pjeDto: 0,
        importe: 0,
        pjeIva: 0,
      })
    })
  }

  /** Comensal válido dentro de los de la mesa. */
  function comensalValido(comensal: number): number {
    return Math.min(comensalesMesa.value, Math.max(1, Math.round(Number(comensal)) || 1))
  }

  /**
   * Cambia el comensal de un producto. Vale también si ya está en cocina: la comanda impresa no cambia,
   * solo la cuenta (así se puede dividir una cuenta que ya se envió).
   */
  async function cambiarComensal(indice: number, comensal: number): Promise<boolean> {
    return asignarComensal([indice], comensal)
  }

  /** Asigna el mismo comensal a varias líneas, en un solo guardado. Los mensajes del ticket se ignoran. */
  async function asignarComensal(indices: number[], comensal: number): Promise<boolean> {
    const validos = [...new Set(indices)].filter((i) => lineas.value[i] && !esLineaMensaje(lineas.value[i]))
    if (!validos.length) return false
    const nuevo = comensalValido(comensal)
    return conCambio('No se pudo cambiar el comensal', () => {
      for (const i of validos) lineas.value[i].comensal = nuevo
      marcarReciente(lineas.value[validos[validos.length - 1]])
    })
  }

  /**
   * Reparte una línea de varias unidades: `unidades` pasan a una línea nueva para el comensal indicado y el
   * resto se queda en la línea original. La parte nueva copia precio, descuento, nota y estado de cocina.
   * No anula nada en cocina: las unidades se mueven de comensal, no se cancelan.
   * La línea nueva se añade al final, como hace el servidor, para que la numeración por posición cuadre.
   */
  async function repartirLinea(indice: number, unidades: number, comensal: number): Promise<boolean> {
    const lin = lineas.value[indice]
    if (!lin || esLineaMensaje(lin)) return false
    const n = Math.round(Number(unidades))
    if (!(n >= 1) || n > lin.cantidad) {
      error.value = 'Unidades no válidas para esta línea'
      return false
    }
    if (n === lin.cantidad) return asignarComensal([indice], comensal)
    const nuevo = comensalValido(comensal)
    return conCambio('No se pudo repartir la línea', () => {
      const resto = lin.cantidad - n
      lin.cantidad = resto
      lin.importe = importeLinea(resto, lin.precio, lin.pjeDto)
      const parte: TpvLineaBorrador = {
        ...lin,
        cantidad: n,
        importe: importeLinea(n, lin.precio, lin.pjeDto),
        comensal: nuevo,
        nroLin: 0,
      }
      lineas.value.push(parte)
      marcarReciente(parte)
    })
  }

  /** Total y nº de productos de cada comensal de la mesa (1..n). Lo que no tiene comensal no entra aquí. */
  const totalesPorComensal = computed(() => {
    const mapa = new Map<number, { importe: number; lineas: number }>()
    for (const l of lineas.value) {
      if (esLineaMensaje(l) || !l.comensal) continue
      const e = mapa.get(l.comensal) ?? { importe: 0, lineas: 0 }
      e.importe = Math.round((e.importe + l.importe) * 100) / 100
      e.lineas++
      mapa.set(l.comensal, e)
    }
    return Array.from({ length: comensalesMesa.value }, (_, i) => {
      const n = i + 1
      const e = mapa.get(n)
      return { comensal: n, importe: e?.importe ?? 0, lineas: e?.lineas ?? 0 }
    })
  })

  /** Productos que todavía no tienen comensal (no se pueden cobrar por comensal). */
  const productosSinComensal = computed(
    () => lineas.value.filter((l) => !esLineaMensaje(l) && !l.comensal).length
  )

  /**
   * Cobra solo las líneas del comensal `n` como ticket o factura propio. El servidor deja el resto de la
   * cuenta abierta, sin cliente (cliente rápido): el cliente asignado se va con este comensal.
   * Si esas líneas son todas las que quedan, no es un cobro parcial: usar `cobrar()`.
   */
  async function cobrarComensal(
    n: number,
    tipoDocumento: string,
    formaPago: string,
    opciones: { valeCodigo?: number; fpago2?: string; impFpago1?: number } = {}
  ): Promise<VentaDetalle | null> {
    const tipo = String(tipoDocumento ?? '').trim().toUpperCase()
    if (!['T', 'F'].includes(tipo)) {
      error.value = 'Seleccione ticket o factura'
      return null
    }
    const fpago = String(formaPago ?? '').trim()
    if (!fpago) {
      error.value = 'Seleccione la forma de pago'
      return null
    }
    if (tipo === 'F' && !permiteFactura.value) {
      error.value = 'Para factura asigne un cliente con NIF y razón social'
      return null
    }
    const v = venta.value
    if (!v) return null
    const delComensal = lineas.value.filter((l) => !esLineaMensaje(l) && l.comensal === n)
    if (delComensal.length === 0) {
      error.value = `El comensal C${n} no tiene productos`
      return null
    }
    if (delComensal.length === productos.value) {
      error.value = `Todos los productos son de C${n}: cobre la cuenta completa`
      return null
    }
    if (delComensal.some((l) => !l.nroLin)) {
      error.value = 'Hay productos sin guardar: vuelva a intentarlo'
      return null
    }
    const importeComensal = Math.round(delComensal.reduce((s, l) => s + l.importe, 0) * 100) / 100
    const parcial = Number(opciones.impFpago1 ?? 0)
    const segunda = String(opciones.fpago2 ?? '').trim()
    const dosFormas = Boolean(segunda) && parcial > 0.005 && parcial < importeComensal - 0.005
    guardando.value = true
    limpiarAvisos()
    try {
      const r = await cobrarComensalCuenta(v.empresa, v.tipo || 'A', v.albaran, {
        lineas: delComensal.map((l) => Number(l.nroLin) || 0),
        tipo,
        fpago1: fpago,
        huellaBase: v.huellaLineas,
        ...(opciones.valeCodigo ? { valeCodigo: opciones.valeCodigo } : {}),
        ...(dosFormas
          ? {
              fpago2: segunda,
              impFpago1: parcial,
              impFpago2: Math.round((importeComensal - parcial) * 100) / 100,
            }
          : { impFpago1: importeComensal, impFpago2: 0 }),
      })
      aplicarDetalle(r.cuenta)
      return r.cerrada
    } catch (e: unknown) {
      error.value = extractApiError(e, 'No se pudo cobrar el comensal')
      await recargar()
      return null
    } finally {
      guardando.value = false
    }
  }

  /** Quita un producto; la cuenta (y la mesa) siguen abiertas aunque se quede vacía. */
  async function quitarLinea(indice: number): Promise<boolean> {
    if (indice < 0 || indice >= lineas.value.length) return false
    return conCambio('No se pudo quitar la línea', async () => {
      const lin = lineas.value[indice]
      // Si ya fue a cocina, primero se anula allí; si falla, la línea no se quita.
      await anularUnidadesCocina(lin, lin.cantidad)
      lineas.value.splice(indice, 1)
    })
  }

  /**
   * Anula toda la cuenta: lo que ya fue a cocina se anula allí en una sola petición (un ticket de
   * anulación por cocina, con todas sus líneas) y después se quitan todos los productos. La mesa sigue
   * abierta aunque quede vacía. Si la anulación en cocina falla, no se quita nada y se recarga la BD.
   */
  async function anularTodo(): Promise<boolean> {
    if (!lineas.value.length) return false
    const total = lineas.value.length
    return conCambio('No se pudo anular la cuenta', async () => {
      const v = venta.value
      const enCocina = lineas.value.filter((l) => l.impresaCocina && !esLineaMensaje(l) && l.cantidad > 0)
      let tickets = 0
      if (v && enCocina.length) {
        const puesto = String(contexto.value?.puesto ?? v.puesto ?? '').trim()
        const r = await anularLineasCocina(
          v.empresa,
          v.tipo || 'A',
          v.albaran,
          puesto,
          enCocina.map((l) => ({ nroLin: Number(l.nroLin) || 0, cantidad: l.cantidad }))
        )
        tickets = r.comandas.length
      }
      lineas.value.splice(0, lineas.value.length)
      aviso.value =
        `Cuenta anulada: se han quitado ${total} línea${total === 1 ? '' : 's'}` +
        (tickets > 0
          ? tickets === 1
            ? ' y se ha enviado 1 ticket de anulación a cocina.'
            : ` y se han enviado ${tickets} tickets de anulación a cocina (uno por cocina).`
          : '.')
    })
  }

  async function asignarCliente(cli: TpvCliente | null): Promise<boolean> {
    if (!venta.value) return false
    limpiarAvisos()
    const anterior = cliente.value
    cliente.value = cli
    try {
      await persistir()
      return true
    } catch (e: unknown) {
      cliente.value = anterior
      error.value = extractApiError(e, 'No se pudo asignar el cliente')
      return false
    }
  }

  /** Cierra la cuenta como ticket (T) o factura (F), con el mismo flujo que una venta normal. */
  async function cobrar(
    tipoDocumento: string,
    formaPago: string,
    opciones: { valeCodigo?: number; fpago2?: string; impFpago1?: number } = {}
  ): Promise<VentaDetalle | null> {
    const tipo = String(tipoDocumento ?? '').trim().toUpperCase()
    if (!['T', 'F'].includes(tipo)) {
      error.value = 'Seleccione ticket o factura'
      return null
    }
    const fpago = String(formaPago ?? '').trim()
    if (!fpago) {
      error.value = 'Seleccione la forma de pago'
      return null
    }
    if (tipo === 'F' && !permiteFactura.value) {
      error.value = 'Para factura asigne un cliente con NIF y razón social'
      return null
    }
    const v = venta.value
    if (!v || lineas.value.length === 0) {
      error.value = 'La cuenta no tiene productos'
      return null
    }
    guardando.value = true
    limpiarAvisos()
    try {
      const payload = payloadDesdeVenta()
      payload.fpago1 = fpago
      const parcial = Number(opciones.impFpago1 ?? 0)
      const segunda = String(opciones.fpago2 ?? '').trim()
      if (segunda && parcial > 0.005 && parcial < total.value - 0.005) {
        payload.impFpago1 = parcial
        payload.fpago2 = segunda
        payload.impFpago2 = Math.round((total.value - parcial) * 100) / 100
      } else {
        payload.impFpago1 = total.value
        payload.fpago2 = ''
        payload.impFpago2 = 0
      }
      const actualizada = await actualizarVenta(v.empresa, v.tipo, v.albaran, payload)
      venta.value = actualizada
      const cerrada = await finalizarVenta(
        actualizada.empresa,
        actualizada.tipo,
        actualizada.albaran,
        tipo,
        fpago,
        {
          ...(opciones.valeCodigo ? { valeCodigo: opciones.valeCodigo } : {}),
          ...(opciones.fpago2 ? { fpago2: opciones.fpago2 } : {}),
          ...(opciones.impFpago1 != null ? { impFpago1: opciones.impFpago1 } : {}),
        }
      )
      venta.value = cerrada
      return cerrada
    } catch (e: unknown) {
      error.value = extractApiError(e, 'No se pudo cerrar la cuenta')
      return null
    } finally {
      guardando.value = false
    }
  }

  return {
    contexto,
    venta,
    cliente,
    lineas,
    avisoMapa,
    ultimasLineas,
    recargar,
    comprobarCambios,
    cambiosLocales,
    cargando,
    guardando,
    error,
    aviso,
    total,
    productos,
    anadirMensaje,
    pideComensal,
    comensalesMesa,
    comensalActivo,
    fijarComensal,
    codigoCliente,
    puedeCobrar,
    permiteFactura,
    abrir,
    cerrar,
    anadirPorCodigo,
    anadirArticulo,
    anadirResultado,
    cambiarCantidad,
    cambiarPrecio,
    cambiarDescuento,
    cambiarAnotacion,
    cambiarComensal,
    asignarComensal,
    repartirLinea,
    totalesPorComensal,
    productosSinComensal,
    cobrarComensal,
    quitarLinea,
    anularTodo,
    asignarCliente,
    cobrar,
  }
})

// Con el servidor de desarrollo, un cambio en la lógica de la cuenta se aplica sin recargar la página.
if (import.meta.hot) import.meta.hot.accept(acceptHMRUpdate(useRestauranteCuentaStore, import.meta.hot))
