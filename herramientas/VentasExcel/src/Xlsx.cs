using System;
using System.Collections.Generic;
using System.Globalization;
using System.IO;
using System.IO.Compression;
using System.Linq;
using System.Security;
using System.Text;
using System.Xml.Linq;

namespace VentasExcel
{
    /// <summary>Hoja a escribir. Las columnas informativas salen con la cabecera en gris y no se importan.</summary>
    public class HojaSalida
    {
        public string Nombre;
        public List<string> Cabeceras = new List<string>();
        public List<int> Informativas = new List<int>();
        public List<double> Anchos = new List<double>();
        public List<object[]> Filas = new List<object[]>();
    }

    /// <summary>Hoja leída: cada fila lleva su número en Excel (1 = primera) y sus celdas por columna (0 = A).</summary>
    public class HojaEntrada
    {
        public string Nombre;
        public List<KeyValuePair<int, string[]>> Filas = new List<KeyValuePair<int, string[]>>();
    }

    /// <summary>Lector y escritor de .xlsx propio (zip + XML). No necesita Excel ni librerías externas.</summary>
    public static class Xlsx
    {
        private const string Cabecera = "<?xml version=\"1.0\" encoding=\"UTF-8\" standalone=\"yes\"?>";
        private const string NsMain = "http://schemas.openxmlformats.org/spreadsheetml/2006/main";

        public static void Escribir(string ruta, IList<HojaSalida> hojas)
        {
            if (File.Exists(ruta)) File.Delete(ruta);
            using (var zip = ZipFile.Open(ruta, ZipArchiveMode.Create))
            {
                Entrada(zip, "[Content_Types].xml", ContentTypes(hojas.Count));
                Entrada(zip, "_rels/.rels", Cabecera +
                    "<Relationships xmlns=\"http://schemas.openxmlformats.org/package/2006/relationships\">" +
                    "<Relationship Id=\"rId1\" Type=\"http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument\" Target=\"xl/workbook.xml\"/>" +
                    "</Relationships>");
                Entrada(zip, "xl/workbook.xml", Libro(hojas));
                Entrada(zip, "xl/_rels/workbook.xml.rels", RelacionesLibro(hojas.Count));
                Entrada(zip, "xl/styles.xml", Estilos());
                for (int i = 0; i < hojas.Count; i++)
                {
                    Entrada(zip, "xl/worksheets/sheet" + (i + 1).ToString(CultureInfo.InvariantCulture) + ".xml", Hoja(hojas[i]));
                }
            }
        }

        public static List<HojaEntrada> Leer(string ruta)
        {
            var hojas = new List<HojaEntrada>();
            using (var zip = ZipFile.OpenRead(ruta))
            {
                var compartidas = new List<string>();
                XDocument sst = Documento(zip, "xl/sharedStrings.xml");
                if (sst != null)
                {
                    foreach (XElement si in sst.Root.Elements().Where(e => e.Name.LocalName == "si"))
                    {
                        compartidas.Add(string.Concat(si.Descendants().Where(e => e.Name.LocalName == "t").Select(e => e.Value)));
                    }
                }

                XDocument relXml = Documento(zip, "xl/_rels/workbook.xml.rels");
                XDocument libro = Documento(zip, "xl/workbook.xml");
                if (relXml == null || libro == null)
                {
                    throw new InvalidDataException("El fichero no es un libro de Excel (.xlsx) válido.");
                }

                var rels = new Dictionary<string, string>();
                foreach (XElement r in relXml.Root.Elements())
                {
                    rels[Atributo(r, "Id")] = Atributo(r, "Target");
                }

                foreach (XElement s in libro.Descendants().Where(e => e.Name.LocalName == "sheet"))
                {
                    string rid = s.Attributes().First(a => a.Name.LocalName == "id").Value;
                    string destino = rels[rid];
                    string ruta2 = destino.StartsWith("/") ? destino.Substring(1) : "xl/" + destino;
                    XDocument doc = Documento(zip, ruta2);
                    if (doc == null) continue;

                    var hoja = new HojaEntrada { Nombre = Atributo(s, "name") };
                    int nroSinRef = 0;
                    foreach (XElement fila in doc.Descendants().Where(e => e.Name.LocalName == "row"))
                    {
                        nroSinRef++;
                        int nro;
                        if (!int.TryParse(Atributo(fila, "r"), NumberStyles.Integer, CultureInfo.InvariantCulture, out nro))
                        {
                            nro = nroSinRef;
                        }
                        var celdas = new Dictionary<int, string>();
                        int max = -1;
                        foreach (XElement c in fila.Elements().Where(e => e.Name.LocalName == "c"))
                        {
                            int col = IndiceColumna(Atributo(c, "r"));
                            celdas[col] = ValorCelda(c, compartidas);
                            if (col > max) max = col;
                        }
                        var arr = new string[max + 1];
                        for (int i = 0; i < arr.Length; i++)
                        {
                            arr[i] = celdas.ContainsKey(i) ? celdas[i] : "";
                        }
                        hoja.Filas.Add(new KeyValuePair<int, string[]>(nro, arr));
                    }
                    hojas.Add(hoja);
                }
            }
            return hojas;
        }

