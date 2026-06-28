@echo off
REM ================================================================
REM Excel Group of Schools - Build Executable Script (Windows)
REM ================================================================
REM This script builds standalone .exe files for Windows.
REM
REM Usage:
REM   build.bat              Build directory-based executable
REM   build.bat --portable   Build single-file portable .exe
REM   build.bat --all        Build both
REM
REM Requirements:
REM   - Python 3.8+
REM   - pip install pyinstaller
REM ================================================================

setlocal enabledelayedexpansion

set "APP_NAME=ExcelSchools"
set "SPEC_FILE=ExcelSchools.spec"
set "BUILD_TYPE=%1"
if "%BUILD_TYPE%"=="" set "BUILD_TYPE=--all"

echo.
echo ============================================================
echo   Excel Group of Schools - Build System (Windows)
echo ============================================================
echo.

REM Check Python
python --version >nul 2>&1
if errorlevel 1 (
    echo ERROR: Python is not installed.
    echo Please install Python 3.8+ from https://python.org
    pause
    exit /b 1
)

REM Check PyInstaller
pyinstaller --version >nul 2>&1
if errorlevel 1 (
    echo Installing PyInstaller...
    pip install pyinstaller
)

REM Install dependencies
echo Installing application dependencies...
pip install -q -r requirements.txt

REM Clean previous builds
echo Cleaning previous builds...
if exist "build" rmdir /s /q build
if exist "dist" rmdir /s /q dist

if "%BUILD_TYPE%"=="--portable" goto build_portable
if "%BUILD_TYPE%"=="--directory" goto build_directory
if "%BUILD_TYPE%"=="--all" goto build_directory

echo Unknown option: %BUILD_TYPE%
echo Usage: build.bat [--portable^|--directory^|--all]
exit /b 1

:build_directory
echo.
echo ^>^>^> Building directory-based executable...
pyinstaller --clean --noconfirm %SPEC_FILE%

if exist "dist\%APP_NAME%\%APP_NAME%.exe" (
    echo.
    echo [OK] Build successful!
    echo   Executable: dist\%APP_NAME%\%APP_NAME%.exe
    echo.
    echo   To run:
    echo     cd dist\%APP_NAME%
    echo     %APP_NAME%.exe
) else (
    echo [FAIL] Build failed!
    pause
    exit /b 1
)

if not "%BUILD_TYPE%"=="--all" goto done

:build_portable
echo.
echo ^>^>^> Building portable single-file executable...
pyinstaller --clean --noconfirm ^
    --onefile ^
    --name %APP_NAME%-portable ^
    --add-data "templates;templates" ^
    --add-data "static;static" ^
    --hidden-import flask ^
    --hidden-import flask_sqlalchemy ^
    --hidden-import werkzeug.security ^
    --hidden-import werkzeug.debug ^
    --hidden-import sqlalchemy.dialects.sqlite ^
    --console ^
    run.py

if exist "dist\%APP_NAME%-portable.exe" (
    echo.
    echo [OK] Build successful!
    echo   Executable: dist\%APP_NAME%-portable.exe
    echo.
    echo   To run:
    echo     dist\%APP_NAME%-portable.exe
) else (
    echo [FAIL] Build failed!
    pause
    exit /b 1
)

:done
echo.
echo ============================================================
echo   Build complete!
echo   Distribution files are in the 'dist\' directory.
echo ============================================================
echo.
pause
