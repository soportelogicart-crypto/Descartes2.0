import type {
  DocumentoPreviewDatos,
  DocumentoPreviewLinea,
} from '@/config/documentos-plantillas/preview-datos'
import {
  anotacionPiePasaporteFitosanitario,
  datosBancariosCliente,
} from '@/composables/ventaDocumentoPreview'
import { traducirRotulo } from '@/utils/documentoIdioma'
import { idiomaDePais, idiomaDocumento, type IdiomaDocumento } from '@/utils/paisIdioma'
import type { FacturaDocumento } from '@/types/facturacion'

function piePasaporte(idioma: IdiomaDocumento, numero: string, hay: boolean): string {
  if (!hay) return ''
  const num = String(numero ?? '').trim()
  if (idioma === 'fr') {
    return num
      ? `Les articles avec astérisque sont couverts par le passeport phytosanitaire ${num}`
      : 'Les articles avec astérisque sont couverts par le passeport phytosanitaire.'
  }
  if (idioma === 'en') {
    return num
      ? `Items marked with an asterisk are covered by plant passport ${num}`
      : 'Items marked with an asterisk are covered by plant passport.'
  }
  return anotacionPiePasaporteFitosanitario(num, true)
}

function redondear2(n: number): number {
  return Math.round((Number(n) || 0) * 100) / 100
}

function datosBancariosFactura(doc: FacturaDocumento) {
  return datosBancariosCliente({
    formaPagoTipo: doc.formaPago.tipo,
    formaPagoNota: doc.formaPago.nota,
    cuentaBancaria: doc.cliente.cuentaBancaria,
    iban: doc.cliente.iban,
    banco: doc.cliente.banco,
  })
}

/** Tipo de plantilla del diseñador según el cobro de la factura. */
export function tipoPlantillaDesdeFactura(doc: FacturaDocumento): {
  plantillaTipo: string
  formatoKey: string
  nombreKey: string
  indiceKey: string
  label: string
} {
  if (doc.tipoCobro === 'contado') {
    return {
      plantillaTipo: 'factura-contado',
      formatoKey: 'formatoFacturasContado',
      nombreKey: 'impFacturasContado',
      indiceKey: 'impresoraFacturasContado',
      label: 'Factura contado',
    }
  }
  const abono = doc.facturaTipo.toUpperCase() === 'A'
  return {
    plantillaTipo: abono ? 'factura-rectificativa' : 'factura-credito',
    formatoKey: 'formatoFacturas',
    nombreKey: 'impFacturas',
    indiceKey: 'impresoraFacturas',
    label: abono ? 'Factura rectificativa' : 'Factura',
  }
}

/**
 * Mapea una factura a los datos de plantilla A4. Las líneas se agrupan por
 * albarán, con la cabecera del albarán como en el documento legacy.
 */
