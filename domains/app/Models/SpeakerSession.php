<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SpeakerSession extends Model
{
    protected $fillable = [
        'speaker_id',
        'title',
        'description',
        'type',
        'session_date',
        'duration_minutes',
        'location',
        'platform',
        'attendees_count',
        'recording_url',
        'materials_url',
        'cover_image',
        'status',
    ];

    protected $casts = [
        'session_date' => 'datetime',
    ];

    public function speaker()
    {
        return $this->belongsTo(Speaker::class);
    }
}
