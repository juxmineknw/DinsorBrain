<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Speaker extends Model
{
    use SoftDeletes;
    protected $fillable = [
        'first_name',
        'last_name',
        'first_name_th',
        'last_name_th',
        'nickname',
        'nickname_th',
        'email',
        'phone',
        'bio',
        'topics',
        'experience_year',
        'education',
        'work_history',
        'work_experience',
        'portfolio',
        'social',
        'avatar',
        'cover',
        'category_id',
        'intro_video',
        'custom_fields',
        'deleted_by',
        'collection_id',
        'department_id',
    ];

    protected $casts = [
        'social' => 'array',
        'education' => 'array',
        'work_history' => 'array',
        'work_experience' => 'array',
        'portfolio' => 'array',
        'custom_fields' => 'array',
    ];





    public function category()
    {
        return $this->belongsTo(SpeakerCategory::class, 'category_id');
    }

    public function sessions()
    {
        return $this->hasMany(SpeakerSession::class);
    }

    public function events()
    {
        return $this->hasMany(SpeakerEvent::class);
    }

    public function educations()
    {
        return $this->hasMany(SpeakerEducation::class);
    }

    protected $appends = ['name', 'name_th'];

    public function getNameAttribute()
    {
        return trim("{$this->first_name} {$this->last_name}");
    }

    public function getNameThAttribute()
    {
        return trim("{$this->first_name_th} {$this->last_name_th}");
    }
    protected static function boot()
    {
        parent::boot();

        static::deleting(function ($speaker) {
            if (auth()->check()) {
                try {
                    $speaker->deleted_by = auth()->id();
                    $speaker->saveQuietly();
                } catch (\Exception $e) {
                    // Column might be missing, just log and continue
                    \Log::warning("Failed to record deleted_by for speaker: " . $e->getMessage());
                }
            }
        });
    }

    public function deletedBy()
    {
        return $this->belongsTo(User::class, 'deleted_by');
    }

    public function collection()
    {
        return $this->belongsTo(Collection::class);
    }

    public function department()
    {
        return $this->belongsTo(Department::class);
    }

    public function tags()
    {
        return $this->morphToMany(Tag::class, 'taggable');
    }
}