        public static string NombreColumna(int indice)
        {
            var sb = new StringBuilder();
            int n = indice + 1;
            while (n > 0)
            {
                int resto = (n - 1) % 26;
                sb.Insert(0, (char)('A' + resto));
                n = (n - 1) / 26;
            }
            return sb.ToString();
        }

        /* ---------- escritura ---------- */

        private static void Entrada(ZipArchive zip, string nombre, string contenido)
        {
            ZipArchiveEntry e = zip.CreateEntry(nombre, CompressionLevel.Optimal);
            using (var w = new StreamWriter(e.Open(), new UTF8Encoding(false)))
            {
                w.Write(contenido);
            }
        }

        private static string ContentTypes(int hojas)
        {
            var sb = new StringBuilder(Cabecera);
            sb.Append("<Types xmlns=\"http://schemas.openxmlformats.org/package/2006/content-types\">");
            sb.Append("<Default Extension=\"rels\" ContentType=\"application/vnd.openxmlformats-package.relationships+xml\"/>");
            sb.Append("<Default Extension=\"xml\" ContentType=\"application/xml\"/>");
            sb.Append("<Override PartName=\"/xl/workbook.xml\" ContentType=\"application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml\"/>");
            sb.Append("<Override PartName=\"/xl/styles.xml\" ContentType=\"application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml\"/>");
            for (int i = 1; i <= hojas; i++)
            {
                sb.Append("<Override PartName=\"/xl/worksheets/sheet" + i.ToString(CultureInfo.InvariantCulture) +
                          ".xml\" ContentType=\"application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml\"/>");
            }
            sb.Append("</Types>");
            return sb.ToString();
        }

        private static string Libro(IList<HojaSalida> hojas)
        {
            var sb = new StringBuilder(Cabecera);
            sb.Append("<workbook xmlns=\"" + NsMain + "\" xmlns:r=\"http://schemas.openxmlformats.org/officeDocument/2006/relationships\"><sheets>");
            for (int i = 0; i < hojas.Count; i++)
            {
                string n = (i + 1).ToString(CultureInfo.InvariantCulture);
                sb.Append("<sheet name=\"" + Escapar(hojas[i].Nombre) + "\" sheetId=\"" + n + "\" r:id=\"rId" + n + "\"/>");
            }
            sb.Append("</sheets></workbook>");
            return sb.ToString();
        }

