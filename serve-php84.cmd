@echo off
REM Run Construction ERP on PHP 8.4 (built-in server)
cd /d "%~dp0"
"C:\php84\php.exe" spark serve --host 127.0.0.1 --port 8084
