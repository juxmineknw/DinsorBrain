<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class Team extends Model
{
    protected $fillable = [
        'name',
        'slug',
        'description',
        'color',
    ];

    /**
     * Boot the model.
     */
    protected static function boot()
    {
        parent::boot();

        static::creating(function ($team) {
            if (empty($team->slug)) {
                $team->slug = Str::slug($team->name);
            }
        });

        static::updating(function ($team) {
            if ($team->isDirty('name') && empty($team->slug)) {
                $team->slug = Str::slug($team->name);
            }
        });
    }

    /**
     * Get users in this team.
     */
    public function users()
    {
        return $this->hasMany(User::class);
    }

    /**
     * Get lead users of this team.
     */
    public function leads()
    {
        return $this->hasMany(User::class)->where('status', 'lead');
    }

    /**
     * Get member users of this team.
     */
    public function members()
    {
        return $this->hasMany(User::class)->where('status', 'member');
    }
}
