<#
 Builds the Windows package (ADR 0005, docs/plans/installable-package.md Phase 2) on a build machine, not a hospital.
   .\packaging\build-package.ps1 -Version 1.0.0                 # stages dist\stage\RDU and, if Inno Setup is found, dist\RDU-Setup-1.0.0.exe
   .\packaging\build-package.ps1 -Version 1.0.0 -SkipInstaller  # stage only (testable without the installer)
 Needs: git, PHP + Composer + Node/NPM on PATH (only to build; the package carries its own PHP), internet for the runtimes
 (downloaded once into packaging\cache, each verified against the SHA-256 pinned below).
#>
param(
    [Parameter(Mandatory)] [string] $Version,
    [switch] $SkipInstaller,
    [switch] $SkipWinSW,                            # staging test on a dev machine without the service wrapper; never builds the installer
    [string] $Iscc                                  # path to ISCC.exe; default: look in the usual Inno Setup 6 folders
)
$ErrorActionPreference = 'Stop'
$repo  = Split-Path $PSScriptRoot -Parent
$cache = Join-Path $PSScriptRoot 'cache'
$dist  = Join-Path $repo 'dist'
$stage = Join-Path $dist 'stage\RDU'

if ($Version -notmatch '^\d+\.\d+\.\d+$') { throw "Version must look like 1.2.3 (got '$Version')." }

# A release without its Thai notes would show hospitals an empty "หมายเหตุรุ่น" and no list of what to do after updating.
if (-not (Test-Path (Join-Path $repo "resources\releases\$Version.md"))) {
    throw "resources\releases\$Version.md is missing. Write the release notes (what is new, what to do after updating) before building $Version."
}

# Pinned runtimes. To upgrade one: change the URL and the hash together, then re-test on a clean Windows machine.
$runtimes = @(
    @{ Name = 'php';    File = 'php-8.3.37-nts-Win32-vs16-x64.zip';  Sha256 = '38808a798485e1c0938dfcce7e942131415fc6c7834f83a5a85a4c4edb5539d6'
       Url = 'https://windows.php.net/downloads/releases/php-8.3.37-nts-Win32-vs16-x64.zip' },
    @{ Name = 'caddy';  File = 'caddy_2.11.9_windows_amd64.zip';     Sha256 = 'ad93112d335ee687100c4c9f11bced16ca590377976b7fe7883882b9e797e472'
       Url = 'https://github.com/caddyserver/caddy/releases/download/v2.11.9/caddy_2.11.9_windows_amd64.zip' },
    @{ Name = 'winsw';  File = 'WinSW-x64-2.15.0.exe';               Sha256 = '224bc2a25e9a7897cd465fa77e1e042d8fe317e48ab45c6f8ae1f15452f8f99a'
       Url = 'https://github.com/winsw/winsw/releases/download/v2.15.0/WinSW-x64.exe' }
)
New-Item -ItemType Directory -Force $cache | Out-Null
if ($SkipWinSW) { $SkipInstaller = $true; $runtimes = @($runtimes | Where-Object Name -ne 'winsw') }
foreach ($r in $runtimes) {
    $path = Join-Path $cache $r.File
    if (-not (Test-Path $path)) { Write-Host "Downloading $($r.File) ..."; Invoke-WebRequest $r.Url -OutFile $path -UseBasicParsing }
    $hash = (Get-FileHash $path -Algorithm SHA256).Hash.ToLower()
    if ($hash -ne $r.Sha256) { Remove-Item $path; throw "SHA-256 of $($r.File) is $hash, expected $($r.Sha256). The file was removed; nothing was built." }
}

# Microsoft's Visual C++ runtime, which PHP needs and a fresh Windows may not have. The download address always serves the
# newest release, so it is checked by Microsoft's signature, not by a pinned hash.
$vcRedist = Join-Path $cache 'vc_redist.x64.exe'
if (-not (Test-Path $vcRedist)) { Write-Host 'Downloading vc_redist.x64.exe ...'; Invoke-WebRequest 'https://aka.ms/vs/17/release/vc_redist.x64.exe' -OutFile $vcRedist -UseBasicParsing }
$signature = Get-AuthenticodeSignature $vcRedist
if ($signature.Status -ne 'Valid' -or $signature.SignerCertificate.Subject -notmatch 'O=Microsoft Corporation') {
    throw "$vcRedist is not signed by Microsoft. Nothing was built; check the file."
}

# 1. The web assets and the PHP dependencies (production only).
Push-Location $repo
try {
    # `npm ci` wipes node_modules, so a developer machine that already has them just builds.
    if (-not (Test-Path (Join-Path $repo 'node_modules'))) { & npm ci; if ($LASTEXITCODE) { throw 'npm ci failed' } }
    & npm run build; if ($LASTEXITCODE) { throw 'npm run build failed' }
} finally { Pop-Location }

if (Test-Path (Join-Path $dist 'stage')) { Remove-Item (Join-Path $dist 'stage') -Recurse -Force }   # our own build output
New-Item -ItemType Directory -Force "$stage\app" | Out-Null

