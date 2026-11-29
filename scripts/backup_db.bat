@echo off
setlocal
set DB_NAME=laundria2
set DB_USER=root
set MYSQLDUMP=C:\xampp\mysql\bin\mysqldump.exe
set BACKUP_DIR=%~dp0..\backups
if not exist "%BACKUP_DIR%" mkdir "%BACKUP_DIR%"
for /f %%i in ('powershell -NoProfile -Command "Get-Date -Format yyyy-MM-dd"') do set TGL=%%i
"%MYSQLDUMP%" -u %DB_USER% %DB_NAME% > "%BACKUP_DIR%\backup_%DB_NAME%_%TGL%.sql"
if errorlevel 1 (echo Backup GAGAL - atur password dulu: set MYSQL_PWD=passwordmu) else (echo Backup selesai: %BACKUP_DIR%\backup_%DB_NAME%_%TGL%.sql)
endlocal