<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SearchLog extends Model
{
    protected $fillable = [
        'user_id',
        'query',
        'results_count',
        'type',
    ];

    public $timestamps = true;

    // We only need created_at, but Laravel handles both by default.
    // We can disable updated_at if we want, but keeping it simple for now.
    const UPDATED_AT = null;

    protected $casts = [
        'created_at' => 'datetime',
    ];

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
