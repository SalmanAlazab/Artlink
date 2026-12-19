#!/usr/bin/env bash
set -euo pipefail

# ============================================================================
# Artlink Laravel Quality Gate (Linux / macOS / Docker / CI)
# Runs: Static checks, Migration checks, and PHPUnit/Pest test suite.
# ============================================================================

ROOT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
FAILURES=0

echo "=== 1. Modular Structure & Static PHP Checks ==="
for mod in Catalog Designers Contact Media; do
  for sub in Models Repositories Services Http/Controllers Providers; do
    if [ ! -d "$ROOT_DIR/app/Modules/$mod/$sub" ]; then
      echo "[FAIL] Missing app/Modules/$mod/$sub"
      FAILURES=$((FAILURES + 1))
    fi
  done
done

while IFS= read -r -d '' file; do
  if ! php -l "$file" >/dev/null; then
    echo "[FAIL] Syntax error: $file"
    FAILURES=$((FAILURES + 1))
  fi
  if ! grep -Eq 'declare\s*\(\s*strict_types\s*=\s*1\s*\)\s*;' "$file"; then
    echo "[FAIL] Missing declare(strict_types=1): $file"
    FAILURES=$((FAILURES + 1))
  fi
done < <(find "$ROOT_DIR/app" "$ROOT_DIR/bootstrap" "$ROOT_DIR/config" "$ROOT_DIR/database" "$ROOT_DIR/routes" "$ROOT_DIR/tests" -name '*.php' -print0)

if grep -RniE 'Cache::tags\s*\(' "$ROOT_DIR/app" >/dev/null 2>&1; then
  echo "[FAIL] Forbidden Cache::tags() found; use CacheVersionManager (Cache::increment)."
  FAILURES=$((FAILURES + 1))
fi

echo "=== 2. Migration Integrity Checks ==="
MIG_COUNT=0
for mig in "$ROOT_DIR"/database/migrations/*.php; do
  [ -f "$mig" ] || continue
  MIG_COUNT=$((MIG_COUNT + 1))
  if ! grep -Eq 'function[[:space:]]+up[[:space:]]*\(' "$mig" || ! grep -Eq 'function[[:space:]]+down[[:space:]]*\(' "$mig"; then
    echo "[FAIL] Migration missing up()/down(): $mig"
    FAILURES=$((FAILURES + 1))
  fi
done
echo "[OK] Verified $MIG_COUNT Laravel migration files."

echo "=== 3. PHPUnit / Pest Tests & Preflight ==="
if [ -f "$ROOT_DIR/vendor/autoload.php" ]; then
  if [ -x "$ROOT_DIR/vendor/bin/pest" ]; then
    "$ROOT_DIR/vendor/bin/pest" || FAILURES=$((FAILURES + 1))
  else
    php "$ROOT_DIR/artisan" test || FAILURES=$((FAILURES + 1))
  fi
  DB_CONNECTION=sqlite DB_DATABASE=:memory: CACHE_STORE=array php "$ROOT_DIR/artisan" migrate --force --quiet || true
  php "$ROOT_DIR/artisan" artlink:preflight || FAILURES=$((FAILURES + 1))
else
  echo "[WARN] vendor/ not installed; run composer install first."
fi

if [ "$FAILURES" -gt 0 ]; then
  echo "Verification FAILED ($FAILURES issue(s))."
  exit 1
fi

echo "[OK] All Artlink Laravel verification checks PASSED."
