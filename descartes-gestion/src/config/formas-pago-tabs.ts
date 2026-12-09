import { ibanValido } from '@/utils/iban'

export type FormaPagoFieldType = 'text' | 'number' | 'checkbox' | 'select'

export type FormaPagoFieldOption = { value: string | number; label: string }

export type FormaPagoField = {
  key: string
  label: string
  type?: FormaPagoFieldType
  required?: boolean
  readOnly?: boolean
  span?: 1 | 2 | 3 | 4
  layout?: 'inline' | 'checkbox'
  maxLength?: number
  step?: string
  options?: FormaPagoFieldOption[]
  lookup?: boolean
  optionsSource?: 'cuentas-ultimo-nivel'
}

export type FormaPagoSection = {
  title: string
  columns?: 2 | 3 | 4
  fields: FormaPagoField[]
  /** Secciones con el mismo row se muestran en paralelo. */
  row?: string
}

export type FormaPagoTab = {
  id: string
  label: string
  sections: FormaPagoSection[]
}

function inline(
  key: string,
  label: string,
  opts: Partial<FormaPagoField> = {}
): FormaPagoField {
  return { key, label, layout: 'inline', type: 'text', ...opts }
}

function check(key: string, label: string): FormaPagoField {
  return { key, label, type: 'checkbox', layout: 'checkbox' }
}

/** Agrupacion es smallint en FormasPago (no tabla Agrupaciones de articulos). */
export const AGRUPACION_OPTIONS: FormaPagoFieldOption[] = [
  { value: 0, label: '--' },
  { value: 1, label: 'EFECTIVO' },
  { value: 2, label: 'TARJETA' },
  { value: 3, label: 'CHEQUE' },
  { value: 4, label: 'TRANSFERENCIA' },
  { value: 5, label: 'VALE' },
  { value: 6, label: 'OTROS' },
]

/** Tipo documento cobro: FormasPago.Tipo (nchar/nvarchar 1). No hay tabla catalogo. */
export const TIPO_OPTIONS: FormaPagoFieldOption[] = [
  { value: '', label: '--' },
  { value: 'R', label: 'Recibo' },
  { value: 'L', label: 'Letra' },
  { value: 'A', label: 'Letra aceptada' },
  { value: 'T', label: 'Talon' },
  { value: 'X', label: 'Transferencia' },
  { value: 'P', label: 'Pagare' },
  { value: 'V', label: 'Varios' },
]

export const COBRO_PAGO_OPTIONS: FormaPagoFieldOption[] = [
  { value: 'C', label: 'COBRO' },
  { value: 'P', label: 'PAGO' },
  { value: 'A', label: 'AMBOS' },
]

/** Forma de pago para factura electronica (Facturae 3.2.2, PaymentMeans). */
export const FACTE_FP_OPTIONS: FormaPagoFieldOption[] = [
  { value: 0, label: '-- Sin seleccionar --' },
  { value: 1, label: '01 - Contado / metalico' },
  { value: 2, label: '02 - Recibo domiciliado (cuenta del cliente)' },
  { value: 3, label: '03 - Recibo' },
  { value: 4, label: '04 - Transferencia (cuenta de la empresa)' },
  { value: 5, label: '05 - Letra aceptada' },
  { value: 6, label: '06 - Credito documentario' },
  { value: 7, label: '07 - Contrato de adjudicacion' },
  { value: 8, label: '08 - Letra de cambio' },
  { value: 9, label: '09 - Pagare a la orden' },
  { value: 10, label: '10 - Pagare no a la orden' },
  { value: 11, label: '11 - Cheque' },
  { value: 12, label: '12 - Reposicion' },
  { value: 13, label: '13 - Especiales' },
  { value: 14, label: '14 - Compensacion' },
  { value: 15, label: '15 - Giro postal' },
  { value: 16, label: '16 - Cheque conformado' },
  { value: 17, label: '17 - Cheque bancario' },
  { value: 18, label: '18 - Contra reembolso' },
  { value: 19, label: '19 - Pago mediante tarjeta' },
]

/**
 * Fichas antiguas: el codigo era 0 y el medio se marcaba con las casillas «Transferencia» / «Recibo».
 * Traslada esa marca al codigo (igual que hace el XML cuando el codigo no es valido).
 */
