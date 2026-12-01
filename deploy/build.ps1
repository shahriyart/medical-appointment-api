$ErrorActionPreference = 'Stop'

function Run([scriptblock]$Command) {
    & $Command
    if ($LASTEXITCODE -ne 0) { throw "Command failed: $Command" }
}

# Windows built-in tar (bsdtar). Git's tar cannot create zip files.
$tar = "$env:SystemRoot\System32\tar.exe"

$root = Run { git rev-parse --show-toplevel }
$sha  = Run { git rev-parse --short HEAD }
$out  = Join-Path $root "release-$sha.zip"
$tmp  = Join-Path ([IO.Path]::GetTempPath()) "release-$sha-$(Get-Random)"
$src  = "$tmp.tar"

New-Item -ItemType Directory -Path $tmp | Out-Null
try {
    Run { git -C $root archive --format=tar -o $src HEAD }
    Run { & $tar -xf $src -C $tmp }

    Push-Location $tmp
    try {
        Run { composer install --no-dev --optimize-autoloader --no-interaction --prefer-dist }

        if (Test-Path package.json) {
            Run { npm ci }
            Run { npm run build }
        }

        $items = Get-ChildItem -Force -Name | Where-Object {
            $_ -notin 'node_modules', 'tests', '.github' -and $_ -notlike '.env*'
        }

        if (Test-Path $out) { Remove-Item $out }
        Run { & $tar -a -c -f $out $items }
    }
    finally { Pop-Location }
}
finally {
    Remove-Item $tmp, $src -Recurse -Force -ErrorAction SilentlyContinue
}

Write-Host "Built: $out"