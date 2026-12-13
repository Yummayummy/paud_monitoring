@echo off
cd /d "C:\xampp\htdocs\paud-monitoring\cron"

"C:\xampp\php\php.exe" "C:\xampp\htdocs\paud-monitoring\cron\reminder_whatsapp.php" --mode=live >> "C:\xampp\htdocs\paud-monitoring\cron\reminder_log.txt" 2>&1

exit /b %ERRORLEVEL%