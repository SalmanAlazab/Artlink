<?php

declare(strict_types=1);

namespace App\Modules\Contact\Models;

use Illuminate\Database\Eloquent\Model;

final class ContactClickDailyRollup extends Model
{
    protected $table = 'contact_click_daily_rollups';

    protected $fillable = [
        'metric_date',
        'designer_id',
        'artwork_id',
        'channel_type',
        'locale',
        'clicks_count',
    ];

    protected function casts(): array
    {
        return [
            'designer_id'  => 'integer',
            'artwork_id'   => 'integer',
            'clicks_count' => 'integer',
        ];
    }
}
