using System;
using System.Drawing;
using System.IO;
using System.Windows.Forms;

namespace VentasExcel
{
    /// <summary>Ventana con tres pestañas: Configuración, Exportar e Importar.</summary>
    public class FormularioPrincipal : Form
    {
        private readonly Ajustes ajustes;

        private TextBox txtServidor, txtBase, txtUsuario, txtClave, txtTienda, txtPuesto, txtVendedor, txtClienteRapido;
        private CheckBox chkIntegrada;
        private DateTimePicker dtDesde, dtHasta;
        private TextBox txtFichero, txtInforme;
        private Button btnSimular, btnAplicar;
        private Label lblEstado;

        private InformeImportacion ultimoInforme;
        private string ultimoFichero;

        public FormularioPrincipal()
        {
            ajustes = Ajustes.Cargar();
            Text = "Ventas Excel - Descartes";
            ClientSize = new Size(820, 560);
            StartPosition = FormStartPosition.CenterScreen;
            Font = new Font("Segoe UI", 9F);
            FormBorderStyle = FormBorderStyle.FixedSingle;
            MaximizeBox = false;

            var tabs = new TabControl { Location = new Point(8, 8), Size = new Size(804, 500) };
            tabs.TabPages.Add(CrearPestanaConfig());
            tabs.TabPages.Add(CrearPestanaExportar());
            tabs.TabPages.Add(CrearPestanaImportar());
            Controls.Add(tabs);

            lblEstado = new Label { Location = new Point(10, 524), Size = new Size(800, 24), Text = "" };
            Controls.Add(lblEstado);

            CargarCampos();
        }

        /* ---------- Configuración ---------- */

        private TabPage CrearPestanaConfig()
        {
            var p = new TabPage("Configuración");
            int y = 20;
            txtServidor = Campo(p, "Servidor SQL", ref y, 200);
            txtBase = Campo(p, "Base de datos", ref y, 200);
            chkIntegrada = new CheckBox { Text = "Autenticación de Windows (recomendado)", Location = new Point(200, y), AutoSize = true };
            chkIntegrada.CheckedChanged += delegate { ActualizarCredenciales(); };
            p.Controls.Add(chkIntegrada);
            y += 30;
            txtUsuario = Campo(p, "Usuario SQL", ref y, 200);
            txtClave = Campo(p, "Clave SQL", ref y, 200);
            txtClave.UseSystemPasswordChar = true;
            y += 10;
            txtTienda = Campo(p, "Tienda (código)", ref y, 80);
            txtPuesto = Campo(p, "Puesto (código)", ref y, 80);
            txtVendedor = Campo(p, "Vendedor (código)", ref y, 80);
            txtClienteRapido = Campo(p, "Cliente venta rápida", ref y, 120);

            var aviso = new Label
            {
                Location = new Point(200, y + 6),
                Size = new Size(580, 60),
                Text = "Las ventas importadas se crean en esta tienda y en la sesión abierta de este puesto. " +
                       "Si el puesto no tiene caja abierta, la importación se rechaza.",
            };
            p.Controls.Add(aviso);

            int yBotones = y + 76;
            var probar = new Button { Text = "Probar conexión", Location = new Point(200, yBotones), Size = new Size(160, 30) };
            probar.Click += delegate { ProbarConexion(); };
            var guardar = new Button { Text = "Guardar configuración", Location = new Point(370, yBotones), Size = new Size(200, 30) };
            guardar.Click += delegate { GuardarConfig(); };
            p.Controls.Add(probar);
            p.Controls.Add(guardar);
            return p;
        }

        private static TextBox Campo(TabPage p, string etiqueta, ref int y, int ancho)
        {
            p.Controls.Add(new Label { Text = etiqueta, Location = new Point(20, y + 4), Size = new Size(175, 20) });
            var t = new TextBox { Location = new Point(200, y), Width = ancho };
            p.Controls.Add(t);
            y += 32;
            return t;
        }

        private void ActualizarCredenciales()
        {
            bool win = chkIntegrada.Checked;
            txtUsuario.Enabled = !win;
            txtClave.Enabled = !win;
        }

        private void CargarCampos()
        {
            txtServidor.Text = ajustes.Servidor;
            txtBase.Text = ajustes.BaseDatos;
            chkIntegrada.Checked = ajustes.SeguridadIntegrada;
            txtUsuario.Text = ajustes.Usuario;
            txtClave.Text = ajustes.Clave;
            txtTienda.Text = ajustes.Tienda;
            txtPuesto.Text = ajustes.Puesto;
            txtVendedor.Text = ajustes.Vendedor;
            txtClienteRapido.Text = ajustes.ClienteRapido;
            ActualizarCredenciales();
        }

