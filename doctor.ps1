<#
    VEXIL - diagnose why the site is not running.

    Run from this folder:
        powershell -NoProfile -ExecutionPolicy Bypass -File .\doctor.ps1

    Add -Serve to start the web server once the checks pass:
        powershell -NoProfile -ExecutionPolicy Bypass -File .\doctor.ps1 -Serve
#>

param(
    [switch] $Serve,
    [int]    $Port = 8000
)

Set-Location -LiteralPath $PSScriptRoot

function Head { param($m) Write-Host ""; Write-Host "== $m" -ForegroundColor Cyan }
function Good { param($m) Write-Host "   OK    $m" -ForegroundColor Green }
function Bad  { param($m) Write-Host "   FAIL  $m" -ForegroundColor Red }
function Note { param($m) Write-Host "   ...   $m" -ForegroundColor Yellow }

Write-Host ""
Write-Host "===========================================================" -ForegroundColor Cyan
Write-Host "  Vexil - diagnostics" -ForegroundColor Cyan
Write-Host "===========================================================" -ForegroundColor Cyan

# --- 1. Find PHP ------------------------------------------------------------
Head "PHP"

$php = $null
$cmd = Get-Command php -ErrorAction SilentlyContinue
if ($cmd) { $php = $cmd.Source }

if (-not $php) {
    $candidates = @(
        "$env:LOCALAPPDATA\Microsoft\WinGet\Packages\PHP.PHP.8.2_Microsoft.Winget.Source_8wekyb3d8bbwe\php.exe",
        "C:\xampp\php\php.exe",
        "C:\laragon\bin\php\php.exe"
    )
    foreach ($c in $candidates) {
        if (Test-Path $c) { $php = $c; break }
    }
}

if (-not $php) {
    Bad "PHP was not found. Install it, or start Apache from the XAMPP control panel instead."
    exit 1
}
Good "php at $php"
& $php -v | Select-Object -First 1 | ForEach-Object { Write-Host "         $_" }

# --- 2. Lint every PHP file -------------------------------------------------
Head "Syntax check (every .php file)"

$files   = Get-ChildItem -Recurse -Filter *.php -File | Where-Object { $_.FullName -notmatch '\\vendor\\' }
$broken  = @()

foreach ($f in $files) {
    $out = & $php -l $f.FullName 2>&1
    if ($LASTEXITCODE -ne 0) {
        $broken += [pscustomobject]@{ File = $f.FullName.Replace($PSScriptRoot + '\', ''); Message = ($out -join ' ') }
    }
}

if ($broken.Count -eq 0) {
    Good "$($files.Count) files, no syntax errors"
} else {
    Bad "$($broken.Count) file(s) have syntax errors:"
    foreach ($b in $broken) {
        Write-Host ""
        Write-Host "         $($b.File)" -ForegroundColor Red
        Write-Host "         $($b.Message)"
    }
    Write-Host ""
    Write-Host "   Copy the block above back to Claude and it will fix them." -ForegroundColor Yellow
    exit 1
}

# --- 3. Configuration -------------------------------------------------------
Head "Configuration"

$hasConfig = Test-Path 'includes\config.php'
$hasEnv    = Test-Path '.env'

if (-not $hasConfig -and -not $hasEnv) {
    Bad "Neither .env nor includes\config.php is present. Copy .env.example to .env."
    exit 1
}
if ($hasEnv)    { Good ".env present" }
if ($hasConfig) { Good "includes\config.php present" }

# --- 4. Database ------------------------------------------------------------
Head "Database"

$probe = @'
<?php
if (is_file(__DIR__ . "/includes/config.php")) {
    require __DIR__ . "/includes/config.php";
} else {
    require __DIR__ . "/includes/config.sample.php";
}
try {
    $pdo = new PDO("mysql:host=" . DB_HOST . ";port=" . DB_PORT . ";dbname=" . DB_NAME . ";charset=utf8mb4",
                   DB_USER, DB_PASS, array(PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION));
    echo "CONNECT_OK|" . DB_NAME . "\n";
    foreach (array("users","categories","applications","payments","sms_log") as $t) {
        try { $pdo->query("SELECT 1 FROM `$t` LIMIT 1"); echo "TABLE_OK|$t\n"; }
        catch (Exception $e) { echo "TABLE_MISSING|$t\n"; }
    }
} catch (Exception $e) {
    echo "CONNECT_FAIL|" . $e->getMessage() . "\n";
}
'@

$probeFile = Join-Path $PSScriptRoot '_doctor_probe.php'
Set-Content -Path $probeFile -Value $probe -Encoding utf8
$result = & $php $probeFile 2>&1
Remove-Item $probeFile -Force -ErrorAction SilentlyContinue

$needMigration = $false
$dbDown        = $false

foreach ($line in $result) {
    $parts = "$line".Split('|')
    switch ($parts[0]) {
        'CONNECT_OK'    { Good "connected to database '$($parts[1])'" }
        'CONNECT_FAIL'  { Bad  "cannot connect: $($parts[1])"; $dbDown = $true }
        'TABLE_OK'      { Good "table $($parts[1])" }
        'TABLE_MISSING' {
            Note "table $($parts[1]) is MISSING"
            if ($parts[1] -eq 'payments' -or $parts[1] -eq 'sms_log') { $needMigration = $true }
        }
    }
}

if ($dbDown) {
    Write-Host ""
    Write-Host "   Start MySQL in the XAMPP control panel, then run this again." -ForegroundColor Yellow
    exit 1
}

if ($needMigration) {
    Write-Host ""
    Write-Host "   The SMS/M-Pesa migration has not been applied." -ForegroundColor Yellow
    Write-Host "   Open  http://localhost:$Port/install.php  and press 'Create the tables'." -ForegroundColor Yellow
}

# --- 5. Port ----------------------------------------------------------------
Head "Web server"

$inUse = $false
try {
    $conn = Get-NetTCPConnection -LocalPort $Port -State Listen -ErrorAction SilentlyContinue
    if ($conn) { $inUse = $true }
} catch {
    $netstat = netstat -ano | Select-String ":$Port\s"
    if ($netstat) { $inUse = $true }
}

if ($inUse) {
    Good "something is already listening on port $Port - try http://localhost:$Port"
} else {
    Note "nothing is listening on port $Port, so the site is simply not being served"
}

Write-Host ""
Write-Host "===========================================================" -ForegroundColor Cyan

if ($Serve) {
    if ($inUse) {
        Write-Host "  Port $Port is already in use; not starting a second server." -ForegroundColor Yellow
        Write-Host "  Open http://localhost:$Port"
        Write-Host ""
        exit 0
    }
    Write-Host "  Starting the server on http://localhost:$Port" -ForegroundColor Green
    Write-Host "  Leave this window open. Press Ctrl+C to stop." -ForegroundColor Green
    Write-Host ""
    & $php -S "localhost:$Port" -t $PSScriptRoot
} else {
    Write-Host "  Checks finished. To start the site, run:" -ForegroundColor Green
    Write-Host ""
    Write-Host "      powershell -NoProfile -ExecutionPolicy Bypass -File .\doctor.ps1 -Serve"
    Write-Host ""
    Write-Host "  then open  http://localhost:$Port"
    Write-Host ""
}
