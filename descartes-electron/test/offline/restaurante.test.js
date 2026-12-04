const test = require('node:test')
const assert = require('node:assert/strict')
const crypto = require('crypto')
const { red, limpiar } = require('./simulador')

const db = require('../../electron/offline/db')
const snapshot = require('../../electron/offline/snapshot')
const router = require('../../electron/offline/router')
const sesionLocal = require('../../electron/offline/sesion-local')

const CLAVE = crypto.randomBytes(32).toString('hex')
const EQUIPO = { empresaCodigo: '1', puestoCodigo: '01' }
const CONTEXTO = {
  empresa: '1',
  puesto: '01',
  sesion: 5,
  tecladoCodigo: 1,
  tecladoGeneral: '001',
  tarifa: 1,
  vendedor: 'V1',
  clienteRapido: 'ZZZZZZZZZ',
  formasPago: [{ codigo: 'EU', descripcion: 'EFECTIVO', datafono: false, chipAcumuladoMenu: false, vales: false }],
}

const MESAS = [1, 2, 3, 4].map((n) => ({
  mesa: n,
  sala: 1,
  nombre: `M${n}`,
  asientos: 4,
  x: 0,
  y: 0,
  ancho: 10,
  alto: 10,
  forma: 'cuadrada',
  ocupada: false,
  cuenta: null,
}))
// Mesa 2: cuenta del servidor abierta antes del corte (albarán A 77 con un vino ya enviado y una tapa pendiente).
MESAS[1].ocupada = true
MESAS[1].cuenta = {
  mesa: 2,
  tipo: 'A',
  albaran: 77,
  puesto: '01',
  fecha: '2026-11-30 13:00:00',
  comensales: 2,
  cliente: '',
  razonSocial: '',
  importe: 9.5,
  lineas: 2,
  enUso: null,
}

const CUENTA_77 = {
  empresa: '1',
  tipo: 'A',
  albaran: 77,
  fecha: '2026-11-30 13:00:00',
  cliente: 'ZZZZZZZZZ',
  puesto: '01',
  vendedor: 'V1',
  almacen: 1,
  tarifa: 1,
  mesa: 2,
  cubiertos: 2,
  estado: 'B',
  facturaTipo: 'R',
  lineas: [
    { nroLin: 1, articulo: 'A1', descripcion: 'Camiseta azul', cantidad: 1, precio: 5, pjeDto: 0, importe: 5, pjeIva: 21, impresaCocina: true },
    { nroLin: 2, articulo: 'B2', descripcion: 'Pan de molde', cantidad: 1, precio: 4.5, pjeDto: 0, importe: 4.5, pjeIva: 4, impresaCocina: false },
  ],
}

function fotoServidor() {
  return {
    status: 200,
    datos: {
      claveOffline: CLAVE,
      bloques: {
        empresa: { hash: 'e1', datos: { codigo: '1', preciosIvaIncluido: true, ticketBai: false, almacen: 1 } },
        restaurante: {
          hash: 'r1',
          datos: {
            mapa: {
              salas: [{ sala: 1, nombre: 'Sala', orden: 1, ancho: 100, alto: 100, tarifa: 1 }],
              mesas: MESAS,
              adornos: [],
              skin: 'loxarel',
            },
            cocinas: [
              { codigo: 1, descripcion: 'vinos', impresora: '', impresora2: '', lineasSalto: 0, cortePorPlato: false },
              { codigo: 2, descripcion: 'tapas', impresora: '', impresora2: '', lineasSalto: 0, cortePorPlato: false },
              { codigo: 3, descripcion: 'barra', impresora: '', impresora2: '', lineasSalto: 0, cortePorPlato: false },
            ],
            mensajes: [
              { id: 1, texto: 'ENTRANTES', tipo: 'apartado' },
              { id: 2, texto: 'Sin hielo', tipo: 'producto' },
            ],
            articulosCocina: { A1: [1, 0], B2: [2, 0] },
            destinos: [
              { puesto: '01', cocina: 1, impresora: 'EPSON TM-m30III Receipt', impresora2: '' },
              { puesto: '01', cocina: 2, impresora: 'EPSON TM-m30III Receipt', impresora2: '' },
              { puesto: '02', cocina: 3, impresora: 'Otra impresora', impresora2: '' },
            ],
            puestosImpresion: {},
          },
        },
        articulos: {
          hash: 'a1',
          datos: [
            ['A1', 'Camiseta azul', '', 'F1', '', '', '', 'M1', 'P1', 21, [5, 5, 0, 0, 0, 0, 0, 0, 0]],
            ['B2', 'Pan de molde', '', 'F2', '', '', '', 'M2', 'P2', 4, [4.5, 4.5, 0, 0, 0, 0, 0, 0, 0]],
            ['C3', 'Café', '', 'F2', '', '', '', 'M2', 'P2', 10, [1.5, 1.5, 0, 0, 0, 0, 0, 0, 0]],
          ],
        },
        barras: { hash: 'b1', datos: [] },
        familias: { hash: 'f1', datos: [] },
        macrofamilias: { hash: 'm1', datos: [] },
        subfamilias: { hash: 's1', datos: [] },
        clientes: { hash: 'c1', datos: [] },
        tiposDescuento: { hash: 't1', datos: [] },
        cache: {
          hash: 'k1',
          datos: [
            { path: '/api/tpv/contexto', params: { empresa: '1', puesto: '01' }, datos: CONTEXTO },
            { path: '/api/ventas/albaranes/1/A/77', params: {}, datos: CUENTA_77 },
          ],
        },
      },
    },
  }
}

