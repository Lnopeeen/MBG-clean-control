@echo off
title MBG Clean Control - Local Server
cd /d "%~dp0"

echo ========================================================
echo   MBG Clean Control - Forward Chaining Expert System
echo ========================================================
echo.

set "PHP_EXE="

where php >nul 2>&1
if %ERRORLEVEL%==0 (
    set "PHP_EXE=php"
)

if "%PHP_EXE%"=="" (
    for /d %%D in ("C:\laragon\bin\php\php-*") do (
        if exist "%%D\php.exe" set "PHP_EXE=%%D\php.exe"
    )
)

if "%PHP_EXE%"=="" (
    if exist "C:\xampp\php\php.exe" set "PHP_EXE=C:\xampp\php\php.exe"
)

if "%PHP_EXE%"=="" (
    echo [ERROR] PHP tidak ditemukan di PATH, Laragon, maupun XAMPP.
    echo Pastikan Laragon atau XAMPP sudah terpasang di komputer ini.
    pause
    exit /b 1
)

echo Menggunakan PHP: %PHP_EXE%
echo Membuka browser ke http://127.0.0.1:8080/index.php?page=denah ...
echo.
echo [INFO] Jangan tutup jendela ini selama website sedang digunakan.
echo        Tekan Ctrl+C untuk menghentikan server.
echo.

start "" "http://127.0.0.1:8080/index.php?page=denah"
"%PHP_EXE%" -S 127.0.0.1:8080
pause

