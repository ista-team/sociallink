<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ContentStrategy extends Model
{
    use HasFactory;

    protected $fillable = [
        'workspace_id',
        'name',
        'objectives',
        'content_pillars',
        'posting_frequency',
        'platforms',
        'content_types',
        'hashtags',
        'notes',
        'is_active',
    ];

    protected $casts = [
        'content_pillars'   => 'array',
        'platforms'         => 'array',
        'content_types'     => 'array',
        'hashtags'          => 'array',
        'is_active'         => 'boolean',
    ];

    public function workspace(): BelongsTo
    {
        return $this->belongsTo(Workspace::class);
    }

    public function publications(): HasMany
    {
        return $this->hasMany(Publication::class);
    }
}
