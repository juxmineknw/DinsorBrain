<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SpeakerEvent extends Model
{
    protected $fillable = [
        'speaker_id',
        'event_name',
        'description',
        'role',
        'session_title',
        'event_date',
        'event_end_date',
        'location',
        'venue',
        'organizer',
        'event_url',
        'cover_image',
        'photos',
        'status',
    ];

    protected $casts = [
        'event_date' => 'date',
        'event_end_date' => 'date',
        'photos' => 'array',
    ];

    public function speaker()
    {
        return $this->belongsTo(Speaker::class);
    }
}
