@echo off
setlocal
cd /d "%~dp0"
if not exist "app\config.php" copy /y "app\config.sample.php" "app\config.php" >nul
set "PHP=C:\xampp\php\php.exe"
set "MYSQL=C:\xampp\mysql\bin\mysql.exe"
if not exist "%PHP%" (
  echo [X] PHP XAMPP tidak dijumpai di %PHP%
  pause & exit /b 1
)
if not exist "%MYSQL%" (
  echo [X] MySQL XAMPP tidak dijumpai di %MYSQL%
  pause & exit /b 1
)
"%MYSQL%" -u root -e "SELECT 1" >nul 2>nul
if errorlevel 1 (
  echo [X] MySQL belum berjalan. Buka XAMPP Control Panel dan tekan Start pada MySQL.
  pause & exit /b 1
)
echo [1] Cipta semula pangkalan data zz_etiketjoc (data dummy sahaja)...
"%MYSQL%" -u root -e "DROP DATABASE IF EXISTS `zz_etiketjoc`; CREATE DATABASE `zz_etiketjoc` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"
if errorlevel 1 ( echo [X] Gagal cipta DB & pause & exit /b 1 )
echo [2] Import struktur jadual (sql\schema.sql)...
"%MYSQL%" -u root --default-character-set=utf8mb4 zz_etiketjoc < "sql\schema.sql"
if errorlevel 1 ( echo [X] Import gagal & pause & exit /b 1 )
echo [3] Isi data dummy...
if exist "app\zz-vault-demo.json" del /q "app\zz-vault-demo.json"
"%PHP%" zz_demo_seed.php
if errorlevel 1 ( echo [X] Data dummy gagal & pause & exit /b 1 )
echo.
echo SIAP. Pastikan Apache juga Start, kemudian buka:
echo    Pelajar : http://localhost/zz_etiketjoc/public/
echo    Staf    : http://localhost/zz_etiketjoc/public/staf/
start "" http://localhost/zz_etiketjoc/public/
pause
