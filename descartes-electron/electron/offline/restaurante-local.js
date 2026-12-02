/**
 * Restaurante sin conexión: plano de mesas, cuentas abiertas, comandas a cocina
 * e impresión local de las comandas.
 *
 * La cuenta de una mesa es un ticket local (tipo L, ver ventas-local.js) con la
 * mesa y los comensales anotados. Al cobrarla sigue el mismo camino que cualquier
 * venta sin conexión: cola de envío firmada y alta en el servidor, con la mesa.
 *
 * Los datos del plano, las cocinas y qué cocina prepara cada artículo vienen en el
 * bloque «restaurante» de la foto. Las comandas se formatean aquí igual que en el
 * servidor (RestauranteService::textoComanda) y se guardan en una cola local que
 * la UI de Electron imprime como las demás.
 */
const crypto = require('crypto')
const db = require('./db')
const ventas = require('./ventas-local')
const { leerJson } = require('./calculo')

const { ErrorLocal } = ventas

const ANCHO_COMANDA = 45
const MAX_INTENTOS = 3
const DIAS_CONSERVAR_IMPRESAS = 3

let memoTexto = null
let memoDatos = null

function datos() {
  const texto = db.meta('restaurante')
  if (!texto) return null
  if (texto !== memoTexto) {
    memoTexto = texto
    memoDatos = leerJson(texto)
  }
  return memoDatos && typeof memoDatos === 'object' ? memoDatos : null
}

function exigir() {
  const d = datos()
  if (!d || !d.mapa) {
    throw new ErrorLocal(
      409,
      'Este puesto no tiene guardados los datos del restaurante. Abra el TPV con conexión al menos una vez.'
    )
  }
  return d
}

function r2(n) {
  return Math.round((Number(n) + Number.EPSILON) * 100) / 100
}

function esMensaje(l) {
  return String(l.articulo ?? '').trim().toUpperCase() === 'NO'
}

function copiar(x) {
  return JSON.parse(JSON.stringify(x))
}

/* ------------------------------ Mapa ------------------------------ */

/** Último plano visto con conexión (más reciente que la foto) o, si no, el de la foto. */
function mapaBase(empresa) {
  const d = exigir()
  const visto = leerJson(db.meta('restaurante:mapaVisto') || 'null')
  const foto = db.meta('ultimaFoto') || ''
  if (visto?.datos && String(visto.empresa) === String(empresa) && String(visto.guardado) > foto) {
    return { mapa: visto.datos, actualizado: visto.guardado }
  }
  return { mapa: d.mapa, actualizado: foto }
}

function cuentaDeBorrador(b) {
  const v = ventas.detalle(b)
  return {
    mesa: Number(b.mesa),
    tipo: 'L',
    albaran: b.id,
    puesto: b.puesto || '',
    fecha: b.abierta || b.fecha || null,
    comensales: Number(b.cubiertos) || 0,
    cliente: b.cliente || '',
    razonSocial: b.razonSocial || '',
    importe: r2(v.importe),
    lineas: (b.lineas || []).filter((l) => l.articulo && !esMensaje(l)).length,
    enUso: null,
    // Cuenta del servidor que esta sustituye (se adoptó sin conexión).
    sustituye: b.anularServidor ? { tipo: b.anularServidor.tipo, albaran: b.anularServidor.albaran } : null,
  }
}

/**
 * Cuentas abiertas sin conexión que aún no se han cobrado (`items`) y cuentas del servidor que ya
 * se han cobrado o anulado aquí pero el servidor aún no sabe (`cerradas`).
 */
function cuentasLocales(empresa) {
  return {
    items: ventas.borradoresDeMesa(empresa).map(cuentaDeBorrador),
    cerradas: ventas.cerradasServidor(empresa).map((c) => ({ tipo: c.tipo, albaran: c.albaran })),
  }
}