# 2. The app: only what production needs (no tests, docs, node_modules, dev tools).
foreach ($d in 'app','bootstrap','config','database','public','resources','routes') { Copy-Item (Join-Path $repo $d) "$stage\app\$d" -Recurse }
foreach ($f in 'artisan','composer.json','composer.lock') { Copy-Item (Join-Path $repo $f) "$stage\app\$f" }
if (Test-Path "$stage\app\public\hot") { Remove-Item "$stage\app\public\hot" }
# Never ship a developer's cached config/routes (they hold that machine's settings); only the .gitignore placeholder stays.
Get-ChildItem "$stage\app\bootstrap\cache" -File | Where-Object Name -ne '.gitignore' | Remove-Item
Remove-Item "$stage\app\database\*.sqlite" -ErrorAction SilentlyContinue
foreach ($d in 'storage\app\private\config','storage\app\public','storage\framework\cache\data','storage\framework\sessions','storage\framework\views','storage\logs') { New-Item -ItemType Directory -Force "$stage\app\$d" | Out-Null }
# The first KPI01 picture has no known licence, so it is not published; KPI01.svg replaces it.
if (Test-Path "$stage\app\public\images\kpi\KPI01.png") { Remove-Item "$stage\app\public\images\kpi\KPI01.png" }   # our own build output
Set-Content "$stage\app\VERSION" $Version -Encoding ascii -NoNewline
Set-Content "$stage\VERSION" $Version -Encoding ascii -NoNewline

# 3. Runtimes.
Expand-Archive (Join-Path $cache ($runtimes | ? Name -eq 'php').File) "$stage\php"
Expand-Archive (Join-Path $cache ($runtimes | ? Name -eq 'caddy').File) "$stage\caddy"
# Not needed to run the app (headers, debugger, sample ini files): smaller package, less to patch.
foreach ($x in 'dev','extras','php8embed.lib','php8phpdbg.dll','phpdbg.exe','deplister.exe','php.ini-development','php.ini-production') { Remove-Item "$stage\php\$x" -Recurse -Force -ErrorAction SilentlyContinue }
Copy-Item "$PSScriptRoot\runtime\php.ini" "$stage\php\php.ini"
New-Item -ItemType Directory -Force "$stage\runtime" | Out-Null
if (-not $SkipWinSW) { Copy-Item (Join-Path $cache ($runtimes | ? Name -eq 'winsw').File) "$stage\runtime\WinSW.exe" }
foreach ($f in 'rdu-supervisor.ps1','post-install.ps1','pre-uninstall.ps1','rdu-service.xml') { Copy-Item "$PSScriptRoot\runtime\$f" "$stage\runtime\$f" }
Copy-Item "$PSScriptRoot\runtime\rdu.cmd" "$stage\rdu.cmd"
Copy-Item $vcRedist "$stage\runtime\vc_redist.x64.exe"
Copy-Item "$repo\LICENSE" "$stage\LICENSE" -ErrorAction SilentlyContinue

# 4. composer install --no-dev with the PACKAGED php, so the lock file is checked against the PHP that will run it.
$phpExe = "$stage\php\php.exe"
$composer = (Get-Command composer -ErrorAction Stop).Source
$phar = if ($composer -match '\.(bat|cmd)$') { Join-Path (Split-Path $composer) 'composer.phar' } else { $composer }
$ini = "$stage\php\php.ini"
& $phpExe -c $ini -d "extension_dir=$stage\php\ext" -d "memory_limit=-1" $phar install --no-dev --optimize-autoloader --no-interaction --working-dir "$stage\app"
if ($LASTEXITCODE) { throw 'composer install failed' }
Get-ChildItem "$stage\app\vendor" -Recurse -Include 'tests','Tests','docs','.git' -Directory -ErrorAction SilentlyContinue | Remove-Item -Recurse -Force

# 5. A smoke test of the staged copy: it must boot with its own PHP and a throw-away data folder.
$smoke = Join-Path $dist 'smoke-data'
if (Test-Path $smoke) { Remove-Item $smoke -Recurse -Force }   # our own build output
New-Item -ItemType Directory -Force $smoke | Out-Null
$env:RDU_DATA_DIR = $smoke
foreach ($step in @(@('rdu:init-env'), @('migrate','--force'), @('db:seed','--class=RduIndicatorSeeder','--force'))) {
    & $phpExe -c $ini -d "extension_dir=$stage\php\ext" "$stage\app\artisan" @step
    if ($LASTEXITCODE) { throw "Smoke test failed at: artisan $($step -join ' ')" }
}
Remove-Item Env:\RDU_DATA_DIR; Remove-Item $smoke -Recurse -Force
Get-ChildItem "$stage\app\bootstrap\cache" -File | Where-Object Name -ne '.gitignore' | Remove-Item   # written by the smoke test
Write-Host "Staged: $stage ($([math]::Round((Get-ChildItem $stage -Recurse -File | Measure-Object Length -Sum).Sum / 1MB)) MB)"

# 6. The installer.
if ($SkipInstaller) { return }
if (-not $Iscc) {
    $Iscc = @("${env:ProgramFiles(x86)}\Inno Setup 6\ISCC.exe", "$env:ProgramFiles\Inno Setup 6\ISCC.exe", "$env:LOCALAPPDATA\Programs\Inno Setup 6\ISCC.exe") | ? { Test-Path $_ } | Select -First 1
}
if (-not $Iscc) { Write-Warning 'Inno Setup 6 (ISCC.exe) not found: staged only. Install it, or pass -Iscc <path>.'; return }
& $Iscc "/DAppVersion=$Version" "/DStageDir=$stage" "/DOutDir=$dist" "$PSScriptRoot\RDU.iss"
if ($LASTEXITCODE) { throw 'Inno Setup failed' }
$exe = Join-Path $dist "RDU-Setup-$Version.exe"
Write-Host "Installer: $exe  SHA-256: $((Get-FileHash $exe -Algorithm SHA256).Hash.ToLower())"
