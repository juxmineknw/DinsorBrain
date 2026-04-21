<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class SocialPlatform extends Model
{
    use HasFactory;

    protected $fillable = [
        'name',
        'color',
        'bg',
    ];

    /**
     * Get the formats for the platform.
     */
    public function formats()
    {
        return $this->hasMany(SocialFormat::class, 'platform_id');
    }
}
