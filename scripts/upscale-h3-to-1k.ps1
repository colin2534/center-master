param(
    [Parameter(Mandatory = $true)]
    [string]$InputPath,

    [string]$OutputDirectory = "",
    [ValidateSet("auto", "portrait", "landscape")]
    [string]$Orientation = "auto",
    [string]$Video2XPath = "C:\Users\guo\Desktop\center-master\storage\app\manual-productions\tools\video2x-6.4.0\app\video2x.exe",
    [string]$FfmpegPath = "ffmpeg",
    [string]$FfprobePath = "ffprobe"
)

$ErrorActionPreference = "Stop"

if (-not (Test-Path -LiteralPath $InputPath)) {
    throw "Input path does not exist: $InputPath"
}
if (-not (Test-Path -LiteralPath $Video2XPath)) {
    throw "Video2X does not exist: $Video2XPath"
}

$inputItem = Get-Item -LiteralPath $InputPath
$inputFiles = if ($inputItem.PSIsContainer) {
    Get-ChildItem -LiteralPath $inputItem.FullName -File -Filter "*.mp4"
} else {
    @($inputItem)
}

if (-not $OutputDirectory) {
    $baseDirectory = if ($inputItem.PSIsContainer) { $inputItem.FullName } else { $inputItem.DirectoryName }
    $OutputDirectory = Join-Path $baseDirectory "videos_1k"
}
New-Item -ItemType Directory -Path $OutputDirectory -Force | Out-Null

foreach ($inputFile in $inputFiles) {
    $probe = & $FfprobePath -v error -select_streams v:0 -show_entries stream=width,height -of json $inputFile.FullName | ConvertFrom-Json
    $width = [int]$probe.streams[0].width
    $height = [int]$probe.streams[0].height
    $mode = if ($Orientation -eq "auto") {
        if ($height -ge $width) { "portrait" } else { "landscape" }
    } else {
        $Orientation
    }

    $stem = [System.IO.Path]::GetFileNameWithoutExtension($inputFile.Name)
    $master = Join-Path $OutputDirectory ($stem + "_x4_master.mp4")
    $final = Join-Path $OutputDirectory ($stem + "_1k.mp4")

    Write-Host "Upscaling $($inputFile.Name) with Real-ESRGAN..."
    & $Video2XPath -i $inputFile.FullName -o $master -p realesrgan -s 4 --realesrgan-model realesrgan-plus -c libx264 -e crf=17 -e preset=slow --pix-fmt yuv420p
    if (-not (Test-Path -LiteralPath $master)) {
        throw "Video2X did not create the master output: $master"
    }

    if ($mode -eq "portrait") {
        $filter = "crop='trunc(ih*9/16/2)*2':ih:(iw-ow)/2:0,scale=1080:1920:flags=lanczos,setsar=1"
    } else {
        $filter = "crop=iw:'trunc(iw*9/16/2)*2':0:(ih-oh)/2,scale=1920:1080:flags=lanczos,setsar=1"
    }

    Write-Host "Normalizing to standard 1K frame..."
    & $FfmpegPath -y -i $master -vf $filter -an -c:v libx264 -preset slow -crf 17 -pix_fmt yuv420p -movflags +faststart $final
    if (-not (Test-Path -LiteralPath $final)) {
        throw "FFmpeg did not create the final output: $final"
    }

    Write-Host "Created: $final"
}
