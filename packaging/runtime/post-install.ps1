<#
 Run by the installer, elevated, after the files are copied (ADR 0005). Safe to run again for an upgrade:
 an existing .env, SQLite file and HOSxP settings are kept; only migrations and the service are refreshed.
 Exit code 0 = ready, anything else = the message on the last line says why.
#>
param(
    [Parameter(Mandatory)] [string] $InstallDir,
    [Parameter(Mandatory)] [string] $DataDir,
    [int] $Port = 80,
    [string] $PreviousVersion = ''   # read by the installer from the old VERSION file before it was replaced; empty = first install
)
$ErrorActionPreference = 'Stop'
[Console]::OutputEncoding = [System.Text.Encoding]::UTF8   # artisan prints Thai; without this the log shows mojibake
$serviceName = 'RDUDashboard'
$log = Join-Path $DataDir 'logs\install.log'

function Say([string] $m) { Write-Host $m; if (Test-Path (Split-Path $log)) { Add-Content $log ("{0} {1}" -f (Get-Date -Format 's'), $m) -Encoding utf8 } }
# The installer shows last-error.txt in its error box, so the person installing sees the cause without opening the log.
function Fail([string] $m) { Say "ERROR: $m"; try { Set-Content (Join-Path $DataDir 'logs\last-error.txt') $m -Encoding ascii } catch { }; exit 1 }
function PortBusy([int] $p) { [bool](Get-NetTCPConnection -State Listen -LocalPort $p -ErrorAction SilentlyContinue) }

# --- Update safety (docs/plans/update-flow.md section 2) -------------------------------------------------------------
# Before anything is migrated, the app database and .env are copied to <data>\backups. If the migration fails the database
# is put back. The program files of the new version cannot be put back from here: the message tells the person to run the
# previous installer over them.
$backupDir  = Join-Path $DataDir 'backups'
$keepBackups = 5
$dbFile     = Join-Path $DataDir 'rdu.sqlite'
$restoreMark = Join-Path $DataDir 'logs\last-restore.txt'

function Backup-AppData([string] $fromVersion) {
    # A first install has no database yet, and an install on PostgreSQL keeps its data outside this folder.
    if (-not (Test-Path $dbFile)) { return $null }
    New-Item -ItemType Directory -Force $backupDir | Out-Null
    # The database runs in WAL mode: fold anything still in the -wal file into the main file first, or a service that was
    # killed rather than stopped would leave recent writes out of the copy. A failure here only means the copy may be
    # a little behind; it is logged, never fatal.
    try {
        $env:RDU_BACKUP_DB = $dbFile
        $php = Join-Path $InstallDir 'php\php.exe'
        & $php -c (Join-Path $InstallDir 'php\php.ini') -d "extension_dir=$(Join-Path $InstallDir 'php\ext')" -r '$p = new PDO("sqlite:".getenv("RDU_BACKUP_DB")); $p->exec("PRAGMA wal_checkpoint(TRUNCATE)");' 2>$null | Out-Null
    } catch { Say "Could not fold the write-ahead log into the database before the backup: $($_.Exception.Message)" }
    finally { Remove-Item Env:\RDU_BACKUP_DB -ErrorAction SilentlyContinue }
    $stamp = Get-Date -Format 'yyyyMMdd-HHmmss'
    $tag   = if ($fromVersion) { $fromVersion } else { 'unknown' }
    $copy  = Join-Path $backupDir ("rdu-{0}-{1}.sqlite" -f $tag, $stamp)
    Copy-Item $dbFile $copy -Force
    $envCopy = $null
    if (Test-Path (Join-Path $DataDir '.env')) { $envCopy = Join-Path $backupDir ("env-{0}-{1}.bak" -f $tag, $stamp); Copy-Item (Join-Path $DataDir '.env') $envCopy -Force }
    # Copy-Item keeps the source's modified time; the pruning below and the version page both read it as "when this backup was made".
    foreach ($f in $copy, $envCopy) { if ($f) { (Get-Item $f).LastWriteTime = Get-Date } }
    # Keep the newest few; older pairs go. Only files this script wrote (rdu-*.sqlite, env-*.bak) are ever touched.
    foreach ($pattern in 'rdu-*.sqlite', 'env-*.bak') {
        Get-ChildItem $backupDir -Filter $pattern -File | Sort-Object LastWriteTime -Descending | Select-Object -Skip $keepBackups | Remove-Item -Force
    }
    Say "Backed up the database to $copy"
    return $copy
}

