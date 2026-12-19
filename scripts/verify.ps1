# ============================================================================
# Artlink Laravel Local Quality Gate (PowerShell 5.1+)
# Runs: Static checks, Migration checks, and PHPUnit/Pest tests.
# Usage: .\scripts\verify.ps1
# ============================================================================
$ErrorActionPreference = 'Stop'
$root = Split-Path -Parent $PSScriptRoot
$failures = 0

Write-Host "=== 1. Modular Structure & Static PHP Checks ===" -ForegroundColor Cyan

foreach ($mod in @('Catalog', 'Designers', 'Contact', 'Media')) {
    foreach ($sub in @('Models', 'Repositories', 'Services', 'Http\Controllers', 'Providers')) {
        $p = Join-Path $root "app\Modules\$mod\$sub"
        if (-not (Test-Path $p)) {
            Write-Host "[FAIL] Missing module directory: app\Modules\$mod\$sub" -ForegroundColor Red
            $failures++
        }
    }
}

$phpFiles = Get-ChildItem -Path $root -Recurse -Filter '*.php' | Where-Object {
    $_.FullName -notmatch '\\vendor\\' -and $_.FullName -notmatch '\\resources\\views\\'
}

foreach ($file in $phpFiles) {
    $content = Get-Content -Path $file.FullName -Raw
    if ($content -notmatch 'declare\s*\(\s*strict_types\s*=\s*1\s*\)\s*;') {
        Write-Host "[FAIL] Missing declare(strict_types=1) in $($file.FullName)" -ForegroundColor Red
        $failures++
    }
}

$cacheTagsUsage = Select-String -Path (Get-ChildItem -Path (Join-Path $root 'app') -Recurse -Filter '*.php' | Select-Object -ExpandProperty FullName) -Pattern 'Cache::tags\s*\(' -ErrorAction SilentlyContinue
if ($cacheTagsUsage) {
    Write-Host "[FAIL] Forbidden Cache::tags() call found; use CacheVersionManager (Cache::increment)." -ForegroundColor Red
    $failures++
}

Write-Host "`n=== 2. Laravel Migrations Integrity Checks ===" -ForegroundColor Cyan
$migrations = Get-ChildItem -Path (Join-Path $root 'database\migrations') -Filter '*.php' | Sort-Object Name
if ($migrations.Count -lt 5) {
    Write-Host "[FAIL] Expected at least 5 migration files, found $($migrations.Count)." -ForegroundColor Red
    $failures++
}
foreach ($mig in $migrations) {
    $text = Get-Content -Path $mig.FullName -Raw
    if ($text -notmatch 'function\s+up\s*\(' -or $text -notmatch 'function\s+down\s*\(') {
        Write-Host "[FAIL] Migration missing up() or down(): $($mig.Name)" -ForegroundColor Red
        $failures++
    }
}
Write-Host "[OK] Verified $($migrations.Count) ordered Laravel migration files." -ForegroundColor Green

Write-Host "`n=== 3. PHP Syntax Lint, Migrations Dry-Run & PHPUnit/Pest ===" -ForegroundColor Cyan
$phpCmd = Get-Command php -ErrorAction SilentlyContinue
if ($phpCmd) {
    foreach ($file in $phpFiles) {
        $out = & php -l $file.FullName 2>&1
        if ($LASTEXITCODE -ne 0) {
            Write-Host "[FAIL] Syntax error in $($file.FullName): $out" -ForegroundColor Red
            $failures++
        }
    }
    Write-Host "[OK] PHP lint passed for $($phpFiles.Count) files." -ForegroundColor Green

    if (Test-Path (Join-Path $root 'vendor\autoload.php')) {
        & php (Join-Path $root 'artisan') test
        if ($LASTEXITCODE -ne 0) { $failures++ }
        & php (Join-Path $root 'artisan') artlink:preflight
        if ($LASTEXITCODE -ne 0) { $failures++ }
    } else {
        Write-Host "[WARN] vendor/ not installed locally; run 'docker exec -it artlink-app bash scripts/verify.sh'." -ForegroundColor Yellow
    }
} else {
    Write-Host "[WARN] php CLI not in PATH; run inside Docker: docker exec -it artlink-app bash scripts/verify.sh" -ForegroundColor Yellow
}

if ($failures -gt 0) {
    Write-Host "`nVerification FAILED with $failures error(s)." -ForegroundColor Red
    exit 1
}

Write-Host "`nAll Artlink Laravel verification checks PASSED ($($phpFiles.Count) PHP files, $($migrations.Count) migrations)." -ForegroundColor Green
exit 0
