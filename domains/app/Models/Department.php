<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Department extends Model
{
    protected $fillable = ['name', 'icon', 'icon_type', 'color'];

    public function users()
    {
        return $this->hasMany(User::class);
    }

    public function collections()
    {
        return $this->belongsToMany(Collection::class, 'collection_department')->withPivot('permission');
    }
}
