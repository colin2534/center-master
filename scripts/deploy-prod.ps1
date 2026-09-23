param(
    [switch]$SkipBuild,
    [switch]$SkipGitPush,
    [switch]$DryRun
)

$ErrorActionPreference = 'Stop'

$ProjectRoot = (Resolve-Path (Join-Path $PSScriptRoot '..')).Path
$RemoteHost = 'ai-gemsbaby-prod'
$RemotePath = '/www/wwwroot/ai.gemsbaby.com'
$HealthUrl = 'https://ai.gemsbaby.com/user'

function Step($Message) {
    Write-Host ""
    Write-Host "==> $Message" -ForegroundColor Cyan
}

function Run($Command, $WorkDir = $ProjectRoot) {
    Write-Host $Command -ForegroundColor DarkGray
    Push-Location $WorkDir
    try {
        powershell -NoProfile -ExecutionPolicy Bypass -Command $Command
        if ($LASTEXITCODE -ne 0) {
            throw "Command failed with exit code $LASTEXITCODE"
        }
    } finally {
        Pop-Location
    }
}

function Test-LocalPort($Port) {
    try {
        $client = [System.Net.Sockets.TcpClient]::new()
        $async = $client.BeginConnect('127.0.0.1', $Port, $null, $null)
        if (-not $async.AsyncWaitHandle.WaitOne(500)) {
            $client.Close()
            return $false
        }
        $client.EndConnect($async)
        $client.Close()
        return $true
    } catch {
        return $false
    }
}

function WslPath($Path) {
    $converted = wsl -e wslpath -a $Path
    if ($LASTEXITCODE -ne 0) {
        throw "Failed to convert path for WSL: $Path"
    }
    return $converted.Trim()
}

function Invoke-WslScript($Script) {
    $tmp = Join-Path $env:TEMP ('deploy-wsl-' + [guid]::NewGuid().ToString('N') + '.sh')
    Set-Content -LiteralPath $tmp -Value $Script -Encoding ASCII
    $wslTmp = WslPath $tmp
    try {
        wsl -e bash -lc "tr -d '\r' < '$wslTmp' | bash"
        if ($LASTEXITCODE -ne 0) {
            throw "WSL script failed with exit code $LASTEXITCODE"
        }
    } finally {
        Remove-Item -LiteralPath $tmp -Force -ErrorAction SilentlyContinue
    }
}

function Invoke-RemoteScript($Script) {
    $tmp = Join-Path $env:TEMP ('deploy-remote-' + [guid]::NewGuid().ToString('N') + '.sh')
    Set-Content -LiteralPath $tmp -Value $Script -Encoding ASCII
    $wslTmp = WslPath $tmp
    try {
        wsl -e bash -lc "tr -d '\r' < '$wslTmp' | ssh $RemoteHost 'bash -s'"
        if ($LASTEXITCODE -ne 0) {
            throw "Remote script failed with exit code $LASTEXITCODE"
        }
    } finally {
        Remove-Item -LiteralPath $tmp -Force -ErrorAction SilentlyContinue
    }
}

Step "Check SSH connection"
wsl -e bash -lc "ssh -o BatchMode=yes $RemoteHost 'echo SSH_OK >/dev/null && test -d $RemotePath'"
if ($LASTEXITCODE -ne 0) {
    throw "SSH key login failed. Check WSL ~/.ssh/config and server authorized_keys."
}

if (-not $SkipBuild) {
    Step "Build frontend assets"
    $hotFile = Join-Path $ProjectRoot 'public\hot'
    if (Test-Path -LiteralPath $hotFile) {
        Remove-Item -LiteralPath $hotFile -Force
    }
    Run "npm run build"
} else {
    Step "Skip frontend build"
}

Step "PHP syntax smoke check"
Run "php -l app\Http\Controllers\User\Account.php"
Run "php -l app\Http\Controllers\Gateway\OpenAiGatewayController.php"
if (Test-Path -LiteralPath (Join-Path $ProjectRoot 'app\Http\Controllers\User\ImageStudioController.php')) {
    Run "php -l app\Http\Controllers\User\ImageStudioController.php"
}

if (-not $SkipGitPush) {
    Step "GitHub push current branch"
    $branch = (git -C $ProjectRoot branch --show-current).Trim()
    $dirty = (git -C $ProjectRoot status --porcelain)
    if ($dirty) {
        Write-Host "Git working tree has uncommitted changes; skipping git push." -ForegroundColor Yellow
        Write-Host $dirty
    } elseif ($branch) {
        if (Test-LocalPort 7897) {
            Write-Host "Using local proxy http://127.0.0.1:7897 for GitHub push." -ForegroundColor DarkGray
            git -C $ProjectRoot -c http.version=HTTP/1.1 -c http.proxy=http://127.0.0.1:7897 -c https.proxy=http://127.0.0.1:7897 push origin $branch
        } else {
            git -C $ProjectRoot -c http.version=HTTP/1.1 push origin $branch
        }
        if ($LASTEXITCODE -ne 0) {
            throw "Git push failed."
        }
    } else {
        Write-Host "No current branch detected; skipping git push." -ForegroundColor Yellow
    }
} else {
    Step "Skip GitHub push"
}

