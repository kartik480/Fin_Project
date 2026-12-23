@echo off
rem Drag a bank statement PDF or CSV onto this file.
set "PHP=C:\xampp\php\php.exe"
if not exist "%PHP%" set "PHP=php"
"%PHP%" "%~dp0tools\mask-layout.php" "%~1"
pause
