<#
 Run by the installer, elevated, after the files are copied (ADR 0005). Safe to run again for an upgrade:
 an existing .env, SQLite file and HOSxP settings are kept; only migrations and the service are refreshed.
 Exit code 0 = ready, anything else = the message on the last line says why.
#>
param(
    [Parameter(Mandatory)] [string] $InstallDir,
    [Parameter(Mandatory)] [string] $DataDir,
    [int] $Port = 80
)
$ErrorActionPreference = 'Stop'
[Console]::OutputEncoding = [System.Text.Encoding]::UTF8   # artisan prints Thai; without this the log shows mojibake
$serviceName = 'RDUDashboard'
$log = Join-Path $DataDir 'logs\install.log'

function Say([string] $m) { Write-Host $m; if (Test-Path (Split-Path $log)) { Add-Content $log ("{0} {1}" -f (Get-Date -Format 's'), $m) -Encoding utf8 } }
# The installer shows last-error.txt in its error box, so the person installing sees the cause without opening the log.
function Fail([string] $m) { Say "ERROR: $m"; try { Set-Content (Join-Path $DataDir 'logs\last-error.txt') $m -Encoding ascii } catch { }; exit 1 }
function PortBusy([int] $p) { [bool](Get-NetTCPConnection -State Listen -LocalPort $p -ErrorAction SilentlyContinue) }

try {
    Remove-Item (Join-Path $DataDir 'logs\last-error.txt') -ErrorAction SilentlyContinue   # our own marker from an earlier failed run
    # 1. Data folders. Administrators and SYSTEM only: the folder holds .env (APP_KEY) and the HOSxP connection.
    foreach ($d in 'logs','tmp','storage\app\private\config','storage\app\public','storage\framework\cache\data','storage\framework\sessions','storage\framework\views','storage\logs') {
        New-Item -ItemType Directory -Force (Join-Path $DataDir $d) | Out-Null
    }
    & icacls $DataDir /inheritance:r /grant:r 'SYSTEM:(OI)(CI)F' 'BUILTIN\Administrators:(OI)(CI)F' | Out-Null

    # 2. Stop the old service first (upgrade), so its port is free and its files are not locked.
    $svcExe = Join-Path $InstallDir 'service\RDU-Service.exe'
    if (Test-Path $svcExe) {
        & $svcExe stop 2>$null | Out-Null
        & $svcExe uninstall 2>$null | Out-Null
        Start-Sleep -Seconds 2
    }

    # 3. Port: the one asked for, else 8080 when 80 is taken by something else (IIS, XAMPP ...).
    if (PortBusy $Port) {
        if ($Port -eq 80 -and -not (PortBusy 8080)) { Say 'Port 80 is in use; using 8080.'; $Port = 8080 }
        else { Fail "Port $Port is already in use by another program. Choose another port and run the installer again." }
    }

    # PHP needs Microsoft's Visual C++ runtime. 1638 = a newer one is already there; 3010 = installed, reboot later.
    $vc = Join-Path $InstallDir 'runtime\vc_redist.x64.exe'
    if (Test-Path $vc) {
        $code = (Start-Process $vc -ArgumentList '/install', '/quiet', '/norestart' -Wait -PassThru).ExitCode
        if ($code -notin 0, 1638, 3010) { Fail "The Microsoft Visual C++ runtime could not be installed (code $code)." }
        Say "Visual C++ runtime ready (code $code)."
    }

    # 4. App configuration + database. artisan runs as separate processes so each one sees the .env written before it.
    $env:RDU_DATA_DIR = $DataDir
    $phpExe  = Join-Path $InstallDir 'php\php.exe'
    $artisan = Join-Path $InstallDir 'app\artisan'
    function Artisan([string[]] $a) {
        $ErrorActionPreference = 'Continue'   # PHP's stderr must not abort the script; the exit code decides
        $out = & $phpExe -c (Join-Path $InstallDir 'php\php.ini') -d "extension_dir=$(Join-Path $InstallDir 'php\ext')" $artisan @a 2>&1
        $out | ForEach-Object { Say "$_" }
        return $LASTEXITCODE
    }
    $hostName = $env:COMPUTERNAME.ToLower()
    $url = if ($Port -eq 80) { "http://$hostName" } else { "http://${hostName}:$Port" }
    if ((Artisan @('rdu:init-env', "--url=$url")) -ne 0) { Fail 'Could not create the configuration file.' }
    if ((Artisan @('migrate', '--force')) -ne 0)         { Fail 'Could not prepare the database.' }
    if ((Artisan @('db:seed', '--class=RduIndicatorSeeder', '--force')) -ne 0) { Fail 'Could not load the indicator list.' }

    # 5. Windows Service (WinSW) that runs the supervisor, starts at boot and restarts itself.
    $svcDir = Join-Path $InstallDir 'service'
    New-Item -ItemType Directory -Force $svcDir | Out-Null
    Copy-Item (Join-Path $InstallDir 'runtime\WinSW.exe') $svcExe -Force
    (Get-Content (Join-Path $InstallDir 'runtime\rdu-service.xml') -Raw).
        Replace('@INSTALL_DIR@', $InstallDir.TrimEnd('\')).Replace('@DATA_DIR@', $DataDir.TrimEnd('\')).Replace('@PORT@', "$Port") |
        Set-Content (Join-Path $svcDir 'RDU-Service.xml') -Encoding utf8
    & $svcExe install | Out-Null
    if ($LASTEXITCODE -ne 0) { Fail 'Could not register the Windows service.' }

    # 6. Firewall: the clinic's other computers must reach it.
    & netsh advfirewall firewall delete rule name="RDU Dashboard" 2>$null | Out-Null
    & netsh advfirewall firewall add rule name="RDU Dashboard" dir=in action=allow protocol=TCP localport=$Port profile=domain,private | Out-Null

    & $svcExe start | Out-Null
    if ($LASTEXITCODE -ne 0) { Fail 'The service was registered but did not start. See the logs folder.' }

    # 7. Wait until it answers.
    $up = $false
    foreach ($i in 1..30) {
        try { if ((Invoke-WebRequest "http://127.0.0.1:$Port/login" -UseBasicParsing -TimeoutSec 5).StatusCode -eq 200) { $up = $true; break } } catch { }
        Start-Sleep -Seconds 1
    }
    if (-not $up) { Fail 'The service started but the web page does not answer. See the logs folder.' }

    # Fixed key order and plain ASCII: the installer's own script reads "port" back from this file.
    Set-Content (Join-Path $DataDir 'install.json') ('{{"port":{0},"url":"{1}","installed_at":"{2}"}}' -f $Port, $url, (Get-Date -Format 's')) -Encoding ascii
    Say "READY $url"
    exit 0
}
catch { Fail $_.Exception.Message }