        private bool LeerCampos()
        {
            ajustes.Servidor = txtServidor.Text.Trim();
            ajustes.BaseDatos = txtBase.Text.Trim();
            ajustes.SeguridadIntegrada = chkIntegrada.Checked;
            ajustes.Usuario = txtUsuario.Text.Trim();
            ajustes.Clave = txtClave.Text;
            ajustes.Tienda = txtTienda.Text.Trim();
            ajustes.Puesto = txtPuesto.Text.Trim();
            ajustes.Vendedor = txtVendedor.Text.Trim();
            ajustes.ClienteRapido = txtClienteRapido.Text.Trim();

            if (ajustes.Servidor == "" || ajustes.BaseDatos == "" || ajustes.Tienda == "")
            {
                MessageBox.Show(this, "Indique servidor, base de datos y tienda.", "Configuración", MessageBoxButtons.OK, MessageBoxIcon.Warning);
                return false;
            }
            if (!ajustes.SeguridadIntegrada && ajustes.Usuario == "")
            {
                MessageBox.Show(this, "Indique el usuario SQL o use autenticación de Windows.", "Configuración", MessageBoxButtons.OK, MessageBoxIcon.Warning);
                return false;
            }
            return true;
        }

        private void GuardarConfig()
        {
            if (!LeerCampos()) return;
            try
            {
                ajustes.Guardar();
                Estado("Configuración guardada en " + Ajustes.RutaFichero());
            }
            catch (Exception ex)
            {
                Error("No se pudo guardar config.ini: " + ex.Message);
            }
        }

        private void ProbarConexion()
        {
            if (!LeerCampos()) return;
            try
            {
                using (var cn = ajustes.Abrir())
                {
                    object empresa = Sql.Cmd(cn, null, "SELECT Nombre FROM Empresas WHERE RTRIM(Codigo) = @e", "@e", ajustes.Tienda).ExecuteScalar();
                    if (empresa == null)
                    {
                        Error("Conecta, pero la tienda «" + ajustes.Tienda + "» no existe en la base de datos.");
                        return;
                    }
                    MessageBox.Show(this, "Conexión correcta.\nTienda: " + ajustes.Tienda + " " + Convert.ToString(empresa).Trim(),
                        "Probar conexión", MessageBoxButtons.OK, MessageBoxIcon.Information);
                    Estado("Conexión correcta con " + ajustes.BaseDatos);
                }
            }
            catch (Exception ex)
            {
                Error("No se puede conectar: " + ex.Message);
            }
        }

        /* ---------- Exportar ---------- */

        private TabPage CrearPestanaExportar()
        {
            var p = new TabPage("Exportar");
            var lblDesde = new Label { Text = "Desde", Location = new Point(20, 24), Size = new Size(60, 20) };
            dtDesde = new DateTimePicker { Location = new Point(90, 20), Width = 130, Format = DateTimePickerFormat.Short };
            var lblHasta = new Label { Text = "Hasta", Location = new Point(240, 24), Size = new Size(60, 20) };
            dtHasta = new DateTimePicker { Location = new Point(300, 20), Width = 130, Format = DateTimePickerFormat.Short };
            dtDesde.Value = DateTime.Today.AddDays(-1);
            dtHasta.Value = DateTime.Today;

            var btn = new Button { Text = "Exportar a Excel...", Location = new Point(20, 60), Size = new Size(200, 32) };
            btn.Click += delegate { Exportar(); };

            var nota = new Label
            {
                Location = new Point(20, 110),
                Size = new Size(760, 80),
                Text = "Se exportan las ventas de tickets no anuladas de la tienda configurada entre las dos fechas (ambas incluidas). " +
                       "La hoja «Cabeceras» tiene una fila por venta y la hoja «Lineas» una fila por producto, unidas por IdImportacion. " +
                       "Las columnas en gris son informativas: no hace falta rellenarlas para importar.",
            };
            p.Controls.Add(lblDesde);
            p.Controls.Add(dtDesde);
            p.Controls.Add(lblHasta);
            p.Controls.Add(dtHasta);
            p.Controls.Add(btn);
            p.Controls.Add(nota);
            return p;
        }

        private void Exportar()
        {
            if (!LeerCampos()) return;
            if (dtHasta.Value.Date < dtDesde.Value.Date)
            {
                Error("La fecha «Hasta» es anterior a «Desde».");
                return;
            }
            using (var dlg = new SaveFileDialog())
            {
                dlg.Filter = "Libro de Excel (*.xlsx)|*.xlsx";
                dlg.FileName = "ventas_" + ajustes.Tienda + "_" + dtDesde.Value.ToString("yyyyMMdd") + "_" + dtHasta.Value.ToString("yyyyMMdd") + ".xlsx";
                if (dlg.ShowDialog(this) != DialogResult.OK) return;
                try
                {
                    int n = Exportador.Exportar(ajustes, dtDesde.Value, dtHasta.Value, dlg.FileName);
                    Estado("Exportadas " + n + " ventas a " + dlg.FileName);
                    MessageBox.Show(this, "Exportadas " + n + " ventas.", "Exportar", MessageBoxButtons.OK, MessageBoxIcon.Information);
                }
                catch (Exception ex)
                {
                    Error("No se pudo exportar: " + ex.Message);
                }
            }
        }