function estaCerrada(cerradas, cuenta) {
  return cerradas.some((c) => c.tipo === cuenta.tipo && Number(c.albaran) === Number(cuenta.albaran))
}

function mapa(empresa) {
  const e = String(empresa || '').trim()
  const { mapa: base, actualizado } = mapaBase(e)
  const resultado = copiar(base)
  const { items, cerradas } = cuentasLocales(e)
  const locales = new Map(items.map((c) => [c.mesa, c]))
  for (const m of resultado.mesas || []) {
    if (m.cuenta) m.cuenta.enUso = null
    if (m.cuenta && estaCerrada(cerradas, m.cuenta)) {
      m.cuenta = null
      m.ocupada = false
    }
    const local = locales.get(m.mesa)
    if (!local) continue
    const delServidor = m.cuenta
    const sustituida =
      delServidor && local.sustituye && Number(local.sustituye.albaran) === Number(delServidor.albaran)
    m.cuenta = {
      ...local,
      ...(delServidor && !sustituida ? { conflicto: { tipo: delServidor.tipo, albaran: delServidor.albaran } } : {}),
    }
    m.ocupada = true
  }
  return { ...resultado, offline: true, actualizado }
}

function mesaDelMapa(empresa, numero) {
  return (mapaBase(empresa).mapa.mesas || []).find((m) => Number(m.mesa) === Number(numero)) || null
}

/* ------------------------ Datos de cocina ------------------------- */

function cocinas() {
  return { items: exigir().cocinas || [] }
}

function mensajes(tipo) {
  const t = String(tipo || '').trim()
  let items = (exigir().mensajes || []).slice()
  if (t) items = items.filter((m) => m.tipo === t)
  items.sort(
    t === 'apartado' ? (a, b) => a.id - b.id : (a, b) => String(a.texto).localeCompare(String(b.texto), 'es')
  )
  return { items }
}

function impresorasCocinaPuesto(puesto) {
  const d = exigir()
  const p = String(puesto || '').trim()
  return {
    items: (d.cocinas || []).map((c) => {
      const fila = (d.destinos || []).find((x) => String(x.puesto).trim() === p && Number(x.cocina) === Number(c.codigo))
      return {
        cocina: c.codigo,
        descripcion: c.descripcion,
        impresora: fila?.impresora || '',
        impresora2: fila?.impresora2 || '',
      }
    }),
  }
}

function cocinasDeArticulo(d, codigo) {
  const fila = d.articulosCocina?.[String(codigo ?? '').trim()]
  if (!fila) return []
  return [...new Set([Number(fila[0]), Number(fila[1])].filter((c) => c > 0))]
}

function nombreCocina(d, codigo) {
  const c = (d.cocinas || []).find((x) => Number(x.codigo) === Number(codigo))
  return String(c?.descripcion || '').trim() || `Cocina ${codigo}`
}

/** Un móvil sale por el puesto físico indicado en su ficha (Puestos.PuestoImpresion). */
function puestoDeImpresion(d, puesto) {
  const p = String(puesto || '').trim()
  const destino = String(d.puestosImpresion?.[p] || '').trim()
  return destino ? destino.slice(0, 2) : p
}

function destinosImpresion(d, cocina, puestoOrigen) {
  const destinos = []
  const vistos = new Set()
  const anadir = (puesto, impresora) => {
    const imp = String(impresora || '').trim()
    const clave = `${puesto}|${imp.toLowerCase()}`
    if (!imp || vistos.has(clave)) return
    vistos.add(clave)
    destinos.push({ puesto: String(puesto).trim(), impresora: imp })
  }
  for (const r of (d.destinos || []).filter((x) => Number(x.cocina) === Number(cocina))) {
    anadir(r.puesto, r.impresora)
    anadir(r.puesto, r.impresora2)
  }
  if (destinos.length === 0) {
    const c = (d.cocinas || []).find((x) => Number(x.codigo) === Number(cocina))
    if (c) {
      const puesto = puestoDeImpresion(d, puestoOrigen)
      anadir(puesto, c.impresora)
      anadir(puesto, c.impresora2)
    }
  }
  return destinos
}

