using System;
using System.Data.SqlClient;
using System.IO;
using System.Text;

namespace VentasExcel
{
    /// <summary>Ajustes del programa, guardados en config.ini junto al ejecutable (clave=valor).</summary>
    public class Ajustes
    {
        public string Servidor = "localhost";
        public string BaseDatos = "";
        public bool SeguridadIntegrada = true;
        public string Usuario = "";
        public string Clave = "";
        /// <summary>Código de la tienda (Empresas.Codigo) a la que van las ventas importadas.</summary>
        public string Tienda = "1";
        /// <summary>Puesto (Puestos.Puesto) cuya sesión abierta recibe las ventas importadas.</summary>
        public string Puesto = "";
        /// <summary>Vendedor que se asigna a las ventas importadas.</summary>
        public string Vendedor = "1";
        /// <summary>Cliente de venta rápida, si la fila no trae cliente.</summary>
        public string ClienteRapido = "ZZZZZZZZZ";

        /* Valores por defecto para importar pedidos web (CSV), que no traen artículo ni forma de pago propios. */

        /// <summary>Artículo (Articulos.Codigo) de las líneas del pedido que no traen SKU.</summary>
        public string ArticuloDefecto = "";
        /// <summary>Forma de pago (FormasPago.Codigo) con la que se cobran los pedidos web.</summary>
        public string FormaPagoDefecto = "";
        /// <summary>Código de impuesto (Impuestos.Codigo) por defecto, la «base de IVA». Opcional.</summary>
        public string BaseIvaDefecto = "";
        /// <summary>Tipo de IVA por defecto, en %. Si se deja vacío se usa el del impuesto o el del artículo.</summary>
        public string TipoIvaDefecto = "21";

        public static string RutaFichero()
        {
            return Path.Combine(AppDomain.CurrentDomain.BaseDirectory, "config.ini");
        }

        public static Ajustes Cargar()
        {
            var a = new Ajustes();
            string ruta = RutaFichero();
            if (!File.Exists(ruta)) return a;
            foreach (string linea in File.ReadAllLines(ruta, Encoding.UTF8))
            {
                int i = linea.IndexOf('=');
                if (i <= 0) continue;
                string k = linea.Substring(0, i).Trim();
                string v = linea.Substring(i + 1).Trim();
                switch (k)
                {
                    case "Servidor": a.Servidor = v; break;
                    case "BaseDatos": a.BaseDatos = v; break;
                    case "SeguridadIntegrada": a.SeguridadIntegrada = v == "1"; break;
                    case "Usuario": a.Usuario = v; break;
                    case "Clave": a.Clave = v; break;
                    case "Tienda": a.Tienda = v; break;
                    case "Puesto": a.Puesto = v; break;
                    case "Vendedor": a.Vendedor = v; break;
                    case "ClienteRapido": a.ClienteRapido = v; break;
                    case "ArticuloDefecto": a.ArticuloDefecto = v; break;
                    case "FormaPagoDefecto": a.FormaPagoDefecto = v; break;
                    case "BaseIvaDefecto": a.BaseIvaDefecto = v; break;
                    case "TipoIvaDefecto": a.TipoIvaDefecto = v; break;
                }
            }
            return a;
        }

        public void Guardar()
        {
            string[] lineas =
            {
                "Servidor=" + Servidor,
                "BaseDatos=" + BaseDatos,
                "SeguridadIntegrada=" + (SeguridadIntegrada ? "1" : "0"),
                "Usuario=" + Usuario,
                "Clave=" + Clave,
                "Tienda=" + Tienda,
                "Puesto=" + Puesto,
                "Vendedor=" + Vendedor,
                "ClienteRapido=" + ClienteRapido,
                "ArticuloDefecto=" + ArticuloDefecto,
                "FormaPagoDefecto=" + FormaPagoDefecto,
                "BaseIvaDefecto=" + BaseIvaDefecto,
                "TipoIvaDefecto=" + TipoIvaDefecto,
            };
            File.WriteAllLines(RutaFichero(), lineas, Encoding.UTF8);
        }

        public string CadenaConexion()
        {
            var b = new SqlConnectionStringBuilder();
            b.DataSource = Servidor;
            b.InitialCatalog = BaseDatos;
            b.IntegratedSecurity = SeguridadIntegrada;
            if (!SeguridadIntegrada)
            {
                b.UserID = Usuario;
                b.Password = Clave;
            }
            b.ConnectTimeout = 15;
            return b.ConnectionString;
        }

        public SqlConnection Abrir()
        {
            var cn = new SqlConnection(CadenaConexion());
            cn.Open();
            return cn;
        }
    }
}
