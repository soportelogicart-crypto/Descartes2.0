# Exporta a JSON (carpeta datos\) las tablas de Larasa2 que necesita generar.mjs.
# SOLO LECTURA: unicamente SELECT. Conexion por autenticacion de Windows.
#
# Uso:  powershell -File exportar.ps1 [-Servidor localhost] [-Base Larasa2]
param(
  [string]$Servidor = 'localhost',
  [string]$Base = 'Larasa2'
)
$ErrorActionPreference = 'Stop'
$salida = Join-Path $PSScriptRoot 'datos'
New-Item -ItemType Directory -Force $salida | Out-Null

$conn = New-Object System.Data.SqlClient.SqlConnection("Server=$Servidor;Database=$Base;Integrated Security=True;TrustServerCertificate=True;Encrypt=False;ApplicationIntent=ReadOnly")
$conn.Open()

function Exportar([string]$nombre, [string]$sql) {
  $cmd = $conn.CreateCommand()
  $cmd.CommandText = $sql
  $cmd.CommandTimeout = 300
  $rd = $cmd.ExecuteReader()
  $filas = New-Object System.Collections.Generic.List[object]
  while ($rd.Read()) {
    $f = [ordered]@{}
    for ($i = 0; $i -lt $rd.FieldCount; $i++) {
      $v = $rd.GetValue($i)
      if ($v -is [System.DBNull]) { $v = $null }
      elseif ($v -is [string]) { $v = $v.Trim() }
      $f[$rd.GetName($i)] = $v
    }
    $filas.Add([pscustomobject]$f)
  }
  $rd.Close()
  $json = if ($filas.Count -eq 0) { '[]' } else { ConvertTo-Json -InputObject $filas.ToArray() -Depth 3 -Compress }
  [System.IO.File]::WriteAllText((Join-Path $salida "$nombre.json"), $json, (New-Object System.Text.UTF8Encoding($false)))
  Write-Host ("{0,-14} {1,6} filas" -f $nombre, $filas.Count)
}

Exportar 'impuestos' 'SELECT Codigo, Descripcion, PjeIVA, PjeRec FROM Impuestos ORDER BY Codigo'
Exportar 'formaspago' 'SELECT Codigo, Descripcion, NumVtos, Dias1erVto, DiasEntreVtos, CobroDeArqueo FROM FormasPago ORDER BY Codigo'
Exportar 'almacenes' 'SELECT Codigo, Descripcion, Externo, ReservaDirecta, Central, TraspasoAutomatico, Gastos, ConsolidaStockWeb, CentroCoste FROM Almacenes ORDER BY Codigo'
Exportar 'empresas' @'
SELECT Codigo, Nombre, NombreFiscal, NIF, Direccion, CodigoPostal, Poblacion, Provincia, Pais, Telefono1, Telefono2, EMail,
  Almacen, CodIvaNormal, CodIvaReducido, CodIvaSuperReducido, CodIvaIncrementado, Recargo, RegimenCanario,
  SerieFacturas, SerieAbonos, Tarifa, GenClientes, GenProveedores, GenArticulos, GenBarras, Central, CentroCoste, CodigoExterno,
  UltAlbaranVen, UltFactura, UltFacturaDiferida, UltAbono, UltAbonoDiferido, UltTicket, UltPedidoCli, UltPreFactura,
  UltPedidoCom, UltAlbaranCom, UltAlbaranDevCom, UltAlbaranTra, UltEnvio, UltCliente, UltProveedor, UltEan, UltOrdenFabricacion
FROM Empresas ORDER BY Codigo
'@
Exportar 'vendedores' 'SELECT Codigo, Nombre, Usuario, Vendedor, Agente, Operario, Tecnico, ComisionVenta, CAST(Tarjeta AS nvarchar(30)) AS Tarjeta, PassWord, CAST(Comentario AS nvarchar(max)) AS Comentario FROM Vendedores ORDER BY Codigo'
Exportar 'puestos' 'SELECT Puesto, Descripcion, EmpresaArqueo, NivelBar, Tarifa, Cajon, CopiasTicket, ImpresoraTickets, UltSesion FROM Puestos ORDER BY Puesto'
Exportar 'defplus' 'SELECT H_GENERAL, H_NIVEL, H_TECLA, H_ETIQUET1, H_ETIQUET2, H_ETIQUET3, H_VALOR1, H_VALOR2, H_COLOR, H_M_C_MF, H_FILL FROM DefPlus ORDER BY H_GENERAL, H_NIVEL, H_TECLA'
Exportar 'defplusc' 'SELECT H_GENERAL, H_NOMBRE FROM DefPlusC ORDER BY H_GENERAL'
Exportar 'ventas_puesto' 'SELECT Empresa, Puesto, COUNT(*) AS Documentos FROM AlbaranesVentasCab GROUP BY Empresa, Puesto'
Exportar 'macrofamilias' 'SELECT Codigo, Descripcion FROM MacroFamilias ORDER BY Codigo'
Exportar 'familias' 'SELECT Codigo, Descripcion, MacroFamilia FROM Familias ORDER BY Codigo'
# La columna se llama "Descripcion" con tilde (NCHAR(243) = o con tilde): se evita el caracter en este archivo.
Exportar 'subfamilias' "DECLARE @q nvarchar(max) = N'SELECT Subfamilia AS Codigo, [Descripci' + NCHAR(243) + N'n] AS Descripcion, Familia FROM Subfamilias ORDER BY Subfamilia'; EXEC(@q)"
Exportar 'agrupaciones' 'SELECT Codigo, Descripcion FROM Agrupaciones ORDER BY Codigo'
Exportar 'proveedores' @'
SELECT Codigo, RazonSocial, FormaPago, NIF, PersonaContacto, Direccion, Poblacion, CodigoPostal, Provincia, Pais,
  Telefono1, Telefono2, Email, IBAN
FROM Proveedores ORDER BY Codigo
'@
Exportar 'articulos' 'SELECT Codigo, Alternativo, Descripcion, Familia, Subfamilia, Agrupacion, UltProveedor, Impuesto, PrecioVen1, PrecioUltimo FROM Articulos ORDER BY Codigo'
Exportar 'clientes' @'
SELECT Codigo, RazonSocial, NIF, FormaPago, PersonaContacto, Direccion, Poblacion, CodigoPostal, Provincia, Pais,
  Telefono1, Telefono2, Email, TarjetaFidelizacion, CONVERT(varchar(10), FechaAltaFidelizacion, 23) AS FechaAltaFidelizacion,
  CAST(Observaciones AS nvarchar(max)) AS Observaciones, Baja
FROM Clientes ORDER BY Codigo
'@
Exportar 'ventas_cliente' 'SELECT Cliente, COUNT(*) AS Documentos FROM AlbaranesVentasCab GROUP BY Cliente'

$conn.Close()
Write-Host "Listo: $salida"