export function normalizarFacteFpCodigo(ficha: Record<string, unknown>): Record<string, unknown> {
  const codigo = Number(ficha.facteFpCodigo ?? 0)
  if (codigo >= 1 && codigo <= 19) return ficha
  if (ficha.facteTransferencia) return { ...ficha, facteFpCodigo: 4 }
  if (ficha.facteReciboDom) return { ...ficha, facteFpCodigo: 2 }
  return ficha
}

export const formaPagoTabs: FormaPagoTab[] = [
  {
    id: 'generales',
    label: 'Datos Generales',
    sections: [
      {
        title: 'Parametros',
        columns: 2,
        row: 'main',
        fields: [
          inline('abreviacion', 'Abreviacion', { maxLength: 3 }),
          inline('cambio', 'Cambio', { type: 'number', step: 'any' }),
          inline('decimales', 'N. de Decimales', { type: 'number', step: '1' }),
          inline('numVtos', 'N. Vencimientos', { type: 'number', step: '1' }),
          inline('dias1erVto', 'Dias Primer Vto.', { type: 'number', step: '1' }),
          inline('diasEntreVtos', 'Dias Entre Vtos', { type: 'number', step: '1' }),
          inline('copiasTicket', 'Copias Ticket', { type: 'number', step: '1' }),
          inline('orden', 'Orden', { type: 'number', step: '1' }),
        ],
      },
      {
        title: 'Opciones',
        columns: 2,
        row: 'main',
        fields: [
          check('cobroDeArqueo', 'Cobro de Arqueo'),
          check('abrirCajon', 'Abrir Cajon'),
          check('vales', 'Vales'),
          check('chipAcumuladoMenu', 'Chip/Acumulado Menu'),
          check('tarjetaMonedero', 'Tarjeta Monedero'),
          check('datafono', 'Datafono'),
          check('emv', 'EMV'),
          check('cobroEnTienda', 'Cobro en Tienda'),
          check('cajonElectronico', 'Cajon electronico'),
          check('facturacionDirecta', 'Facturacion directa'),
          check('controlPagare', 'Control Pagare'),
          check('fPagoActivaConPermiso', 'Forma Pago Activa Con Permiso'),
        ],
      },
      {
        title: 'Clasificacion',
        columns: 4,
        fields: [
          inline('tipo', 'Tipo', {
            type: 'select',
            options: TIPO_OPTIONS,
          }),
          inline('agrupacion', 'Agrupacion', {
            type: 'select',
            options: AGRUPACION_OPTIONS,
          }),
          inline('cobroPago', 'Cobro o Pago', {
            type: 'select',
            options: COBRO_PAGO_OPTIONS,
          }),
          inline('cuentaCtb', 'Cuenta Contable', {
            lookup: true,
            optionsSource: 'cuentas-ultimo-nivel',
            maxLength: 10,
          }),
          inline('nota', 'Nota', { span: 4, maxLength: 100 }),
          check('activo', 'Activo'),
        ],
      },
    ],
  },
  {
    id: 'factura-e',
    label: 'Factura-e',
    sections: [
      {
        title: 'Factura electronica',
        columns: 2,
        fields: [
          inline('facteFpCodigo', 'Forma Pago', {
            type: 'select',
            span: 2,
            options: FACTE_FP_OPTIONS,
          }),
          inline('facteIban', 'IBAN', { span: 2, maxLength: 34 }),
          inline('facteBanco', 'Entidad (cod.)', { maxLength: 10 }),
          inline('facteSucursal', 'Oficina (cod.)', { maxLength: 10 }),
          inline('facteBanDir', 'Direccion', { span: 2, maxLength: 80 }),
          inline('facteBanCodPos', 'C.P.', { maxLength: 5 }),
          inline('facteBanPob', 'Poblacion', { maxLength: 50 }),
          inline('facteBanPrv', 'Provincia', { maxLength: 20 }),
          inline('facteBanPai', 'Pais', { maxLength: 5 }),
        ],
      },
    ],
  },
]

