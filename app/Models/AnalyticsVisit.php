<?php

namespace App\Models;

use App\Casts\UtcDateTime;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AnalyticsVisit extends Model
{
    public const REFERRER_DIRECT = 'direct';

    public const REFERRER_INTERNAL = 'internal';

    public const REFERRER_EXTERNAL = 'external';

    public $timestamps = false;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'community_id',
        'user_id',
        'path',
        'referrer_type',
        'referrer_host',
        'visited_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'visited_at' => UtcDateTime::class,
        ];
    }

    public function community(): BelongsTo
    {
        return $this->belongsTo(Community::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
