@echo off
setlocal enabledelayedexpansion
title Vexil - local web server
cd /d "%~dp0"

echo ===========================================================
echo   VEXIL - starting the local web server
echo ===========================================================
echo.
echo Folder: %CD%
echo.

set "PHPEXE="

rem --- 1. Is php already on PATH? -------------------------------------------
where php >nul 2>nul
if %errorlevel%==0 (
    set "PHPEXE=php"
    goto foundphp
)

rem --- 2. Try the usual places ----------------------------------------------
if exist "%LOCALAPPDATA%\Microsoft\WinGet\Links\php.exe" (
    set "PHPEXE=%LOCALAPPDATA%\Microsoft\WinGet\Links\php.exe"
    goto foundphp
)
if exist "%LOCALAPPDATA%\Microsoft\WinGet\Packages\PHP.PHP.8.2_Microsoft.Winget.Source_8wekyb3d8bbwe\php.exe" (
    set "PHPEXE=%LOCALAPPDATA%\Microsoft\WinGet\Packages\PHP.PHP.8.2_Microsoft.Winget.Source_8wekyb3d8bbwe\php.exe"
    goto foundphp
)
if exist "C:\xampp\php\php.exe" (
    set "PHPEXE=C:\xampp\php\php.exe"
    goto foundphp
)
if exist "C:\laragon\bin\php\php.exe" (
    set "PHPEXE=C:\laragon\bin\php\php.exe"
    goto foundphp
)

echo   [X] PHP could not be found on this computer.
echo.
echo   Looked on PATH and in:
echo     %LOCALAPPDATA%\Microsoft\WinGet\Links\
echo     C:\xampp\php\
echo     C:\laragon\bin\php\
echo.
echo   If XAMPP is installed somewhere else, open its folder, find php.exe,
echo   and send Claude the full path.
echo.
pause
exit /b 1

:foundphp
echo   [OK] PHP found: %PHPEXE%
"%PHPEXE%" -v 2>nul | findstr /i "PHP"
echo.

rem --- 3. Quick syntax check on the main entry points ------------------------
echo Checking for syntax errors...
set "LINTFAIL=0"
for %%F in (index.php includes\bootstrap.php includes\config.php) do (
    "%PHPEXE%" -l "%%F" >nul 2>&1
    if errorlevel 1 (
        echo   [X] SYNTAX ERROR in %%F
        "%PHPEXE%" -l "%%F"
        set "LINTFAIL=1"
    )
)
if "!LINTFAIL!"=="1" (
    echo.
    echo   Copy the error above and send it to Claude.
    echo.
    pause
    exit /b 1
)
echo   [OK] No syntax errors in the main files
echo.

rem --- 4. Start the server ---------------------------------------------------
echo ===========================================================
echo   Open this in your browser:
echo.
echo        http://localhost:8000
echo.
echo   KEEP THIS WINDOW OPEN - it is the web server.
echo   Press Ctrl+C to stop it.
echo ===========================================================
echo.

"%PHPEXE%" -S localhost:8000 -t "%CD%"

echo.
echo ===========================================================
echo   The server has stopped.
echo.
echo   If it exited immediately, the most likely reasons are:
echo     - port 8000 is already taken by another program
echo     - PHP could not read this folder
echo.
echo   Send Claude whatever is printed above this line.
echo ===========================================================
pause
