const test = require('node:test')
const assert = require('node:assert/strict')
const fs = require('fs')
const os = require('os')
const path = require('path')
const { nombreFoto, calcularTamano, copiarFoto } = require('../electron/fotos-articulos')

function carpetaTemporal() {
  return fs.mkdtempSync(path.join(os.tmpdir(), 'descartes-fotos-'))
}

test('el nombre de la foto es el código, sin caracteres no válidos en Windows', () => {
  assert.equal(nombreFoto('LX003'), 'LX003')
  assert.equal(nombreFoto('  12345  '), '12345')
  assert.equal(nombreFoto('A/B:C*D'), 'A_B_C_D')
  assert.equal(nombreFoto('ABC.'), 'ABC')
  assert.equal(nombreFoto(''), '')
  assert.equal(nombreFoto(null), '')
})

test('copia la foto a la carpeta con el código como nombre y conserva la extensión', () => {
  const origenDir = carpetaTemporal()
  const fotos = carpetaTemporal()
  const origen = path.join(origenDir, 'IMG_0042.JPG')
  fs.writeFileSync(origen, 'jpg-bytes')

  const r = copiarFoto({ origen, carpeta: fotos, codigo: '12345' })

  assert.equal(r.ok, true)
  assert.equal(r.ruta, path.join(fotos, '12345.jpg'))
  assert.equal(fs.readFileSync(r.ruta, 'utf8'), 'jpg-bytes')
  assert.equal(fs.existsSync(origen), true, 'el original no se mueve')
})

test('al cambiar la foto se sustituye la anterior, también la de otra extensión', () => {
  const origenDir = carpetaTemporal()
  const fotos = carpetaTemporal()
  fs.writeFileSync(path.join(fotos, '12345.png'), 'vieja')
  const origen = path.join(origenDir, 'nueva.jpg')
  fs.writeFileSync(origen, 'nueva')

  const r = copiarFoto({ origen, carpeta: fotos, codigo: '12345' })

  assert.equal(r.ok, true)
  assert.equal(fs.existsSync(path.join(fotos, '12345.png')), false)
  assert.equal(fs.readFileSync(path.join(fotos, '12345.jpg'), 'utf8'), 'nueva')
})

test('no toca fotos de otros artículos', () => {
  const origenDir = carpetaTemporal()
  const fotos = carpetaTemporal()
  fs.writeFileSync(path.join(fotos, '999.png'), 'otro')
  const origen = path.join(origenDir, 'a.jpg')
  fs.writeFileSync(origen, 'x')

  assert.equal(copiarFoto({ origen, carpeta: fotos, codigo: '12345' }).ok, true)
  assert.equal(fs.readFileSync(path.join(fotos, '999.png'), 'utf8'), 'otro')
})

test('rechaza lo que no es una imagen, un código vacío o una carpeta inexistente', () => {
  const origenDir = carpetaTemporal()
  const fotos = carpetaTemporal()
  const texto = path.join(origenDir, 'notas.txt')
  const jpg = path.join(origenDir, 'a.jpg')
  fs.writeFileSync(texto, 'x')
  fs.writeFileSync(jpg, 'x')

  assert.equal(copiarFoto({ origen: texto, carpeta: fotos, codigo: '1' }).ok, false)
  assert.equal(copiarFoto({ origen: jpg, carpeta: fotos, codigo: '  ' }).ok, false)
  assert.equal(copiarFoto({ origen: jpg, carpeta: path.join(fotos, 'no-existe'), codigo: '1' }).ok, false)
  assert.equal(copiarFoto({ origen: jpg, carpeta: '', codigo: '1' }).ok, false)
})

test('las fotos van a la unidad de red W: salvo que se indique otra carpeta de pruebas', () => {
  const { CARPETA_FOTOS } = require('../electron/fotos-articulos')
  assert.equal(CARPETA_FOTOS, process.env.DESCARTES_CARPETA_FOTOS || 'W:\\')
})

test('calcularTamano ajusta dentro de 250x320 sin deformar ni ampliar fotos pequeñas', () => {
  assert.deepEqual(calcularTamano(250, 320), { width: 250, height: 320 })
  assert.deepEqual(calcularTamano(100, 120), { width: 100, height: 120 })
  assert.deepEqual(calcularTamano(500, 640), { width: 250, height: 320 })
  assert.deepEqual(calcularTamano(1000, 500), { width: 250, height: 125 })
  assert.deepEqual(calcularTamano(500, 1000), { width: 160, height: 320 })
})

test('copiarFoto guarda el resultado optimizado en .jpg y borra la foto previa de otra extensión', () => {
  const origenDir = carpetaTemporal()
  const fotos = carpetaTemporal()
  fs.writeFileSync(path.join(fotos, '12345.png'), 'vieja-png')
  const origen = path.join(origenDir, 'grande.png')
  fs.writeFileSync(origen, 'original-pesado')

  const r = copiarFoto({
    origen,
    carpeta: fotos,
    codigo: '12345',
    optimizar: () => ({ buffer: Buffer.from('jpg-reducido'), ext: '.jpg' }),
  })

  assert.equal(r.ok, true)
  assert.equal(r.ruta, path.join(fotos, '12345.jpg'))
  assert.equal(fs.readFileSync(r.ruta, 'utf8'), 'jpg-reducido')
  assert.equal(fs.existsSync(path.join(fotos, '12345.png')), false)
})

test('rechaza una ruta final de más de 100 caracteres (Articulos.Imagen es varchar(100))', () => {
  const origenDir = carpetaTemporal()
  const jpg = path.join(origenDir, 'a.jpg')
  fs.writeFileSync(jpg, 'x')
  const larga = path.join(carpetaTemporal(), 'x'.repeat(90))
  fs.mkdirSync(larga)

  const r = copiarFoto({ origen: jpg, carpeta: larga, codigo: '12345' })

  assert.equal(r.ok, false)
  assert.match(r.message, /100/)
})

test('elegir la foto que ya está en la carpeta de fotos no falla', () => {
  const fotos = carpetaTemporal()
  const origen = path.join(fotos, '12345.jpg')
  fs.writeFileSync(origen, 'misma')

  const r = copiarFoto({ origen, carpeta: fotos, codigo: '12345' })

  assert.equal(r.ok, true)
  assert.equal(fs.readFileSync(origen, 'utf8'), 'misma')
})
