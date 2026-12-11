using System;
using System.Collections.Generic;
using System.Data.SqlClient;
using System.Globalization;
using System.Linq;

namespace VentasExcel
{
    public class LineaImp
    {
        public int Fila;
        public int NroLin;
        public string Articulo = "";
        public string Descripcion = "";
        public double Cantidad;
        /// <summary>Precio sin IVA.</summary>
        public double Precio;
        public double Dto;
        public double PjeIva;
        /// <summary>Código de impuesto (Impuestos.Codigo) a aplicar, si se conoce (valor por defecto de los pedidos web).</summary>
        public string ImpuestoCodigo = "";
        public double Importe;
        public double PrecioMedio;
    }

    /// <summary>Tramo de IVA de la cabecera (ImporteBase/PjeIva/ImporteIva 1..6 de AlbaranesVentasCab).</summary>
    public class Tramo
    {
        public double Pje;
        public double Base;
        public double Iva;
    }

    public class VentaImp
    {
        public string Id = "";
        public int Fila;
        public DateTime Fecha;
        public string Cliente = "";
        public string Fp1 = "";
        public double Imp1;
        public string Fp2 = "";
        public double Imp2;
        /// <summary>Total con IVA, tal como lo muestra el ticket.</summary>
        public double Importe;
        public List<Tramo> Tramos = new List<Tramo>();
        public List<LineaImp> Lineas = new List<LineaImp>();
        public List<string> Errores = new List<string>();
        public bool Duplicada;
        public string MotivoDuplicada = "";
        public int AlbaranAsignado;
        public int TicketAsignado;
    }

    public class InformeImportacion
    {
        public List<string> ErroresGenerales = new List<string>();
        /// <summary>Observaciones que no impiden importar (p. ej. pedidos ignorados por su estado).</summary>
        public List<string> Avisos = new List<string>();
        public List<VentaImp> Ventas = new List<VentaImp>();
        public bool Aplicado;
        public int Creadas;

        public int Validas { get { return Ventas.Count(v => !v.Duplicada && v.Errores.Count == 0); } }
        public int Duplicadas { get { return Ventas.Count(v => v.Duplicada); } }
        public int ConErrores { get { return Ventas.Count(v => !v.Duplicada && v.Errores.Count > 0); } }
        public bool Correcto { get { return ErroresGenerales.Count == 0 && ConErrores == 0; } }
    }

    /// <summary>
    /// Importa tickets desde el Excel. Simular valida todo sin escribir nada.
    /// Aplicar repite la validación y, si no hay errores, crea todas las ventas nuevas en UNA transacción:
    /// albarán y ticket nuevos (contadores de Empresas), cabecera y líneas, sesión y arqueo del puesto,
    /// y stock. Las ventas ya importadas o ya existentes se saltan. Cualquier error deshace todo.
    /// </summary>
    public static class Importador
    {
        private const double Tol = 0.02;

        /// <summary>Ficheros aceptados: libro .xlsx con las hojas Cabeceras/Lineas o exportación CSV de pedidos de la tienda web.</summary>
        public static bool EsCsv(string ruta)
        {
            return string.Equals(System.IO.Path.GetExtension(ruta ?? ""), ".csv", StringComparison.OrdinalIgnoreCase);
        }

        public static InformeImportacion Simular(Ajustes a, string ruta)
        {
            InformeImportacion inf = EsCsv(ruta) ? LeerCsv(a, ruta) : LeerXlsx(ruta);
            if (inf.ErroresGenerales.Count == 0) ValidarContraBd(a, inf);
            return inf;
        }

        /* ---------- pedidos web (CSV) ---------- */

        /// <summary>Estados de pedido que se importan; el resto (cancelado, fallido, pendiente de pago, reembolsado...) se ignoran.</summary>
        private static readonly string[] EstadosImportables = { "procesando", "completado", "completed", "processing" };

