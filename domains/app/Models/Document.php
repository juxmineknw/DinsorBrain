<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Document extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'collection_id',
        'parent_id',
        'title',
        'icon',
        'icon_type',
        'color',
        'content',
        'is_published',
        'is_archived',
        'is_pinned',
        'archive_category_id',
        'public_token',
        'global_permission',
        'inherit_permissions',
        'link_permission',
        'created_by',
        'updated_by',
        'deleted_by',
    ];

    public function archiveCategory()
    {
        return $this->belongsTo(ArchiveCategory::class, 'archive_category_id');
    }

    protected $casts = [
        'is_published' => 'boolean',
        'is_archived' => 'boolean',
        'is_pinned' => 'boolean',
    ];

    protected $appends = ['is_starred', 'is_subscribed', 'type'];

    public function getTypeAttribute()
    {
        return 'document';
    }

    /**
     * Get the collection that owns the document.
     */
    public function collection()
    {
        return $this->belongsTo(Collection::class);
    }

    /**
     * Get the parent document.
     */
    public function parent()
    {
        return $this->belongsTo(Document::class, 'parent_id');
    }

    public function children()
    {
        return $this->hasMany(Document::class, 'parent_id')
            ->where('is_archived', false)
            ->orderBy('title');
    }

    /**
     * Get recursive children.
     */
    public function childrenRecursive()
    {
        return $this->children()->with('childrenRecursive');
    }

    /**
     * Get breadcrumb path including collection.
     */
    public function getBreadcrumb()
    {
        $path = collect([$this]);
        $current = $this;

        // Traverse parent documents
        while ($current->parent) {
            $current = $current->parent;
            $path->prepend($current);
        }

        // Prepend collection at the beginning if exists
        if ($this->collection) {
            $collectionItem = (object) [
                'id' => 'collection_' . $this->collection->id,
                'title' => $this->collection->name,
                'icon' => $this->collection->icon,
                'type' => 'collection',
                'collection_id' => $this->collection->id,
            ];
            $path->prepend($collectionItem);
        }

        return $path;
    }

    /**
     * Get the user who created this document.
     */
    public function createdBy()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * Get the user who last updated this document.
     */
    public function updatedBy()
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    /**
     * Get all activities for this document.
     */
    public function activities()
    {
        return $this->hasMany(DocumentActivity::class)->orderBy('created_at', 'desc');
    }

    public function favorites()
    {
        return $this->morphMany(Favorite::class, 'favoritable');
    }

    public function subscriptions()
    {
        return $this->morphMany(Subscription::class, 'subscribable');
    }

    public function tags()
    {
        return $this->morphToMany(Tag::class, 'taggable');
    }

    public function pins()
    {
        return $this->morphMany(Pin::class, 'pinnable');
    }

    /**
     * Get all views for this document (for popular/trending features).
     */
    public function views()
    {
        return $this->hasMany(DocumentView::class);
    }

    /**
     * Get the user who deleted this document.
     */
    public function deletedBy()
    {
        return $this->belongsTo(User::class, 'deleted_by');
    }

    /**
     * Get all members who have access to this document.
     */
    public function members()
    {
        return $this->belongsToMany(User::class, 'document_user')
            ->withPivot('role')
            ->withTimestamps();
    }

    /**
     * Get all departments that have access to this document.
     */
    public function departments()
    {
        return $this->belongsToMany(Department::class, 'document_department')
            ->withPivot('permission')
            ->withTimestamps();
    }

    /**
     * Get all comments for this document.
     */
    public function comments()
    {
        return $this->hasMany(DocumentComment::class)->orderBy('created_at', 'asc');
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

        static::deleting(function ($document) {
            if (auth()->check()) {
                try {
                    $document->deleted_by = auth()->id();
                    $document->saveQuietly();
                } catch (\Exception $e) {
                    \Log::warning("Failed to record deleted_by for document: " . $e->getMessage());
                }
            }
        });
    }
}

