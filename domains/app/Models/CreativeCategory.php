<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CreativeCategory extends Model
{
    protected $guarded = [];

    protected static function boot()
    {
        parent::boot();

        static::creating(function ($category) {
            $category->slug = $category->generateUniqueSlug($category->name);
        });

        static::updating(function ($category) {
            if ($category->isDirty('name')) {
                $category->slug = $category->generateUniqueSlug($category->name);
            }
        });
    }

    public function generateUniqueSlug($name)
    {
        $slug = \Illuminate\Support\Str::slug($name);
        if (empty($slug)) {
            $slug = 'cat-' . substr(md5(uniqid()), 0, 8);
        }

        $originalSlug = $slug;
        $count = 1;

        while (
            static::where('slug', $slug)
                ->where('id', '!=', $this->id ?? 0)
                ->exists()
        ) {
            $slug = $originalSlug . '-' . $count;
            $count++;
        }

        return $slug;
    }

    public function assets()
    {
        return $this->hasMany(CreativeAsset::class, 'category_id');
    }

    public function parent()
    {
        return $this->belongsTo(CreativeCategory::class, 'parent_id');
    }

    public function children()
    {
        return $this->hasMany(CreativeCategory::class, 'parent_id');
    }

    /**
     * Get the collection this category belongs to.
     */
    public function collection()
    {
        return $this->belongsTo(Collection::class, 'collection_id');
    }

    /**
     * Get the department this category belongs to.
     */
    public function department()
    {
        return $this->belongsTo(Department::class, 'department_id');
    }
}