        private static InformeImportacion LeerCsv(Ajustes a, string ruta)
        {
            var inf = new InformeImportacion();
            HojaEntrada h;
            try
            {
                h = Csv.Leer(ruta);
            }
            catch (Exception ex)
            {
                inf.ErroresGenerales.Add("No se puede leer el CSV: " + ex.Message);
                return inf;
            }

            Dictionary<string, int> cols = Columnas(h);
            foreach (string req in new[] { "N\u00BA Pedido", "Fecha del pedido", "Importe total del pedido", "Cantidad (- reembolso)", "Coste de art\u00EDculo" })
            {
                if (!cols.ContainsKey(req)) inf.ErroresGenerales.Add("Falta la columna \u00AB" + req + "\u00BB en el CSV (\u00BFes la exportaci\u00F3n de pedidos?).");
            }

            // Valores por defecto de la configuración
            string articuloDef = (a.ArticuloDefecto ?? "").Trim();
            string formaPago = (a.FormaPagoDefecto ?? "").Trim().ToUpperInvariant();
            string impuestoDef = (a.BaseIvaDefecto ?? "").Trim();
            string tipoIvaTxt = (a.TipoIvaDefecto ?? "").Trim();
            double tipoIva = -1;
            if (tipoIvaTxt != "" && !(Numero(tipoIvaTxt, out tipoIva) && tipoIva >= 0 && tipoIva <= 100))
                inf.ErroresGenerales.Add("El tipo de IVA por defecto \u00AB" + tipoIvaTxt + "\u00BB no es v\u00E1lido (indique un porcentaje, por ejemplo 21).");
            if (formaPago == "")
                inf.ErroresGenerales.Add("Falta la forma de pago por defecto. Ind\u00EDquela en Configuraci\u00F3n.");
            else if (formaPago.Length > 2)
                inf.ErroresGenerales.Add("La forma de pago por defecto \u00AB" + formaPago + "\u00BB tiene m\u00E1s de 2 caracteres.");
            if (inf.ErroresGenerales.Count > 0) return inf;

            var porId = new Dictionary<string, VentaImp>(StringComparer.OrdinalIgnoreCase);
            var ignorados = new List<string>();
            foreach (KeyValuePair<int, string[]> f in h.Filas.Skip(1))
            {
                if (f.Value.All(string.IsNullOrWhiteSpace)) continue;
                string id = Celda(f.Value, cols, "N\u00BA Pedido");
                string estado = Celda(f.Value, cols, "Estado del pedido");
                if (estado != "" && !EstadosImportables.Contains(estado.ToLowerInvariant()))
                {
                    ignorados.Add(id + " (" + estado + ")");
                    continue;
                }

                VentaImp v;
                if (id != "" && porId.TryGetValue(id, out v))
                {
                    // Otra línea del mismo pedido: solo se añade la línea.
                }
                else
                {
                    v = new VentaImp { Fila = f.Key, Id = id, Cliente = a.ClienteRapido, Fp1 = formaPago };
                    if (id == "") v.Errores.Add("Falta el n\u00BA de pedido");
                    else porId[id] = v;

                    DateTime fecha;
                    if (!Fechas.Leer(Celda(f.Value, cols, "Fecha del pedido"), out fecha)) v.Errores.Add("Fecha no v\u00E1lida (use AAAA-MM-DD HH:MM)");
                    else if (fecha.Year < 1753 || fecha.Year > 9999) v.Errores.Add("Fecha fuera de rango (entre 1753 y 9999)");
                    else v.Fecha = fecha;

                    if (!Numero(Celda(f.Value, cols, "Importe total del pedido"), out v.Importe) || v.Importe <= 0)
                        v.Errores.Add("Importe total no v\u00E1lido");
                    v.Imp1 = v.Importe;

                    double reembolso;
                    if (cols.ContainsKey("Importe reembolsado del pedido") &&
                        Numero(Celda(f.Value, cols, "Importe reembolsado del pedido"), out reembolso, 0) && Math.Abs(reembolso) > Tol)
                        v.Errores.Add("El pedido tiene un reembolso de " + reembolso.ToString("0.00", CultureInfo.InvariantCulture) + "; rev\u00EDselo a mano");
                    double envio;
                    if (cols.ContainsKey("Importe de env\u00EDo del pedido") &&
                        Numero(Celda(f.Value, cols, "Importe de env\u00EDo del pedido"), out envio, 0) && envio > Tol)
                        v.Errores.Add("El pedido tiene gastos de env\u00EDo (" + envio.ToString("0.00", CultureInfo.InvariantCulture) + "): no hay l\u00EDnea para ellos");
                    inf.Ventas.Add(v);
                }

                var l = new LineaImp { Fila = f.Key, Articulo = Celda(f.Value, cols, "SKU"), ImpuestoCodigo = impuestoDef, PjeIva = tipoIva };
                if (l.Articulo == "") l.Articulo = articuloDef;
                if (l.Articulo == "")
                    v.Errores.Add("Fila " + f.Key + ": el pedido no tiene SKU y no hay art\u00EDculo por defecto en Configuraci\u00F3n");
                else if (l.Articulo.Length > 18)
                    v.Errores.Add("Fila " + f.Key + ": el c\u00F3digo de art\u00EDculo tiene m\u00E1s de 18 caracteres");
                l.Descripcion = Celda(f.Value, cols, "Nombre del art\u00EDculo");
                l.NroLin = v.Lineas.Count + 1;
                if (!Numero(Celda(f.Value, cols, "Cantidad (- reembolso)"), out l.Cantidad) || l.Cantidad <= 0)
                    v.Errores.Add("Fila " + f.Key + ": cantidad no v\u00E1lida");
                if (!Numero(Celda(f.Value, cols, "Coste de art\u00EDculo"), out l.Precio) || l.Precio < 0)
                    v.Errores.Add("Fila " + f.Key + ": precio no v\u00E1lido");
                v.Lineas.Add(l);
            }

            if (ignorados.Count > 0)
                inf.Avisos.Add("Pedidos ignorados por su estado (solo se importan Procesando y Completado): " + string.Join(", ", ignorados.ToArray()));
            return inf;
        }

