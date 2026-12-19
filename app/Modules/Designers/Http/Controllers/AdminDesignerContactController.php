<?php

declare(strict_types=1);

namespace App\Modules\Designers\Http\Controllers;

use App\Modules\Designers\Http\Requests\UpdateDesignerContactsRequest;
use App\Modules\Designers\Services\DesignerService;
use App\Support\AdminAuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Gate;

final class AdminDesignerContactController extends Controller
{
    public function __construct(
        private readonly DesignerService $designers,
        private readonly AdminAuditLogger $audit,
    ) {
    }

    public function update(UpdateDesignerContactsRequest $request, int $id): JsonResponse
    {
        $actor = $request->attributes->get('admin_actor');
        if (!Gate::forUser($actor)->allows('designer.contacts.update')) {
            return response()->json(['error' => 'Forbidden: insufficient role for designer.contacts.update.'], 403);
        }

        $channels = $request->normalizedChannels();
        $updated = $this->designers->replaceContactChannels($id, $channels);

        if (!$updated) {
            return response()->json(['error' => 'Designer not found.'], 404);
        }

        $this->audit->record($actor, 'designer.contacts.update', 'designer', $id, (string) $request->attributes->get('request_id', ''), [
            'channel_types' => array_column($channels, 'channel_type'),
        ]);

        return response()->json([
            'status'            => 'updated',
            'designer_id'       => $id,
            'channels'          => $channels,
            'cache_invalidated' => true,
        ], 200, ['Cache-Control' => 'no-store']);
    }
}
