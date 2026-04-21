<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Tag extends Model
{
    use HasFactory;

    protected $fillable = ['name', 'color', 'user_id'];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    // ── Polymorphic relations ──

    public function documents()
    {
        return $this->morphedByMany(Document::class, 'taggable');
    }

    public function collections()
    {
        return $this->morphedByMany(Collection::class, 'taggable');
    }

    public function posts()
    {
        return $this->morphedByMany(Post::class, 'taggable');
    }

    public function speakers()
    {
        return $this->morphedByMany(Speaker::class, 'taggable');
    }

    public function creativeAssets()
    {
        return $this->morphedByMany(CreativeAsset::class, 'taggable');
    }

    /**
     * Get all related content across every type that shares this tag.
     */
    public function allRelated()
    {
        return [
            'posts' => $this->posts()->with('user')->get(),
            'speakers' => $this->speakers()->get(),
            'creative_assets' => $this->creativeAssets()->with('category')->get(),
            'documents' => $this->documents()->get(),
            'collections' => $this->collections()->get(),
        ];
    }
}