export function formaPagoVacia(): Record<string, unknown> {
  return {
    codigo: '',
    descripcion: '',
    abreviacion: '',
    cambio: 1,
    decimales: 2,
    numVtos: 0,
    dias1erVto: 0,
    diasEntreVtos: 0,
    copiasTicket: 0,
    orden: 0,
    cobroDeArqueo: false,
    abrirCajon: false,
    vales: false,
    chipAcumuladoMenu: false,
    tarjetaMonedero: false,
    datafono: false,
    emv: false,
    cobroEnTienda: false,
    cajonElectronico: false,
    facturacionDirecta: false,
    controlPagare: false,
    fPagoActivaConPermiso: false,
    tipo: '',
    agrupacion: 0,
    cobroPago: 'A',
    cuentaCtb: 0,
    nota: '',
    facteFpCodigo: 0,
    facteTransferencia: false,
    facteReciboDom: false,
    facteIban: '',
    facteBanco: '',
    facteSucursal: '',
    facteBanDir: '',
    facteBanCodPos: '',
    facteBanPob: '',
    facteBanPrv: '',
    facteBanPai: '',
    activo: true,
  }
}

export const FORMA_PAGO_CAMPOS_OBLIGATORIOS: { key: string; label: string }[] = [
  { key: 'codigo', label: 'Codigo' },
  { key: 'descripcion', label: 'Descripcion' },
]

export function camposFormaPagoObligatoriosVacios(ficha: Record<string, unknown>): string[] {
  const vacios: string[] = []
  if (!String(ficha.codigo ?? '').trim()) vacios.push('codigo')
  if (!String(ficha.descripcion ?? '').trim()) vacios.push('descripcion')
  return vacios
}

export function validarFormaPagoObligatorios(ficha: Record<string, unknown>): string | null {
  const key = camposFormaPagoObligatoriosVacios(ficha)[0]
  if (!key) {
    if (String(ficha.codigo ?? '').trim().length > 2) return 'El codigo tiene maximo 2 caracteres'
    return null
  }
  const label = FORMA_PAGO_CAMPOS_OBLIGATORIOS.find((c) => c.key === key)?.label ?? key
  return `El campo "${label}" es obligatorio.`
}

/** Comprueba la cuenta de la pestaña Factura-e: IBAN con digitos de control y C.P. de 5 cifras. */
export function validarFormaPagoFactura(
  ficha: Record<string, unknown>
): { campo: string; titulo: string; mensaje: string } | null {
  if (!ibanValido(ficha.facteIban)) {
    return {
      campo: 'facteIban',
      titulo: 'IBAN incorrecto',
      mensaje: 'El IBAN no es válido. Revise el país, los dígitos de control y la longitud.',
    }
  }
  const cp = String(ficha.facteBanCodPos ?? '').trim()
  if (cp && !/^\d{5}$/.test(cp)) {
    return {
      campo: 'facteBanCodPos',
      titulo: 'Código postal incorrecto',
      mensaje: 'El código postal de la sucursal debe tener 5 cifras.',
    }
  }
  return null
}

export function payloadFormaPago(ficha: Record<string, unknown>): Record<string, unknown> {
  const out = { ...ficha }
  if (out.agrupacion === '' || out.agrupacion === null || out.agrupacion === undefined) {
    out.agrupacion = 0
  } else {
    out.agrupacion = Number(out.agrupacion)
  }
  if (out.cobroPago != null) {
    out.cobroPago = String(out.cobroPago).trim().toUpperCase().slice(0, 1)
  }
  if (out.tipo != null) {
    out.tipo = String(out.tipo).trim().toUpperCase().slice(0, 1)
  }
  // Legacy guarda cadenas vacias (no NULL) en varios campos de texto.
  for (const key of [
    'abreviacion',
    'tipo',
    'nota',
    'facteIban',
    'facteBanco',
    'facteSucursal',
    'facteBanDir',
    'facteBanCodPos',
    'facteBanPob',
    'facteBanPrv',
    'facteBanPai',
  ] as const) {
    if (out[key] == null) out[key] = ''
    else out[key] = String(out[key]).trim()
  }
  out.facteIban = String(out.facteIban ?? '').replace(/\s+/g, '').toUpperCase()
  const normalizada = normalizarFacteFpCodigo(out)
  const codigoFacte = Number(normalizada.facteFpCodigo ?? 0)
  normalizada.facteFpCodigo = Number.isFinite(codigoFacte) ? codigoFacte : 0
  return normalizada
}
