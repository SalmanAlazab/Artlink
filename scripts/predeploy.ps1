# ============================================================================
# Artlink Unified Pre-Deploy Verification Command (PowerShell 5.1+)
# Single command checking: .env.example completeness, migrations, static rules,
# cache/queue guards, PHPUnit suite, artlink:preflight, and optional Smoke Tests.
# Usage:
#   .\scripts\predeploy.ps1
#   .\scripts\predeploy.ps1 -BaseUrl http://localhost:8080
# ============================================================================
param(
    [string]$BaseUrl = ''
)

$ErrorActionPreference = 'Stop'
$root = Split-Path -Parent $PSScriptRoot
$failures = 0

Write-Host "=== 1. Validating .env.example Required Production Keys ===" -ForegroundColor Cyan
$envExample = Join-Path $root '.env.example'
if (-not (Test-Path $envExample)) {
    Write-Host "[FAIL] Missing .env.example" -ForegroundColor Red
    exit 1
}
$envText = Get-Content -Path $envExample -Raw
$requiredKeys = @(
    'APP_KEY',
    'APP_LOCALE',
    'DB_CONNECTION',
    'DB_HOST',
    'DB_READ_HOST',
    'DB_CONNECTION_POOLING',
    'DB_MAX_POOL_SIZE',
    'DB_LOGIN_TIMEOUT',
    'DB_QUERY_TIMEOUT',
    'DB_SLOW_QUERY_MS',
    'DB_TRANSIENT_RETRIES',
    'DB_LOCK_TIMEOUT_MS',
    'CACHE_STORE',
    'REDIS_TIMEOUT',
    'REDIS_READ_TIMEOUT',
    'ARTLINK_MAX_PER_PAGE',
    'ARTLINK_CACHE_JITTER_PERCENT',
    'ARTLINK_CACHE_LOCK_SECONDS',
    'ARTLINK_ADMIN_TOKEN',
    'ARTLINK_EDITOR_TOKEN',
    'ARTLINK_ANALYST_TOKEN',
    'ARTLINK_CSRF_SECRET',
    'ARTLINK_MAX_JSON_BYTES',
    'CORS_ALLOWED_ORIGINS',
    'MEDIA_DISK',
    'ARTLINK_CONTACT_WEBHOOK_TIMEOUT',
    'ARTLINK_CB_FAILURE_THRESHOLD'
)

foreach ($key in $requiredKeys) {
    if ($envText -notmatch "(?m)^$key=") {
        Write-Host "[FAIL] Missing required key in .env.example: $key" -ForegroundColor Red
        $failures++
    }
}
if ($failures -eq 0) {
    Write-Host "[OK] All $($requiredKeys.Count) required keys verified in .env.example." -ForegroundColor Green
}

Write-Host "`n=== 2. Running Release Gate (Static, Migrations, Cache/Queue Guards, Tests & Smoke) ===" -ForegroundColor Cyan
if ($BaseUrl -ne '') {
    & (Join-Path $PSScriptRoot 'release-gate.ps1') -BaseUrl $BaseUrl
} else {
    & (Join-Path $PSScriptRoot 'release-gate.ps1')
}
if ($LASTEXITCODE -ne 0) { $failures++ }

if ($failures -gt 0) {
    Write-Host "`nPREDEPLOY FAILED with $failures error(s)." -ForegroundColor Red
    exit 1
}

Write-Host "`nArtlink PREDEPLOY CHECKLIST PASSED -- ready to deploy." -ForegroundColor Green
exit 0
