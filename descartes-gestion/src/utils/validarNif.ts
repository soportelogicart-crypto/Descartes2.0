/**
 * Validación de NIF, NIE y CIF españoles (aviso no bloqueante en ficha de cliente).
 * Admite prefijo opcional "ES", espacios y guiones.
 */

const LETRAS_NIF = 'TRWAGMYFPDXBNJZSQVHLCKE'
const LETRAS_CIF_CONTROL = 'JABCDEFGHI'

export interface ResultadoValidacionNif {
  valido: boolean
  tipo?: 'NIF' | 'NIE' | 'CIF' | 'GENERICO'
  aviso?: string
}

/** Valores genéricos de TPV que no deben disparar aviso de formato. */
const GENERICOS = new Set(['CONTADO', 'GENERICO', '00000000T', 'ZZZZZZZZZ'])

export function validarNifNieCif(raw: unknown): ResultadoValidacionNif {
  const original = String(raw ?? '').trim().toUpperCase()
  if (!original) return { valido: true }

  const limpio = original.replace(/^ES(?=[0-9A-Z])/, '').replace(/[\s.-]+/g, '')
  if (GENERICOS.has(limpio)) return { valido: true, tipo: 'GENERICO' }

  // NIF: 8 dígitos + letra
  if (/^\d{8}[A-Z]$/.test(limpio)) {
    const num = Number(limpio.slice(0, 8))
    const esperada = LETRAS_NIF[num % 23]
    if (limpio[8] === esperada) return { valido: true, tipo: 'NIF' }
    return {
      valido: false,
      tipo: 'NIF',
      aviso: `NIF con letra de control incorrecta (se esperaba ${esperada}).`,
    }
  }

  // NIE: X/Y/Z + 7 dígitos + letra
  if (/^[XYZ]\d{7}[A-Z]$/.test(limpio)) {
    const prefijo = limpio[0] === 'X' ? '0' : limpio[0] === 'Y' ? '1' : '2'
    const num = Number(prefijo + limpio.slice(1, 8))
    const esperada = LETRAS_NIF[num % 23]
    if (limpio[8] === esperada) return { valido: true, tipo: 'NIE' }
    return {
      valido: false,
      tipo: 'NIE',
      aviso: `NIE con letra de control incorrecta (se esperaba ${esperada}).`,
    }
  }

  // CIF: letra entidad + 7 dígitos + dígito/letra control
  if (/^[ABCDEFGHJNPQRSUVW]\d{7}[0-9A-J]$/.test(limpio)) {
    const tipo = limpio[0]
    const digitos = limpio.slice(1, 8)
    let sumaPares = 0
    let sumaImpares = 0
    for (let i = 0; i < 7; i++) {
      const d = Number(digitos[i])
      if (i % 2 === 1) {
        sumaPares += d
      } else {
        const doble = d * 2
        sumaImpares += Math.floor(doble / 10) + (doble % 10)
      }
    }
    const unidad = (sumaPares + sumaImpares) % 10
    const controlNum = unidad === 0 ? 0 : 10 - unidad
    const controlLetra = LETRAS_CIF_CONTROL[controlNum]
    const actual = limpio[8]

    const soloLetra = 'KPQRSW'.includes(tipo)
    const soloNumero = 'ABEH'.includes(tipo)
    const ok = soloLetra
      ? actual === controlLetra
      : soloNumero
        ? actual === String(controlNum)
        : actual === String(controlNum) || actual === controlLetra

    if (ok) return { valido: true, tipo: 'CIF' }
    const esperado = soloLetra ? controlLetra : soloNumero ? String(controlNum) : `${controlNum} o ${controlLetra}`
    return {
      valido: false,
      tipo: 'CIF',
      aviso: `CIF con dígito de control incorrecto (se esperaba ${esperado}).`,
    }
  }

  return {
    valido: false,
    aviso: 'El formato de NIF/NIE/CIF no parece válido (puedes guardar igualmente otros cambios).',
  }
}
