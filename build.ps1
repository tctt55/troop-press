<#
  Builds the release zip for a GitHub release: dist\troop-press-<version>.zip,
  with everything inside a "troop-press" folder (what WordPress expects).

  Usage (from this folder):   powershell -ExecutionPolicy Bypass -File .\build.ps1

  Before building, raise the version in BOTH places in troop_press.php:
    * Version:  0.2.0               (plugin header)
    * define( 'TRP_VERSION', '0.2.0' );
  The script stops if they differ.
#>
$ErrorActionPreference = 'Stop'
$root = $PSScriptRoot
$main = Join-Path $root 'troop_press.php'
$text = [IO.File]::ReadAllText($main)

$header = [regex]::Match($text, '(?m)^\s*\*\s*Version:\s*([0-9][0-9A-Za-z.\-]*)').Groups[1].Value
$const  = [regex]::Match($text, "define\(\s*'TRP_VERSION',\s*'([^']+)'").Groups[1].Value
if (-not $header -or $header -ne $const) {
    throw "Version mismatch in troop_press.php: header '$header' vs TRP_VERSION '$const'."
}

# Not shipped: repository and build files.
$excludeDirs  = @('.git', '.github', 'dist', '.vscode', '.idea', 'node_modules', 'tools')
$excludeFiles = @('build.ps1', '.gitignore', '.gitattributes', '.DS_Store', 'Thumbs.db')

$dist = Join-Path $root 'dist'
New-Item -ItemType Directory -Force $dist | Out-Null
$zipPath = Join-Path $dist "troop-press-$header.zip"
if (Test-Path $zipPath) { Remove-Item $zipPath -Force }

Add-Type -AssemblyName System.IO.Compression, System.IO.Compression.FileSystem
$zip = [IO.Compression.ZipFile]::Open($zipPath, 'Create')
$count = 0
try {
    Get-ChildItem $root -Recurse -File -Force | ForEach-Object {
        $rel   = $_.FullName.Substring($root.Length).TrimStart('\', '/')
        $parts = $rel -split '[\\/]'
        if ($parts.Count -gt 1 -and $excludeDirs -contains $parts[0]) { return }
        if ($excludeFiles -contains $_.Name -or $_.Extension -eq '.zip') { return }
        # Forward slashes: zips with backslash paths do not install on WordPress.
        $entry = 'troop-press/' + ($parts -join '/')
        [IO.Compression.ZipFileExtensions]::CreateEntryFromFile($zip, $_.FullName, $entry, 'Optimal') | Out-Null
        $count++
    }
} finally {
    $zip.Dispose()
}

Write-Host "Built $zipPath ($count files, version $header)."
Write-Host "Next: commit, tag v$header, push, then create a GitHub release for v$header and attach this zip."
