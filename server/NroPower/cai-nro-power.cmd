@echo off
setlocal EnableExtensions DisableDelayedExpansion
powershell.exe -NoLogo -NoProfile -ExecutionPolicy Bypass -File "%~dp0nro-power-setup.ps1" %*
set "NRO_SETUP_RESULT=%ERRORLEVEL%"
echo(
pause
exit /b %NRO_SETUP_RESULT%
