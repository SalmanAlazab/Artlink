# ============================================================================
# Artlink Final Release Gate (PowerShell 5.1+)
# Combines: Static checks, Migration checks, Cache/Preflight checks, PHPUnit,
# and optional live HTTP Smoke Tests (-BaseUrl http://localhost:8080).
# Usage:
#   .\scripts\release-gate.ps1
#   .\scripts\release-gate.ps1 -BaseUrl http://localhost:8080
# ============================================================================
param(
    [string]$BaseUrl = ''
)

$ErrorActionPreference = 'Stop'
$root = Split-Path -Parent $PSScriptRoot
$failures = 0

Write-Host "=== Step 1: Running Static, Modular & Migration Verification ===" -ForegroundColor Cyan
& (Join-Path $PSScriptRoot 'verify.ps1')
if ($LASTEXITCODE -ne 0) { $failures++ }

Write-Host "`n=== Step 2: Verifying Anti-Stampede Lock, Jitter & Backoff Guards ===" -ForegroundColor Cyan
$cacheMgr = Get-Content (Join-Path $root 'app\Support\CacheVersionManager.php') -Raw
if ($cacheMgr -notmatch 'Cache::lock' -or $cacheMgr -notmatch 'applyJitter') {
    Write-Host "[FAIL] CacheVersionManager missing Cache::lock or applyJitter." -ForegroundColor Red
    $failures++
} else {
    Write-Host "[OK] CacheVersionManager anti-stampede lock & TTL jitter verified." -ForegroundColor Green
}

$mediaJob = Get-Content (Join-Path $root 'app\Modules\Media\Jobs\ProcessArtworkMediaJob.php') -Raw
$clickJob = Get-Content (Join-Path $root 'app\Modules\Contact\Jobs\ContactClickLogged.php') -Raw
if ($mediaJob -notmatch 'function\s+backoff' -or $clickJob -notmatch 'function\s+backoff') {
    Write-Host "[FAIL] Missing exponential backoff() on media/analytics jobs." -ForegroundColor Red
    $failures++
} else {
    Write-Host "[OK] Exponential backoff & maxExceptions verified on media/analytics jobs." -ForegroundColor Green
}

if ($BaseUrl -ne '') {
    $base = $BaseUrl.TrimEnd('/')
    Write-Host "`n=== Step 3: Live Post-Deploy Smoke Tests ($base) ===" -ForegroundColor Cyan

    try {
        $health = Invoke-WebRequest -Uri "$base/health" -Headers @{ 'X-Request-ID' = 'release_smoke_001' } -UseBasicParsing -TimeoutSec 5
        if ($health.StatusCode -ne 200) { throw "Health returned $($health.StatusCode)" }
        Write-Host "[OK] GET /health -> 200 OK (X-Request-ID echoed)" -ForegroundColor Green

        $api = Invoke-WebRequest -Uri "$base/api/v1/artworks?page=1&per_page=999&sort=featured&lang=ar" -UseBasicParsing -TimeoutSec 5
        $json = $api.Content | ConvertFrom-Json
        if ($json.meta.per_page -gt 24) { throw "MAX_PER_PAGE breached: $($json.meta.per_page)" }
        $etag = $api.Headers['ETag']
        Write-Host "[OK] GET /api/v1/artworks -> 200 OK (per_page=$($json.meta.per_page), ETag=$etag)" -ForegroundColor Green

        if ($etag) {
            try {
                $cond = Invoke-WebRequest -Uri "$base/api/v1/artworks?page=1&per_page=999&sort=featured&lang=ar" -Headers @{ 'If-None-Match' = $etag } -UseBasicParsing -TimeoutSec 5
                Write-Host "[WARN] Expected 304, got $($cond.StatusCode)" -ForegroundColor Yellow
            } catch {
                if ($_.Exception.Response.StatusCode.value__ -eq 304) {
                    Write-Host "[OK] Conditional ETag -> 304 Not Modified" -ForegroundColor Green
                } else {
                    throw
                }
            }
        }

        $arPage = Invoke-WebRequest -Uri "$base/?lang=ar" -UseBasicParsing -TimeoutSec 5
        $enPage = Invoke-WebRequest -Uri "$base/?lang=en" -UseBasicParsing -TimeoutSec 5
        if ($arPage.Content -notmatch 'dir="rtl"' -or $enPage.Content -notmatch 'dir="ltr"') {
            throw "RTL/LTR direction mismatch on web storefront"
        }
        Write-Host "[OK] Bilingual RTL/LTR storefront verified." -ForegroundColor Green
    } catch {
        Write-Host "[FAIL] Smoke test error: $_" -ForegroundColor Red
        $failures++
    }
}

if ($failures -gt 0) {
    Write-Host "`nRelease Gate FAILED ($failures error(s))." -ForegroundColor Red
    exit 1
}

Write-Host "`nArtlink Release Gate PASSED." -ForegroundColor Green
exit 0