function pedir(method, url, data, params) {
  return router.manejar({ method, url, data: data === undefined ? undefined : JSON.stringify(data), params })
}

/** Abre una mesa como lo hace la UI sin conexión: reservar, crear y asignar la mesa. */
function abrirMesa(mesa, comensales = 2) {
  const reserva = pedir('POST', '/api/ventas/albaranes/reservar', { empresa: '1', puesto: '01' }).data
  const venta = pedir('POST', '/api/ventas/albaranes', {
    empresa: '1',
    tipo: 'A',
    albaran: reserva.albaran,
    puesto: '01',
    cliente: '',
    vendedor: 'V1',
    tarifa: 1,
    lineas: [],
  }).data
  const r = pedir('POST', `/api/restaurante/mesas/1/${mesa}/ticket`, {
    tipo: venta.tipo,
    albaran: venta.albaran,
    puesto: '01',
    comensales,
  })
  return { venta, r }
}

function guardarLineas(tipo, albaran, lineas) {
  return pedir('PUT', `/api/ventas/albaranes/1/${tipo}/${albaran}`, {
    empresa: '1',
    tipo,
    albaran,
    puesto: '01',
    lineas,
  })
}

const linea = (articulo, descripcion, cantidad, precio, extra = {}) => ({
  articulo,
  descripcion,
  cantidad,
  precio,
  pjeDto: 0,
  importe: Math.round(cantidad * precio * 100) / 100,
  pjeIva: 21,
  ...extra,
})

let cuenta1 = null

test.before(async () => {
  await db.abrir()
  red.responder = () => fotoServidor()
  const r = await snapshot.refrescar({ apiBase: 'http://srv', equipo: EQUIPO, vinculo: null })
  assert.equal(r.ok, true)
  sesionLocal.recordarUsuario({
    codigo: 'ana',
    password: 'secreta',
    usuario: { codigo: 'ANA', nombre: 'Ana' },
    permisos: { tpv: { ver: true, editar: true }, restaurante: { ver: true, editar: true } },
  })
  assert.equal(pedir('POST', '/api/auth/login', { usuario: 'ANA', password: 'secreta' }).status, 200)
})

test.after(() => {
  db.cerrar()
  limpiar()
})

