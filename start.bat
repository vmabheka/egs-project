@echo off
REM Excel Group of Schools - Management System
REM Startup Script for Windows
REM =====================================================

echo.
echo ============================================================
echo   Excel Group of Schools - School Management System
echo   Startup Script v1.0.0
echo ============================================================
echo.

cd /d "%~dp0"

REM Check Python
python --version >nul 2>&1
if errorlevel 1 (
    echo ERROR: Python is not installed.
    echo Please install Python 3.8 or higher from https://python.org
    pause
    exit /b 1
)

echo Python version:
python --version

REM Install dependencies
echo Installing dependencies...
pip install -q -r requirements.txt

REM Initialize database if not exists
if not exist "excel_schools.db" (
    echo Initializing database...
    python -c "from app import app, init_db; app.app_context().push(); init_db()"
)

REM Start the server
echo.
echo Starting server...
echo Access the system at: http://localhost:5000
echo Default login: admin / admin123
echo Press Ctrl+C to stop the server.
echo.

python run.py %*
pause