        private static InformeImportacion LeerXlsx(string ruta)
        {
            var inf = new InformeImportacion();
            List<HojaEntrada> libro;
            try
            {
                libro = Xlsx.Leer(ruta);
            }
            catch (Exception ex)
            {
                inf.ErroresGenerales.Add("No se puede leer el Excel: " + ex.Message);
                return inf;
            }

            HojaEntrada hc = Hoja(libro, "Cabeceras");
            HojaEntrada hl = Hoja(libro, "Lineas");
            if (hc == null || hl == null)
            {
                inf.ErroresGenerales.Add("El Excel debe tener las hojas «Cabeceras» y «Lineas».");
                return inf;
            }

            Dictionary<string, int> cols = Columnas(hc);
            Dictionary<string, int> colsL = Columnas(hl);
            foreach (string req in new[] { "IdImportacion", "Fecha", "FormaPago1", "ImpFpago1", "Importe" })
            {
                if (!cols.ContainsKey(req)) inf.ErroresGenerales.Add("Falta la columna «" + req + "» en la hoja Cabeceras.");
            }
            foreach (string req in new[] { "IdImportacion", "Articulo", "Cantidad", "Precio" })
            {
                if (!colsL.ContainsKey(req)) inf.ErroresGenerales.Add("Falta la columna «" + req + "» en la hoja Lineas.");
            }
            if (inf.ErroresGenerales.Count > 0) return inf;

            // 1) Cabeceras (la fila 1 son los títulos)
            var porId = new Dictionary<string, VentaImp>(StringComparer.OrdinalIgnoreCase);
            foreach (KeyValuePair<int, string[]> f in hc.Filas.Skip(1))
            {
                if (f.Value.All(string.IsNullOrWhiteSpace)) continue;
                var v = new VentaImp { Fila = f.Key };
                v.Id = Celda(f.Value, cols, "IdImportacion");
                v.Cliente = Celda(f.Value, cols, "Cliente");
                v.Fp1 = Celda(f.Value, cols, "FormaPago1").ToUpperInvariant();
                v.Fp2 = Celda(f.Value, cols, "FormaPago2").ToUpperInvariant();

                if (v.Id == "") v.Errores.Add("Falta IdImportacion");
                else if (porId.ContainsKey(v.Id)) v.Errores.Add("IdImportacion repetido en el Excel");
                else porId[v.Id] = v;

                DateTime fecha;
                if (!Fechas.Leer(Celda(f.Value, cols, "Fecha"), out fecha)) v.Errores.Add("Fecha no válida (use AAAA-MM-DD HH:MM)");
                else if (fecha.Year < 1753 || fecha.Year > 9999) v.Errores.Add("Fecha fuera de rango (entre 1753 y 9999)");
                else v.Fecha = fecha;

                if (!Numero(Celda(f.Value, cols, "Importe"), out v.Importe) || v.Importe <= 0)
                    v.Errores.Add("Importe total no válido");
                if (!Numero(Celda(f.Value, cols, "ImpFpago1"), out v.Imp1) || v.Imp1 < 0)
                    v.Errores.Add("ImpFpago1 no válido");
                if (!Numero(Celda(f.Value, cols, "ImpFpago2"), out v.Imp2, 0) || v.Imp2 < 0)
                    v.Errores.Add("ImpFpago2 no válido");

                if (v.Fp1 == "") v.Errores.Add("Falta FormaPago1");
                if (v.Fp1.Length > 2 || v.Fp2.Length > 2) v.Errores.Add("La forma de pago tiene más de 2 caracteres");
                if (v.Cliente.Length > 9) v.Errores.Add("El cliente tiene más de 9 caracteres");
                if (v.Errores.Count == 0 && Math.Abs(v.Imp1 + v.Imp2 - v.Importe) > Tol)
                    v.Errores.Add("ImpFpago1 + ImpFpago2 (" + (v.Imp1 + v.Imp2).ToString("0.00", CultureInfo.InvariantCulture) +
                                  ") no coincide con el importe total");
                if (v.Fp2 == "" && v.Imp2 > Tol) v.Errores.Add("Hay ImpFpago2 pero falta FormaPago2");

                inf.Ventas.Add(v);
            }

            // 2) Líneas, agrupadas por IdImportacion
            foreach (KeyValuePair<int, string[]> f in hl.Filas.Skip(1))
            {
                if (f.Value.All(string.IsNullOrWhiteSpace)) continue;
                string id = Celda(f.Value, colsL, "IdImportacion");
                VentaImp v;
                if (!porId.TryGetValue(id, out v))
                {
                    inf.ErroresGenerales.Add("Línea de la fila " + f.Key + " sin cabecera (IdImportacion «" + id + "»)");
                    continue;
                }
                var l = new LineaImp { Fila = f.Key, Articulo = Celda(f.Value, colsL, "Articulo") };
                l.Descripcion = Celda(f.Value, colsL, "Descripcion");
                int nro;
                l.NroLin = int.TryParse(Celda(f.Value, colsL, "NroLin"), NumberStyles.Integer, CultureInfo.InvariantCulture, out nro) ? nro : v.Lineas.Count + 1;
                if (!Numero(Celda(f.Value, colsL, "Cantidad"), out l.Cantidad))
                    v.Errores.Add("Fila " + f.Key + ": cantidad no válida");
                if (!Numero(Celda(f.Value, colsL, "Precio"), out l.Precio) || l.Precio < 0)
                    v.Errores.Add("Fila " + f.Key + ": precio no válido");
                if (!Numero(Celda(f.Value, colsL, "PjeDto"), out l.Dto, 0) || l.Dto < 0 || l.Dto > 100)
                    v.Errores.Add("Fila " + f.Key + ": descuento no válido");
                // PjeIva vacío = el del artículo; 0 = exento (como en el legacy).
                double iva;
                l.PjeIva = Numero(Celda(f.Value, colsL, "PjeIva"), out iva, -1) && iva >= 0 ? iva : -1;

                // Cantidad 0 y precio 0: línea de texto de la venta original (p. ej. «BBVA»). No es un producto: se omite.
                if (l.Cantidad == 0 && l.Precio == 0) continue;

                if (l.Articulo == "") v.Errores.Add("Fila " + f.Key + ": falta el artículo");
                else if (l.Articulo.Length > 18) v.Errores.Add("Fila " + f.Key + ": el código de artículo tiene más de 18 caracteres");
                if (l.Cantidad == 0) v.Errores.Add("Fila " + f.Key + ": cantidad 0 con precio");
                v.Lineas.Add(l);
            }

            return inf;
        }

