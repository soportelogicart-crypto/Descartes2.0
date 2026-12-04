using System;
using System.Collections.Generic;
using System.Data.SqlClient;
using System.Globalization;

namespace VentasExcel
{
    /// <summary>
    /// Exporta los tickets (Tipo A, FacturaTipo T, no anulados) de una tienda y un rango de fechas
    /// a un Excel con dos hojas: Cabeceras y Lineas, unidas por IdImportacion.
    /// </summary>
    public static class Exportador
    {
        public static int Exportar(Ajustes a, DateTime desde, DateTime hasta, string ruta)
        {
            var cab = new HojaSalida { Nombre = "Cabeceras" };
            cab.Cabeceras.AddRange(new[]
            {
                "IdImportacion", "Fecha", "Cliente", "Puesto", "FormaPago1", "ImpFpago1",
                "FormaPago2", "ImpFpago2", "Importe", "Albaran origen", "Ticket origen",
            });
            cab.Informativas.AddRange(new[] { 9, 10 });
            cab.Anchos.AddRange(new double[] { 26, 19, 14, 9, 11, 12, 11, 12, 12, 16, 16 });

            var lin = new HojaSalida { Nombre = "Lineas" };
            lin.Cabeceras.AddRange(new[]
            {
                "IdImportacion", "NroLin", "Articulo", "Descripcion", "Cantidad", "Precio",
                "PjeDto", "PjeIva", "Importe",
            });
            lin.Informativas.AddRange(new[] { 3, 8 });
            lin.Anchos.AddRange(new double[] { 26, 8, 16, 40, 10, 14, 9, 9, 15 });

            var idPorAlbaran = new Dictionary<int, string>();
            using (SqlConnection cn = a.Abrir())
            {
                using (SqlCommand cmd = Sql.Cmd(cn, null,
                    @"SELECT Albaran, Fecha, Cliente, Puesto, Fpago1, ImpFpago1, Fpago2, ImpFpago2, Importe, Factura
                      FROM AlbaranesVentasCab
                      WHERE Empresa = @e AND Tipo = 'A' AND FacturaTipo = 'T'
                        AND Fecha >= @d AND Fecha < @h AND ISNULL(Anulado, 0) = 0
                      ORDER BY Fecha, Albaran",
                    "@e", a.Tienda, "@d", desde.Date, "@h", hasta.Date.AddDays(1)))
                using (SqlDataReader r = cmd.ExecuteReader())
                {
                    while (r.Read())
                    {
                        int albaran = r.GetInt32(0);
                        string id = IdOrigen(a.Tienda, albaran);
                        idPorAlbaran[albaran] = id;
                        cab.Filas.Add(new object[]
                        {
                            id,
                            r.IsDBNull(1) ? (object)null : r.GetDateTime(1),
                            Sql.Txt(r, 2),
                            Sql.Txt(r, 3),
                            Sql.Txt(r, 4),
                            Sql.Num(r, 5),
                            Sql.Txt(r, 6),
                            Sql.Num(r, 7),
                            Sql.Num(r, 8),
                            albaran,
                            Sql.Txt(r, 9),
                        });
                    }
                }

                using (SqlCommand cmd = Sql.Cmd(cn, null,
                    @"SELECT l.Albaran, l.NroLin, l.Articulo, l.Descripcion, l.Cantidad, l.Precio,
                             l.PjeDto, l.PjeIva, l.Importe
                      FROM AlbaranesVentasLin l
                      JOIN AlbaranesVentasCab c ON c.Empresa = l.Empresa AND c.Tipo = l.Tipo AND c.Albaran = l.Albaran
                      WHERE c.Empresa = @e AND c.Tipo = 'A' AND c.FacturaTipo = 'T'
                        AND c.Fecha >= @d AND c.Fecha < @h AND ISNULL(c.Anulado, 0) = 0
                      ORDER BY l.Albaran, l.NroLin",
                    "@e", a.Tienda, "@d", desde.Date, "@h", hasta.Date.AddDays(1)))
                using (SqlDataReader r = cmd.ExecuteReader())
                {
                    while (r.Read())
                    {
                        int albaran = r.GetInt32(0);
                        string id;
                        if (!idPorAlbaran.TryGetValue(albaran, out id)) continue;
                        lin.Filas.Add(new object[]
                        {
                            id,
                            r.GetInt32(1),
                            Sql.Txt(r, 2),
                            Sql.Txt(r, 3),
                            Sql.Num(r, 4),
                            Sql.Num(r, 5),
                            Sql.Num(r, 6),
                            Sql.Num(r, 7),
                            Sql.Num(r, 8),
                        });
                    }
                }
            }

            Xlsx.Escribir(ruta, new List<HojaSalida> { cab, lin });
            return cab.Filas.Count;
        }

        /// <summary>Clave estable de un ticket ya existente. La importación la usa para no duplicarlo.</summary>
        public static string IdOrigen(string tienda, int albaran)
        {
            return "ORIGEN-" + tienda.Trim() + "-" + albaran.ToString(CultureInfo.InvariantCulture);
        }
    }

    /// <summary>Utilidades SQL compartidas por exportación e importación.</summary>
    public static class Sql
    {
        /// <summary>Último texto SQL preparado (para diagnosticar errores de la importación).</summary>
        public static string UltimoSql = "";

        public static SqlCommand Cmd(SqlConnection cn, SqlTransaction tx, string sql, params object[] pares)
        {
            UltimoSql = sql;
            var cmd = new SqlCommand(sql, cn, tx);
            cmd.CommandTimeout = 120;
            for (int i = 0; i + 1 < pares.Length; i += 2)
            {
                cmd.Parameters.AddWithValue((string)pares[i], pares[i + 1] ?? DBNull.Value);
            }
            return cmd;
        }

        public static string Txt(SqlDataReader r, int i)
        {
            return r.IsDBNull(i) ? "" : Convert.ToString(r.GetValue(i), CultureInfo.InvariantCulture).Trim();
        }

        public static double Num(SqlDataReader r, int i)
        {
            return r.IsDBNull(i) ? 0 : Convert.ToDouble(r.GetValue(i), CultureInfo.InvariantCulture);
        }
    }
}
