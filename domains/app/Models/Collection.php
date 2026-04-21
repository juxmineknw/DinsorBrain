<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

class Collection extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'name',
        'icon',
        'color',
        'icon_type',
        'is_public',
        'is_pinned',
        'parent_id',
        'is_archived',
        'share_token',
        'created_by',
        'updated_by',
        'deleted_by',
        'archive_category_id',
        'global_permission',
    ];

    protected $hidden = [
        'deleted_at',
    ];

    public function archiveCategory()
    {
        return $this->belongsTo(ArchiveCategory::class, 'archive_category_id');
    }

    /**
     * Get creative categories belonging to this collection.
     */
    public function creativeCategories()
    {
        return $this->hasMany(CreativeCategory::class, 'collection_id');
    }

    protected $casts = [
        'is_archived' => 'boolean',
        'is_pinned' => 'boolean',
        'is_public' => 'boolean',
    ];

    protected $appends = ['is_starred', 'is_subscribed', 'type'];

    public function getTypeAttribute()
    {
        return 'collection';
    }

    /**
     * Get the parent collection.
     */
    public function parent()
    {
        return $this->belongsTo(Collection::class, 'parent_id');
    }

    /**
     * Get the child collections.
     */
    public function children()
    {
        return $this->hasMany(Collection::class, 'parent_id')
            ->where('is_archived', false)
            ->orderBy('name');
    }

    /**
     * Get all documents in this collection.
     */
    public function documents()
    {
        return $this->hasMany(Document::class)
            ->whereNull('parent_id')
            ->where('is_archived', false)
            ->orderBy('title');
    }

    /**
     * Get all documents including nested.
     */
    public function allDocuments()
    {
        return $this->hasMany(Document::class)->where('is_archived', false);
    }

    /**
     * Get speakers belonging to this collection.
     */
    public function speakers()
    {
        return $this->hasMany(Speaker::class);
    }

    /**
     * Generate a share token.
     */
    public function generateShareToken()
    {
        $this->share_token = Str::random(32);
        $this->save();
        return $this->share_token;
    }

    /**
     * Revoke share token.
     */
    public function revokeShareToken()
    {
        $this->share_token = null;
        $this->save();
    }

    /**
     * Get recursive children with documents.
     */
    public function childrenRecursive()
    {
        return $this->children()->with('childrenRecursive', 'documents', 'createdBy:id,name,avatar');
    }

    /**
     * Get the user who created this collection.
     */
    public function createdBy()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * Get the user who last updated this collection.
     */
    public function updatedBy()
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    public function favorites()
    {
        return $this->morphMany(Favorite::class, 'favoritable');
    }

    public function subscriptions()
    {
        return $this->morphMany(Subscription::class, 'subscribable');
    }

    public function pins()
    {
        return $this->morphMany(Pin::class, 'pinnable');
    }

    /**
     * Get all views for this collection.
     */
    public function views()
    {
        return $this->hasMany(CollectionView::class);
    }

    /**
     * Get the user who deleted this collection.
     */
    public function deletedBy()
    {
        return $this->belongsTo(User::class, 'deleted_by');
    }

    /**
     * Get members of this collection.
     */
    public function members()
    {
        return $this->belongsToMany(User::class, 'collection_user')
            ->withPivot('role')
            ->withTimestamps();
    }

    /**
     * Get all departments that have access to this collection.
     */
    public function departments()
    {
        return $this->belongsToMany(Department::class, 'collection_department')
            ->withPivot('permission')
            ->withTimestamps();
    }

    public function getIsStarredAttribute()
    {
        if (!auth()->check()) {
            return false;
        }
        return $this->favorites()->where('user_id', auth()->id())->exists();
    }

    public function getIsSubscribedAttribute()
    {
        if (!auth()->check()) {
            return false;
        }
        return $this->subscriptions()->where('user_id', auth()->id())->exists();
    }

    public function getIsPinnedAttribute()
    {
        if (!auth()->check()) {
            return false;
        }
        return $this->pins()->where('user_id', auth()->id())->exists();
    }

    protected static function boot()
    {
        parent::boot();

        static::deleting(function ($collection) {
            if (auth()->check()) {
                try {
                    $collection->deleted_by = auth()->id();
                    $collection->saveQuietly();
                } catch (\Exception $e) {
                    \Log::warning("Failed to record deleted_by for collection: " . $e->getMessage());
                }
            }
        });
    }
}