export function facturaAPreviewDatos(
  doc: FacturaDocumento,
  extras: {
    empresaNombre?: string
    empresaNif?: string
    empresaDireccion?: string
    empresaCp?: string
    empresaPoblacion?: string
    empresaProvincia?: string
    empresaTelefono?: string
    empresaEmail?: string
    /** Empresas_Ges.RegistroMercantil (ficha de tienda). */
    registroMercantil?: string
    literalesPuesto?: string[]
    literalTicket?: number
    literalFacturaDiferida?: string
    literalFacturaContado?: string
    literalPresupuesto?: string
    literalVale?: string
    /** Empresas.SW_IVA: los precios de línea ya llevan IVA. */
    preciosIvaIncluido?: boolean
    /** Data URL del logo de la carpeta `logos`. Vacío = no se imprime. */
    emblemaUrl?: string
    texto?: string
    idioma?: IdiomaDocumento
  } = {}
): DocumentoPreviewDatos {
  // Orden: selector manual, idioma de la ficha del cliente, país del cliente.
  const idiomaCliente = doc.cliente.idioma
  const idioma: IdiomaDocumento =
    extras.idioma ||
    (idiomaCliente === 0 || idiomaCliente === 1 || idiomaCliente === 2 || idiomaCliente === 3
      ? idiomaDocumento(idiomaCliente)
      : idiomaDocumento(idiomaDePais(doc.cliente.pais || '')))
  const nLit = Math.max(0, Math.min(9, Number(extras.literalTicket ?? 3) || 0))
  const banco = datosBancariosFactura(doc)

  const lineas: DocumentoPreviewLinea[] = []
  let albaranActual: number | null = null
  let hayFito = false
  for (const l of doc.lineas) {
    if (l.albaran > 0 && l.albaran !== albaranActual) {
      albaranActual = l.albaran
      lineas.push({
        articulo: '',
        descripcion: '',
        unidades: 0,
        precio: 0,
        precioSinIva: 0,
        dto: 0,
        pjeIva: 0,
        importe: 0,
        pvp: 0,
        albaranCabecera:
          idioma === 'fr'
            ? `Bon de livraison ${doc.empresa}-${l.albaran} du ${l.albaranFecha}`
            : idioma === 'en'
              ? `Delivery note ${doc.empresa}-${l.albaran} dated ${l.albaranFecha}`
              : `Albarán ${doc.empresa}-${l.albaran} de Fecha ${l.albaranFecha}`,
      })
    }
    const art = String(l.articulo ?? '').trim()
    if (art.toUpperCase() === 'NO') {
      const nota = String(l.descripcion ?? '').trim()
      if (nota) {
        lineas.push({
          articulo: '',
          descripcion: '',
          unidades: 0,
          precio: 0,
          precioSinIva: 0,
          dto: 0,
          pjeIva: 0,
          importe: 0,
          pvp: 0,
          nota,
        })
      }
      continue
    }
    const marcaFito = Boolean(l.pasaporteFitosanitario)
    if (marcaFito) hayFito = true
    const pje = Number(l.pjeIva) || 0
    const factor = 1 + pje / 100
    const conIva = extras.preciosIvaIncluido || pje <= 0
    lineas.push({
      articulo: art,
      descripcion: l.descripcion,
      marcaPasaporteFito: marcaFito || undefined,
      unidades: Number(l.unidades) || 0,
      precio: Number(l.precio) || 0,
      precioSinIva: conIva ? redondear2(l.precio / factor) : l.precio,
      dto: Number(l.dto) || 0,
      pjeIva: pje,
      importe: Number(l.importe) || 0,
      pvp: conIva ? l.precio : redondear2(l.precio * factor),
    })
  }

  return {
    empresa: {
      nombre: extras.empresaNombre || '',
      razonSocial: extras.empresaNombre || '',
      nif: extras.empresaNif || '',
      registroMercantil: String(extras.registroMercantil ?? doc.registroMercantilEmpresa ?? '').trim(),
      direccion: extras.empresaDireccion || '',
      cp: extras.empresaCp || '',
      poblacion: extras.empresaPoblacion || '',
      provincia: extras.empresaProvincia || '',
      telefono: extras.empresaTelefono || '',
      fax: '',
      email: extras.empresaEmail || '',
      emblemaUrl: extras.emblemaUrl || '',
      banco: '',
      iban: '',
      swift: '',
    },
    cliente: {
      codigo: doc.cliente.codigo,
      nombre: doc.cliente.razonSocial,
      direccion: doc.cliente.direccion,
      cp: doc.cliente.codigoPostal,
      poblacion: doc.cliente.poblacion,
      provincia: doc.cliente.provincia,
      pais: doc.cliente.pais,
      cif: doc.cliente.nif,
      telefono: doc.cliente.telefono,
      cuentaBancaria: banco.cuentaBancaria,
      iban: banco.iban,
      swift: doc.cliente.swift,
      banco: banco.banco,
    },
    documento: {
      numero: String(doc.factura),
      serie: doc.facturaTipo,
      fecha: doc.fecha,
      suPedido: doc.referenciasCliente || '',
      albaran: '',
      terminalSesion: '',
      atendidoPor: '',
      fechaEntrega: '',
      transportista: '',
      portes: '',
      observaciones: [
        doc.referenciasCliente ? `${traducirRotulo('Ref. cliente', idioma)}: ${doc.referenciasCliente}` : '',
        Number(doc.pagoACuenta) > 0.004
          ? `${traducirRotulo('A cuenta', idioma)}: ${Number(doc.pagoACuenta).toFixed(2)}`
          : '',
        String(extras.texto ?? '').trim(),
      ]
        .filter(Boolean)
        .join('\n'),
      idioma,
      anotacionPasaporteFitosanitario: piePasaporte(idioma, doc.pasaporteFitosanitarioEmpresa || '', hayFito),
      formaPago: doc.formaPago.descripcion || doc.formaPago.codigo,
      facturaOrigen: doc.facturaOrigen || '',
      codigoBarras: `*${doc.empresa}${doc.factura}*`,
      pagina: '1/1',
    },
    lineas,
    totales: {
      base: redondear2(doc.totales.base),
      ivas: doc.totales.ivas.map((i) => ({
        pje: Number(i.pje) || 0,
        base: redondear2(i.base),
        cuota: redondear2(i.cuota),
      })),
      importe: redondear2(doc.totales.importe),
      pjeRetIrpf: Number(doc.totales.pjeRetIrpf) || 0,
      basRetIrpf: redondear2(doc.totales.basRetIrpf),
      impRetIrpf: redondear2(doc.totales.impRetIrpf),
      pagoACuenta: redondear2(Number(doc.pagoACuenta) || 0),
      liquido: redondear2(doc.totales.liquido),
    },
    vencimientos: doc.vencimientos.map((v) => ({
      fecha: v.fecha,
      importe: redondear2(v.importe),
    })),
    verifactu: { qrPayload: '', url: '' },
    tienda: {
      literalFacturaDiferida: extras.literalFacturaDiferida || '',
      literalFacturaContado: extras.literalFacturaContado || '',
      literalPresupuesto: extras.literalPresupuesto || '',
      literalVale: extras.literalVale || '',
      literalTicket: nLit,
    },
    puesto: {
      literales: (extras.literalesPuesto ?? []).slice(0, nLit),
    },
  }
}
