<?php

declare(strict_types=1);

namespace App\Modules\Designers\Http\Controllers;

use App\Modules\Designers\Services\DesignerService;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Routing\Controller;

final class DesignerProfileController extends Controller
{
    public function __construct(
        private readonly DesignerService $designers,
    ) {
    }

    public function show(Request $request, string $slug): Response
    {
        $profile = $this->designers->getProfile(
            slug: $slug,
            locale: app()->getLocale(),
            rawPage: $request->query('page', 1),
            rawPerPage: $request->query('per_page'),
        );

        if ($profile === null) {
            abort(404);
        }

        return response()
            ->view('designers.show', ['profile' => $profile])
            ->header('Cache-Control', 'public, max-age=120, stale-while-revalidate=60');
    }
}
