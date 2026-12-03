@echo off
setlocal EnableExtensions DisableDelayedExpansion
cd /d "%~dp0.." || exit /b 1
set "NRO_JAVA=java.exe"
if defined JAVA_HOME if exist "%JAVA_HOME%\bin\java.exe" set "NRO_JAVA=%JAVA_HOME%\bin\java.exe"
"%NRO_JAVA%" -Djava.awt.headless=true -jar "%~dp0nro-power.jar" %*
exit /b %ERRORLEVEL%
