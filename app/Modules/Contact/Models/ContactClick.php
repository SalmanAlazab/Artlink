<?php

declare(strict_types=1);

namespace App\Modules\Contact\Models;

use Illuminate\Database\Eloquent\Model;

final class ContactClick extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'contact_clicks';

    protected $fillable = [
        'designer_id',
        'artwork_id',
        'channel_type',
        'locale',
        'ip_hash',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'designer_id' => 'integer',
            'artwork_id'  => 'integer',
        ];
    }
}
