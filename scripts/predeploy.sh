#!/usr/bin/env bash
set -euo pipefail

# ============================================================================
# Artlink Unified Pre-Deploy Verification Command (Linux / macOS / Docker / CI)
# Single command checking: .env.example, migrations, cache, tests, and smoke checks.
# Usage:
#   bash scripts/predeploy.sh
#   BASE_URL=http://localhost:8080 bash scripts/predeploy.sh
# ============================================================================

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
ROOT_DIR="$(cd "$SCRIPT_DIR/.." && pwd)"
ENV_FILE="$ROOT_DIR/.env.example"

echo "=== 1. Validating .env.example Required Production Keys ==="
REQUIRED_KEYS=(
  APP_KEY APP_LOCALE DB_CONNECTION DB_HOST DB_READ_HOST DB_CONNECTION_POOLING
  DB_MAX_POOL_SIZE DB_LOGIN_TIMEOUT DB_QUERY_TIMEOUT DB_SLOW_QUERY_MS DB_TRANSIENT_RETRIES DB_LOCK_TIMEOUT_MS CACHE_STORE
  REDIS_TIMEOUT REDIS_READ_TIMEOUT ARTLINK_MAX_PER_PAGE
  ARTLINK_CACHE_JITTER_PERCENT ARTLINK_CACHE_LOCK_SECONDS
  ARTLINK_ADMIN_TOKEN ARTLINK_EDITOR_TOKEN ARTLINK_ANALYST_TOKEN
  ARTLINK_CSRF_SECRET ARTLINK_MAX_JSON_BYTES CORS_ALLOWED_ORIGINS
  MEDIA_DISK ARTLINK_CONTACT_WEBHOOK_TIMEOUT ARTLINK_CB_FAILURE_THRESHOLD
)

FAILURES=0
for key in "${REQUIRED_KEYS[@]}"; do
  if ! grep -qE "^${key}=" "$ENV_FILE"; then
    echo "[FAIL] Missing key in .env.example: $key"
    FAILURES=$((FAILURES + 1))
  fi
done
[ "$FAILURES" -eq 0 ] && echo "[OK] All ${#REQUIRED_KEYS[@]} required keys present in .env.example." || exit 1

echo ""
echo "=== 2. Running Release Gate (Static, Migrations, Cache/Queue Guards, Tests & Smoke) ==="
bash "$SCRIPT_DIR/release-gate.sh"

echo ""
echo "Artlink PREDEPLOY CHECKLIST PASSED — ready to deploy."
