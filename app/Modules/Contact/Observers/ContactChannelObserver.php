<?php

declare(strict_types=1);

namespace App\Modules\Contact\Observers;

use App\Modules\Contact\Models\ContactChannel;
use App\Support\CacheVersionManager;

/**
 * Automatically invalidates designer & catalog version keys when WhatsApp/Email channels change.
 */
final class ContactChannelObserver
{
    public function __construct(
        private readonly CacheVersionManager $cache,
    ) {
    }

    public function saved(ContactChannel $channel): void
    {
        $this->invalidate($channel);
    }

    public function deleted(ContactChannel $channel): void
    {
        $this->invalidate($channel);
    }

    private function invalidate(ContactChannel $channel): void
    {
        $designerSlug = $channel->designer()->value('slug');
        if (is_string($designerSlug) && $designerSlug !== '') {
            $this->cache->invalidateDesigner($designerSlug);
        } else {
            $this->cache->invalidateCatalog();
        }
    }
}
