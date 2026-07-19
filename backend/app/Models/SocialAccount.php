<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SocialAccount extends Model
{
    use HasFactory;

    protected $fillable = [
        'workspace_id',
        'platform',
        'account_name',
        'account_id',
        'access_token',
        'refresh_token',
        'token_expires_at',
        'is_active',
        'metadata',
    ];

    protected $casts = [
        'is_active'        => 'boolean',
        'metadata'         => 'array',
        'token_expires_at' => 'datetime',
        // Fix #4: Encrypt tokens at rest — auto-encrypted on write, decrypted on read.
        // $hidden ensures they never appear in JSON API responses.
        'access_token'     => 'encrypted',
        'refresh_token'    => 'encrypted',
    ];

    /**
     * These fields are never serialised to JSON responses.
     * To send tokens to n8n, access them explicitly via $model->access_token
     * (the cast handles decryption automatically).
     */
    protected $hidden = [
        'access_token',
        'refresh_token',
    ];

    public function workspace(): BelongsTo
    {
        return $this->belongsTo(Workspace::class);
    }

    public function publications(): HasMany
    {
        return $this->hasMany(Publication::class);
    }

    public function scheduledPosts(): HasMany
    {
        return $this->hasMany(ScheduledPost::class);
    }
}
