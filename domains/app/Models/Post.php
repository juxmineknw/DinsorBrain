<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Post extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'department_id',
        'user_id',
        'title',
        'content',
        'is_pinned',
        'is_edited',
    ];

    protected $casts = [
        'is_pinned' => 'boolean',
        'is_edited' => 'boolean',
    ];

    public function department()
    {
        return $this->belongsTo(Department::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function comments()
    {
        return $this->hasMany(PostComment::class)->whereNull('parent_id')->orderBy('created_at', 'asc');
    }

    public function allComments()
    {
        return $this->hasMany(PostComment::class);
    }

    public function reactions()
    {
        return $this->morphMany(PostReaction::class, 'reactable');
    }

    public function attachments()
    {
        return $this->hasMany(PostAttachment::class);
    }

    public function tags()
    {
        return $this->morphToMany(Tag::class, 'taggable');
    }
}
