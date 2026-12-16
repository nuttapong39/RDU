<#
 Puts the install guide and one installer into a folder that can be uploaded to a web server as it is.
   .\packaging\build-guide.ps1 -Version 1.0.0 # after build-package.ps1 -Version 1.0.0
 Output: dist\rdu-install-guide\ (index.html, img\, fonts\, the installer, rdu-registry.php). Source of the page: docs\install-guide\.
#>
param(
    [Parameter(Mandatory)] [string] $Version
)
$ErrorActionPreference = 'Stop'
$repo = Split-Path $PSScriptRoot -Parent
$name = "RDU-Setup-$Version.exe"
$exe  = Join-Path $repo "dist\$name"
$out  = Join-Path $repo 'dist\rdu-install-guide'
if (-not (Test-Path $exe)) { throw "$exe does not exist. Run build-package.ps1 -Version $Version first." }

New-Item -ItemType Directory -Force "$out\img" | Out-Null
Copy-Item "$repo\docs\install-guide\img\*.png" "$out\img" -Force
New-Item -ItemType Directory -Force "$out\fonts" | Out-Null
Copy-Item "$repo\docs\install-guide\fonts\NotoSansThai-*.ttf" "$out\fonts" -Force
Copy-Item $exe $out -Force
# The check-in receiver sits beside the page (ADR 0007). Its config file holds the read key and is made on the server.
Copy-Item "$repo\docs\registry-receiver\rdu-registry.php" $out -Force

$utf8 = New-Object System.Text.UTF8Encoding($false)
$html = [IO.File]::ReadAllText("$repo\docs\install-guide\index.html", $utf8)
$html = $html.Replace('{{VERSION}}', $Version).Replace('{{FILE}}', $name).
    Replace('{{SIZE}}', [string][math]::Round((Get-Item $exe).Length / 1MB)).
    Replace('{{SHA256}}', (Get-FileHash $exe -Algorithm SHA256).Hash.ToLower())
[IO.File]::WriteAllText("$out\index.html", $html, $utf8)

$old = Get-ChildItem $out -Filter 'RDU-Setup-*.exe' | Where-Object Name -ne $name
if ($old) { Write-Warning "Older installers are still in the folder, leave them out of the upload: $($old.Name -join ', ')" }
Write-Host "Guide ready: $out"
