<?php

declare(strict_types=1);

namespace App\Support;

/**
 * Stateless authenticated RBAC principal for protected admin endpoints.
 */
final readonly class AdminActor
{
    public const ROLE_SUPER_ADMIN = 'super_admin';
    public const ROLE_CATALOG_EDITOR = 'catalog_editor';
    public const ROLE_ANALYTICS_VIEWER = 'analytics_viewer';

    /** @var array<string, list<string>> */
    public const ROLE_ABILITIES = [
        self::ROLE_SUPER_ADMIN => [
            'artwork.create',
            'artwork.update',
            'artwork.archive',
            'designer.contacts.update',
            'media.upload',
            'analytics.read',
        ],
        self::ROLE_CATALOG_EDITOR => [
            'artwork.create',
            'artwork.update',
            'media.upload',
        ],
        self::ROLE_ANALYTICS_VIEWER => [
            'analytics.read',
        ],
    ];

    public function __construct(
        public string $role,
        public string $tokenFingerprint,
    ) {
    }

    public function hasAbility(string $ability): bool
    {
        $abilities = self::ROLE_ABILITIES[$this->role] ?? [];
        return in_array($ability, $abilities, true);
    }
}