/* ------------------------ Texto de comanda ------------------------ */

function centrar(t, ancho) {
  const s = String(t).slice(0, ancho)
  return ' '.repeat(Math.max(0, Math.floor((ancho - s.length) / 2))) + s
}

function rellenarAsteriscos(t, ancho, relleno = '*') {
  const s = ` ${String(t).trim()} `
  const falta = Math.max(0, ancho - s.length)
  const izq = Math.floor(falta / 2)
  return relleno.repeat(izq) + s + relleno.repeat(falta - izq)
}

function envolver(t, ancho) {
  const palabras = String(t).trim().split(/\s+/).filter(Boolean)
  const lineas = []
  let actual = ''
  for (let p of palabras) {
    while (p.length > ancho) {
      if (actual !== '') {
        lineas.push(actual)
        actual = ''
      }
      lineas.push(p.slice(0, ancho))
      p = p.slice(ancho)
    }
    if (actual === '') actual = p
    else if (`${actual} ${p}`.length <= ancho) actual += ` ${p}`
    else {
      lineas.push(actual)
      actual = p
    }
  }
  if (actual !== '') lineas.push(actual)
  return lineas.length ? lineas : ['']
}

function cantidadTexto(c) {
  return String(Number(Number(c).toFixed(3))).replace('.', ',')
}

function fechaHoraComanda() {
  const d = new Date()
  const p = (n) => String(n).padStart(2, '0')
  return `${p(d.getDate())}/${p(d.getMonth() + 1)}/${d.getFullYear()} ${p(d.getHours())}:${p(d.getMinutes())}`
}

/** Mismo formato que el servidor: marcas @@DOBLE@@ y @@GRANDE@@ que interpreta Electron. */
function textoComanda(titulo, cocina, mesa, albaran, puesto, lineas, mensaje) {
  const ancho = ANCHO_COMANDA
  const out = []
  const anulacion = titulo === 'ANULACION'
  const sep = '-'.repeat(ancho)
  out.push('@@DOBLE@@' + (anulacion ? rellenarAsteriscos(titulo, ancho) : centrar(titulo, ancho)))
  out.push('@@DOBLE@@' + centrar(String(cocina).toUpperCase(), ancho))
  out.push('@@GRANDE@@' + sep)
  out.push('@@DOBLE@@Mesa ' + (mesa > 0 ? mesa : '-'))
  out.push(`@@GRANDE@@Cuenta ${albaran}   ${fechaHoraComanda()}`)
  out.push('@@GRANDE@@Puesto ' + String(puesto).trim())
  out.push('@@GRANDE@@' + sep)
  for (const l of lineas) {
    if (esMensaje(l)) {
      const t = String(l.descripcion ?? '').trim().toUpperCase().slice(0, ancho - 6)
      out.push('@@DOBLE@@' + rellenarAsteriscos(t, ancho, '='))
      continue
    }
    const comensal = Number(l.comensal) > 0 ? Number(l.comensal) : null
    const texto = (comensal !== null ? `C${comensal} ` : '') + `${cantidadTexto(l.cantidad)} x ${l.descripcion}`
    if (anulacion) {
      for (const t of envolver(texto, ancho - 8)) out.push(`@@DOBLE@@*** ${t} ***`)
    } else {
      for (const t of envolver(texto, ancho)) out.push('@@DOBLE@@' + t)
    }
    const notas = String(l.anotacion ?? '')
      .trim()
      .split(/\s*;\s*/)
      .filter(Boolean)
    for (const nota of notas) {
      for (const t of envolver('>> ' + nota.toUpperCase(), Math.max(10, ancho - 3))) out.push('@@GRANDE@@   ' + t)
    }
    out.push('')
  }
  if (mensaje) {
    out.push('@@GRANDE@@' + sep)
    for (const t of envolver(mensaje, ancho)) out.push('@@DOBLE@@' + t)
  }
  out.push('@@GRANDE@@' + sep)
  out.push('')
  return out.join('\n') + '\n'
}

