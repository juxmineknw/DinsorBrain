<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class CollectionView extends Model
{
    use HasFactory;

    protected $fillable = [
        'collection_id',
        'user_id',
        'ip_address',
        'user_agent',
        'viewed_at'
    ];

    public $timestamps = false;

    protected $casts = [
        'viewed_at' => 'datetime'
    ];

    public function collection()
    {
        return $this->belongsTo(Collection::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
