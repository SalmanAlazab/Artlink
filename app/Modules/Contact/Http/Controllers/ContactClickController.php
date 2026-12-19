<?php

declare(strict_types=1);

namespace App\Modules\Contact\Http\Controllers;

use App\Modules\Contact\Http\Requests\StoreContactClickRequest;
use App\Modules\Contact\Services\ContactClickService;
use Illuminate\Http\JsonResponse;
use Illuminate\Routing\Controller;

final class ContactClickController extends Controller
{
    public function __construct(
        private readonly ContactClickService $clicks,
    ) {
    }

    public function store(StoreContactClickRequest $request): JsonResponse
    {
        $validated = $request->validated();
        $requestId = (string) $request->attributes->get('request_id', '');

        $this->clicks->dispatchNonBlocking(
            designerId: (int) $validated['designer_id'],
            artworkId: isset($validated['artwork_id']) ? (int) $validated['artwork_id'] : null,
            channelType: (string) $validated['channel_type'],
            locale: (string) ($validated['locale'] ?? app()->getLocale()),
            clientIp: (string) ($request->ip() ?? '127.0.0.1'),
            requestId: $requestId,
        );

        return response()->json([
            'status'     => 'accepted',
            'request_id' => $requestId,
        ], 202, [
            'Cache-Control' => 'no-store',
            'X-API-Version' => 'v1',
        ]);
    }
}