/* ------------------------ Cola de impresión ----------------------- */

function puestoLocal() {
  return String(db.meta('fotoPuesto') || '').trim()
}

function siguienteComanda() {
  const n = (Number(db.meta('contadorComandaLocal')) || 0) + 1
  db.meta('contadorComandaLocal', String(n))
  return n
}

/**
 * Pone en la cola local las impresiones de una comanda. Solo se imprime aquí lo que sale por
 * este puesto: las impresoras de otro puesto no se pueden alcanzar sin el servidor.
 * @returns {{ impresiones: number, sinImpresora: string[] }}
 */
function encolar(d, empresa, cocina, puestoOrigen, tipo, comandaId, texto) {
  const destinos = destinosImpresion(d, cocina, puestoOrigen)
  const mio = puestoLocal()
  let impresiones = 0
  let alcanzable = 0
  for (const dest of destinos) {
    if (dest.puesto !== mio) continue
    alcanzable += 1
    db.ejecutar(
      `INSERT INTO rest_cola_impresion (empresa, puesto, impresora, tipo, comanda, texto, estado, intentos, creado)
       VALUES (?, ?, ?, ?, ?, ?, 'pendiente', 0, ?)`,
      [empresa, dest.puesto, dest.impresora.slice(0, 100), tipo, comandaId, texto, new Date().toISOString()]
    )
    impresiones += 1
  }
  return { impresiones, sinImpresora: alcanzable === 0 ? [nombreCocina(d, cocina)] : [] }
}

function colaPendiente(empresa, puesto) {
  const filas = db.filas(
    `SELECT id, tipo, impresora, texto FROM rest_cola_impresion
     WHERE empresa = ? AND puesto = ? AND estado = 'pendiente' ORDER BY id LIMIT 20`,
    [String(empresa).trim(), String(puesto).trim()]
  )
  return { items: filas.map((f) => ({ id: Number(f.id), tipo: f.tipo, impresora: f.impresora, texto: f.texto })) }
}

function resultadoCola(empresa, id, ok, mensaje) {
  const fila = db.fila('SELECT intentos FROM rest_cola_impresion WHERE id = ? AND empresa = ?', [Number(id), String(empresa).trim()])
  if (!fila) throw new ErrorLocal(404, 'Trabajo de impresión no encontrado', 'NO_ENCONTRADO')
  if (ok) {
    db.ejecutar(
      "UPDATE rest_cola_impresion SET estado = 'impreso', intentos = intentos + 1, error = NULL, impreso = ? WHERE id = ?",
      [new Date().toISOString(), Number(id)]
    )
    db.guardar()
    return { id: Number(id), estado: 'impreso' }
  }
  const n = Number(fila.intentos) + 1
  const estado = n >= MAX_INTENTOS ? 'error' : 'pendiente'
  db.ejecutar('UPDATE rest_cola_impresion SET estado = ?, intentos = ?, error = ? WHERE id = ?', [
    estado,
    n,
    String(mensaje || 'Error de impresión').slice(0, 255),
    Number(id),
  ])
  db.guardar()
  return { id: Number(id), estado }
}

function purgarImpresas() {
  const limite = new Date(Date.now() - DIAS_CONSERVAR_IMPRESAS * 86400000).toISOString()
  db.ejecutar("DELETE FROM rest_cola_impresion WHERE estado <> 'pendiente' AND creado < ?", [limite])
}

/* ------------------------- Mesas y cuentas ------------------------ */

