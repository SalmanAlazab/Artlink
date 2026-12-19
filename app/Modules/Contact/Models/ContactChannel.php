<?php

declare(strict_types=1);

namespace App\Modules\Contact\Models;

use App\Modules\Designers\Models\Designer;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class ContactChannel extends Model
{
    public const TYPE_WHATSAPP = 'whatsapp';
    public const TYPE_EMAIL = 'email';

    protected $table = 'contact_channels';

    protected $fillable = [
        'designer_id',
        'channel_type',
        'channel_value',
        'is_primary',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'designer_id' => 'integer',
            'is_primary'  => 'boolean',
            'is_active'   => 'boolean',
        ];
    }

    /** @return BelongsTo<Designer, $this> */
    public function designer(): BelongsTo
    {
        return $this->belongsTo(Designer::class, 'designer_id');
    }
}
