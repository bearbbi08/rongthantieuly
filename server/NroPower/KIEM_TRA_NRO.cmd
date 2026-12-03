@echo off
setlocal EnableExtensions DisableDelayedExpansion
powershell.exe -NoLogo -NoProfile -ExecutionPolicy Bypass -File "%~dp0KIEM_TRA_NRO.ps1" %*
set "NRO_RESULT=%ERRORLEVEL%"
pause
exit /b %NRO_RESULT%