function mesaOcupada(empresa, mesa, excepto = null) {
  const local = ventas
    .borradoresDeMesa(empresa)
    .find((b) => Number(b.mesa) === Number(mesa) && (!excepto || Number(b.id) !== Number(excepto)))
  if (local) return true
  const delServidor = mesaDelMapa(empresa, mesa)?.cuenta
  if (!delServidor || estaCerrada(ventas.cerradasServidor(empresa), delServidor)) return false
  // La cuenta del servidor que ya se adoptó en local no cuenta como otra cuenta.
  const adoptada = ventas
    .borradoresDeMesa(empresa)
    .some((b) => b.anularServidor && Number(b.anularServidor.albaran) === Number(delServidor.albaran))
  return !adoptada
}

function asignarMesa(empresa, mesa, body) {
  ventas.comprobarLimites()
  const e = String(empresa).trim()
  const tipo = String(body.tipo || '').trim().toUpperCase()
  const albaran = Number(body.albaran) || 0
  const puesto = String(body.puesto || '').trim()
  const comensales = Number(body.comensales)
  if (tipo !== 'L' || albaran <= 0 || !puesto) {
    throw new ErrorLocal(400, 'Documento o puesto no válido', 'VALIDACION')
  }
  if (!Number.isInteger(comensales) || comensales < 1 || comensales > 99) {
    throw new ErrorLocal(400, 'Comensales debe estar entre 1 y 99', 'VALIDACION')
  }
  if (!mesaDelMapa(e, mesa)) throw new ErrorLocal(404, 'La mesa no existe', 'NO_ENCONTRADO')
  const b = ventas.leerBorrador(e, albaran)
  if (!b) throw new ErrorLocal(409, 'El ticket no existe o ya no está abierto', 'CONFLICTO')
  if (mesaOcupada(e, mesa, albaran)) throw new ErrorLocal(409, 'La mesa ya tiene otra cuenta abierta', 'CONFLICTO')
  if (b.puesto && b.puesto !== puesto) throw new ErrorLocal(409, 'El ticket pertenece a otro puesto', 'CONFLICTO')
  if (Number(b.mesa) > 0 && Number(b.mesa) !== Number(mesa)) {
    throw new ErrorLocal(409, 'El ticket ya está asignado a otra mesa', 'CONFLICTO')
  }
  b.mesa = Number(mesa)
  b.cubiertos = comensales
  b.abierta = ventas.ahoraLocal()
  b.puesto = puesto
  ventas.guardarBorrador(b)
  return { mesa: Number(mesa), tipo: 'L', albaran, comensales }
}

function liberarTicket(empresa, body) {
  const e = String(empresa).trim()
  const tipo = String(body.tipo || '').trim().toUpperCase()
  const albaran = Number(body.albaran) || 0
  let b
  try {
    b = ventas.resolver(e, tipo, albaran, null, { adoptar: true })
  } catch (err) {
    if (err instanceof ErrorLocal && err.status === 503) {
      throw new ErrorLocal(409, 'El ticket no existe o ya no está abierto', 'CONFLICTO')
    }
    throw err
  }
  const productos = (b.lineas || []).filter((l) => l.articulo && !esMensaje(l)).length
  if (productos > 0) throw new ErrorLocal(409, 'Solo se puede liberar una mesa sin productos', 'CONFLICTO')
  ventas.anular(e, 'L', b.id)
  return { ok: true }
}

/* --------------------------- Comandas ----------------------------- */

function lineasConNumero(b) {
  return (b.lineas || []).map((l, i) => ({ ...l, nroLin: i + 1 }))
}

function abrirCuenta(empresa, tipo, albaran) {
  return ventas.resolver(empresa, tipo, albaran, null, { adoptar: true })
}

function vacio() {
  return { comandas: [], impresiones: 0, sinImpresora: [], sinCocina: [] }
}

