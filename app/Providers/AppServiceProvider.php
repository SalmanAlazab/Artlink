<?php

declare(strict_types=1);

namespace App\Providers;

use App\Policies\ArtworkPolicy;
use App\Policies\DesignerPolicy;
use App\Support\AdminActor;
use App\Support\CacheVersionManager;
use App\Support\RequestTelemetry;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

final class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(RequestTelemetry::class);
        $this->app->singleton(CacheVersionManager::class);
    }

    public function boot(): void
    {
        Model::shouldBeStrict(!$this->app->isProduction());

        // Granular RBAC Gates delegating to ArtworkPolicy & DesignerPolicy
        Gate::define('artwork.create', [ArtworkPolicy::class, 'create']);
        Gate::define('artwork.update', [ArtworkPolicy::class, 'update']);
        Gate::define('artwork.archive', [ArtworkPolicy::class, 'archive']);
        Gate::define('media.upload', [ArtworkPolicy::class, 'uploadCover']);
        Gate::define('designer.contacts.update', [DesignerPolicy::class, 'updateContacts']);
        Gate::define('analytics.read', static fn (AdminActor $actor): bool => $actor->hasAbility('analytics.read'));

        // Slow Query Logging correlated with X-Request-ID (logs parameterized SQL template only — never raw bindings)
        DB::listen(static function (QueryExecuted $query): void {
            $thresholdMs = (float) config('database.slow_query_ms', 150);
            if ($query->time < $thresholdMs) {
                return;
            }

            $requestId = '';
            if (app()->bound('request')) {
                $requestId = (string) request()->attributes->get('request_id', '');
            }

            Log::warning('database.slow_query', [
                'request_id'     => $requestId,
                'connection'     => $query->connectionName,
                'time_ms'        => round($query->time, 2),
                'threshold_ms'   => $thresholdMs,
                'bindings_count' => count($query->bindings),
                'sql'            => $query->sql,
            ]);
        });

        RateLimiter::for('artlink-search', static function (Request $request): Limit {
            if (!$request->filled('q')) {
                return Limit::none();
            }

            $perMin = (int) config('artlink.security.rate_limit_search', 60);
            return Limit::perMinute($perMin)->by('search:' . $request->ip());
        });

        RateLimiter::for('artlink-contact-clicks', static function (Request $request): Limit {
            $perMin = (int) config('artlink.security.rate_limit_clicks', 40);
            return Limit::perMinute($perMin)->by('clicks:' . $request->ip());
        });

        RateLimiter::for('artlink-admin-writes', static function (Request $request): Limit {
            $perMin = (int) config('artlink.security.rate_limit_admin', 30);
            return Limit::perMinute($perMin)->by('admin:' . $request->ip());
        });
    }
}
