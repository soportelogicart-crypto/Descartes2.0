# Compila VentasExcel.exe con el compilador de .NET Framework 4.8 que ya trae Windows (no requiere Visual Studio ni instalar nada).
# Uso:  powershell -ExecutionPolicy Bypass -File build.ps1
$ErrorActionPreference = 'Stop'
$aqui = Split-Path -Parent $MyInvocation.MyCommand.Path
$csc = Join-Path $env:WINDIR 'Microsoft.NET\Framework64\v4.0.30319\csc.exe'
if (-not (Test-Path $csc)) { throw "No se encuentra csc.exe en $csc (.NET Framework 4.x)." }

$bin = Join-Path $aqui 'bin'
New-Item -ItemType Directory -Force -Path $bin | Out-Null
$salida = Join-Path $bin 'VentasExcel.exe'

$fuentes = Get-ChildItem -Path (Join-Path $aqui 'src') -Filter '*.cs' | ForEach-Object { $_.FullName }
$refs = @(
    'System.dll', 'System.Core.dll', 'System.Data.dll', 'System.Drawing.dll',
    'System.Windows.Forms.dll', 'System.Xml.dll', 'System.Xml.Linq.dll',
    'System.IO.Compression.dll', 'System.IO.Compression.FileSystem.dll'
)
$argumentos = @('/nologo', '/noconfig', '/target:winexe', '/optimize+', '/platform:anycpu',
                "/out:$salida", '/nowarn:1591', '/langversion:5') +
              ($refs | ForEach-Object { "/reference:$_" }) + $fuentes

& $csc @argumentos
if ($LASTEXITCODE -ne 0) { throw "La compilación ha fallado (código $LASTEXITCODE)." }

$config = Join-Path $bin 'config.ini'
if (-not (Test-Path $config)) {
    Copy-Item (Join-Path $aqui 'config.ini') $config
}
# Paquete para entregar: ejecutable, configuración y manual (la carpeta bin es autocontenida).
Copy-Item (Join-Path $aqui 'Manual.txt') (Join-Path $bin 'Manual.txt') -Force
Write-Host "OK: $salida"