        private static string RelacionesLibro(int hojas)
        {
            var sb = new StringBuilder(Cabecera);
            sb.Append("<Relationships xmlns=\"http://schemas.openxmlformats.org/package/2006/relationships\">");
            for (int i = 1; i <= hojas; i++)
            {
                sb.Append("<Relationship Id=\"rId" + i + "\" Type=\"http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet\" Target=\"worksheets/sheet" + i + ".xml\"/>");
            }
            sb.Append("<Relationship Id=\"rId" + (hojas + 1) + "\" Type=\"http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles\" Target=\"styles.xml\"/>");
            sb.Append("</Relationships>");
            return sb.ToString();
        }

        /// <summary>0 normal; 1 cabecera (negrita, azul claro); 2 cabecera informativa (negrita, gris).</summary>
        private static string Estilos()
        {
            return Cabecera +
                "<styleSheet xmlns=\"" + NsMain + "\">" +
                "<fonts count=\"2\"><font><sz val=\"11\"/><name val=\"Calibri\"/></font>" +
                "<font><b/><sz val=\"11\"/><name val=\"Calibri\"/></font></fonts>" +
                "<fills count=\"4\"><fill><patternFill patternType=\"none\"/></fill>" +
                "<fill><patternFill patternType=\"gray125\"/></fill>" +
                "<fill><patternFill patternType=\"solid\"><fgColor rgb=\"FFDCE6F1\"/><bgColor indexed=\"64\"/></patternFill></fill>" +
                "<fill><patternFill patternType=\"solid\"><fgColor rgb=\"FFD9D9D9\"/><bgColor indexed=\"64\"/></patternFill></fill></fills>" +
                "<borders count=\"1\"><border><left/><right/><top/><bottom/><diagonal/></border></borders>" +
                "<cellStyleXfs count=\"1\"><xf numFmtId=\"0\" fontId=\"0\" fillId=\"0\" borderId=\"0\"/></cellStyleXfs>" +
                "<cellXfs count=\"3\"><xf numFmtId=\"0\" fontId=\"0\" fillId=\"0\" borderId=\"0\" xfId=\"0\"/>" +
                "<xf numFmtId=\"0\" fontId=\"1\" fillId=\"2\" borderId=\"0\" xfId=\"0\" applyFont=\"1\" applyFill=\"1\"/>" +
                "<xf numFmtId=\"0\" fontId=\"1\" fillId=\"3\" borderId=\"0\" xfId=\"0\" applyFont=\"1\" applyFill=\"1\"/></cellXfs>" +
                "</styleSheet>";
        }

        private static string Hoja(HojaSalida h)
        {
            var sb = new StringBuilder(Cabecera);
            sb.Append("<worksheet xmlns=\"" + NsMain + "\">");
            sb.Append("<sheetViews><sheetView workbookViewId=\"0\"><pane ySplit=\"1\" topLeftCell=\"A2\" activePane=\"bottomLeft\" state=\"frozen\"/></sheetView></sheetViews>");
            sb.Append("<cols>");
            for (int i = 0; i < h.Cabeceras.Count; i++)
            {
                double ancho = i < h.Anchos.Count ? h.Anchos[i] : 14;
                string n = (i + 1).ToString(CultureInfo.InvariantCulture);
                sb.Append("<col min=\"" + n + "\" max=\"" + n + "\" width=\"" + ancho.ToString(CultureInfo.InvariantCulture) + "\" customWidth=\"1\"/>");
            }
            sb.Append("</cols><sheetData>");

            sb.Append("<row r=\"1\">");
            for (int i = 0; i < h.Cabeceras.Count; i++)
            {
                int estilo = h.Informativas.Contains(i) ? 2 : 1;
                sb.Append(Celda(i, 1, h.Cabeceras[i], estilo));
            }
            sb.Append("</row>");

            for (int f = 0; f < h.Filas.Count; f++)
            {
                int nro = f + 2;
                sb.Append("<row r=\"" + nro.ToString(CultureInfo.InvariantCulture) + "\">");
                object[] fila = h.Filas[f];
                for (int c = 0; c < fila.Length && c < h.Cabeceras.Count; c++)
                {
                    sb.Append(Valor(c, nro, fila[c]));
                }
                sb.Append("</row>");
            }
            sb.Append("</sheetData></worksheet>");
            return sb.ToString();
        }

