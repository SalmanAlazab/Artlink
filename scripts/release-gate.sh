#!/usr/bin/env bash
set -euo pipefail

# ============================================================================
# Artlink Final Release Gate (Linux / macOS / Docker / CI)
# Usage:
#   bash scripts/release-gate.sh
#   BASE_URL=http://localhost:8080 bash scripts/release-gate.sh
# ============================================================================

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
ROOT_DIR="$(cd "$SCRIPT_DIR/.." && pwd)"

echo "=== Step 1: Running Static, Migration, Unit/Feature Tests & Preflight ==="
bash "$SCRIPT_DIR/verify.sh"

echo "=== Step 2: Verifying Anti-Stampede Lock, Jitter & Backoff Guards ==="
grep -q 'Cache::lock' "$ROOT_DIR/app/Support/CacheVersionManager.php"
grep -q 'applyJitter' "$ROOT_DIR/app/Support/CacheVersionManager.php"
grep -q 'function backoff' "$ROOT_DIR/app/Modules/Media/Jobs/ProcessArtworkMediaJob.php"
grep -q 'function backoff' "$ROOT_DIR/app/Modules/Contact/Jobs/ContactClickLogged.php"
echo "[OK] Stampede protection, TTL jitter, and job backoff verified."

if [ -n "${BASE_URL:-}" ]; then
  BASE="${BASE_URL%/}"
  echo "=== Step 3: Live Post-Deploy Smoke Tests ($BASE) ==="
  curl -fsS -H "X-Request-ID: release_smoke_001" "$BASE/health" | grep -q '"status":"ready"'
  echo "[OK] GET /health -> ready"

  ETAG=$(curl -sSI "$BASE/api/v1/artworks?page=1&per_page=999&sort=featured&lang=ar" | awk -F': ' 'tolower($1)=="etag"{print $2}' | tr -d '\r')
  [ -n "$ETAG" ] || { echo "[FAIL] Missing ETag header"; exit 1; }
  STATUS_304=$(curl -s -o /dev/null -w "%{http_code}" -H "If-None-Match: $ETAG" "$BASE/api/v1/artworks?page=1&per_page=999&sort=featured&lang=ar")
  [ "$STATUS_304" = "304" ] || { echo "[FAIL] Expected 304, got $STATUS_304"; exit 1; }
  echo "[OK] GET /api/v1/artworks ETag -> 304 Not Modified"

  CLICK_STATUS=$(curl -s -o /dev/null -w "%{http_code}" -X POST "$BASE/api/v1/contact-clicks" \
    -H "Content-Type: application/json" \
    -d '{"designer_id":1,"artwork_id":1,"channel_type":"whatsapp","locale":"ar"}')
  [ "$CLICK_STATUS" = "202" ] || { echo "[FAIL] Expected 202 from contact-clicks, got $CLICK_STATUS"; exit 1; }
  echo "[OK] POST /api/v1/contact-clicks -> 202 Accepted"

  curl -fsS "$BASE/?lang=ar" | grep -q 'dir="rtl"'
  curl -fsS "$BASE/?lang=en" | grep -q 'dir="ltr"'
  echo "[OK] Bilingual RTL/LTR storefront verified."
fi

echo "Artlink Release Gate PASSED."