$ProjectRootWsl = WslPath $ProjectRoot
$RsyncDryRun = if ($DryRun) { '--dry-run' } else { '' }

if (-not $DryRun) {
    Step "Backup server code"
    $backupScript = @"
set -euo pipefail
cd '$RemotePath'
ts=`$(date +%Y%m%d-%H%M%S)
mkdir -p /www/backup/ai.gemsbaby.com
find /www/backup/ai.gemsbaby.com -maxdepth 1 -type f -name 'deploy-*.tgz' -printf '%T@ %p\n' \
  | sort -nr | tail -n +3 | cut -d' ' -f2- \
  | while IFS= read -r old; do
      case "`$old" in
        /www/backup/ai.gemsbaby.com/deploy-*.tgz) rm -f -- "`$old" ;;
      esac
    done
tar --exclude='.env' --exclude='storage' --exclude='vendor' --exclude='node_modules' --exclude='public/uploads' \
  -czf /www/backup/ai.gemsbaby.com/deploy-`$ts.tgz \
  app bootstrap config database public resources routes composer.json composer.lock package.json package-lock.json vite.config.* 2>/dev/null || true
echo "backup=/www/backup/ai.gemsbaby.com/deploy-`$ts.tgz"
"@
    Invoke-RemoteScript $backupScript
} else {
    Step "Skip server backup for dry run"
}

Step "Sync code to production"
$syncCode = @"
set -euo pipefail
cd '$ProjectRootWsl'
rsync -az $RsyncDryRun \
  --exclude='.env' \
  --exclude='.git/' \
  --exclude='node_modules/' \
  --exclude='vendor/' \
  --exclude='storage/' \
  --exclude='bootstrap/cache/*.php' \
  --exclude='database/*.sqlite' \
  --exclude='database/*.sqlite-*' \
  --exclude='public/hot' \
  --exclude='public/uploads/' \
  --exclude='public/storage/' \
  --exclude='scripts/__pycache__/' \
  --exclude='start-jingbei-dev.bat' \
  --exclude='start-jingbei-dev.ps1' \
  --exclude='start-local-site.ps1' \
  --exclude='all())' \
  --exclude="config('ai_gateway.storybook_plan_timeout')])" \
  --exclude='graph)' \
  --exclude="only([id" \
  --exclude='sample_url]' \
  --exclude='toArray())' \
  --exclude='toArray()))' \
  --exclude='get())' \
  --exclude="get(['id" \
  ./ '${RemoteHost}:${RemotePath}/'
rsync -az --delete $RsyncDryRun ./public/build/ '${RemoteHost}:${RemotePath}/public/build/'
"@
Invoke-WslScript $syncCode

if ($DryRun) {
    Step "Dry run complete"
    Write-Host "No production files were changed." -ForegroundColor Green
    exit 0
}

Step "Clear Laravel cache and fix ownership"
$remoteFinalize = @"
set -euo pipefail
cd '$RemotePath'
rm -f bootstrap/cache/*.php
php artisan migrate --force
php artisan config:clear
php artisan route:clear
php artisan view:clear
php artisan optimize:clear
chown -R apache:apache app bootstrap config database public resources routes 2>/dev/null || true
mkdir -p storage/app/content-material-preview storage/app/transcription-tmp storage/app/storybook-videos storage/logs storage/framework/cache/data storage/framework/sessions storage/framework/views
chown -R apache:apache storage/app/content-material-preview storage/app/transcription-tmp storage/app/storybook-videos storage/logs storage/framework bootstrap/cache 2>/dev/null || true
chmod -R ug+rwX storage/app/content-material-preview storage/app/transcription-tmp storage/app/storybook-videos storage/logs storage/framework bootstrap/cache 2>/dev/null || true
chmod -R a+rwX storage/app/content-material-preview 2>/dev/null || true
cat > /etc/cron.d/ai-gemsbaby-schedule <<'CRON'
* * * * * apache cd /www/wwwroot/ai.gemsbaby.com && /usr/bin/php artisan schedule:run >> /dev/null 2>&1
CRON
chmod 644 /etc/cron.d/ai-gemsbaby-schedule
php artisan route:list --path=user/getCode >/dev/null
php artisan route:list --path=user/image-studio/generate >/dev/null || true
"@
Invoke-RemoteScript $remoteFinalize

Step "Health check"
curl.exe -I $HealthUrl
if ($LASTEXITCODE -ne 0) {
    throw "Health check failed: $HealthUrl"
}

Write-Host ""
Write-Host "Deploy complete: $HealthUrl" -ForegroundColor Green
