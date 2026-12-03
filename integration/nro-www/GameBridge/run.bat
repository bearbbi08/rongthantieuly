@echo off
setlocal EnableExtensions DisableDelayedExpansion

if not exist "%~dp0run-nro-www.cmd" (
    echo [THIEU] "%~dp0run-nro-www.cmd"
    echo Chep run.bat va run-nro-www.cmd cung vao thu muc server cua NRO.
    if /i not "%~1"=="--check" pause
    exit /b 1
)

if /i "%~1"=="--check" goto :check
call "%~dp0run-nro-www.cmd"
set "NRO_EXIT_CODE=%ERRORLEVEL%"
if not "%NRO_EXIT_CODE%"=="0" (
    echo.
    echo NRO dung voi ma loi %NRO_EXIT_CODE%. Xem dong loi phia tren.
    if exist "%~dp0log\nro-startup.log" (
        echo Nhat ky Spring Boot: "%~dp0log\nro-startup.log"
        echo Tim dong Caused by: hoac Description: trong nhat ky.
    )
    pause
)
exit /b %NRO_EXIT_CODE%

:check
call "%~dp0run-nro-www.cmd" --check
exit /b %ERRORLEVEL%