test('el plano, las cocinas y los mensajes se leen de la foto', () => {
  const mapa = pedir('GET', '/api/restaurante/mapa', undefined, { empresa: '1', sesion: 'xyz' })
  assert.equal(mapa.status, 200)
  assert.equal(mapa.data.offline, true)
  assert.equal(mapa.data.skin, 'loxarel')
  assert.equal(mapa.data.mesas.length, 4)
  assert.equal(mapa.data.mesas[0].ocupada, false)
  assert.equal(mapa.data.mesas[1].cuenta.albaran, 77)

  assert.equal(pedir('GET', '/api/restaurante/cocinas', undefined, { empresa: '1' }).data.items.length, 3)
  const apartados = pedir('GET', '/api/restaurante/mensajes', undefined, { empresa: '1', tipo: 'apartado' }).data.items
  assert.deepEqual(apartados.map((m) => m.texto), ['ENTRANTES'])
  const impresoras = pedir('GET', '/api/restaurante/puestos/01/impresoras-cocina', undefined, { empresa: '1' }).data.items
  assert.equal(impresoras.find((i) => i.cocina === 1).impresora, 'EPSON TM-m30III Receipt')
  assert.equal(impresoras.find((i) => i.cocina === 3).impresora, '')
  // La configuración del restaurante sigue sin estar disponible sin conexión.
  assert.equal(pedir('POST', '/api/restaurante/salas', { empresa: '1', nombre: 'X' }).status, 503)
})

test('abrir una mesa sin conexión: ticket local con mesa y comensales', () => {
  const { venta, r } = abrirMesa(1, 4)
  assert.equal(r.status, 200)
  assert.equal(venta.tipo, 'L')
  assert.equal(r.data.tipo, 'L')
  cuenta1 = venta.albaran

  const mapa = pedir('GET', '/api/restaurante/mapa', undefined, { empresa: '1' }).data
  const m1 = mapa.mesas.find((m) => m.mesa === 1)
  assert.equal(m1.ocupada, true)
  assert.equal(m1.cuenta.tipo, 'L')
  assert.equal(m1.cuenta.albaran, cuenta1)
  assert.equal(m1.cuenta.comensales, 4)
  assert.equal(m1.cuenta.lineas, 0)

  const detalle = pedir('GET', `/api/ventas/albaranes/1/L/${cuenta1}`).data
  assert.equal(detalle.mesa, 1)
  assert.equal(detalle.cubiertos, 4)
})

test('no se abre una mesa que ya tiene cuenta (local o del servidor)', () => {
  const reserva = pedir('POST', '/api/ventas/albaranes/reservar', { empresa: '1', puesto: '01' }).data
  const venta = pedir('POST', '/api/ventas/albaranes', { empresa: '1', albaran: reserva.albaran, puesto: '01', lineas: [] }).data
  for (const mesa of [1, 2]) {
    const r = pedir('POST', `/api/restaurante/mesas/1/${mesa}/ticket`, { tipo: 'L', albaran: venta.albaran, puesto: '01', comensales: 2 })
    assert.equal(r.status, 409, `mesa ${mesa}`)
    assert.match(r.data.error, /otra cuenta abierta/)
  }
  assert.equal(
    pedir('POST', '/api/restaurante/mesas/1/99/ticket', { tipo: 'L', albaran: venta.albaran, puesto: '01', comensales: 2 }).status,
    404
  )
  assert.equal(
    pedir('POST', '/api/restaurante/mesas/1/3/ticket', { tipo: 'L', albaran: venta.albaran, puesto: '01', comensales: 0 }).status,
    400
  )
  // El ticket sobrante se descarta.
  assert.equal(pedir('DELETE', `/api/ventas/albaranes/1/L/${venta.albaran}`).status, 200)
})

test('una mesa vacía se libera; con productos no', () => {
  const { venta } = abrirMesa(3)
  assert.equal(pedir('POST', '/api/restaurante/mesas/1/liberar-ticket', { tipo: 'L', albaran: venta.albaran, puesto: '01' }).status, 200)
  assert.equal(pedir('GET', '/api/restaurante/mapa', undefined, { empresa: '1' }).data.mesas.find((m) => m.mesa === 3).ocupada, false)

  const otra = abrirMesa(3)
  guardarLineas('L', otra.venta.albaran, [linea('C3', 'Café', 1, 1.5)])
  const r = pedir('POST', '/api/restaurante/mesas/1/liberar-ticket', { tipo: 'L', albaran: otra.venta.albaran, puesto: '01' })
  assert.equal(r.status, 409)
  assert.match(r.data.error, /sin productos/)
  // La dejamos limpia para el resto de pruebas.
  assert.equal(pedir('DELETE', `/api/ventas/albaranes/1/L/${otra.venta.albaran}`).status, 200)
})

