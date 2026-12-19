<?php

declare(strict_types=1);

namespace App\Modules\Contact\Http\Controllers;

use App\Modules\Contact\Services\ClickRollupService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Gate;

/**
 * Protected admin reporting endpoint reading pre-aggregated daily click rollups.
 */
final class AdminAnalyticsController extends Controller
{
    public function __construct(
        private readonly ClickRollupService $rollups,
    ) {
    }

    public function rollups(Request $request): JsonResponse
    {
        $actor = $request->attributes->get('admin_actor');
        if (!Gate::forUser($actor)->allows('analytics.read')) {
            return response()->json(['error' => 'Forbidden: insufficient role for analytics.read.'], 403);
        }

        $designerId = is_numeric($request->query('designer_id')) ? (int) $request->query('designer_id') : null;
        $days = is_numeric($request->query('days')) ? (int) $request->query('days') : 30;

        return response()->json([
            'days' => max(1, min(365, $days)),
            'data' => $this->rollups->summary($designerId, $days),
        ], 200, ['Cache-Control' => 'no-store']);
    }
}
