<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class SocialFormat extends Model
{
    use HasFactory;

    protected $fillable = [
        'platform_id',
        'platform', // Keep for backward compatibility
        'name',
        'width',
        'height',
        'unit',
    ];

    /**
     * Get the platform that owns the format.
     * Named 'platformRelation' to avoid conflict with 'platform' column
     */
    public function platformRelation()
    {
        return $this->belongsTo(SocialPlatform::class, 'platform_id');
    }
}