test('las notas, el comensal y el estado de cocina de cada línea se conservan', () => {
  const r = guardarLineas('L', cuenta1, [
    linea('NO', 'Entrantes', 0, 0),
    linea('A1', 'Camiseta azul', 2, 5, { comensal: 1, anotacion: 'sin hielo; muy fría' }),
    linea('B2', 'Pan de molde', 1, 4.5, { comensal: 2 }),
    linea('C3', 'Café', 1, 1.5),
  ])
  assert.equal(r.status, 200)
  assert.equal(r.data.lineas.length, 4)
  assert.equal(r.data.lineas[1].anotacion, 'sin hielo; muy fría')
  assert.equal(r.data.lineas[1].comensal, 1)
  assert.equal(r.data.lineas[1].nroLin, 2)
  assert.match(r.data.huellaLineas, /^[0-9a-f]{40}$/)
  const mapa = pedir('GET', '/api/restaurante/mapa', undefined, { empresa: '1' }).data
  assert.equal(mapa.mesas.find((m) => m.mesa === 1).cuenta.lineas, 3)
})

test('enviar a cocina: una comanda por cocina, impresión local y líneas marcadas', () => {
  const r = pedir('POST', `/api/restaurante/cuentas/1/L/${cuenta1}/comanda`, { puesto: '01', soloSiHay: false })
  assert.equal(r.status, 200, JSON.stringify(r.data))
  assert.equal(r.data.comandas.length, 2)
  assert.deepEqual(r.data.comandas.map((c) => c.cocinaDescripcion).sort(), ['tapas', 'vinos'])
  assert.equal(r.data.impresiones, 2)
  assert.deepEqual(r.data.sinImpresora, [])
  // El café no tiene cocina asignada.
  assert.deepEqual(r.data.sinCocina.map((s) => s.articulo), ['C3'])

  const detalle = pedir('GET', `/api/ventas/albaranes/1/L/${cuenta1}`).data
  assert.deepEqual(detalle.lineas.map((l) => !!l.impresaCocina), [true, true, true, false])

  const cola = pedir('GET', '/api/restaurante/cola-impresion/1/01').data.items
  assert.equal(cola.length, 2)
  const vinos = cola.find((t) => t.texto.includes('VINOS'))
  assert.equal(vinos.impresora, 'EPSON TM-m30III Receipt')
  assert.equal(vinos.tipo, 'comanda')
  assert.match(vinos.texto, /@@DOBLE@@\s+COMANDA/)
  assert.match(vinos.texto, /@@DOBLE@@Mesa 1/)
  assert.match(vinos.texto, /@@DOBLE@@C1 2 x Camiseta azul/)
  assert.match(vinos.texto, />> SIN HIELO\n/)
  assert.match(vinos.texto, />> MUY FRÍA\n/)
  const tapas = cola.find((t) => t.texto.includes('TAPAS'))
  // El mensaje del ticket encabeza los productos de su apartado.
  assert.match(tapas.texto, /=+ ENTRANTES =+/)
  assert.match(tapas.texto, /@@DOBLE@@C2 1 x Pan de molde/)
  assert.doesNotMatch(tapas.texto, /Camiseta/)
})

test('lo impreso se confirma y un fallo se reintenta hasta tres veces', () => {
  const [primero, segundo] = pedir('GET', '/api/restaurante/cola-impresion/1/01').data.items
  assert.equal(pedir('POST', `/api/restaurante/cola-impresion/1/${primero.id}/resultado`, { ok: true }).data.estado, 'impreso')
  for (let i = 1; i <= 3; i += 1) {
    const r = pedir('POST', `/api/restaurante/cola-impresion/1/${segundo.id}/resultado`, { ok: false, error: 'sin papel' })
    assert.equal(r.data.estado, i < 3 ? 'pendiente' : 'error')
  }
  assert.equal(pedir('GET', '/api/restaurante/cola-impresion/1/01').data.items.length, 0)
  assert.equal(pedir('POST', '/api/restaurante/cola-impresion/1/9999/resultado', { ok: true }).status, 404)
})

