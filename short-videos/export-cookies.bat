@echo off
rem ============================================================
rem  Export YouTube cookies (to satisfy "Sign in to confirm
rem  you're not a bot") into short-videos\storage\yt\cookies.txt
rem
rem  Usage:  export-cookies.bat            (default: edge)
rem          export-cookies.bat chrome
rem          export-cookies.bat firefox
rem
rem  Requirements: you must be logged in to YouTube in that browser,
rem  and the browser must be FULLY CLOSED (it locks the cookie DB
rem  while running, which makes the export fail).
rem ============================================================
setlocal
set "ROOT=%~dp0"
set "BROWSER=%~1"
if "%BROWSER%"=="" set "BROWSER=edge"

set "YT=%USERPROFILE%\bin\yt-dlp.exe"
if not exist "%YT%" (
    for /f "delims=" %%I in ('where yt-dlp 2^>nul') do if not defined YT set "YT=%%I"
)
if not exist "%YT%" (
    echo [ERROR] yt-dlp not found. Install: winget install yt-dlp.yt-dlp
    pause
    exit /b 1
)

if not exist "%ROOT%storage\yt" mkdir "%ROOT%storage\yt"

echo.
echo Reading cookies from browser: %BROWSER%
echo Target file: %ROOT%storage\yt\cookies.txt
echo.
echo NOTE: if it says "Could not copy Chrome cookie database",
echo       the browser is still running - close ALL its windows
echo       (and end msedge.exe / chrome.exe in Task Manager), retry.
echo.
"%YT%" --cookies-from-browser %BROWSER% --cookies "%ROOT%storage\yt\cookies.txt" --skip-download --no-warnings --simulate "https://www.youtube.com/watch?v=jNQXAC9IVRw"

if exist "%ROOT%storage\yt\cookies.txt" (
    for %%F in ("%ROOT%storage\yt\cookies.txt") do echo.
    echo [OK] cookies.txt created, size=%%~zF bytes
    echo      Now re-parse the video in the web page.
) else (
    echo.
    echo [FAILED] No cookies.txt produced.
    echo          If the browser cookie DB is encrypted, use a browser
    echo          extension to export cookies.txt manually instead.
)
echo.
pause
