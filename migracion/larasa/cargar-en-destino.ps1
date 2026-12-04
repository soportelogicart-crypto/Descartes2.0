# Carga los scripts de salida-sql\ en una base MySQL de Descartes 2.0.
# NO se ejecuta sola: hay que indicar la base de forma explicita.
#
#  1. Comprueba que las tablas de ventas estan vacias (si no, para: no pisa datos).
#  2. Hace copia de seguridad completa de la base (mysqldump) en copias\.
#  3. Carga los ficheros en orden; se detiene al primer error.
#  4. Compara recuentos con informe-tablas.csv.
#
# Uso (ejemplo, base local de pruebas):
#   powershell -File cargar-en-destino.ps1 -Base larasademo -Usuario root
# La contrasena, si la hay, se pide por teclado (no se guarda).
param(
  [Parameter(Mandatory = $true)][string]$Base,
  [string]$Servidor = 'localhost',
  [int]$Puerto = 3306,
  [string]$Usuario = 'root',
  [switch]$SoloComprobar
)
$ErrorActionPreference = 'Stop'
$aqui = $PSScriptRoot
$salida = Join-Path $aqui 'salida-sql'
$copias = Join-Path $aqui 'copias'
$mysql = 'C:\xampp\mysql\bin\mysql.exe'
$mysqldump = 'C:\xampp\mysql\bin\mysqldump.exe'
$tablasVentas = @(
  'AlbaranesVentasCab', 'AlbaranesVentasCab_R', 'AlbaranesVentasLin', 'AlbaranesVentasLin_R', 'Facturas',
  'Vales', 'Recibos', 'Arqueo', 'Stock', 'ArtBarras', 'TicketSI', 'Verifactu_UltimoEncadenamiento', 'Verifactu_UltimoEnvio'
)

$secreto = Read-Host "Contrasena de $Usuario en ${Servidor}:$Puerto (vacio si no tiene)" -AsSecureString
$clave = [Runtime.InteropServices.Marshal]::PtrToStringAuto([Runtime.InteropServices.Marshal]::SecureStringToBSTR($secreto))
$env:MYSQL_PWD = $clave
$comun = @("-h$Servidor", "-P$Puerto", "-u$Usuario")

function Consultar([string]$sql) {
  $r = & $mysql @comun $Base -N -B -e $sql 2>&1
  if ($LASTEXITCODE -ne 0) { throw "Error consultando ${Base}: $r" }
  return $r
}

# 1. Tablas vacias
$ocupadas = @()
foreach ($t in $tablasVentas) {
  $n = [int](Consultar "SELECT COUNT(*) FROM ``$t``")
  if ($n -gt 0) { $ocupadas += "$t ($n)" }
}
if ($ocupadas.Count -gt 0) {
  throw "La base $Base ya tiene datos en: $($ocupadas -join ', '). No se carga para no duplicar ni pisar nada."
}
Write-Host "Tablas de ventas vacias en $Base: OK"
if ($SoloComprobar) { Write-Host 'Solo comprobacion: no se carga nada.'; exit 0 }

# 2. Copia de seguridad
New-Item -ItemType Directory -Force $copias | Out-Null
$ruta = Join-Path $copias ("{0}-antes-ventas-{1}.sql" -f $Base, (Get-Date -Format 'yyyyMMdd-HHmmss'))
& $mysqldump @comun --single-transaction --routines --triggers --hex-blob $Base | Out-File -Encoding utf8 $ruta
if ($LASTEXITCODE -ne 0 -or (Get-Item $ruta).Length -lt 1KB) { throw "La copia de seguridad ha fallado: $ruta" }
Write-Host ("Copia de seguridad: {0} ({1:N1} MB)" -f $ruta, ((Get-Item $ruta).Length / 1MB))

# 3. Carga en orden
$manifiesto = Get-Content (Join-Path $salida 'manifiesto.json') -Raw | ConvertFrom-Json
$log = Join-Path $salida ("_carga-{0}.log" -f (Get-Date -Format 'yyyyMMdd-HHmmss'))
foreach ($f in $manifiesto) {
  $r = cmd /c "`"$mysql`" -h$Servidor -P$Puerto -u$Usuario $Base < `"$(Join-Path $salida $f)`" 2>&1"
  "$f exit=$LASTEXITCODE $($r -join ' | ')" | Add-Content $log
  if ($LASTEXITCODE -ne 0) { throw "Fallo cargando $f. Detalle en $log. La copia de seguridad sigue en $ruta." }
  Write-Host "  cargado $f"
}

# 4. Recuentos frente al informe
$informe = Import-Csv (Join-Path $salida 'informe-tablas.csv') -Delimiter ';' -Encoding UTF8
$malos = 0
foreach ($fila in $informe) {
  $real = [int](Consultar "SELECT COUNT(*) FROM ``$($fila.tabla)``")
  $esperado = [int]$fila.filas
  if ($real -ne $esperado) { $malos++; Write-Host "  DIFERENCIA $($fila.tabla): esperado $esperado, en base $real" -ForegroundColor Red }
}
if ($malos -eq 0) { Write-Host 'Recuentos: todas las tablas coinciden con el origen.' -ForegroundColor Green }
else { Write-Host "Recuentos: $malos tablas no coinciden." -ForegroundColor Red }
Remove-Item Env:MYSQL_PWD
