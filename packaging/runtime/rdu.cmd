@echo off
rem Runs php artisan for the installed RDU Dashboard, e.g.:   rdu rdu:setup-code     rdu rdu:setup-reopen
rem Open an Administrator Command Prompt first: the data folder is readable by administrators only.
if "%RDU_DATA_DIR%"=="" set "RDU_DATA_DIR=%ProgramData%\RDU"
"%~dp0php\php.exe" -c "%~dp0php\php.ini" -d extension_dir="%~dp0php\ext" "%~dp0app\artisan" %*
