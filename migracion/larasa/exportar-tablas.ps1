# Exporta tablas de Larasa2 (SQL Server) a datos-sqlserver\<tabla>.tsv + <tabla>.meta.json.
# SOLO LECTURA (solo SELECT). Usa la lista datos-sqlserver\_export.txt (una tabla por linea).
#
# Formato TSV: una fila por linea; valores separados por tab; \N = NULL;
# dentro de un valor: \\ \t \n \r escapados. Binarios en hexadecimal (0x...).
# El volcado de cada fila se hace en C# (Add-Type) porque en PowerShell puro es demasiado lento.
param(
  [string]$Servidor = 'localhost',
  [string]$Base = 'Larasa2'
)
$ErrorActionPreference = 'Stop'

Add-Type -ReferencedAssemblies System.Data -TypeDefinition @'
using System;
using System.IO;
using System.Text;
using System.Data;
using System.Data.SqlClient;
using System.Globalization;

public static class ExportadorTsv
{
    static string Esc(string s)
    {
        if (s == null) return "\\N";
        return s.Replace("\\", "\\\\").Replace("\t", "\\t").Replace("\r", "\\r").Replace("\n", "\\n");
    }

    public static long Exportar(string cs, string tabla, string[] nombres, string[] tipos, string salida)
    {
        var inv = CultureInfo.InvariantCulture;
        var partes = new string[nombres.Length];
        for (int k = 0; k < nombres.Length; k++) partes[k] = "[" + nombres[k] + "]";
        string sel = string.Join(", ", partes);
        long n = 0;
        using (var conn = new SqlConnection(cs))
        {
            conn.Open();
            using (var cmd = new SqlCommand("SELECT " + sel + " FROM [" + tabla + "]", conn))
            {
                cmd.CommandTimeout = 0;
                using (var rd = cmd.ExecuteReader())
                using (var sw = new StreamWriter(salida, false, new UTF8Encoding(false), 1 << 20))
                {
                    int c = tipos.Length;
                    var vals = new object[c];
                    var sb = new StringBuilder(4096);
                    while (rd.Read())
                    {
                        rd.GetValues(vals);
                        sb.Clear();
                        for (int i = 0; i < c; i++)
                        {
                            if (i > 0) sb.Append('\t');
                            object v = vals[i];
                            if (v == null || v is DBNull) { sb.Append("\\N"); continue; }
                            string t = tipos[i];
                            string txt;
                            switch (t)
                            {
                                case "bit": txt = Convert.ToBoolean(v) ? "1" : "0"; break;
                                case "datetime": case "datetime2": case "smalldatetime":
                                    txt = ((DateTime)v).ToString("yyyy-MM-dd HH:mm:ss", inv); break;
                                case "date": txt = ((DateTime)v).ToString("yyyy-MM-dd", inv); break;
                                case "time": txt = ((TimeSpan)v).ToString("hh\\:mm\\:ss", inv); break;
                                case "binary": case "varbinary": case "image":
                                    txt = "0x" + BitConverter.ToString((byte[])v).Replace("-", ""); break;
                                case "float": case "real": txt = Convert.ToDouble(v).ToString("R", inv); break;
                                case "money": case "smallmoney": case "decimal": case "numeric":
                                    txt = Convert.ToDecimal(v).ToString(inv); break;
                                case "tinyint": case "smallint": case "int": case "bigint":
                                    txt = Convert.ToInt64(v).ToString(inv); break;
                                case "char": case "nchar": txt = ((string)v).TrimEnd(); break;
                                default: txt = Convert.ToString(v, inv); break;
                            }
                            sb.Append(Esc(txt));
                        }
                        sw.Write(sb.ToString());
                        sw.Write('\n');
                        n++;
                    }
                }
            }
        }
        return n;
    }
}
'@

$carpeta = Join-Path $PSScriptRoot 'datos-sqlserver'
$lista = Get-Content (Join-Path $carpeta '_export.txt') | Where-Object { $_.Trim() -ne '' }
$cs = "Server=$Servidor;Database=$Base;Integrated Security=True;TrustServerCertificate=True;Encrypt=False;ApplicationIntent=ReadOnly"
$utf8 = New-Object System.Text.UTF8Encoding($false)

$conn = New-Object System.Data.SqlClient.SqlConnection($cs)
$conn.Open()
foreach ($tabla in $lista) {
  $sw = [System.Diagnostics.Stopwatch]::StartNew()
  $cmd = $conn.CreateCommand()
  $cmd.CommandText = "SELECT c.name, t.name AS tipo, c.max_length FROM sys.columns c JOIN sys.types t ON t.user_type_id = c.user_type_id WHERE c.object_id = OBJECT_ID(@t) ORDER BY c.column_id"
  $cmd.Parameters.AddWithValue('@t', $tabla) | Out-Null
  $rd = $cmd.ExecuteReader()
  $meta = New-Object System.Collections.Generic.List[object]
  while ($rd.Read()) {
    $tipo = $rd.GetString(1)
    if ($tipo -in @('timestamp', 'rowversion', 'geography', 'geometry', 'hierarchyid', 'sql_variant')) { continue }
    $meta.Add([ordered]@{ nombre = $rd.GetString(0); tipo = $tipo; largo = [int]$rd.GetValue(2) })
  }
  $rd.Close()
  $nombres = [string[]]@($meta | ForEach-Object { $_.nombre })
  $tipos = [string[]]@($meta | ForEach-Object { $_.tipo })
  $n = [ExportadorTsv]::Exportar($cs, $tabla, $nombres, $tipos, (Join-Path $carpeta "$tabla.tsv"))
  $meta | ForEach-Object { [pscustomobject]$_ } | ConvertTo-Json -Depth 3 -Compress | Set-Content -Encoding utf8 (Join-Path $carpeta "$tabla.meta.json")
  Write-Host ("{0,-28} {1,8} filas, {2} columnas, {3:N1} s" -f $tabla, $n, $nombres.Count, $sw.Elapsed.TotalSeconds)
}
$conn.Close()


