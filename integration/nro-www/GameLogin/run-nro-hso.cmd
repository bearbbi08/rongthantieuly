@echo off
setlocal
cd /d "%~dp0" || exit /b 1

set "NRO_ORIGINAL=target\rongthanonline-0.0.1-SNAPSHOT.jar"
if not exist "%NRO_ORIGINAL%" (
    echo Khong tim thay %NRO_ORIGINAL%. Dat file nay trong thu muc server cua NRO.
    exit /b 1
)
if not exist "nro-hso\nro-hso.jar" (
    echo Chua giai nen thu muc nro-hso canh file chay.
    exit /b 1
)
if not exist "nro-hso\config.properties" (
    echo Sao chep nro-hso\config.properties.example thanh nro-hso\config.properties va dien thong tin.
    exit /b 1
)
if not exist "resources\json\SkillPaint.json" (
    echo Thieu thu muc resources cua goi NRO goc.
    exit /b 1
)

set "JAVA_NRO=java"
if defined JAVA_HOME if exist "%JAVA_HOME%\bin\java.exe" set "JAVA_NRO=%JAVA_HOME%\bin\java.exe"
set "LOADER_PATH=./nro-hso/nro-hso.jar"
set "LOADER_MAIN=com.beemobi.rongthanonline.auth.NroHsoLauncher"

"%JAVA_NRO%" -Dfile.encoding=UTF-8 -Djava.awt.headless=false -cp "%NRO_ORIGINAL%" org.springframework.boot.loader.PropertiesLauncher --spring.config.additional-location=file:./nro-hso/config.properties --server.address=127.0.0.1
exit /b %ERRORLEVEL%
