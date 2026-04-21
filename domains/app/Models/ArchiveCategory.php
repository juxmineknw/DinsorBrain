<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ArchiveCategory extends Model
{
    protected $guarded = [];

    public function documents()
    {
        return $this->hasMany(Document::class, 'archive_category_id');
    }

    public function collections()
    {
        return $this->hasMany(Collection::class, 'archive_category_id');
    }
}
