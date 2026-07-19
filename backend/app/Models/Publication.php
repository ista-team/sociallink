<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Publication extends Model
{
    use HasFactory;

    protected $fillable = [
        'workspace_id',
        'social_account_id',
        'content_strategy_id',
        'title',
        'body',
        'media_urls',
        'platform',
        'status',
        'published_at',
        'platform_post_id',
        'ai_generated',
        'ai_prompt',
        'metadata',
    ];

    protected $casts = [
        'media_urls'   => 'array',
        'metadata'     => 'array',
        'ai_generated' => 'boolean',
        'published_at' => 'datetime',
    ];

    public function workspace(): BelongsTo
    {
        return $this->belongsTo(Workspace::class);
    }

    public function socialAccount(): BelongsTo
    {
        return $this->belongsTo(SocialAccount::class);
    }

    public function contentStrategy(): BelongsTo
    {
        return $this->belongsTo(ContentStrategy::class);
    }

    public function scheduledPost()
    {
        return $this->hasOne(ScheduledPost::class);
    }
}
