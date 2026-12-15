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
	root * $($public -replace '\\','/')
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
    $args = @('-c', (Join-Path $InstallDir 'php\php.ini'),
              '-d', "extension_dir=$(Join-Path $InstallDir 'php\ext')",
              '-d', "error_log=$(Join-Path $logDir 'php-error.log')",
              '-d', "sys_temp_dir=$(Join-Path $DataDir 'tmp')",
              '-d', "upload_tmp_dir=$(Join-Path $DataDir 'tmp')",
              '-b', "127.0.0.1:$port")
    Start-Process -FilePath $php -ArgumentList $args -WorkingDirectory $public -WindowStyle Hidden -PassThru
}

function Start-Caddy {
    Start-Process -FilePath $caddy -ArgumentList @('run', '--config', $caddyfile, '--adapter', 'caddyfile') `
        -WorkingDirectory $InstallDir -WindowStyle Hidden -PassThru
}

$procs = @{}
try {
    Write-Log "starting: port=$Port workers=$Workers install=$InstallDir data=$DataDir"
    foreach ($i in 0..($Workers - 1)) { $procs["w$i"] = Start-Worker ($FirstWorkerPort + $i) }
    $procs['caddy'] = Start-Caddy

    while ($true) {
        Start-Sleep -Seconds 1
        foreach ($key in @($procs.Keys)) {
            if ($procs[$key].HasExited) {
                # A worker that reached its request limit is normal; anything else is worth a line in the log.
                Write-Log ("{0} exited with code {1}; restarting" -f $key, $procs[$key].ExitCode)
                $procs[$key] = if ($key -eq 'caddy') { Start-Caddy } else { Start-Worker ($FirstWorkerPort + [int]$key.Substring(1)) }
            }
        }
    }
}
finally {
    Write-Log 'stopping'
    foreach ($p in $procs.Values) { if ($p -and -not $p.HasExited) { Stop-Process -Id $p.Id -Force -ErrorAction SilentlyContinue } }
}