        /// <summary>Comprobaciones contra la base de datos (solo lectura), comunes al Excel y al CSV.</summary>
        private static void ValidarContraBd(Ajustes a, InformeImportacion inf)
        {
            using (SqlConnection cn = a.Abrir())
            {
                if (LeerEmpresa(cn, a.Tienda) == null)
                {
                    inf.ErroresGenerales.Add("La tienda «" + a.Tienda + "» no existe en la base de datos.");
                    return;
                }
                ComprobarSesion(cn, a, inf);
                if (inf.ErroresGenerales.Count > 0) return;

                var formas = LeerFormasPago(cn);
                var impuestos = LeerImpuestos(cn);
                var articulos = new Dictionary<string, Articulo>(StringComparer.OrdinalIgnoreCase);

                foreach (VentaImp v in inf.Ventas)
                {
                    string motivo = MotivoDuplicado(cn, a.Tienda, v.Id);
                    if (motivo != null)
                    {
                        v.Duplicada = true;
                        v.MotivoDuplicada = motivo;
                        continue;
                    }
                    if (v.Errores.Count > 0) continue;

                    if (v.Lineas.Count == 0) v.Errores.Add("La venta no tiene líneas");
                    if (v.Cliente == "") v.Cliente = a.ClienteRapido;
                    if (!string.Equals(v.Cliente, a.ClienteRapido, StringComparison.OrdinalIgnoreCase) && !ExisteCliente(cn, v.Cliente))
                        v.Errores.Add("El cliente «" + v.Cliente + "» no existe");

                    if (!formas.ContainsKey(v.Fp1)) v.Errores.Add("La forma de pago «" + v.Fp1 + "» no existe");
                    if (v.Fp2 != "" && !formas.ContainsKey(v.Fp2)) v.Errores.Add("La forma de pago «" + v.Fp2 + "» no existe");

                    var tramos = new List<Tramo>();
                    foreach (LineaImp l in v.Lineas)
                    {
                        Articulo art;
                        if (!articulos.TryGetValue(l.Articulo, out art))
                        {
                            art = LeerArticulo(cn, l.Articulo);
                            articulos[l.Articulo] = art;
                        }
                        if (art == null)
                        {
                            v.Errores.Add("Fila " + l.Fila + ": el artículo «" + l.Articulo + "» no existe");
                            continue;
                        }
                        if (art.Baja)
                        {
                            v.Errores.Add("Fila " + l.Fila + ": el artículo «" + l.Articulo + "» está dado de baja");
                            continue;
                        }
                        if (l.Descripcion == "") l.Descripcion = art.Descripcion;
                        if (l.Descripcion.Length > 50) l.Descripcion = l.Descripcion.Substring(0, 50);
                        l.Articulo = art.Codigo;
                        l.PrecioMedio = art.PrecioMedio;
                        if (l.ImpuestoCodigo != "")
                        {
                            double pjeCod;
                            if (!impuestos.TryGetValue(l.ImpuestoCodigo, out pjeCod))
                            {
                                v.Errores.Add("Fila " + l.Fila + ": el impuesto «" + l.ImpuestoCodigo + "» (base de IVA por defecto) no existe");
                                continue;
                            }
                            if (l.PjeIva < 0)
                            {
                                l.PjeIva = pjeCod;
                            }
                            else if (Math.Abs(pjeCod - l.PjeIva) > 0.001)
                            {
                                v.Errores.Add("Fila " + l.Fila + ": el impuesto «" + l.ImpuestoCodigo + "» es del " +
                                              pjeCod.ToString("0.##", CultureInfo.InvariantCulture) + " % y el tipo de IVA por defecto es del " +
                                              l.PjeIva.ToString("0.##", CultureInfo.InvariantCulture) + " %");
                                continue;
                            }
                        }
                        if (l.PjeIva < 0)
                        {
                            double pje;
                            l.PjeIva = impuestos.TryGetValue(art.Impuesto, out pje) ? pje : 21;
                        }
                        l.Importe = Math.Round(l.Cantidad * l.Precio * (1 - l.Dto / 100.0), 2);
                        Tramo t = tramos.FirstOrDefault(x => Math.Abs(x.Pje - l.PjeIva) < 0.001);
                        if (t == null)
                        {
                            t = new Tramo { Pje = l.PjeIva };
                            tramos.Add(t);
                        }
                        t.Base += l.Importe;
                    }

                    if (tramos.Count > 6)
                        v.Errores.Add("La venta tiene más de 6 tipos de IVA distintos");
                    foreach (Tramo t in tramos)
                    {
                        t.Base = Math.Round(t.Base, 2);
                        t.Iva = Math.Round(t.Base * t.Pje / 100.0, 2);
                    }
                    v.Tramos = tramos;

                    double total = Math.Round(tramos.Sum(t => t.Base + t.Iva), 2);
                    // Solo se compara el total si las líneas son correctas; si no, el error de la línea es el que importa.
                    if (v.Errores.Count == 0 && Math.Abs(total - v.Importe) > Tol + 0.005)
                        v.Errores.Add("El importe total (" + v.Importe.ToString("0.00", CultureInfo.InvariantCulture) +
                                      ") no cuadra con las líneas (" + total.ToString("0.00", CultureInfo.InvariantCulture) + " con IVA)");
                }
            }
        }

        public static InformeImportacion Aplicar(Ajustes a, string ruta)
        {
            InformeImportacion inf = Simular(a, ruta);
            if (!inf.Correcto || inf.Validas == 0) return inf;

            var pendientes = inf.Ventas.Where(v => !v.Duplicada).ToList();
            using (SqlConnection cn = a.Abrir())
            using (SqlTransaction tx = cn.BeginTransaction())
            {
                try
                {
                    EmpresaDatos empresa = LeerEmpresaBloqueada(cn, tx, a.Tienda);
                    // Si el puesto no tiene caja abierta, se abre una sesión nueva dentro de esta misma transacción.
                    empresa.Sesion = SesionAbiertaPuesto(cn, tx, a) ?? AbrirSesionPuesto(cn, tx, a);
                    foreach (VentaImp v in pendientes)
                    {
                        int albaran = empresa.UltAlbaran + 1;
                        while (ExisteAlbaran(cn, tx, a.Tienda, albaran)) albaran++;
                        empresa.UltAlbaran = albaran;
                        empresa.UltTicket++;
                        v.AlbaranAsignado = albaran;
                        v.TicketAsignado = empresa.UltTicket;

                        Insertar(cn, tx, a, empresa, v);
                        inf.Creadas++;
                    }

                    Sql.Cmd(cn, tx, "UPDATE Empresas SET UltAlbaranVen = @alb, UltTicket = @tick WHERE RTRIM(Codigo) = @e",
                        "@alb", empresa.UltAlbaran, "@tick", empresa.UltTicket, "@e", a.Tienda).ExecuteNonQuery();

                    tx.Commit();
                    inf.Aplicado = true;
                }
                catch (Exception ex)
                {
                    try { tx.Rollback(); } catch { }
                    inf.Creadas = 0;
                    foreach (VentaImp v in pendientes)
                    {
                        v.AlbaranAsignado = 0;
                        v.TicketAsignado = 0;
                    }
                    var sqlEx = ex as SqlException;
                    string donde = sqlEx != null ? " (línea " + sqlEx.LineNumber + " del comando)" : "";
                    inf.ErroresGenerales.Add("No se ha guardado nada. Error de base de datos" + donde + ": " + ex.Message +
                                             "\nSQL: " + Sql.UltimoSql.Replace("\r", " ").Replace("\n", " "));
                }
            }
            return inf;
        }

        /* ---------- inserción (dentro de la transacción) ---------- */

