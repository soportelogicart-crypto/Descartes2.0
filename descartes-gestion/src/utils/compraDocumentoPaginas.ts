import * as pdfjsLib from 'pdfjs-dist/legacy/build/pdf.mjs'
import pdfWorkerUrl from 'pdfjs-dist/legacy/build/pdf.worker.min.mjs?url'
import { asegurarPdfjsPolyfills } from '@/utils/pdfjsPolyfills'

asegurarPdfjsPolyfills()
pdfjsLib.GlobalWorkerOptions.workerSrc = pdfWorkerUrl

const MAX_LADO = 2000
const MAX_PAGINAS = 10

export type CompraPaginaJpeg = {
  id: string
  nombre: string
  dataUrl: string
}

async function imagenAJpeg(file: File): Promise<string> {
  const url = URL.createObjectURL(file)
  try {
    const img = await new Promise<HTMLImageElement>((resolve, reject) => {
      const el = new Image()
      el.onload = () => resolve(el)
      el.onerror = () => reject(new Error(`No se pudo leer la imagen ${file.name}`))
      el.src = url
    })
    const escala = Math.min(1, MAX_LADO / Math.max(img.width, img.height, 1))
    const w = Math.max(1, Math.round(img.width * escala))
    const h = Math.max(1, Math.round(img.height * escala))
    const canvas = document.createElement('canvas')
    canvas.width = w
    canvas.height = h
    const ctx = canvas.getContext('2d')
    if (!ctx) throw new Error('No se pudo preparar el lienzo de imagen')
    ctx.drawImage(img, 0, 0, w, h)
    return canvas.toDataURL('image/jpeg', 0.88)
  } finally {
    URL.revokeObjectURL(url)
  }
}

async function pdfAPaginasJpeg(file: File): Promise<CompraPaginaJpeg[]> {
  asegurarPdfjsPolyfills()
  const buffer = await file.arrayBuffer()
  const pdf = await pdfjsLib.getDocument({ data: buffer }).promise
  const out: CompraPaginaJpeg[] = []
  const total = Math.min(pdf.numPages, MAX_PAGINAS)
  for (let num = 1; num <= total; num++) {
    const page = await pdf.getPage(num)
    const base = page.getViewport({ scale: 1 })
    const escala = Math.min(2.2, MAX_LADO / Math.max(base.width, base.height, 1))
    const viewport = page.getViewport({ scale: escala })
    const canvas = document.createElement('canvas')
    canvas.width = Math.round(viewport.width)
    canvas.height = Math.round(viewport.height)
    const ctx = canvas.getContext('2d')
    if (!ctx) continue
    await page.render({ canvasContext: ctx, viewport, canvas }).promise
    out.push({
      id: `${file.name}-${num}-${Date.now()}-${Math.random()}`,
      nombre: `${file.name} (pág. ${num})`,
      dataUrl: canvas.toDataURL('image/jpeg', 0.88),
    })
  }
  return out
}

/** Convierte PDF o imagen a páginas JPEG (data URL) para OCR. */
export async function archivoAPaginasJpeg(file: File): Promise<CompraPaginaJpeg[]> {
  const name = file.name.toLowerCase()
  try {
    if (file.type === 'application/pdf' || name.endsWith('.pdf')) {
      return await pdfAPaginasJpeg(file)
    }
    if (file.type.startsWith('image/') || /\.(png|jpe?g|gif|webp|bmp)$/i.test(name)) {
      const dataUrl = await imagenAJpeg(file)
      return [
        {
          id: `${file.name}-${Date.now()}`,
          nombre: file.name,
          dataUrl,
        },
      ]
    }
  } catch (e: unknown) {
    const msg = e instanceof Error ? e.message : String(e)
    if (/toHex|Promise\.try|withResolvers/i.test(msg)) {
      throw new Error(
        'No se pudo convertir el PDF a imagen en este navegador. Guarde las páginas como JPG/PNG y arrástrelas, o use un PDF con texto seleccionable / CSV.'
      )
    }
    throw e instanceof Error ? e : new Error(msg)
  }
  throw new Error('Solo PDF o imagen para OCR')
}
