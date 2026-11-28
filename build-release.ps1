# Build an installable WordPress plugin ZIP with forward-slash entry paths.
param(
    [string]$ProjectRoot = $PSScriptRoot
)

$ErrorActionPreference = "Stop"

$pluginDir = Join-Path $ProjectRoot "wp-agent-access"
$releasesDir = Join-Path $ProjectRoot "releases"

if (-not (Test-Path $pluginDir)) {
    throw "Plugin folder not found: $pluginDir"
}

New-Item -ItemType Directory -Force -Path $releasesDir | Out-Null

$stamp = Get-Date -Format "yyyy-MM-dd-HHmmss"
$zipPath = Join-Path $releasesDir "wp-agent-access-$stamp.zip"

Add-Type -AssemblyName System.IO.Compression
Add-Type -AssemblyName System.IO.Compression.FileSystem

if (Test-Path $zipPath) {
    Remove-Item $zipPath -Force
}

$zip = [System.IO.Compression.ZipFile]::Open($zipPath, [System.IO.Compression.ZipArchiveMode]::Create)
try {
    $files = Get-ChildItem -Path $pluginDir -Recurse -File | Where-Object {
        $_.FullName -notmatch '[\\/]\.git([\\/]|$)'
    }

    foreach ($file in $files) {
        $relative = $file.FullName.Substring($pluginDir.Length).TrimStart('\', '/')
        $entryName = ("wp-agent-access/" + ($relative -replace '\\', '/'))
        [void][System.IO.Compression.ZipFileExtensions]::CreateEntryFromFile(
            $zip,
            $file.FullName,
            $entryName,
            [System.IO.Compression.CompressionLevel]::Optimal
        )
    }
}
finally {
    $zip.Dispose()
}

Write-Output $zipPath