test('lo ya enviado no se repite: solo queda el producto sin cocina', () => {
  // Como en el servidor: el café sigue pendiente y no tiene cocina, así que no hay nada que enviar.
  const r = pedir('POST', `/api/restaurante/cuentas/1/L/${cuenta1}/comanda`, { puesto: '01' })
  assert.equal(r.status, 400)
  assert.match(r.data.error, /Ningún artículo tiene cocina asignada: Café/)
  const vacio = pedir('POST', `/api/restaurante/cuentas/1/L/${cuenta1}/comanda`, { puesto: '01', soloSiHay: true })
  assert.equal(vacio.status, 200)
  assert.deepEqual(vacio.data.comandas, [])
  assert.deepEqual(vacio.data.sinCocina.map((s) => s.articulo), ['C3'])
  assert.equal(pedir('GET', '/api/restaurante/cola-impresion/1/01').data.items.length, 0)
})

test('una cuenta sin líneas no tiene nada que enviar a cocina', () => {
  const { venta } = abrirMesa(3)
  const r = pedir('POST', `/api/restaurante/cuentas/1/L/${venta.albaran}/comanda`, { puesto: '01' })
  assert.equal(r.status, 409)
  assert.match(r.data.error, /No hay líneas nuevas/)
  assert.deepEqual(pedir('POST', `/api/restaurante/cuentas/1/L/${venta.albaran}/comanda`, { puesto: '01', soloSiHay: true }).data.comandas, [])
  assert.equal(pedir('DELETE', `/api/ventas/albaranes/1/L/${venta.albaran}`).status, 200)
})

test('una línea nueva sale sola en la siguiente comanda', () => {
  const actual = pedir('GET', `/api/ventas/albaranes/1/L/${cuenta1}`).data.lineas
  guardarLineas('L', cuenta1, [...actual, linea('A1', 'Camiseta azul', 1, 5)])
  const r = pedir('POST', `/api/restaurante/cuentas/1/L/${cuenta1}/comanda`, { puesto: '01' })
  assert.equal(r.data.comandas.length, 1)
  assert.equal(r.data.comandas[0].cocinaDescripcion, 'vinos')
  const [trabajo] = pedir('GET', '/api/restaurante/cola-impresion/1/01').data.items
  assert.match(trabajo.texto, /1 x Camiseta azul/)
  assert.doesNotMatch(trabajo.texto, /Pan de molde/)
  pedir('POST', `/api/restaurante/cola-impresion/1/${trabajo.id}/resultado`, { ok: true })
})

test('anular en cocina lo ya enviado y mensaje a cocina', () => {
  const r = pedir('POST', `/api/restaurante/cuentas/1/L/${cuenta1}/anular-linea`, { puesto: '01', nroLin: 2, cantidad: 1 })
  assert.equal(r.status, 200)
  assert.equal(r.data.comandas.length, 1)
  const [trabajo] = pedir('GET', '/api/restaurante/cola-impresion/1/01').data.items
  assert.match(trabajo.texto, /\*+ ANULACION \*+/)
  assert.match(trabajo.texto, /@@DOBLE@@\*\*\* C1 1 x Camiseta azul \*\*\*/)
  pedir('POST', `/api/restaurante/cola-impresion/1/${trabajo.id}/resultado`, { ok: true })

  // Una línea que nunca fue a cocina no genera anulación; una que ya no existe, error.
  const sinEnviar = pedir('POST', `/api/restaurante/cuentas/1/L/${cuenta1}/anular-lineas`, { puesto: '01', lineas: [{ nroLin: 4, cantidad: 1 }] })
  assert.equal(sinEnviar.status, 200)
  assert.deepEqual(sinEnviar.data.comandas, [])
  const inexistente = pedir('POST', `/api/restaurante/cuentas/1/L/${cuenta1}/anular-lineas`, { puesto: '01', lineas: [{ nroLin: 99, cantidad: 1 }] })
  assert.equal(inexistente.status, 409)

  const m = pedir('POST', `/api/restaurante/cuentas/1/L/${cuenta1}/mensaje`, { puesto: '01', cocinas: [2], texto: 'Sacar con prisa' })
  assert.equal(m.status, 200)
  assert.equal(m.data.envios.length, 1)
  assert.equal(m.data.impresiones, 1)
  const [mensaje] = pedir('GET', '/api/restaurante/cola-impresion/1/01').data.items
  assert.equal(mensaje.tipo, 'mensaje')
  assert.match(mensaje.texto, /MENSAJE/)
  assert.match(mensaje.texto, /Sacar con prisa/)
  pedir('POST', `/api/restaurante/cola-impresion/1/${mensaje.id}/resultado`, { ok: true })
})

