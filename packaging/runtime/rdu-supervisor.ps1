<#
 RDU Dashboard supervisor (ADR 0005). Windows PowerShell 5.1, no extra modules.
 Started by the Windows Service wrapper (WinSW). Runs N php-cgi workers plus Caddy, and restarts any that dies.
 php-cgi serves one request at a time, so several run side by side; Caddy retries another worker when one is gone.
 Stopping the service stops this script, and its `finally` block stops the children.
#>
param(
    [Parameter(Mandatory)] [string] $InstallDir,   # ...\RDU            (program files, replaced on upgrade)
    [Parameter(Mandatory)] [string] $DataDir,      # ...\ProgramData\RDU (.env, SQLite, storage, logs; kept on upgrade)
    [int] $Port = 80,
    [int] $Workers = 4,
    [int] $FirstWorkerPort = 9101,
    [int] $MaxRequestsPerWorker = 500              # a worker exits after this many requests; the loop below restarts it
)

$ErrorActionPreference = 'Stop'
$php    = Join-Path $InstallDir 'php\php-cgi.exe'
$caddy  = Join-Path $InstallDir 'caddy\caddy.exe'
$public = Join-Path $InstallDir 'app\public'
$logDir = Join-Path $DataDir 'logs'
New-Item -ItemType Directory -Force $logDir, (Join-Path $DataDir 'tmp'), (Join-Path $DataDir 'caddy') | Out-Null
$log = Join-Path $logDir 'supervisor.log'

function Q([string] $value) { '"' + $value + '"' }

function Write-Log([string] $message) {
    if ((Test-Path $log) -and (Get-Item $log).Length -gt 2MB) { Move-Item $log "$log.1" -Force }
    Add-Content -Path $log -Value ("{0} {1}" -f (Get-Date -Format 's'), $message)
}

# Everything the app and its tools need to find the data folder.
$env:RDU_DATA_DIR            = $DataDir
$env:PHPRC                   = Join-Path $InstallDir 'php'
$env:XDG_DATA_HOME           = Join-Path $DataDir 'caddy'
$env:XDG_CONFIG_HOME         = Join-Path $DataDir 'caddy'

$upstreams = (0..($Workers - 1)) | ForEach-Object { "127.0.0.1:$($FirstWorkerPort + $_)" }
$caddyfile = Join-Path $DataDir 'Caddyfile'
@"
{
	admin off
	auto_https off
	log {
		output file "$($logDir -replace '\\','/')/caddy.log" {
			roll_size 5MiB
			roll_keep 3
		}
		level WARN
	}
}
:$Port {
	root * "$($public -replace '\\','/')"
	encode gzip
	php_fastcgi $($upstreams -join ' ') {
		lb_policy least_conn
		lb_try_duration 3s
		lb_try_interval 100ms
		fail_duration 10s
		max_fails 1
	}
	file_server
}
"@ | Set-Content -Path $caddyfile -Encoding ascii

function Start-Worker([int] $port) {
    # Different limits per worker, so they do not all recycle in the same second (that gave 1% failed requests in a load test).
    $env:PHP_FCGI_MAX_REQUESTS = "$($MaxRequestsPerWorker + 137 * ($port - $FirstWorkerPort))"
    # Start-Process (Windows PowerShell 5.1) joins the array with spaces and adds no quotes, and the install folder is
    # "C:\Program Files\RDU Dashboard", so every value that holds a path is quoted here.
    $procArgs = @('-c', (Q (Join-Path $InstallDir 'php\php.ini')),
              '-d', (Q "extension_dir=$(Join-Path $InstallDir 'php\ext')"),
              '-d', (Q "error_log=$(Join-Path $logDir 'php-error.log')"),
              '-d', (Q "sys_temp_dir=$(Join-Path $DataDir 'tmp')"),
              '-d', (Q "upload_tmp_dir=$(Join-Path $DataDir 'tmp')"),
              '-b', "127.0.0.1:$port")
    Start-Process -FilePath $php -ArgumentList $procArgs -WorkingDirectory $public -WindowStyle Hidden -PassThru
}