        private static void Insertar(SqlConnection cn, SqlTransaction tx, Ajustes a, EmpresaDatos empresa, VentaImp v)
        {
            string referencia = v.Id.Length > 40 ? v.Id.Substring(0, 40) : v.Id;

            // TrasCtb = 0: la venta queda pendiente de traspaso a contabilidad, que hace el cierre de caja de su sesión.
            Sql.Cmd(cn, tx,
                @"INSERT INTO AlbaranesVentasCab
                    (Empresa, Albaran, Tipo, Puesto, Cliente, Fecha, Vendedor, VendedorApertura,
                     Almacen, Tarifa, FacturaTipo, Factura, FechaCobro,
                     Fpago1, ImpFpago1, Fpago2, ImpFpago2, Importe,
                     Sesion, RebajeStock, Referencia1, Anulado, TrasCtb)
                  VALUES
                    (@e, @alb, 'A', @puesto, @cli, @fecha, @vend, @vend,
                     @almacen, @tarifa, 'T', @ticket, @fecha,
                     @fp1, @imp1, @fp2, @imp2, @importe,
                     @sesion, 1, @ref, 0, 0)",
                "@e", a.Tienda, "@alb", v.AlbaranAsignado, "@puesto", a.Puesto, "@cli", v.Cliente,
                "@fecha", v.Fecha, "@vend", a.Vendedor, "@almacen", empresa.Almacen, "@tarifa", empresa.Tarifa,
                "@ticket", v.TicketAsignado, "@fp1", v.Fp1, "@imp1", v.Imp1, "@fp2", v.Fp2, "@imp2", v.Imp2,
                "@importe", v.Importe, "@sesion", empresa.Sesion, "@ref", referencia
            ).ExecuteNonQuery();

            // Campos de texto como los deja la caja (datos del cliente o en blanco), no NULL: el código legacy no admite NULL en ellos.
            Sql.Cmd(cn, tx,
                @"UPDATE c SET
                    RazonSocial = ISNULL(cl.RazonSocial, ' '), NIF = ISNULL(cl.NIF, ' '),
                    DireccionEnvio = ISNULL(cl.DireccionEnvio, ' '), PoblacionEnvio = ISNULL(cl.PoblacionEnvio, ' '),
                    CodigoPostalEnvio = ISNULL(cl.CodigoPostalEnvio, ' '), ProvinciaEnvio = ISNULL(cl.ProvinciaEnvio, ' '),
                    PaisEnvio = ISNULL(cl.PaisEnvio, ' '), Telefono = ISNULL(cl.Telefono1, ' '),
                    Email = ISNULL(cl.Email, ' '), Portes = ISNULL(cl.Portes, ' '),
                    Representante = ' ', Transporte = ' ', Referencia2 = ' ', Agente = ' ', SuPedido = ' ',
                    Telefono2 = ' ', Fax = ' ', RazonSocial2 = ' ', NifAutorizado = ' ', Plataforma = ' ', NumeroDeSerie = ' ',
                    EmpresaFacturacion = c.Empresa, Mesa = 0
                  FROM AlbaranesVentasCab c
                  LEFT JOIN Clientes cl ON cl.Codigo = c.Cliente
                  WHERE c.Empresa = @e AND c.Tipo = 'A' AND c.Albaran = @alb",
                "@e", a.Tienda, "@alb", v.AlbaranAsignado
            ).ExecuteNonQuery();

            // Tramos de IVA: hasta 6 (PjeIva/ImporteBase/ImporteIva 1..6); los no usados quedan a 0.
            var up = new System.Text.StringBuilder("UPDATE AlbaranesVentasCab SET ");
            var pares = new System.Collections.Generic.List<object> { "@e", a.Tienda, "@alb", v.AlbaranAsignado };
            for (int i = 0; i < 6; i++)
            {
                Tramo t = i < v.Tramos.Count ? v.Tramos[i] : new Tramo();
                int n = i + 1;
                if (i > 0) up.Append(", ");
                up.Append("PjeIva" + n + " = @p" + n + ", ImporteBase" + n + " = @b" + n + ", ImporteIva" + n + " = @i" + n);
                pares.Add("@p" + n); pares.Add(t.Pje);
                pares.Add("@b" + n); pares.Add(t.Base);
                pares.Add("@i" + n); pares.Add(t.Iva);
            }
            up.Append(" WHERE Empresa = @e AND Tipo = 'A' AND Albaran = @alb");
            Sql.Cmd(cn, tx, up.ToString(), pares.ToArray()).ExecuteNonQuery();

            foreach (LineaImp l in v.Lineas)
            {
                // NroLin es IDENTITY en el legacy: lo asigna SQL Server, igual que la caja.
                Sql.Cmd(cn, tx,
                    @"INSERT INTO AlbaranesVentasLin
                        (Empresa, Albaran, Tipo, Articulo, Descripcion, Cantidad, Precio, PjeDto, Importe,
                         PjeIva, PjeRec, RebajeStock, PrecioMedio, PrecioTarifa)
                      VALUES
                        (@e, @alb, 'A', @art, @desc, @cant, @prec, @dto, @imp,
                         @piva, 0, 1, @pm, 0)",
                    "@e", a.Tienda, "@alb", v.AlbaranAsignado, "@art", l.Articulo, "@desc", l.Descripcion,
                    "@cant", l.Cantidad, "@prec", l.Precio, "@dto", l.Dto, "@imp", l.Importe, "@piva", l.PjeIva,
                    "@pm", l.PrecioMedio
                ).ExecuteNonQuery();

                if (empresa.Almacen > 0)
                {
                    ModificarStockVenta(cn, tx, l, v.Fecha, empresa.Almacen);
                }
            }

            // Fecha de última venta de cada artículo, con la misma regla que VentaEscrituraService (API):
            // se pone la fecha de la venta si estaba vacía o era de un día anterior.
            Sql.Cmd(cn, tx,
                @"UPDATE a SET a.FechaUltimaVenta = CASE
                    WHEN a.FechaUltimaVenta IS NULL OR CONVERT(date, a.FechaUltimaVenta) < CONVERT(date, @fecha)
                    THEN @fecha ELSE a.FechaUltimaVenta END
                  FROM Articulos a
                  WHERE RTRIM(a.Codigo) IN (
                    SELECT DISTINCT RTRIM(l.Articulo) FROM AlbaranesVentasLin l
                    WHERE l.Empresa = @e AND l.Tipo = 'A' AND l.Albaran = @alb
                      AND RTRIM(ISNULL(l.Articulo, '')) <> '' AND RTRIM(UPPER(l.Articulo)) <> 'NO')",
                "@fecha", v.Fecha, "@e", a.Tienda, "@alb", v.AlbaranAsignado
            ).ExecuteNonQuery();

            // Sesión del puesto: un ticket más y su importe (Sesiones.Tickets / ImporteTickets).
            Sql.Cmd(cn, tx,
                @"UPDATE Sesiones SET Tickets = ISNULL(Tickets, 0) + 1, ImporteTickets = ISNULL(ImporteTickets, 0) + @imp
                  WHERE Empresa = @e AND RTRIM(Puesto) = @p AND Sesion = @s",
                "@imp", v.Importe, "@e", a.Tienda, "@p", a.Puesto, "@s", empresa.Sesion).ExecuteNonQuery();

            // Arqueo: cada forma de pago de contado suma en el arqueo de la sesión.
            SumarArqueo(cn, tx, a, empresa.Sesion, v.Fp1, v.Imp1);
            if (v.Fp2.Trim() != "" && v.Imp2 > Tol)
            {
                SumarArqueo(cn, tx, a, empresa.Sesion, v.Fp2, v.Imp2);
            }
        }