        /* ---------- Importar ---------- */

        private TabPage CrearPestanaImportar()
        {
            var p = new TabPage("Importar");
            var lbl = new Label { Text = "Fichero", Location = new Point(20, 24), Size = new Size(60, 20) };
            txtFichero = new TextBox { Location = new Point(90, 20), Width = 560, ReadOnly = true };
            var examinar = new Button { Text = "Examinar...", Location = new Point(660, 18), Size = new Size(110, 26) };
            examinar.Click += delegate { Examinar(); };

            btnSimular = new Button { Text = "Comprobar (no guarda nada)", Location = new Point(90, 56), Size = new Size(220, 30) };
            btnSimular.Click += delegate { Simular(); };
            btnAplicar = new Button { Text = "Importar ventas", Location = new Point(320, 56), Size = new Size(160, 30), Enabled = false };
            btnAplicar.Click += delegate { Aplicar(); };

            txtInforme = new TextBox
            {
                Location = new Point(20, 100),
                Size = new Size(760, 360),
                Multiline = true,
                ScrollBars = ScrollBars.Both,
                ReadOnly = true,
                WordWrap = false,
                Font = new Font("Consolas", 9F),
            };

            p.Controls.Add(lbl);
            p.Controls.Add(txtFichero);
            p.Controls.Add(examinar);
            p.Controls.Add(btnSimular);
            p.Controls.Add(btnAplicar);
            p.Controls.Add(txtInforme);
            return p;
        }

        private void Examinar()
        {
            using (var dlg = new OpenFileDialog())
            {
                dlg.Filter = "Libro de Excel (*.xlsx)|*.xlsx";
                if (dlg.ShowDialog(this) != DialogResult.OK) return;
                txtFichero.Text = dlg.FileName;
                ultimoInforme = null;
                btnAplicar.Enabled = false;
                txtInforme.Text = "";
            }
        }

        private void Simular()
        {
            if (!LeerCampos()) return;
            if (!File.Exists(txtFichero.Text))
            {
                Error("Seleccione primero un fichero .xlsx.");
                return;
            }
            try
            {
                ultimoFichero = txtFichero.Text;
                ultimoInforme = Importador.Simular(ajustes, ultimoFichero);
                txtInforme.Text = Informes.Texto(ultimoInforme, false);
                txtInforme.Select(0, 0);
                btnAplicar.Enabled = ultimoInforme.Correcto && ultimoInforme.Validas > 0;
                Estado(ultimoInforme.Correcto
                    ? "Comprobación correcta: " + ultimoInforme.Validas + " ventas listas para importar."
                    : "Hay errores: corríjalos en el Excel. No se puede importar.");
            }
            catch (Exception ex)
            {
                Error("No se pudo comprobar: " + ex.Message);
            }
        }

        private void Aplicar()
        {
            if (ultimoInforme == null || ultimoFichero != txtFichero.Text)
            {
                Simular();
                return;
            }
            if (!LeerCampos()) return;
            DialogResult r = MessageBox.Show(this,
                "Se van a crear " + ultimoInforme.Validas + " ventas nuevas en la tienda " + ajustes.Tienda +
                " y el puesto " + ajustes.Puesto + ".\n\nLas ventas ya existentes se saltan. ¿Continuar?",
                "Importar ventas", MessageBoxButtons.YesNo, MessageBoxIcon.Question, MessageBoxDefaultButton.Button2);
            if (r != DialogResult.Yes) return;

            try
            {
                InformeImportacion inf = Importador.Aplicar(ajustes, ultimoFichero);
                txtInforme.Text = Informes.Texto(inf, true);
                txtInforme.Select(0, 0);
                btnAplicar.Enabled = false;
                ultimoInforme = null;
                Estado(inf.Aplicado ? "Importadas " + inf.Creadas + " ventas." : "No se ha importado nada.");
                if (!inf.Aplicado) MessageBox.Show(this, "No se ha importado nada. Revise el informe.", "Importar", MessageBoxButtons.OK, MessageBoxIcon.Warning);
            }
            catch (Exception ex)
            {
                Error("Error al importar: " + ex.Message);
            }
        }

        /* ---------- utilidades ---------- */

        private void Estado(string texto)
        {
            lblEstado.ForeColor = Color.Black;
            lblEstado.Text = texto;
        }

        private void Error(string texto)
        {
            lblEstado.ForeColor = Color.Firebrick;
            lblEstado.Text = texto;
            MessageBox.Show(this, texto, "Ventas Excel", MessageBoxButtons.OK, MessageBoxIcon.Error);
        }
    }
}
