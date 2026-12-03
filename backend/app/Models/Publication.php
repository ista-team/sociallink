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
        'owner_id',
        'owner_type',
        'social_account_id',
        'content_strategy_id',
        'title',
        'body',
        'media_urls',
        'platform',
        'status',
        'scheduled_at',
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

    protected $appends = ['content', 'image_url'];

    public function getContentAttribute(): ?string
    {
        return $this->body;
    }

    public function setContentAttribute(?string $value): void
    {
        $this->attributes['body'] = $value;
    }

    public function getImageUrlAttribute(): ?string
    {
        $mediaUrls = $this->media_urls;
        if (is_string($mediaUrls)) {
            $mediaUrls = json_decode($mediaUrls, true);
        }
        return is_array($mediaUrls) && !empty($mediaUrls) ? $mediaUrls[0] : null;
    }

    public function setImageUrlAttribute(?string $value): void
    {
        $this->attributes['media_urls'] = json_encode($value ? [$value] : []);
    }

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