test('una cocina cuya impresora es de otro puesto avisa de que no hay impresora aquí', () => {
  const ya = pedir('GET', `/api/ventas/albaranes/1/L/${cuenta1}`).data.lineas
  guardarLineas('L', cuenta1, ya)
  const r = pedir('POST', `/api/restaurante/cuentas/1/L/${cuenta1}/mensaje`, { puesto: '01', cocinas: [3], texto: 'Hola' })
  assert.equal(r.status, 200)
  assert.equal(r.data.impresiones, 0)
  assert.deepEqual(r.data.sinImpresora, ['barra'])
  assert.equal(pedir('GET', '/api/restaurante/cola-impresion/1/01').data.items.length, 0)
})

test('la cuenta del servidor se puede seguir usando: se adopta al enviar a cocina', () => {
  // Sin tocar nada se ve tal como estaba.
  const antes = pedir('GET', '/api/ventas/albaranes/1/A/77')
  assert.equal(antes.status, 200)
  assert.equal(antes.data.tipo, 'A')

  const r = pedir('POST', '/api/restaurante/cuentas/1/A/77/comanda', { puesto: '01' })
  assert.equal(r.status, 200, JSON.stringify(r.data))
  // Solo la tapa pendiente: el vino ya se había enviado antes del corte.
  assert.equal(r.data.comandas.length, 1)
  assert.equal(r.data.comandas[0].cocinaDescripcion, 'tapas')
  const [trabajo] = pedir('GET', '/api/restaurante/cola-impresion/1/01').data.items
  assert.match(trabajo.texto, /@@DOBLE@@Mesa 2/)
  pedir('POST', `/api/restaurante/cola-impresion/1/${trabajo.id}/resultado`, { ok: true })

  // Desde ahora la cuenta es local y sustituye a la del servidor en el plano.
  const adoptada = pedir('GET', '/api/ventas/albaranes/1/A/77').data
  assert.equal(adoptada.tipo, 'L')
  assert.equal(adoptada.mesa, 2)
  assert.deepEqual(adoptada.lineas.map((l) => !!l.impresaCocina), [true, true])
  const m2 = pedir('GET', '/api/restaurante/mapa', undefined, { empresa: '1' }).data.mesas.find((m) => m.mesa === 2)
  assert.equal(m2.cuenta.tipo, 'L')
  assert.equal(m2.cuenta.conflicto, undefined)
  assert.deepEqual(m2.cuenta.sustituye, { tipo: 'A', albaran: 77 })
})

test('cobrar la cuenta de una mesa: sale con su mesa y se libera', () => {
  const cuenta = pedir('GET', `/api/ventas/albaranes/1/L/${cuenta1}`).data
  guardarLineas('L', cuenta1, cuenta.lineas)
  const cerrada = pedir('POST', `/api/ventas/albaranes/1/L/${cuenta1}/finalizar`, { tipo: 'T', fpago1: 'EU' })
  assert.equal(cerrada.status, 200, JSON.stringify(cerrada.data))
  assert.match(cerrada.data.numeroOffline, /^OFF-01-/)

  const pendiente = db.fila("SELECT payload FROM ventas_pendientes WHERE tipo_op = 'venta' AND numero_offline = ?", [cerrada.data.numeroOffline])
  const payload = JSON.parse(pendiente.payload)
  assert.equal(payload.mesa, 1)
  assert.equal(payload.cubiertos, 4)
  const conNota = payload.lineas.find((l) => l.anotacion)
  assert.equal(conNota.anotacion, 'sin hielo; muy fría')
  assert.equal(conNota.comensal, 1)
  assert.equal(conNota.impresaCocina, true)

  const mapa = pedir('GET', '/api/restaurante/mapa', undefined, { empresa: '1' }).data
  assert.equal(mapa.mesas.find((m) => m.mesa === 1).ocupada, false)
})