        private static void SumarArqueo(SqlConnection cn, SqlTransaction tx, Ajustes a, int sesion, string codigo, double importe)
        {
            if (importe <= 0) return;
            if (!ContadoEnArqueo(cn, tx, codigo)) return;

            int filas = Sql.Cmd(cn, tx,
                @"UPDATE Arqueo SET Acumulado = ISNULL(Acumulado, 0) + @imp, Cantidad = ISNULL(Cantidad, 0) + 1
                  WHERE Empresa = @e AND RTRIM(Puesto) = @p AND Sesion = @s AND RTRIM(Codigo) = @c",
                "@imp", importe, "@e", a.Tienda, "@p", a.Puesto, "@s", sesion, "@c", codigo).ExecuteNonQuery();
            if (filas == 0)
            {
                Sql.Cmd(cn, tx,
                    @"INSERT INTO Arqueo (Puesto, Codigo, Acumulado, Empresa, Sesion, Entrado, TrasModem, Moneda, Cantidad)
                      VALUES (@p, @c, @imp, @e, @s, 0, 0, 0, 1)",
                    "@p", a.Puesto, "@c", codigo, "@imp", importe, "@e", a.Tienda, "@s", sesion).ExecuteNonQuery();
            }
        }

        /// <summary>Movimiento de venta en Stock (mismo criterio que TraspasoComercialService «SV»).</summary>
        private static void ModificarStockVenta(SqlConnection cn, SqlTransaction tx, LineaImp l, DateTime fecha, int almacen)
        {
            double coste = Math.Round(l.Cantidad * l.PrecioMedio, 2);
            object[] clave = { "@c", l.Articulo, "@a", almacen, "@y", fecha.Year, "@m", fecha.Month };
            const string donde = "WHERE Codigo = @c AND Almacen = @a AND [Año] = @y AND Mes = @m";

            // Los disparadores de Stock (Stock_ITrig / Stock_UTrig) son de la migración antigua y lanzan siempre
            // el error 102 (RAISERROR con sintaxis obsoleta) aunque la operación se realiza y la transacción sigue viva.
            // Se tolera solo ese error concreto y se comprueba leyendo que el stock ha cambiado de verdad.
            if (Sql.Cmd(cn, tx, "SELECT 1 FROM Stock " + donde, clave).ExecuteScalar() == null)
            {
                EjecutarTolerandoDisparadoresStock(Sql.Cmd(cn, tx,
                    "INSERT INTO Stock (Almacen, Codigo, [Año], Mes) VALUES (@a, @c, @y, @m)", clave));
            }

            double[] antes = LeerStock(cn, tx, donde, clave);
            EjecutarTolerandoDisparadoresStock(Sql.Cmd(cn, tx,
                @"UPDATE Stock SET
                    Salidas = ISNULL(Salidas, 0) + @q, ValorSalidas = ISNULL(ValorSalidas, 0) + @coste,
                    Ventas = ISNULL(Ventas, 0) + @q, ValorVentas = ISNULL(ValorVentas, 0) + @imp " + donde,
                Concatenar(clave, "@q", l.Cantidad, "@coste", coste, "@imp", l.Importe)));
            double[] despues = LeerStock(cn, tx, donde, clave);

            double[] esperado = { antes[0] + l.Cantidad, antes[1] + coste, antes[2] + l.Cantidad, antes[3] + l.Importe };
            for (int i = 0; i < 4; i++)
            {
                if (Math.Abs(despues[i] - esperado[i]) > 0.005)
                    throw new InvalidOperationException("El stock del artículo " + l.Articulo + " no se ha actualizado correctamente.");
            }
        }

        private static double[] LeerStock(SqlConnection cn, SqlTransaction tx, string donde, object[] clave)
        {
            using (SqlCommand cmd = Sql.Cmd(cn, tx,
                "SELECT ISNULL(Salidas, 0), ISNULL(ValorSalidas, 0), ISNULL(Ventas, 0), ISNULL(ValorVentas, 0) FROM Stock WITH (UPDLOCK) " + donde,
                clave))
            using (SqlDataReader r = cmd.ExecuteReader())
            {
                if (!r.Read()) throw new InvalidOperationException("No existe la fila de stock del artículo.");
                return new[] { Convert.ToDouble(r.GetValue(0)), Convert.ToDouble(r.GetValue(1)),
                               Convert.ToDouble(r.GetValue(2)), Convert.ToDouble(r.GetValue(3)) };
            }
        }

        private static object[] Concatenar(object[] a, params object[] b)
        {
            var r = new object[a.Length + b.Length];
            a.CopyTo(r, 0);
            b.CopyTo(r, a.Length);
            return r;
        }

        private static void EjecutarTolerandoDisparadoresStock(SqlCommand cmd)
        {
            try
            {
                cmd.ExecuteNonQuery();
            }
            catch (SqlException ex)
            {
                // Solo se ignora si TODOS los errores son el 102 de esos dos disparadores. Cualquier otro se propaga.
                bool soloDisparadores = ex.Errors.Count > 0;
                foreach (SqlError e in ex.Errors)
                {
                    bool esDisparador = e.Number == 102 &&
                        (string.Equals(e.Procedure, "Stock_UTrig", StringComparison.OrdinalIgnoreCase) ||
                         string.Equals(e.Procedure, "Stock_ITrig", StringComparison.OrdinalIgnoreCase));
                    if (!esDisparador) soloDisparadores = false;
                }
                if (!soloDisparadores) throw;
            }
        }

        /* ---------- lecturas ---------- */

        private sealed class EmpresaDatos
        {
            public string Codigo;
            public int Almacen;
            public int Tarifa;
            public int UltAlbaran;
            public int UltTicket;
            public int Sesion;
        }

        private sealed class Articulo
        {
            public string Codigo;
            public string Descripcion;
            public double PrecioMedio;
            public string Impuesto;
            public bool Baja;
        }

