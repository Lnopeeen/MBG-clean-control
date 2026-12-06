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
echo Alamat website: http://127.0.0.1:8081/index.php?page=denah
echo.

set "SITE_URL=http://127.0.0.1:8081/index.php?page=denah"
set "HEALTH_URL=http://127.0.0.1:8081/login.php"

powershell -NoProfile -Command "try { $response = Invoke-WebRequest -Uri '%HEALTH_URL%' -UseBasicParsing -TimeoutSec 2; if ($response.Content -match 'MBG Clean Control') { exit 0 } } catch { }; exit 1" >nul 2>&1
if not errorlevel 1 (
    echo [INFO] Website sudah berjalan. Membuka browser...
    start "" "%SITE_URL%"
    exit /b 0
)

netstat -ano | findstr /R /C:":8081 .*LISTENING" >nul
if not errorlevel 1 (
    echo [ERROR] Port 8081 sedang dipakai aplikasi lain.
    echo Tutup aplikasi tersebut atau minta bantuan untuk mengganti port website.
    pause
    exit /b 1
)

echo Menjalankan server lokal...
start "MBG Clean Control - Server" /min "%PHP_EXE%" -S 127.0.0.1:8081 -t "%~dp0"

set "SERVER_READY="
for /L %%I in (1,1,20) do (
    powershell -NoProfile -Command "try { $response = Invoke-WebRequest -Uri '%HEALTH_URL%' -UseBasicParsing -TimeoutSec 1; if ($response.Content -match 'MBG Clean Control') { exit 0 } } catch { }; exit 1" >nul 2>&1
    if not errorlevel 1 set "SERVER_READY=1"
    if defined SERVER_READY goto :server_ready
    timeout /t 1 /nobreak >nul
)

echo [ERROR] Server gagal dijalankan. Periksa jendela server PHP.
pause
exit /b 1

:server_ready
echo Membuka website di browser...
start "" "%SITE_URL%"
echo [INFO] Server berjalan di jendela yang diminimalkan. Tutup jendela itu untuk menghentikannya.
exit /b 0