function Restore-AppData([string] $copy) {
    if (-not $copy -or -not (Test-Path $copy)) { return $false }
    foreach ($ext in '-wal', '-shm') { Remove-Item "$dbFile$ext" -ErrorAction SilentlyContinue }   # leftovers of the failed run
    Copy-Item $copy $dbFile -Force
    Set-Content $restoreMark (Split-Path $copy -Leaf) -Encoding ascii
    Say "Restored the database from $copy"
    return $true
}

try {
    Remove-Item (Join-Path $DataDir 'logs\last-error.txt') -ErrorAction SilentlyContinue   # our own marker from an earlier failed run
    Remove-Item $restoreMark -ErrorAction SilentlyContinue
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

    # 2b. The service is stopped, so nothing writes the database any more: take the safety copy now.
    $backupCopy = Backup-AppData $PreviousVersion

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
    if ((Artisan @('migrate', '--force')) -ne 0) {
        [void](Restore-AppData $backupCopy)
        Fail 'Could not prepare the database.'
    }
    if ((Artisan @('db:seed', '--class=RduIndicatorSeeder', '--force')) -ne 0) {
        [void](Restore-AppData $backupCopy)
        Fail 'Could not load the indicator list.'
    }
    # Compiled pages live in the data folder, which an update keeps. Laravel only recompiles a page when its source file is
    # newer, and the installer gives files the time they were built, so pages compiled by the old version would be reused
    # and call code that no longer exists (a 500 after the first update). A failure here changes nothing worth stopping for.
    if ((Artisan @('view:clear')) -ne 0) { Say 'Could not clear the compiled pages; remove storage\framework\views\*.php by hand if a page shows an error.' }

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

    # Fixed key order and plain ASCII: the installer's own script reads "port" back from this file. installed_at is the
    # first install and stays; version / previous_version / updated_at feed the "รุ่นของระบบ" page.
    $installJson = Join-Path $DataDir 'install.json'
    $firstInstalled = Get-Date -Format 's'
    if (Test-Path $installJson) {
        try { $old = Get-Content $installJson -Raw | ConvertFrom-Json; if ($old.installed_at) { $firstInstalled = [string] $old.installed_at } } catch { }
    }
    $newVersion = ''
    $versionFile = Join-Path $InstallDir 'VERSION'
    if (Test-Path $versionFile) { $newVersion = (Get-Content $versionFile -Raw).Trim() }
    $updatedAt = ''
    $prevForRecord = $PreviousVersion
    if ($PreviousVersion -and $PreviousVersion -ne $newVersion) { $updatedAt = Get-Date -Format 's' }
    elseif (Test-Path $installJson) {
        # A repair or re-run of the same version: keep the record of the last real update instead of blanking it.
        try { $old = Get-Content $installJson -Raw | ConvertFrom-Json; $prevForRecord = [string] $old.previous_version; $updatedAt = [string] $old.updated_at } catch { $prevForRecord = '' }
    }
    else { $prevForRecord = '' }
    Set-Content $installJson ('{{"port":{0},"url":"{1}","installed_at":"{2}","version":"{3}","previous_version":"{4}","updated_at":"{5}"}}' -f $Port, $url, $firstInstalled, $newVersion, $prevForRecord, $updatedAt) -Encoding ascii
    Say "READY $url"
    exit 0
}
catch { Fail $_.Exception.Message }