        private static string Valor(int col, int fila, object v)
        {
            if (v == null) return "";
            if (v is string)
            {
                string s = (string)v;
                return s.Length == 0 ? "" : Celda(col, fila, s, 0);
            }
            if (v is DateTime)
            {
                return Celda(col, fila, ((DateTime)v).ToString("yyyy-MM-dd HH:mm:ss", CultureInfo.InvariantCulture), 0);
            }
            if (v is bool)
            {
                return Celda(col, fila, (bool)v ? "SI" : "NO", 0);
            }
            if (v is double || v is float || v is decimal || v is int || v is long || v is short)
            {
                string n = Convert.ToDouble(v, CultureInfo.InvariantCulture).ToString("R", CultureInfo.InvariantCulture);
                return "<c r=\"" + NombreColumna(col) + fila.ToString(CultureInfo.InvariantCulture) + "\"><v>" + n + "</v></c>";
            }
            return Celda(col, fila, Convert.ToString(v, CultureInfo.InvariantCulture), 0);
        }

        private static string Celda(int col, int fila, string texto, int estilo)
        {
            string limpio = Limpiar(texto);
            string referencia = NombreColumna(col) + fila.ToString(CultureInfo.InvariantCulture);
            return "<c r=\"" + referencia + "\" s=\"" + estilo + "\" t=\"inlineStr\"><is><t xml:space=\"preserve\">" +
                   Escapar(limpio) + "</t></is></c>";
        }

        /* ---------- lectura ---------- */

        private static XDocument Documento(ZipArchive zip, string nombre)
        {
            // Algunas herramientas guardan las rutas del zip con barras invertidas; lo aceptamos.
            ZipArchiveEntry e = zip.GetEntry(nombre) ?? zip.GetEntry(nombre.Replace('/', '\\'));
            if (e == null) return null;
            using (Stream s = e.Open())
            {
                return XDocument.Load(s);
            }
        }

        private static string Atributo(XElement e, string nombre)
        {
            XAttribute a = e.Attributes().FirstOrDefault(x => x.Name.LocalName == nombre);
            return a == null ? "" : a.Value;
        }

        private static string ValorCelda(XElement c, List<string> compartidas)
        {
            string tipo = Atributo(c, "t");
            if (tipo == "inlineStr")
            {
                return string.Concat(c.Descendants().Where(e => e.Name.LocalName == "t").Select(e => e.Value));
            }
            XElement v = c.Elements().FirstOrDefault(e => e.Name.LocalName == "v");
            if (v == null) return "";
            if (tipo == "s")
            {
                int idx;
                if (int.TryParse(v.Value, NumberStyles.Integer, CultureInfo.InvariantCulture, out idx) && idx >= 0 && idx < compartidas.Count)
                {
                    return compartidas[idx];
                }
                return "";
            }
            return v.Value;
        }

        /// <summary>«B7» → 1 (columna B, base 0).</summary>
        private static int IndiceColumna(string referencia)
        {
            int indice = 0;
            foreach (char ch in referencia)
            {
                if (ch < 'A' || ch > 'Z') break;
                indice = indice * 26 + (ch - 'A' + 1);
            }
            return indice - 1;
        }

        private static string Escapar(string s)
        {
            return SecurityElement.Escape(s ?? "") ?? "";
        }

        /// <summary>Quita caracteres de control que no admite XML.</summary>
        private static string Limpiar(string s)
        {
            var sb = new StringBuilder(s.Length);
            foreach (char ch in s)
            {
                if (ch >= 0x20 || ch == '\t' || ch == '\n' || ch == '\r') sb.Append(ch);
            }
            return sb.ToString();
        }
    }
}
