$ErrorActionPreference = 'Stop'

$projectRoot = $PSScriptRoot
$logDirectory = Join-Path $projectRoot 'storage\logs'
New-Item -ItemType Directory -Force -Path $logDirectory | Out-Null

function Test-LocalPort([int] $Port) {
    return $null -ne (Get-NetTCPConnection -LocalPort $Port -State Listen -ErrorAction SilentlyContinue | Select-Object -First 1)
}

if (-not (Test-LocalPort 8000)) {
    Start-Process -FilePath 'php' `
        -ArgumentList @('-d', 'upload_max_filesize=100M', '-d', 'post_max_size=128M', '-S', '127.0.0.1:8000', '-t', 'public') `
        -WorkingDirectory $projectRoot `
        -WindowStyle Hidden `
        -RedirectStandardOutput (Join-Path $logDirectory 'local-php.log') `
        -RedirectStandardError (Join-Path $logDirectory 'local-php-error.log')
}

if (-not (Test-LocalPort 7884)) {
    Start-Process -FilePath 'cmd.exe' `
        -ArgumentList @('/c', 'npm run dev -- --host 127.0.0.1 --port 7884') `
        -WorkingDirectory $projectRoot `
        -WindowStyle Hidden `
        -RedirectStandardOutput (Join-Path $logDirectory 'local-vite.log') `
        -RedirectStandardError (Join-Path $logDirectory 'local-vite-error.log')
}

Write-Output 'Local site: http://127.0.0.1:8000/user'
