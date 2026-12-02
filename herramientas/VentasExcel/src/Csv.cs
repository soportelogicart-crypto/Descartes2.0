using System;
using System.Collections.Generic;
using System.IO;
using System.Text;

namespace VentasExcel
{
    /// <summary>Lector de CSV (comillas, comillas dobles escapadas, saltos de línea dentro de un campo, separador , o ;).</summary>
    public static class Csv
    {
        /// <summary>Lee el fichero como una hoja: la fila 1 son los títulos. La clave de cada fila es su número de fila.</summary>
        public static HojaEntrada Leer(string ruta)
        {
            string texto = LeerTexto(ruta);
            char sep = DetectarSeparador(texto);
            var hoja = new HojaEntrada { Nombre = Path.GetFileNameWithoutExtension(ruta) };

            var campo = new StringBuilder();
            var fila = new List<string>();
            bool entreComillas = false;
            bool campoConComillas = false;
            int n = 0;

            for (int i = 0; i < texto.Length; i++)
            {
                char c = texto[i];
                if (entreComillas)
                {
                    if (c == '"')
                    {
                        if (i + 1 < texto.Length && texto[i + 1] == '"')
                        {
                            campo.Append('"');
                            i++;
                        }
                        else
                        {
                            entreComillas = false;
                        }
                    }
                    else
                    {
                        campo.Append(c);
                    }
                    continue;
                }

                if (c == '"' && campo.Length == 0 && !campoConComillas)
                {
                    entreComillas = true;
                    campoConComillas = true;
                }
                else if (c == sep)
                {
                    fila.Add(campo.ToString());
                    campo.Length = 0;
                    campoConComillas = false;
                }
                else if (c == '\r' || c == '\n')
                {
                    if (c == '\r' && i + 1 < texto.Length && texto[i + 1] == '\n') i++;
                    fila.Add(campo.ToString());
                    campo.Length = 0;
                    campoConComillas = false;
                    Cerrar(hoja, fila, ref n);
                    fila = new List<string>();
                }
                else
                {
                    campo.Append(c);
                }
            }

            if (entreComillas) throw new InvalidDataException("Hay unas comillas sin cerrar en el CSV.");
            if (campo.Length > 0 || campoConComillas || fila.Count > 0)
            {
                fila.Add(campo.ToString());
                Cerrar(hoja, fila, ref n);
            }
            return hoja;
        }

        private static void Cerrar(HojaEntrada hoja, List<string> fila, ref int n)
        {
            n++;
            // Las líneas totalmente vacías se descartan, pero la numeración sigue la del fichero.
            if (fila.Count == 1 && fila[0] == "") return;
            hoja.Filas.Add(new KeyValuePair<int, string[]>(n, fila.ToArray()));
        }

        /// <summary>UTF-8 (con o sin BOM); si el fichero no es UTF-8 válido, Windows-1252 (Excel en español).</summary>
        private static string LeerTexto(string ruta)
        {
            byte[] datos = File.ReadAllBytes(ruta);
            int ini = datos.Length >= 3 && datos[0] == 0xEF && datos[1] == 0xBB && datos[2] == 0xBF ? 3 : 0;
            try
            {
                return new UTF8Encoding(false, true).GetString(datos, ini, datos.Length - ini);
            }
            catch (DecoderFallbackException)
            {
                return Encoding.GetEncoding(1252).GetString(datos, ini, datos.Length - ini);
            }
        }

        /// <summary>Coma o punto y coma, según cuál aparezca más en la primera línea (fuera de comillas).</summary>
        private static char DetectarSeparador(string texto)
        {
            int comas = 0, puntos = 0;
            bool comillas = false;
            foreach (char c in texto)
            {
                if (c == '"') comillas = !comillas;
                else if (!comillas && (c == '\r' || c == '\n')) break;
                else if (!comillas && c == ',') comas++;
                else if (!comillas && c == ';') puntos++;
            }
            return puntos > comas ? ';' : ',';
        }
    }
}