test('cobrar la cuenta adoptada anula la original del servidor al enviar', () => {
  const adoptada = pedir('GET', '/api/ventas/albaranes/1/A/77').data
  const cerrada = pedir('POST', `/api/ventas/albaranes/1/L/${adoptada.albaran}/finalizar`, { tipo: 'T', fpago1: 'EU' })
  assert.equal(cerrada.status, 200, JSON.stringify(cerrada.data))
  const payload = JSON.parse(db.fila("SELECT payload FROM ventas_pendientes WHERE numero_offline = ?", [cerrada.data.numeroOffline]).payload)
  assert.deepEqual(payload.anularServidor, { empresa: '1', tipo: 'A', albaran: 77 })
  assert.equal(payload.mesa, 2)
  assert.equal(payload.cubiertos, 2)
  assert.equal(pedir('GET', '/api/restaurante/mapa', undefined, { empresa: '1' }).data.mesas.find((m) => m.mesa === 2).ocupada, false)
  // Con la conexión de vuelta, el plano del servidor aún la ve abierta: el equipo avisa de que ya está cobrada.
  assert.deepEqual(pedir('GET', '/api/restaurante/mapa-local', undefined, { empresa: '1' }).data.cerradas, [{ tipo: 'A', albaran: 77 }])
})

test('las cuentas locales sin cobrar se ofrecen para superponerlas al plano del servidor', () => {
  const { venta } = abrirMesa(4, 3)
  const r = pedir('GET', '/api/restaurante/mapa-local', undefined, { empresa: '1' })
  assert.equal(r.status, 200)
  assert.equal(r.data.items.length, 1)
  assert.equal(r.data.items[0].mesa, 4)
  assert.equal(r.data.items[0].albaran, venta.albaran)
  assert.equal(r.data.items[0].comensales, 3)
})

test('el último plano visto con conexión sustituye al de la foto', () => {
  const visto = {
    salas: [{ sala: 1, nombre: 'Sala', orden: 1, ancho: 100, alto: 100, tarifa: 1 }],
    mesas: MESAS.map((m) => ({ ...m, ocupada: m.mesa === 3, cuenta: m.mesa === 3 ? { mesa: 3, tipo: 'A', albaran: 90, puesto: '01', fecha: null, comensales: 2, cliente: '', razonSocial: '', importe: 0, lineas: 1, enUso: { puesto: '02', usuario: 'x' } } : null })),
    adornos: [],
    skin: 'loxarel',
  }
  assert.equal(router.guardarCache({ method: 'get', url: '/api/restaurante/mapa', params: { empresa: '1', sesion: 'abc' }, data: visto }), true)
  // Sin cambios no se vuelve a guardar.
  assert.equal(router.guardarCache({ method: 'get', url: '/api/restaurante/mapa', params: { empresa: '1', sesion: 'otro' }, data: visto }), false)
  const mapa = pedir('GET', '/api/restaurante/mapa', undefined, { empresa: '1' }).data
  const m3 = mapa.mesas.find((m) => m.mesa === 3)
  assert.equal(m3.ocupada, true)
  assert.equal(m3.cuenta.enUso, null)
  // La cuenta local de la mesa 4 sigue superpuesta.
  assert.equal(mapa.mesas.find((m) => m.mesa === 4).cuenta.tipo, 'L')
})

test('solo se guardan las cuentas de mesa abiertas vistas con conexión', () => {
  const detalle = { ...CUENTA_77, albaran: 88, mesa: 3 }
  assert.equal(router.guardarCache({ method: 'get', url: '/api/ventas/albaranes/1/A/88', data: detalle }), true)
  assert.equal(pedir('GET', '/api/ventas/albaranes/1/A/88').data.mesa, 3)
  assert.equal(router.guardarCache({ method: 'get', url: '/api/ventas/albaranes/1/A/89', data: { ...detalle, albaran: 89, mesa: null } }), false)
  assert.equal(pedir('GET', '/api/ventas/albaranes/1/A/89').status, 503)
})
