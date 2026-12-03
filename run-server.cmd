@echo off
setlocal

set "JAVA_HOME=C:\Program Files\Eclipse Adoptium\jdk-17.0.19.10-hotspot"
set "SERVER_DIR=%~dp0server"
set "SERVER_JAR=target\rongthanonline-0.0.1-SNAPSHOT.jar"

if not exist "%JAVA_HOME%\bin\java.exe" (
    echo Khong tim thay Java 17 tai:
    echo %JAVA_HOME%
    pause
    exit /b 1
)

cd /d "%SERVER_DIR%"

if not exist "%SERVER_JAR%" (
    echo Khong tim thay file server: %SERVER_JAR%
    echo Hay build lai project truoc khi chay.
    pause
    exit /b 1
)

echo Dang khoi dong Rong Than Online Server...
"%JAVA_HOME%\bin\java.exe" -jar "%SERVER_JAR%"

pause
