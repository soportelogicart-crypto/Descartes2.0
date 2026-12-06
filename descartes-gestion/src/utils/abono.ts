/**
 * Un albarán es un abono cuando nace de otro albarán (devolución) o tiene importe negativo.
 * Es el mismo criterio que usa la API (`VentaConsultaService::enriquecerFacturaAbono`).
 */
export function esAbonoVenta(
  venta: { albaranOrigenAbono?: number | string | null; importe?: number | string | null } | null | undefined
): boolean {
  if (!venta) return false
  return (Number(venta.albaranOrigenAbono) || 0) > 0 || Number(venta.importe) < 0
}
