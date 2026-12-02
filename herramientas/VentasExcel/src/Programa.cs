using System;
using System.Collections.Generic;
using System.Globalization;
using System.Runtime.InteropServices;
using System.Text;
using System.Windows.Forms;

namespace VentasExcel
{
    internal static class Programa
    {
        [DllImport("kernel32.dll")]
        private static extern bool AttachConsole(int idProceso);

        [STAThread]
        private static int Main(string[] args)
        {
            if (args.Length == 0)
            {
                Application.EnableVisualStyles();
                Application.SetCompatibleTextRenderingDefault(false);
                Application.Run(new FormularioPrincipal());
                return 0;
            }
            // El ejecutable es de tipo ventana; si se lanza desde una consola, reenganchamos su salida.
            AttachConsole(-1);
            return Cli.Ejecutar(args);
        }
    }

    /// <summary>Modo línea de comandos, para tareas programadas:
    ///   VentasExcel.exe exportar --desde 2026-11-01 --hasta 2026-11-30 --salida ventas.xlsx
    ///   VentasExcel.exe importar --fichero ventas.xlsx [--aplicar]
    ///   VentasExcel.exe importar --fichero orders-2026-11-27.csv [--aplicar]   (pedidos de la tienda web)
    /// Códigos de salida: 0 correcto, 1 error, 2 el fichero tiene errores (no se importa nada).</summary>
    internal static class Cli
    {
        public static int Ejecutar(string[] args)
        {
            try
            {
                Dictionary<string, string> op = Opciones(args, 1);
                Ajustes a = Ajustes.Cargar();
                switch (args[0].ToLowerInvariant())
                {
                    case "exportar":
                    {
                        DateTime desde, hasta;
                        string salida, sDesde, sHasta;
                        if (!op.TryGetValue("desde", out sDesde) || !op.TryGetValue("hasta", out sHasta) || !op.TryGetValue("salida", out salida))
                        {
                            Console.WriteLine("Uso: exportar --desde AAAA-MM-DD --hasta AAAA-MM-DD --salida fichero.xlsx");
                            return 1;
                        }
                        if (!Fechas.Leer(sDesde, out desde) || !Fechas.Leer(sHasta, out hasta))
                        {
                            Console.WriteLine("Fechas no válidas.");
                            return 1;
                        }
                        int n = Exportador.Exportar(a, desde, hasta, salida);
                        Console.WriteLine("Exportadas " + n + " ventas a " + salida);
                        return 0;
                    }
                    case "importar":
                    {
                        string fichero;
                        if (!op.TryGetValue("fichero", out fichero))
                        {
                            Console.WriteLine("Uso: importar --fichero fichero.xlsx|pedidos.csv [--aplicar]");
                            return 1;
                        }
                        bool aplicar = op.ContainsKey("aplicar");
                        InformeImportacion inf = aplicar ? Importador.Aplicar(a, fichero) : Importador.Simular(a, fichero);
                        Console.WriteLine(Informes.Texto(inf, aplicar));
                        if (inf.ErroresGenerales.Count > 0) return 1;
                        if (!inf.Correcto) return 2;
                        return 0;
                    }
                    default:
                        Console.WriteLine("Comandos: exportar | importar. Sin argumentos abre la ventana.");
                        return 1;
                }
            }
            catch (Exception ex)
            {
                Console.WriteLine("ERROR: " + ex.Message);
                return 1;
            }
        }

        private static Dictionary<string, string> Opciones(string[] args, int desde)
        {
            var d = new Dictionary<string, string>(StringComparer.OrdinalIgnoreCase);
            for (int i = desde; i < args.Length; i++)
            {
                string k = args[i];
                if (!k.StartsWith("--")) continue;
                k = k.Substring(2);
                if (i + 1 < args.Length && !args[i + 1].StartsWith("--"))
                {
                    d[k] = args[i + 1];
                    i++;
                }
                else
                {
                    d[k] = "";
                }
            }
            return d;
        }
    }

    /// <summary>Texto legible del resultado de una simulación o importación.</summary>
    internal static class Informes
    {
        public static string Texto(InformeImportacion inf, bool aplicar)
        {
            var sb = new StringBuilder();
            foreach (string e in inf.ErroresGenerales)
            {
                sb.AppendLine("ERROR: " + e);
            }
            if (inf.ErroresGenerales.Count > 0) return sb.ToString();

            foreach (string av in inf.Avisos)
            {
                sb.AppendLine("AVISO: " + av);
            }
            sb.AppendLine("Ventas en el fichero: " + inf.Ventas.Count);
            sb.AppendLine("  Listas para importar: " + inf.Validas);
            sb.AppendLine("  Ya existentes (no se importan): " + inf.Duplicadas);
            sb.AppendLine("  Con errores: " + inf.ConErrores);
            if (aplicar)
            {
                if (inf.Aplicado)
                    sb.AppendLine("IMPORTACIÓN CORRECTA: ventas creadas " + inf.Creadas);
                else if (inf.ConErrores == 0 && inf.Validas == 0)
                    sb.AppendLine("No hay ventas nuevas: todas ya existían. No se ha escrito nada.");
                else
                    sb.AppendLine("NO SE HA IMPORTADO NADA (ver errores).");
            }
            sb.AppendLine();
            foreach (VentaImp v in inf.Ventas)
            {
                string cab = "Fila " + v.Fila + "  " + v.Id + "  " + v.Fecha.ToString("dd/MM/yyyy HH:mm", CultureInfo.InvariantCulture) +
                             "  " + v.Importe.ToString("0.00", CultureInfo.InvariantCulture) + " €";
                if (v.Duplicada)
                {
                    sb.AppendLine("[YA EXISTE] " + cab + "  (" + v.MotivoDuplicada + ")");
                }
                else if (v.Errores.Count > 0)
                {
                    sb.AppendLine("[ERROR] " + cab);
                    foreach (string e in v.Errores) sb.AppendLine("       - " + e);
                }
                else if (aplicar && v.TicketAsignado > 0)
                {
                    sb.AppendLine("[CREADA] " + cab + "  albarán " + v.AlbaranAsignado + ", ticket " + v.TicketAsignado);
                }
                else
                {
                    sb.AppendLine("[OK] " + cab);
                }
            }
            return sb.ToString();
        }
    }
}
