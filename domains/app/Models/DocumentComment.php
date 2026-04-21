<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class DocumentComment extends Model
{
    use HasFactory;

    protected $fillable = [
        'document_id',
        'user_id',
        'content',
        'parent_id',
    ];

    /**
     * Get the document that owns the comment.
     */
    public function document()
    {
        return $this->belongsTo(Document::class);
    }

    /**
     * Get the user who wrote the comment.
     */
    public function user()
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Get parent comment (for replies).
     */
    public function parent()
    {
        return $this->belongsTo(DocumentComment::class, 'parent_id');
    }

    /**
     * Get replies to this comment.
     */
    /**
     * Get replies to this comment.
     */
    public function replies()
    {
        return $this->hasMany(DocumentComment::class, 'parent_id')->orderBy('created_at', 'asc');
    }

    /**
     * Get likes for the comment.
     */
    public function likes()
    {
        return $this->belongsToMany(User::class, 'comment_likes', 'comment_id', 'user_id')->withTimestamps();
    }

    /**
     * Check if liked by specific user
     */
    public function isLikedBy($userId)
    {
        return $this->likes()->where('user_id', $userId)->exists();
    }
}
