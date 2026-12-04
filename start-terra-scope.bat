@echo off
REM TERRA SCOPE - double-click to start the app (Laravel + React in one folder), then use the browser window that opens.
REM Keep this window open while you use the app. Close it (or press Ctrl+C) to stop.
cd /d "%~dp0"
title TERRA SCOPE - http://127.0.0.1:8000
echo.
echo   TERRA SCOPE is starting...
if not exist "public\app.html" (
  echo   The React interface is not built yet: building it now ^(needs Node.js^)...
  call npm --prefix frontend install
  call npm --prefix frontend run build
)
echo   Open http://127.0.0.1:8000 if the browser does not open by itself.
echo   Keep this window open. Close it to stop the app.
echo.
start "" http://127.0.0.1:8000
php artisan serve --port=8000
pause
