<# Run by the uninstaller. Removes the service and the firewall rule. The data folder is NEVER deleted here. #>
param([Parameter(Mandatory)] [string] $InstallDir)
$svcExe = Join-Path $InstallDir 'service\RDU-Service.exe'
if (Test-Path $svcExe) { & $svcExe stop 2>$null | Out-Null; & $svcExe uninstall 2>$null | Out-Null }
& netsh advfirewall firewall delete rule name="RDU Dashboard" 2>$null | Out-Null
exit 0