function Start-Caddy {
    Start-Process -FilePath $caddy -ArgumentList @('run', '--config', (Q $caddyfile), '--adapter', 'caddyfile') `
        -WorkingDirectory $InstallDir -WindowStyle Hidden -PassThru
}

# Check-in to the installation registry (ADR 0007): every 2 hours, first a minute after the service starts. It runs beside the loop and its
# failure changes nothing; the app itself decides whether there is anything to send.
function Start-CheckIn {
    try {
        $checkInArgs = @('-c', (Q (Join-Path $InstallDir 'php\php.ini')),
                         '-d', (Q "extension_dir=$(Join-Path $InstallDir 'php\ext')"),
                         (Q (Join-Path $InstallDir 'app\artisan')), 'rdu:check-in')
        Start-Process -FilePath (Join-Path $InstallDir 'php\php.exe') -ArgumentList $checkInArgs -WindowStyle Hidden | Out-Null
    }
    catch { Write-Log "check-in could not start: $($_.Exception.Message)" }
}
$nextCheckIn = (Get-Date).AddMinutes(1)

# MOPH ALERT: the app decides whether this month's message is due (day, time, already sent); this only wakes it every 5 minutes.
# It runs beside the loop and its failure changes nothing.
function Start-Alert {
    try {
        $alertArgs = @('-c', (Q (Join-Path $InstallDir 'php\php.ini')),
                       '-d', (Q "extension_dir=$(Join-Path $InstallDir 'php\ext')"),
                       (Q (Join-Path $InstallDir 'app\artisan')), 'rdu:send-alert')
        Start-Process -FilePath (Join-Path $InstallDir 'php\php.exe') -ArgumentList $alertArgs -WindowStyle Hidden | Out-Null
    }
    catch { Write-Log "send-alert could not start: $($_.Exception.Message)" }
}
$nextAlert = (Get-Date).AddMinutes(2)

$procs = @{}; $fails = @{}; $startedAt = @{}; $nextTry = @{}
function Start-One([string] $key) {
    $procs[$key] = if ($key -eq 'caddy') { Start-Caddy } else { Start-Worker ($FirstWorkerPort + [int]$key.Substring(1)) }
    $startedAt[$key] = Get-Date
}
try {
    Write-Log "starting: port=$Port workers=$Workers install=$InstallDir data=$DataDir"
    foreach ($i in 0..($Workers - 1)) { $fails["w$i"] = 0; Start-One "w$i" }
    $fails['caddy'] = 0; Start-One 'caddy'

    while ($true) {
        Start-Sleep -Seconds 1
        if ((Get-Date) -ge $nextCheckIn) { Start-CheckIn; $nextCheckIn = (Get-Date).AddHours(2) }
        if ((Get-Date) -ge $nextAlert) { Start-Alert; $nextAlert = (Get-Date).AddMinutes(5) }
        foreach ($key in @($procs.Keys)) {
            if (-not $procs[$key].HasExited) {
                if (((Get-Date) - $startedAt[$key]).TotalSeconds -gt 30) { $fails[$key] = 0 }   # it has been healthy for a while
                continue
            }
            if ($nextTry[$key] -and (Get-Date) -lt $nextTry[$key]) { continue }
            # A worker that reached its request limit is normal; one that dies at once, again and again, is not: wait longer each time.
            $lived = ((Get-Date) - $startedAt[$key]).TotalSeconds
            $fails[$key] = if ($lived -lt 10) { $fails[$key] + 1 } else { 0 }
            $wait = [Math]::Min(30, [Math]::Pow(2, $fails[$key]))
            $nextTry[$key] = (Get-Date).AddSeconds($wait)
            Write-Log ("{0} exited with code {1} after {2:n0}s; restarting{3}" -f $key, $procs[$key].ExitCode, $lived, $(if ($fails[$key] -gt 1) { " (attempt $($fails[$key]), next wait ${wait}s)" } else { '' }))
            Start-One $key
        }
    }
}
finally {
    Write-Log 'stopping'
    foreach ($p in $procs.Values) { if ($p -and -not $p.HasExited) { Stop-Process -Id $p.Id -Force -ErrorAction SilentlyContinue } }
}
