@echo off
REM Script para iniciar el entorno de desarrollo con scheduler
REM Uso: start-dev.bat

echo Iniciando servidor web...
start "Laravel Server" cmd /k "php artisan serve"

echo Iniciando scheduler...
start "Laravel Scheduler" cmd /k "php artisan schedule:work"

echo.
echo Servidor web: http://localhost:8000
echo Scheduler: Ejecutando en segundo plano
echo.
echo Para detener ambos procesos, cierra las ventanas correspondientes.
pause
