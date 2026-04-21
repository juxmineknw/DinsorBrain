<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class Item extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id',
        'parent_id',
        'title',
        'type',
        'content',
        'icon',
        'icon_type',
        'color',
        'is_starred',
        'is_subscribed',
        'position',
    ];

    protected $casts = [
        'is_starred' => 'boolean',
        'is_subscribed' => 'boolean',
        'position' => 'integer',
        'updated_at' => 'datetime',
        'created_at' => 'datetime',
    ];

    // Relationships

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(Item::class, 'parent_id');
    }

    public function children(): HasMany
    {
        return $this->hasMany(Item::class, 'parent_id')->orderBy('position', 'asc');
    }

    // Recursive loading helper
    public function loadRecursiveChildren()
    {
        return $this->load([
            'children' => function ($query) {
                $query->orderBy('position', 'asc');
            }
        ]);
    }
}
