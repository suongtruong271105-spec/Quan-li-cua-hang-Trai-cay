@echo off
set "PHP_EXE=%USERPROFILE%\.config\herd-lite\bin\php.exe"

if not exist "%PHP_EXE%" set "PHP_EXE=php"

"%PHP_EXE%" -r "exit(PHP_VERSION_ID >= 80300 ? 0 : 1);"
if errorlevel 1 (
    echo PHP 8.3 or newer is required. Install it or add it to PATH.
    pause
    exit /b 1
)

start "Frontend :8000" cmd /k ""%PHP_EXE%" artisan serve --port=8000"
start "User Service :8001" cmd /k ""%PHP_EXE%" artisan serve --port=8001"
start "Product Service :8002" cmd /k ""%PHP_EXE%" artisan serve --port=8002"
start "Inventory Service :8003" cmd /k ""%PHP_EXE%" artisan serve --port=8003"
start "Order Service :8004" cmd /k ""%PHP_EXE%" artisan serve --port=8004"
start "Payment Service :8005" cmd /k ""%PHP_EXE%" artisan serve --port=8005"
start "Order Expiration Scheduler" cmd /k ""%PHP_EXE%" artisan schedule:work"