@echo off
setlocal EnableExtensions DisableDelayedExpansion
chcp 65001 >nul

set "NRO_CHECK_XAMPP=C:\xampp"
set /p "NRO_CHECK_XAMPP=Thu muc XAMPP (Enter = C:\xampp): "
set "NRO_CHECK_XAMPP=%NRO_CHECK_XAMPP:"=%"
if not exist "%NRO_CHECK_XAMPP%\php\php.exe" (
    echo Khong tim thay php.exe. Chay lai va nhap dung thu muc XAMPP.
    pause
    exit /b 1
)
"%NRO_CHECK_XAMPP%\php\php.exe" "%~dp0KIEM_TRA_NRO.php" "%NRO_CHECK_XAMPP%"
pause
