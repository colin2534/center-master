$ErrorActionPreference = 'Stop'
$projectRoot = Split-Path -Parent $PSScriptRoot
$output = Join-Path $projectRoot 'storage/app/private/internal-assistants'
New-Item -ItemType Directory -Path $output -Force | Out-Null
$allow = @('extension','lib','web','server.mjs','package.json','package-lock.json','install.bat','start.bat','安装与使用.md')
foreach ($product in @('xhs','goofish')) {
    $source = "E:/01cloud/$product-internal-assistant"
    $stamp = Get-Date -Format 'yyyyMMdd-HHmmss'
    $stageRoot = Join-Path $env:TEMP ("jingbei-internal-release-$product-$stamp-" + [guid]::NewGuid().ToString('N'))
    $folder = "jingbei-$product-internal-v1.0.0"
    $stage = Join-Path $stageRoot $folder
    New-Item -ItemType Directory -Path $stage | Out-Null
    foreach ($item in $allow) { Copy-Item -LiteralPath (Join-Path $source $item) -Destination (Join-Path $stage $item) -Recurse }
    $files = Get-ChildItem -LiteralPath $stage -Recurse -File
    foreach ($file in $files) {
        if ($file.Name -match '^\.env|config\.json$|cookie|\.log$' -or $file.FullName -match '\\(data|node_modules)\\') { throw "Forbidden release file: $($file.Name)" }
        if ($file.Extension -in @('.js','.mjs','.json','.html','.md')) {
            if ((Get-Content -LiteralPath $file.FullName -Raw) -match 'sk-[A-Za-z0-9_-]{20,}') { throw "Potential embedded API key: $($file.Name)" }
        }
    }
    $zip = Join-Path $output "$folder.zip"
    Compress-Archive -LiteralPath $stage -DestinationPath $zip -Force
    Get-FileHash -LiteralPath $zip -Algorithm SHA256 | Format-List
    Write-Output "Package ready: $zip"
}
