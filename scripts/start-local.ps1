param(
    [string] $HostName = "127.0.0.1",
    [int] $ApiPort = 8000,
    [int] $ProxyPort = 7897
)

$ErrorActionPreference = "Stop"

$ProjectRoot = Split-Path -Parent (Split-Path -Parent $MyInvocation.MyCommand.Path)
$PublicRoot = Join-Path $ProjectRoot "public"
$LogDir = Join-Path $ProjectRoot "storage\logs\local-dev"
New-Item -ItemType Directory -Force -Path $LogDir | Out-Null

$env:HTTP_PROXY = "http://127.0.0.1:$ProxyPort"
$env:HTTPS_PROXY = "http://127.0.0.1:$ProxyPort"
$env:ALL_PROXY = "socks5://127.0.0.1:$ProxyPort"
$env:NO_PROXY = "127.0.0.1,localhost,::1"

function Test-PortListening([int] $Port) {
    $connections = Get-NetTCPConnection -LocalPort $Port -State Listen -ErrorAction SilentlyContinue
    return [bool] $connections
}

function Stop-PortProcess([int] $Port) {
    $connections = Get-NetTCPConnection -LocalPort $Port -State Listen -ErrorAction SilentlyContinue
    foreach ($connection in $connections) {
        if ($connection.OwningProcess -gt 0) {
            Stop-Process -Id $connection.OwningProcess -Force -ErrorAction SilentlyContinue
        }
    }
}

Set-Location $ProjectRoot

if (Test-PortListening $ApiPort) {
    Write-Host "Port $ApiPort is already in use. Reusing existing backend."
} else {
    $phpOut = Join-Path $LogDir "php-serve.out.log"
    $phpErr = Join-Path $LogDir "php-serve.err.log"
    Remove-Item $phpOut, $phpErr -Force -ErrorAction SilentlyContinue

    Start-Process -FilePath "php" `
        -ArgumentList @(
            "-d", "post_max_size=128M",
            "-d", "upload_max_filesize=128M",
            "-d", "memory_limit=512M",
            "-S", "${HostName}:$ApiPort",
            "..\vendor\laravel\framework\src\Illuminate\Foundation\resources\server.php"
        ) `
        -WorkingDirectory $PublicRoot `
        -RedirectStandardOutput $phpOut `
        -RedirectStandardError $phpErr `
        -WindowStyle Hidden

    Start-Sleep -Seconds 4
}

if (-not (Test-PortListening $ApiPort)) {
    Write-Host "Backend failed to start. Logs:"
    Get-Content (Join-Path $LogDir "php-serve.err.log") -ErrorAction SilentlyContinue
    Get-Content (Join-Path $LogDir "php-serve.out.log") -ErrorAction SilentlyContinue
    exit 1
}

$viteOut = Join-Path $LogDir "vite.out.log"
$viteErr = Join-Path $LogDir "vite.err.log"
$viteAlreadyRunning = Get-Process -Name node -ErrorAction SilentlyContinue | Where-Object {
    try {
        (Get-CimInstance Win32_Process -Filter "ProcessId=$($_.Id)").CommandLine -match "vite"
    } catch {
        $false
    }
}

if ($viteAlreadyRunning) {
    Write-Host "Vite is already running. Reusing existing frontend."
} else {
    Remove-Item $viteOut, $viteErr -Force -ErrorAction SilentlyContinue
    Start-Process -FilePath "npm.cmd" `
        -ArgumentList @("run", "dev", "--", "--host", $HostName) `
        -WorkingDirectory $ProjectRoot `
        -RedirectStandardOutput $viteOut `
        -RedirectStandardError $viteErr `
        -WindowStyle Hidden

    Start-Sleep -Seconds 6
}

$viteLog = ""
if (Test-Path $viteOut) {
    $viteLog = Get-Content $viteOut -Raw -ErrorAction SilentlyContinue
}

$viteUrl = ""
$escape = [char]27
$cleanViteLog = $viteLog -replace "$escape\[[0-9;]*m", ""
if ($cleanViteLog -match "Local:\s+(http://127\.0\.0\.1:\d+/)") {
    $viteUrl = $Matches[1]
} elseif ($cleanViteLog -match "http://127\.0\.0\.1:[^\d]*(\d+)") {
    $viteUrl = "http://${HostName}:$($Matches[1])/"
}

if (-not $viteUrl) {
    foreach ($port in @(7885, 7884, 5173, 5174, 5175)) {
        if (Test-PortListening $port) {
            try {
                $response = Invoke-WebRequest -Uri "http://${HostName}:$port" -Method Head -TimeoutSec 2
                if ($response.StatusCode -lt 500) {
                    $viteUrl = "http://${HostName}:$port/"
                    break
                }
            } catch {
                continue
            }
        }
    }
}

Write-Host ""
Write-Host "Local services are ready."
Write-Host "Backend:  http://${HostName}:$ApiPort/user"
if ($viteUrl) {
    Write-Host "Frontend: $viteUrl"
} else {
    Write-Host "Frontend: check $viteOut"
}
Write-Host "Proxy:    127.0.0.1:$ProxyPort"
Write-Host "Logs:     $LogDir"