function enviarComanda(empresa, tipo, albaran, body) {
  const d = exigir()
  const e = String(empresa).trim()
  const b = abrirCuenta(e, tipo, albaran)
  purgarImpresas()
  const soloSiHay = body.soloSiHay === true || body.soloSiHay === 'true'
  const puestoOrigen = String(body.puesto || '').trim() || b.puesto
  const mesa = Number(b.mesa) || 0
  const lineas = lineasConNumero(b).filter(
    (l) => !l.impresaCocina && String(l.articulo ?? '').trim() && (Number(l.cantidad) !== 0 || esMensaje(l))
  )
  if (!lineas.some((l) => !esMensaje(l))) {
    if (soloSiHay) return vacio()
    throw new ErrorLocal(409, 'No hay líneas nuevas para enviar a cocina', 'CONFLICTO')
  }

  const sinCocina = []
  const marcar = new Set()
  // Cada producto va bajo el último mensaje del ticket; un apartado repetido se junta bajo una sola cabecera.
  let claveActual = ''
  const cabeceras = new Map()
  const nroMensajes = new Map()
  const buckets = new Map() // cocina -> Map(clave -> líneas)
  const productosPorCocina = new Map()
  for (const l of lineas) {
    if (esMensaje(l)) {
      claveActual = String(l.descripcion ?? '').trim().toUpperCase()
      if (!cabeceras.has(claveActual)) cabeceras.set(claveActual, l)
      nroMensajes.set(claveActual, [...(nroMensajes.get(claveActual) || []), l.nroLin])
      continue
    }
    const destinos = cocinasDeArticulo(d, l.articulo)
    if (destinos.length === 0) {
      sinCocina.push({ nroLin: l.nroLin, articulo: l.articulo, descripcion: l.descripcion })
      continue
    }
    for (const c of destinos) {
      if (!buckets.has(c)) buckets.set(c, new Map())
      const porClave = buckets.get(c)
      if (!porClave.has(claveActual)) porClave.set(claveActual, [])
      porClave.get(claveActual).push(l)
      productosPorCocina.set(c, (productosPorCocina.get(c) || 0) + 1)
      marcar.add(l.nroLin)
    }
  }

  const porCocina = new Map()
  for (const [c, porClave] of buckets) {
    const grupo = []
    for (const [clave, productos] of porClave) {
      if (clave !== '' && cabeceras.has(clave)) {
        grupo.push(cabeceras.get(clave))
        for (const n of nroMensajes.get(clave)) marcar.add(n)
      }
      grupo.push(...productos)
    }
    porCocina.set(c, grupo)
  }

  if (porCocina.size === 0) {
    if (soloSiHay) return { ...vacio(), sinCocina }
    throw new ErrorLocal(
      400,
      `Ningún artículo tiene cocina asignada: ${sinCocina.map((s) => s.descripcion).join(', ')}`,
      'VALIDACION'
    )
  }

  const comandas = []
  const sinImpresora = []
  let impresiones = 0
  db.transaccion(() => {
    for (const [cocina, grupo] of porCocina) {
      const id = siguienteComanda()
      const nombre = nombreCocina(d, cocina)
      const texto = textoComanda('COMANDA', nombre, mesa, b.id, b.puesto, grupo, '')
      const r = encolar(d, e, cocina, puestoOrigen, 'comanda', id, texto)
      impresiones += r.impresiones
      sinImpresora.push(...r.sinImpresora)
      comandas.push({ id, cocina, cocinaDescripcion: nombre, lineas: productosPorCocina.get(cocina) || grupo.length })
    }
    for (const n of marcar) {
      if (b.lineas[n - 1]) b.lineas[n - 1].impresaCocina = true
    }
    ventas.guardarBorrador(b)
  })
  db.guardar({ inmediato: true })
  return { comandas, impresiones, sinImpresora: [...new Set(sinImpresora)], sinCocina }
}