        private static EmpresaDatos LeerEmpresa(SqlConnection cn, string tienda)
        {
            using (SqlCommand cmd = Sql.Cmd(cn, null,
                "SELECT Almacen, Tarifa, UltAlbaranVen, UltTicket FROM Empresas WHERE RTRIM(Codigo) = @e", "@e", tienda))
            using (SqlDataReader r = cmd.ExecuteReader())
            {
                if (!r.Read()) return null;
                return LeerFila(r, tienda);
            }
        }

        private static EmpresaDatos LeerEmpresaBloqueada(SqlConnection cn, SqlTransaction tx, string tienda)
        {
            using (SqlCommand cmd = Sql.Cmd(cn, tx,
                "SELECT Almacen, Tarifa, UltAlbaranVen, UltTicket FROM Empresas WITH (UPDLOCK, ROWLOCK) WHERE RTRIM(Codigo) = @e",
                "@e", tienda))
            using (SqlDataReader r = cmd.ExecuteReader())
            {
                if (!r.Read()) throw new InvalidOperationException("La tienda «" + tienda + "» no existe.");
                return LeerFila(r, tienda);
            }
        }

        private static EmpresaDatos LeerFila(SqlDataReader r, string tienda)
        {
            return new EmpresaDatos
            {
                Codigo = tienda,
                Almacen = r.IsDBNull(0) ? 0 : Convert.ToInt32(r.GetValue(0)),
                Tarifa = r.IsDBNull(1) ? 0 : Convert.ToInt32(r.GetValue(1)),
                UltAlbaran = r.IsDBNull(2) ? 0 : Convert.ToInt32(r.GetValue(2)),
                UltTicket = r.IsDBNull(3) ? 0 : Convert.ToInt32(r.GetValue(3)),
            };
        }

        /// <summary>
        /// Sesión abierta del puesto (Puestos.UltSesion con Sesiones.Cerrada = 0), o null si no hay ninguna abierta.
        /// Lanza error solo si el puesto no existe.
        /// </summary>
        private static int? SesionAbiertaPuesto(SqlConnection cn, SqlTransaction tx, Ajustes a)
        {
            object ult = Sql.Cmd(cn, tx, "SELECT UltSesion FROM Puestos WHERE RTRIM(Puesto) = @p", "@p", a.Puesto).ExecuteScalar();
            if (ult == null)
                throw new InvalidOperationException("El puesto «" + a.Puesto + "» no existe.");
            if (ult == DBNull.Value) return null;
            int sesion = Convert.ToInt32(ult);
            object cerrada = Sql.Cmd(cn, tx,
                "SELECT Cerrada FROM Sesiones WHERE Empresa = @e AND RTRIM(Puesto) = @p AND Sesion = @s",
                "@e", a.Tienda, "@p", a.Puesto, "@s", sesion).ExecuteScalar();
            if (cerrada == null || cerrada == DBNull.Value || Convert.ToBoolean(cerrada)) return null;
            return sesion;
        }

        /// <summary>
        /// Abre una sesión nueva del puesto, como hace la caja al cerrar la anterior: número = mayor sesión
        /// conocida + 1, Puestos.UltSesion apuntando a ella y una fila en Sesiones sin cerrar.
        /// La numeración es del puesto (no de la empresa), igual que en la API: se mira en todas las empresas.
        /// Se llama dentro de la transacción de importación.
        /// </summary>
        private static int AbrirSesionPuesto(SqlConnection cn, SqlTransaction tx, Ajustes a)
        {
            object ult = Sql.Cmd(cn, tx, "SELECT UltSesion FROM Puestos WITH (UPDLOCK, ROWLOCK) WHERE RTRIM(Puesto) = @p", "@p", a.Puesto).ExecuteScalar();
            int actual = ult == null || ult == DBNull.Value ? 0 : Convert.ToInt32(ult);
            object max = Sql.Cmd(cn, tx,
                "SELECT MAX(Sesion) FROM Sesiones WHERE RTRIM(Puesto) = @p",
                "@p", a.Puesto).ExecuteScalar();
            int mayor = max == null || max == DBNull.Value ? 0 : Convert.ToInt32(max);
            int nueva = Math.Max(actual, mayor) + 1;

            Sql.Cmd(cn, tx, "UPDATE Puestos SET UltSesion = @n, UltTicket = 0 WHERE RTRIM(Puesto) = @p",
                "@n", nueva, "@p", a.Puesto).ExecuteNonQuery();
            Sql.Cmd(cn, tx,
                @"INSERT INTO Sesiones (Empresa, Puesto, Sesion, Cerrada, Arqueo, FechaInicio, TrasModem)
                  VALUES (@e, @p, @s, 0, 0, GETDATE(), 0)",
                "@e", a.Tienda, "@p", a.Puesto, "@s", nueva).ExecuteNonQuery();
            return nueva;
        }

        private static void ComprobarSesion(SqlConnection cn, Ajustes a, InformeImportacion inf)
        {
            if (string.IsNullOrWhiteSpace(a.Puesto))
            {
                inf.ErroresGenerales.Add("No hay puesto configurado. Indique el puesto en Configuración.");
                return;
            }
            try
            {
                if (SesionAbiertaPuesto(cn, null, a) == null)
                {
                    inf.Avisos.Add("El puesto «" + a.Puesto + "» no tiene caja abierta: al importar se abrirá una sesión nueva.");
                }
            }
            catch (InvalidOperationException ex)
            {
                inf.ErroresGenerales.Add(ex.Message);
            }
        }

        private static Dictionary<string, bool> LeerFormasPago(SqlConnection cn)
        {
            var d = new Dictionary<string, bool>(StringComparer.OrdinalIgnoreCase);
            using (SqlCommand cmd = Sql.Cmd(cn, null, "SELECT RTRIM(Codigo), CobroDeArqueo FROM FormasPago"))
            using (SqlDataReader r = cmd.ExecuteReader())
            {
                while (r.Read())
                {
                    d[Sql.Txt(r, 0)] = !r.IsDBNull(1) && Convert.ToBoolean(r.GetValue(1));
                }
            }
            return d;
        }

        private static bool ContadoEnArqueo(SqlConnection cn, SqlTransaction tx, string codigo)
        {
            object v = Sql.Cmd(cn, tx, "SELECT CobroDeArqueo FROM FormasPago WHERE RTRIM(Codigo) = @c", "@c", codigo).ExecuteScalar();
            return v != null && v != DBNull.Value && Convert.ToBoolean(v);
        }

