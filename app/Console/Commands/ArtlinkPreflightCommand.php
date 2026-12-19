<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Support\CacheVersionManager;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * Pre-deployment verification command: php artisan artlink:preflight
 * Verifies required tables, SQL Server covering indexes, Cache::increment versioning,
 * and critical production configuration before releasing traffic.
 */
final class ArtlinkPreflightCommand extends Command
{
    protected $signature = 'artlink:preflight {--strict : Fail if optional production warnings exist}';

    protected $description = 'Verify Artlink database tables, SQL Server covering indexes, cache versioning, and runtime config before deployment.';

    /** @var list<string> */
    private const REQUIRED_TABLES = [
        'categories',
        'designers',
        'contact_channels',
        'artworks',
        'contact_clicks',
        'contact_click_daily_rollups',
        'admin_audit_logs',
        'failed_jobs',
    ];

    /** @var list<string> */
    private const SQLSRV_COVERING_INDEXES = [
        'IX_artworks_covering_global_latest',
        'IX_artworks_covering_category_featured',
        'IX_artworks_covering_search_titles',
        'IX_artworks_covering_cat_designer_created',
        'IX_contact_channels_covering_designer',
        'IX_categories_covering_active_sort',
        'IX_designers_covering_active_join',
    ];

    public function handle(CacheVersionManager $cacheVersions): int
    {
        $failures = 0;

        // 1. Database connectivity & required tables
        $this->info('1. Checking database connectivity & schema tables...');
        try {
            DB::select('SELECT 1 AS ok');
            $driver = DB::getDriverName();
            $this->line("   [OK] Connected via driver: {$driver}");

            foreach (self::REQUIRED_TABLES as $table) {
                if (Schema::hasTable($table)) {
                    $this->line("   [OK] Table exists: {$table}");
                } else {
                    $this->error("   [FAIL] Missing required table: {$table}");
                    $failures++;
                }
            }

            // 2. Verify SQL Server filtered covering indexes when running on sqlsrv
            if ($driver === 'sqlsrv') {
                $this->info('2. Checking SQL Server covering indexes...');
                $existing = DB::table('sys.indexes')
                    ->whereIn('name', self::SQLSRV_COVERING_INDEXES)
                    ->pluck('name')
                    ->all();

                foreach (self::SQLSRV_COVERING_INDEXES as $idx) {
                    if (in_array($idx, $existing, true)) {
                        $this->line("   [OK] Covering index present: {$idx}");
                    } else {
                        $this->error("   [FAIL] Missing SQL Server covering index: {$idx}");
                        $failures++;
                    }
                }
            } else {
                $this->line("2. Skipping SQL Server sys.indexes check (active driver: {$driver}).");
            }
        } catch (Throwable $e) {
            $this->error('   [FAIL] Database check failed: ' . $e->getMessage());
            $failures++;
        }

        // 3. Cache read/write & atomic version increment check
        $this->info('3. Checking cache store & Cache::increment version keys...');
        try {
            $store = (string) config('cache.default');
            $probeKey = 'preflight:probe:' . bin2hex(random_bytes(4));
            Cache::put($probeKey, 'ok', 15);
            $val = Cache::get($probeKey);
            Cache::forget($probeKey);

            $ns = 'preflight_' . bin2hex(random_bytes(3));
            $v1 = $cacheVersions->version($ns);
            $v2 = $cacheVersions->bump($ns);
            Cache::forget('ver:' . $ns);

            if ($val === 'ok' && $v2 === ($v1 + 1)) {
                $this->line("   [OK] Cache store '{$store}' passed R/W and atomic increment ({$v1} -> {$v2}).");
            } else {
                $this->error("   [FAIL] Cache store '{$store}' failed round-trip or increment check.");
                $failures++;
            }
        } catch (Throwable $e) {
            $this->error('   [FAIL] Cache check failed: ' . $e->getMessage());
            $failures++;
        }

        // 4. Runtime security & bounds verification
        $this->info('4. Checking runtime bounds & security config...');
        $maxPerPage = (int) config('artlink.pagination.max_per_page', 24);
        $this->line("   [OK] MAX_PER_PAGE = {$maxPerPage}");

        if ($this->option('strict') && (string) config('artlink.security.admin_token', '') === '') {
            $this->error('   [FAIL] ARTLINK_ADMIN_TOKEN is empty in strict mode.');
            $failures++;
        }

        if ($failures > 0) {
            $this->error("\nPreflight FAILED with {$failures} issue(s).");
            return self::FAILURE;
        }

        $this->info("\nArtlink preflight PASSED — ready for release.");
        return self::SUCCESS;
    }
}