function anularLineas(empresa, tipo, albaran, body) {
  const d = exigir()
  const e = String(empresa).trim()
  const b = abrirCuenta(e, tipo, albaran)
  const puestoOrigen = String(body.puesto || '').trim() || b.puesto
  const peticiones = Array.isArray(body.lineas) ? body.lineas : [{ nroLin: body.nroLin, cantidad: body.cantidad }]
  const lineas = lineasConNumero(b)
  const mesa = Number(b.mesa) || 0

  const porCocina = new Map()
  const vistas = new Set()
  for (const p of peticiones) {
    const nroLin = Number(p?.nroLin) || 0
    if (vistas.has(nroLin)) continue
    vistas.add(nroLin)
    const l = lineas[nroLin - 1]
    if (!l) throw new ErrorLocal(409, 'La línea ya no está en la cuenta', 'CONFLICTO')
    if (!l.impresaCocina) continue
    const unidades = Math.min(Math.abs(Number(p.cantidad) || 0), Math.abs(Number(l.cantidad) || 0))
    if (unidades <= 0) continue
    for (const c of cocinasDeArticulo(d, l.articulo)) {
      if (!porCocina.has(c)) porCocina.set(c, [])
      porCocina.get(c).push({ l, unidades })
    }
  }
  if (porCocina.size === 0) return vacio()

  const comandas = []
  const sinImpresora = []
  let impresiones = 0
  db.transaccion(() => {
    for (const cocina of [...porCocina.keys()].sort((a, b2) => a - b2)) {
      const items = porCocina.get(cocina)
      const id = siguienteComanda()
      const nombre = nombreCocina(d, cocina)
      const texto = textoComanda(
        'ANULACION',
        nombre,
        mesa,
        b.id,
        b.puesto,
        items.map((it) => ({ cantidad: it.unidades, descripcion: it.l.descripcion, anotacion: '', comensal: it.l.comensal })),
        ''
      )
      const r = encolar(d, e, cocina, puestoOrigen, 'comanda', id, texto)
      impresiones += r.impresiones
      sinImpresora.push(...r.sinImpresora)
      comandas.push({ id, cocina, cocinaDescripcion: nombre, lineas: items.length })
    }
  })
  db.guardar({ inmediato: true })
  return { comandas, impresiones, sinImpresora: [...new Set(sinImpresora)], sinCocina: [] }
}

function enviarMensaje(empresa, tipo, albaran, body) {
  const d = exigir()
  const e = String(empresa).trim()
  const texto = String(body.texto ?? '').trim()
  if (!texto) throw new ErrorLocal(400, 'Mensaje es obligatorio', 'VALIDACION')
  if (texto.length > 200) throw new ErrorLocal(400, 'Mensaje supera 200 caracteres', 'VALIDACION')
  const b = abrirCuenta(e, tipo, albaran)
  const puestoOrigen = String(body.puesto || '').trim() || b.puesto
  const pedidas = (Array.isArray(body.cocinas) ? body.cocinas : [body.cocinas]).map(Number).filter((c) => c > 0)
  const elegidas = [...new Set(pedidas)]
  for (const c of elegidas) {
    if (!(d.cocinas || []).some((x) => Number(x.codigo) === c)) {
      throw new ErrorLocal(400, 'Cocina no válida', 'VALIDACION')
    }
  }
  const destinos = elegidas.length ? elegidas : (d.cocinas || []).map((c) => Number(c.codigo))
  if (destinos.length === 0) throw new ErrorLocal(409, 'No hay cocinas configuradas', 'CONFLICTO')
  const mesa = Number(b.mesa) || 0
  const envios = []
  const sinImpresora = []
  let impresiones = 0
  db.transaccion(() => {
    for (const cocina of destinos) {
      const id = siguienteComanda()
      const nombre = nombreCocina(d, cocina)
      const impreso = textoComanda('MENSAJE', nombre, mesa, b.id, b.puesto, [], texto)
      const r = encolar(d, e, cocina, puestoOrigen, 'mensaje', id, impreso)
      impresiones += r.impresiones
      sinImpresora.push(...r.sinImpresora)
      envios.push({ id, cocina, cocinaDescripcion: nombre })
    }
  })
  db.guardar({ inmediato: true })
  return { envios, impresiones, sinImpresora: [...new Set(sinImpresora)] }
}

