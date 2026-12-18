/** Polyfills mínimos para pdfjs-dist moderno (Uint8Array.toHex llegó en Chrome ~140). */

export function asegurarPdfjsPolyfills(): void {
  const proto = Uint8Array.prototype as Uint8Array & {
    toHex?: () => string
    toBase64?: () => string
  }

  if (typeof proto.toHex !== 'function') {
    proto.toHex = function toHex(this: Uint8Array): string {
      let hex = ''
      for (let i = 0; i < this.length; i++) {
        hex += this[i]!.toString(16).padStart(2, '0')
      }
      return hex
    }
  }

  if (typeof Promise.withResolvers !== 'function') {
    ;(Promise as unknown as { withResolvers: <T>() => {
      promise: Promise<T>
      resolve: (value: T | PromiseLike<T>) => void
      reject: (reason?: unknown) => void
    } }).withResolvers = function withResolvers<T>() {
      let resolve!: (value: T | PromiseLike<T>) => void
      let reject!: (reason?: unknown) => void
      const promise = new Promise<T>((res, rej) => {
        resolve = res
        reject = rej
      })
      return { promise, resolve, reject }
    }
  }

  if (typeof (Promise as unknown as { try?: unknown }).try !== 'function') {
    ;(Promise as unknown as { try: <T>(fn: () => T | PromiseLike<T>) => Promise<T> }).try = function tryPromise<T>(
      fn: () => T | PromiseLike<T>
    ): Promise<T> {
      return new Promise<T>((resolve) => resolve(fn()))
    }
  }
}
