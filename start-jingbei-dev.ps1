$ErrorActionPreference = 'Stop'
$projectDir = Split-Path -Parent $MyInvocation.MyCommand.Path
$logDir = Join-Path $projectDir 'storage\logs'
$phpExe = 'C:\Users\guo\.config\herd\bin\php84\php.exe'

New-Item -ItemType Directory -Force -Path $logDir | Out-Null

function Test-LocalPort([int]$Port) {
    try {
        return $null -ne (Get-NetTCPConnection -LocalAddress '127.0.0.1' -LocalPort $Port -State Listen -ErrorAction Stop)
    } catch { return $false }
}

if (Test-LocalPort 8000) {
    Write-Host '[OK] PHP backend is already running: http://127.0.0.1:8000'
} else {
    Start-Process -FilePath $phpExe -ArgumentList @('artisan','serve','--host=127.0.0.1','--port=8000','--no-reload') -WorkingDirectory $projectDir -RedirectStandardOutput (Join-Path $logDir 'local-php.log') -RedirectStandardError (Join-Path $logDir 'local-php-error.log') -WindowStyle Hidden
    Write-Host '[START] PHP backend: http://127.0.0.1:8000'
}

if (Test-LocalPort 7884) {
    Write-Host '[OK] Vite frontend is already running: http://127.0.0.1:7884'
} else {
    Start-Process -FilePath 'cmd.exe' -ArgumentList @('/d','/c','npm run dev -- --host 127.0.0.1 --port 7884') -WorkingDirectory $projectDir -RedirectStandardOutput (Join-Path $logDir 'local-vite.log') -RedirectStandardError (Join-Path $logDir 'local-vite-error.log') -WindowStyle Hidden
    Write-Host '[START] Vite frontend: http://127.0.0.1:7884'
}

$queueRunning = Get-CimInstance Win32_Process -ErrorAction SilentlyContinue | Where-Object {
    $_.CommandLine -match 'artisan\s+queue:work' -and $_.CommandLine -match 'video-upscale'
} | Select-Object -First 1
if ($queueRunning) {
    Write-Host '[OK] Video upscale queue worker is already running.'
} else {
    Start-Process -FilePath $phpExe -ArgumentList @('artisan','queue:work','database','--queue=video-upscale','--sleep=2','--tries=1','--timeout=1800') -WorkingDirectory $projectDir -RedirectStandardOutput (Join-Path $logDir 'local-upscale-worker.log') -RedirectStandardError (Join-Path $logDir 'local-upscale-worker-error.log') -WindowStyle Hidden
    Write-Host '[START] Video upscale queue worker.'
}

Start-Sleep -Seconds 2
$ready = (Test-LocalPort 8000) -and (Test-LocalPort 7884)
Write-Host ''
if ($ready) {
    Write-Host '[READY] Open http://127.0.0.1:8000'
} else {
    Write-Host '[ERROR] Startup failed. Check storage\logs.'
    exit 1
}