/* ----------------------------- Router ----------------------------- */

const ok = (data, status = 200) => ({ status, data })

/**
 * @returns {{ status: number, data: any } | null} null si la ruta no es de restaurante local.
 */
function manejar(method, path, query, body) {
  if (!path.startsWith('/api/restaurante/')) return null
  const m = String(method).toUpperCase()
  const empresa = String(query.empresa ?? body.empresa ?? '').trim()

  if (m === 'GET' && path === '/api/restaurante/mapa') return ok(mapa(empresa))
  if (m === 'GET' && path === '/api/restaurante/mapa-local') return ok(cuentasLocales(empresa))
  if (m === 'GET' && path === '/api/restaurante/cocinas') return ok(cocinas())
  if (m === 'GET' && path === '/api/restaurante/mensajes') return ok(mensajes(query.tipo))

  let r = path.match(/^\/api\/restaurante\/puestos\/([^/]+)\/impresoras-cocina$/)
  if (r && m === 'GET') return ok(impresorasCocinaPuesto(r[1]))

  r = path.match(/^\/api\/restaurante\/mesas\/([^/]+)\/(\d+)\/ticket$/)
  if (r && m === 'POST') return ok(asignarMesa(r[1], r[2], body))
  r = path.match(/^\/api\/restaurante\/mesas\/([^/]+)\/liberar-ticket$/)
  if (r && m === 'POST') return ok(liberarTicket(r[1], body))

  r = path.match(/^\/api\/restaurante\/cuentas\/([^/]+)\/([^/]+)\/(\d+)\/([a-z-]+)$/)
  if (r) {
    const [, e, tipo, albaran, accion] = r
    if (accion === 'bloqueo' && (m === 'POST' || m === 'DELETE')) return ok({ ok: true })
    if (accion === 'comanda' && m === 'POST') return ok(enviarComanda(e, tipo, albaran, body))
    if ((accion === 'anular-linea' || accion === 'anular-lineas') && m === 'POST') {
      return ok(anularLineas(e, tipo, albaran, body))
    }
    if (accion === 'mensaje' && m === 'POST') return ok(enviarMensaje(e, tipo, albaran, body))
  }

  r = path.match(/^\/api\/restaurante\/cola-impresion(?:-local)?\/([^/]+)\/([^/]+)$/)
  if (r && m === 'GET') return ok(colaPendiente(r[1], r[2]))
  r = path.match(/^\/api\/restaurante\/cola-impresion(?:-local)?\/([^/]+)\/(\d+)\/resultado$/)
  if (r && m === 'POST') return ok(resultadoCola(r[1], r[2], body.ok === true, body.error))

  return null
}

/** Guarda el plano visto con conexión para enseñarlo sin ella (como mucho una vez por minuto si no cambia). */
function recordarMapa(empresa, datosMapa) {
  if (!datosMapa || !Array.isArray(datosMapa.mesas)) return false
  // Quién usa una cuenta cambia a cada momento y no sirve sin conexión.
  datosMapa = {
    ...datosMapa,
    mesas: datosMapa.mesas.map((m) => (m.cuenta ? { ...m, cuenta: { ...m.cuenta, enUso: null } } : m)),
  }
  const texto = JSON.stringify({ empresa: String(empresa), datos: datosMapa })
  const huella = crypto.createHash('sha1').update(texto).digest('hex')
  if (db.meta('restaurante:mapaVistoHuella') === huella) return false
  db.meta('restaurante:mapaVistoHuella', huella)
  db.meta('restaurante:mapaVisto', JSON.stringify({ empresa: String(empresa), guardado: new Date().toISOString(), datos: datosMapa }))
  db.guardar()
  return true
}

module.exports = { manejar, recordarMapa, purgarImpresas, textoComanda, cuentasLocales }