        private static Dictionary<string, double> LeerImpuestos(SqlConnection cn)
        {
            var d = new Dictionary<string, double>(StringComparer.OrdinalIgnoreCase);
            using (SqlCommand cmd = Sql.Cmd(cn, null, "SELECT RTRIM(Codigo), PjeIVA FROM Impuestos"))
            using (SqlDataReader r = cmd.ExecuteReader())
            {
                while (r.Read())
                {
                    d[Sql.Txt(r, 0)] = Sql.Num(r, 1);
                }
            }
            return d;
        }

        private static Articulo LeerArticulo(SqlConnection cn, string codigo)
        {
            using (SqlCommand cmd = Sql.Cmd(cn, null,
                @"SELECT RTRIM(Codigo), RTRIM(Descripcion), PrecioMedio, RTRIM(Impuesto), FechaBaja
                  FROM Articulos WHERE RTRIM(Codigo) = @c", "@c", codigo))
            using (SqlDataReader r = cmd.ExecuteReader())
            {
                if (!r.Read()) return null;
                return new Articulo
                {
                    Codigo = Sql.Txt(r, 0),
                    Descripcion = Sql.Txt(r, 1),
                    PrecioMedio = Sql.Num(r, 2),
                    Impuesto = Sql.Txt(r, 3),
                    Baja = !r.IsDBNull(4),
                };
            }
        }

        private static bool ExisteCliente(SqlConnection cn, string codigo)
        {
            return Sql.Cmd(cn, null, "SELECT 1 FROM Clientes WHERE RTRIM(Codigo) = @c", "@c", codigo).ExecuteScalar() != null;
        }

        private static bool ExisteAlbaran(SqlConnection cn, SqlTransaction tx, string tienda, int albaran)
        {
            return Sql.Cmd(cn, tx,
                "SELECT 1 FROM AlbaranesVentasCab WHERE Empresa = @e AND Tipo = 'A' AND Albaran = @a",
                "@e", tienda, "@a", albaran).ExecuteScalar() != null;
        }

        /// <summary>Ya existe en la tienda: por IdImportacion (Referencia1) o porque es el propio ticket de origen de un export.</summary>
        private static string MotivoDuplicado(SqlConnection cn, string tienda, string id)
        {
            if (id == "") return null;
            if (Sql.Cmd(cn, null,
                    "SELECT TOP 1 Albaran FROM AlbaranesVentasCab WHERE Empresa = @e AND Tipo = 'A' AND RTRIM(Referencia1) = @r",
                    "@e", tienda, "@r", id).ExecuteScalar() != null)
            {
                return "ya importada con ese IdImportacion";
            }
            string prefijo = "ORIGEN-" + tienda.Trim() + "-";
            if (id.StartsWith(prefijo, StringComparison.OrdinalIgnoreCase))
            {
                int albaran;
                if (int.TryParse(id.Substring(prefijo.Length), NumberStyles.Integer, CultureInfo.InvariantCulture, out albaran)
                    && Sql.Cmd(cn, null,
                        "SELECT 1 FROM AlbaranesVentasCab WHERE Empresa = @e AND Tipo = 'A' AND Albaran = @a",
                        "@e", tienda, "@a", albaran).ExecuteScalar() != null)
                {
                    return "es la propia venta " + albaran.ToString(CultureInfo.InvariantCulture) + " de esta tienda";
                }
            }
            return null;
        }

        /* ---------- utilidades ---------- */

        private static HojaEntrada Hoja(List<HojaEntrada> libro, string nombre)
        {
            return libro.FirstOrDefault(h => string.Equals(h.Nombre.Trim(), nombre, StringComparison.OrdinalIgnoreCase));
        }

        /// <summary>Nombre de cabecera → índice de columna (fila 1).</summary>
        private static Dictionary<string, int> Columnas(HojaEntrada h)
        {
            var d = new Dictionary<string, int>(StringComparer.OrdinalIgnoreCase);
            if (h.Filas.Count == 0) return d;
            string[] cab = h.Filas[0].Value;
            for (int i = 0; i < cab.Length; i++)
            {
                string n = cab[i].Trim();
                if (n != "" && !d.ContainsKey(n)) d[n] = i;
            }
            return d;
        }

        private static string Celda(string[] fila, Dictionary<string, int> cols, string nombre)
        {
            int i;
            if (!cols.TryGetValue(nombre, out i) || i >= fila.Length) return "";
            return (fila[i] ?? "").Trim();
        }

        private static bool Numero(string texto, out double valor, double porDefecto = double.NaN)
        {
            valor = 0;
            string s = (texto ?? "").Trim();
            if (s == "")
            {
                if (double.IsNaN(porDefecto)) return false;
                valor = porDefecto;
                return true;
            }
            s = s.Replace(" ", "");
            if (s.IndexOf(',') >= 0 && s.IndexOf('.') < 0) s = s.Replace(',', '.');
            return double.TryParse(s, NumberStyles.Float, CultureInfo.InvariantCulture, out valor);
        }
    }

    /// <summary>Fechas aceptadas: AAAA-MM-DD[ HH:MM[:SS]], DD/MM/AAAA[ HH:MM[:SS]] o número de serie de Excel.</summary>
    public static class Fechas
    {
        private static readonly string[] Formatos =
        {
            "yyyy-MM-dd HH:mm:ss", "yyyy-MM-dd HH:mm", "yyyy-MM-dd",
            "dd/MM/yyyy HH:mm:ss", "dd/MM/yyyy HH:mm", "dd/MM/yyyy",
            "yyyy-MM-ddTHH:mm:ss",
        };

        public static bool Leer(string texto, out DateTime fecha)
        {
            fecha = default(DateTime);
            string s = (texto ?? "").Trim();
            if (s == "") return false;

            // Excel guarda las fechas como número de días desde 1899-12-30.
            double serie;
            if (double.TryParse(s, NumberStyles.Float, CultureInfo.InvariantCulture, out serie) && serie > 20000 && serie < 100000)
            {
                fecha = new DateTime(1899, 12, 30).AddDays(Math.Floor(serie)).AddSeconds(Math.Round((serie - Math.Floor(serie)) * 86400));
                return true;
            }
            return DateTime.TryParseExact(s, Formatos, CultureInfo.InvariantCulture, DateTimeStyles.None, out fecha);
        }
    }
}
