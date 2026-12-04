@echo off
rem TERRA SCOPE - presentation NASA Space Apps 2026 (hors ligne). Necessite Node.js.
cd /d "%~dp0"
if not exist "dist\index.html" (
  echo Construction de la presentation...
  call npm run build || goto :error
)
start "" "http://localhost:4321"
node serve.mjs 4321
goto :eof
:error
echo La construction a echoue. Ouvrez le PDF de secours : backup\TERRA-SCOPE-presentation-2026.pdf
pause
