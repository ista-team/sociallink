<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BrandProfile extends Model
{
    use HasFactory;

    protected $fillable = [
        'workspace_id',
        'brand_name',
        'industry',
        'website',
        'products_services',
        'target_audience',
        'brand_tone',
        'language',
        'country',
        'brand_colors',
        'logo_url',
        'ai_summary',
    ];

    protected $casts = [
        'brand_colors' => 'array',
    ];

    public function workspace(): BelongsTo
    {
        return $this->belongsTo(Workspace::class);
    }
}
