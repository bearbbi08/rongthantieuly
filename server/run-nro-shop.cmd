@echo off
setlocal EnableExtensions DisableDelayedExpansion
cd /d "%~dp0" || exit /b 1

set "NRO_ORIGINAL=target\rongthanonline-0.0.1-SNAPSHOT.jar"
set "NRO_MISSING=0"
echo [NRO] Thu muc server: "%CD%"
for %%F in (
    "%NRO_ORIGINAL%"
    "resources\json\SkillPaint.json"
    "nro-live-shops.jar"
    "nro-hso\nro-hso.jar"
    "nro-hso\config.properties"
    "nro-web-ops\nro-web-ops.jar"
    "nro-web-ops\web-ops.properties"
) do call :check_file "%%~F"

set "JAVA_NRO=java.exe"
if defined JAVA_HOME if exist "%JAVA_HOME%\bin\java.exe" set "JAVA_NRO=%JAVA_HOME%\bin\java.exe"

if "%NRO_MISSING%"=="1" exit /b 1
call :check_java
if errorlevel 1 exit /b 1
if /i "%~1"=="--check" goto :check_only

call :check_shop_bridge
if errorlevel 1 exit /b 1

echo [NRO] Nhat ky Spring Boot: "%CD%\log\nro-startup.log"
"%JAVA_NRO%" -Dfile.encoding=UTF-8 -Djava.awt.headless=false "-Dloader.path=./nro-live-shops.jar,./nro-web-ops/nro-web-ops.jar,./nro-hso/nro-hso.jar" "-Dloader.main=com.beemobi.rongthanonline.shop.WebNpcLauncher" -cp "%NRO_ORIGINAL%" org.springframework.boot.loader.PropertiesLauncher --spring.config.additional-location=file:./nro-hso/config.properties,file:./nro-web-ops/web-ops.properties --server.address=127.0.0.1 --logging.file.name=./log/nro-startup.log %*
exit /b %ERRORLEVEL%

:check_file
if exist "%~1" if not exist "%~1\" (
    echo [OK] %~1
    exit /b 0
)
echo [THIEU] %~1
set "NRO_MISSING=1"
exit /b 1

:check_only
call :check_shop_bridge
if errorlevel 1 exit /b 1
"%JAVA_NRO%" -Dnro.npc.check=true "-Dloader.path=./nro-live-shops.jar,./nro-web-ops/nro-web-ops.jar,./nro-hso/nro-hso.jar" "-Dloader.main=com.beemobi.rongthanonline.shop.WebNpcLauncher" -cp "%NRO_ORIGINAL%" org.springframework.boot.loader.PropertiesLauncher
exit /b %ERRORLEVEL%

:check_java
set "NRO_JAVA_VERSION="
set "NRO_JAVA_MAJOR="
set "NRO_JAVA_LOG=%TEMP%\nro-java-%RANDOM%-%RANDOM%.tmp"
"%JAVA_NRO%" -version > "%NRO_JAVA_LOG%" 2>&1
if errorlevel 1 goto :java_error
for /f "usebackq tokens=1-3" %%A in ("%NRO_JAVA_LOG%") do if /i "%%B"=="version" if not defined NRO_JAVA_VERSION set "NRO_JAVA_VERSION=%%~C"
del /q "%NRO_JAVA_LOG%" >nul 2>&1
if not defined NRO_JAVA_VERSION goto :java_error
for /f "tokens=1 delims=.-+" %%V in ("%NRO_JAVA_VERSION%") do set "NRO_JAVA_MAJOR=%%V"
if not defined NRO_JAVA_MAJOR goto :java_error
for /f "delims=0123456789" %%V in ("%NRO_JAVA_MAJOR%") do goto :java_error
if %NRO_JAVA_MAJOR% LSS 17 (
    echo [LOI] Java %NRO_JAVA_VERSION%. NRO can Java 17 tro len. Kiem tra JAVA_HOME va PATH.
    exit /b 1
)
echo [OK] Java %NRO_JAVA_VERSION% - "%JAVA_NRO%"
exit /b 0

:java_error
if exist "%NRO_JAVA_LOG%" del /q "%NRO_JAVA_LOG%" >nul 2>&1
echo [LOI] Khong doc duoc phien ban tu "%JAVA_NRO%". Kiem tra Java 17, JAVA_HOME va PATH.
exit /b 1

:check_shop_bridge
"%JAVA_NRO%" -cp "nro-live-shops.jar" com.beemobi.rongthanonline.shop.WebShopBridgeCheck "nro-hso\nro-hso.jar"
exit /b %ERRORLEVEL%
