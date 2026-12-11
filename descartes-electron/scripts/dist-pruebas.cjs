// Genera un instalador de Electron que arranca contra el entorno de PRUEBAS en Hostinger.
// No modifica config.json de forma permanente: lo cambia durante la compilacion y lo restaura.
//
// Uso: npm run dist:pruebas
// Salida: dist-install/Descartes-2.0-Pruebas-Setup-<version>.exe
const fs = require('node:fs')
const path = require('node:path')
const { spawnSync } = require('node:child_process')

const raiz = path.join(__dirname, '..')
const configPath = path.join(raiz, 'config.json')
const URL_PRUEBAS = process.env.DESCARTES_APP_URL || 'https://pruebas.gestion.topay-comunicacion.es/'

const original = fs.readFileSync(configPath, 'utf8')
const cfg = JSON.parse(original)
cfg.appUrl = URL_PRUEBAS
cfg.apiHint = 'Instalador de PRUEBAS: carga la gestion de pruebas en Hostinger.'

function ejecutar(comando, args) {
  const r = spawnSync(comando, args, { cwd: raiz, stdio: 'inherit', shell: true })
  if (r.status !== 0) {
    throw new Error(`Fallo: ${comando} ${args.join(' ')} (codigo ${r.status})`)
  }
}

try {
  fs.writeFileSync(configPath, JSON.stringify(cfg, null, 2) + '\n', 'utf8')
  console.log(`[dist-pruebas] appUrl = ${URL_PRUEBAS}`)
  ejecutar('node', ['scripts/generate-icon.js'])
  ejecutar('npx', [
    'electron-builder',
    '--win',
    'nsis',
    '--config.nsis.artifactName=Descartes-2.0-Pruebas-Setup-${version}.${ext}',
    '--config.nsis.shortcutName="Descartes 2.0 Pruebas"',
  ])
} finally {
  fs.writeFileSync(configPath, original, 'utf8')
  console.log('[dist-pruebas] config.json restaurado')
}
