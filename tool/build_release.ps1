param(
    [string]$Ref = 'HEAD',
    [string]$Version = '',
    [string]$Output = '',
    [switch]$AllowDirty
)

$ErrorActionPreference = 'Stop'
$repoRoot = Split-Path -Parent $PSScriptRoot
Set-Location -LiteralPath $repoRoot

if (-not (Get-Command git -ErrorAction SilentlyContinue)) {
    throw 'git was not found in PATH.'
}
if (-not (Get-Command tar -ErrorAction SilentlyContinue)) {
    throw 'tar was not found in PATH.'
}

if (-not $AllowDirty) {
    $dirty = & git status --porcelain
    if ($LASTEXITCODE -ne 0) {
        throw 'git status failed.'
    }
    if ($dirty) {
        throw 'Working tree is not clean. Commit first, or pass -AllowDirty to build from the selected Ref.'
    }
}

if (-not $Version) {
    $indexSource = (& git show "${Ref}:index.php") -join "`n"
    if ($LASTEXITCODE -ne 0 -or -not $indexSource) {
        throw "Unable to read index.php from ref $Ref."
    }
    if ($indexSource -match "conf\['version'\]\s*=\s*'([^']+)'") {
        $Version = $Matches[1]
    } else {
        throw "Unable to read `$conf['version'] from index.php."
    }
}

if ($Output) {
    $outPath = [System.IO.Path]::GetFullPath($Output)
} else {
    $outPath = Join-Path $repoRoot ("xiuno_xw_v{0}.tar.gz" -f $Version)
}
$outDir = Split-Path -Parent $outPath
if ($outDir -and -not (Test-Path -LiteralPath $outDir)) {
    New-Item -ItemType Directory -Path $outDir -Force | Out-Null
}

$workDir = Join-Path ([System.IO.Path]::GetTempPath()) ('xiuno_xw_release_' + [guid]::NewGuid().ToString('N'))
New-Item -ItemType Directory -Path $workDir -Force | Out-Null

try {
    $sourceZip = Join-Path $workDir 'source.zip'
    $sourceDir = Join-Path $workDir 'source'
    & git archive '--format=zip' ("--output=$sourceZip") $Ref
    if ($LASTEXITCODE -ne 0 -or -not (Test-Path -LiteralPath $sourceZip)) {
        throw "git archive failed for ref $Ref."
    }

    Expand-Archive -LiteralPath $sourceZip -DestinationPath $sourceDir -Force

    if (-not (Test-Path -LiteralPath (Join-Path $sourceDir 'index.php'))) {
        throw 'Extracted archive does not contain index.php at its root.'
    }

    $utf8NoBom = New-Object System.Text.UTF8Encoding($false)
    $pluginDirs = @(Get-ChildItem -LiteralPath (Join-Path $sourceDir 'plugin') -Directory -ErrorAction SilentlyContinue)
    $checked = 0
    $normalized = 0
    foreach ($pluginDir in $pluginDirs) {
        $confPath = Join-Path $pluginDir.FullName 'conf.json'
        if (-not (Test-Path -LiteralPath $confPath)) {
            continue
        }
        $checked++
        $text = [System.IO.File]::ReadAllText($confPath, $utf8NoBom)
        $newText = [regex]::Replace($text, '("installed"\s*:\s*)\d+', '${1}0')
        $newText = [regex]::Replace($newText, '("enable"\s*:\s*)\d+', '${1}0')
        $newText = [regex]::Replace($newText, '("installing"\s*:\s*)\d+', '${1}0')
        try {
            $obj = $newText | ConvertFrom-Json
        } catch {
            throw "Invalid JSON after normalizing $($pluginDir.Name)/conf.json."
        }
        if ($null -eq $obj.PSObject.Properties['installed'] -or $null -eq $obj.PSObject.Properties['enable']) {
            throw "$($pluginDir.Name)/conf.json is missing installed or enable."
        }
        if ([int]$obj.installed -ne 0 -or [int]$obj.enable -ne 0) {
            throw "$($pluginDir.Name)/conf.json did not normalize to installed=0, enable=0."
        }
        if ($newText -ne $text) {
            [System.IO.File]::WriteAllText($confPath, $newText, $utf8NoBom)
            $normalized++
        }
    }
    if ($checked -eq 0) {
        throw 'No plugin/*/conf.json files were found in the archive.'
    }

    if (Test-Path -LiteralPath $outPath) {
        Remove-Item -LiteralPath $outPath -Force
    }
    & tar -czf $outPath -C $sourceDir .
    if ($LASTEXITCODE -ne 0 -or -not (Test-Path -LiteralPath $outPath)) {
        throw 'Failed to create the release archive.'
    }

    Write-Output ("Release archive: {0}" -f $outPath)
    Write-Output ("Version: {0}; plugin conf: {1} normalized / {2} checked (all installed=0, enable=0)" -f $Version, $normalized, $checked)
} finally {
    if (Test-Path -LiteralPath $workDir) {
        Remove-Item -LiteralPath $workDir -Recurse -Force
    }
}
