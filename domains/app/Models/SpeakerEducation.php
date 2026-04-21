<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SpeakerEducation extends Model
{
    protected $table = 'speaker_educations';

    protected $fillable = [
        'speaker_id',
        'institution',
        'faculty',
        'major',
        'degree',
        'start_year',
        'end_year',
        'description',
    ];

    public function speaker()
    {
        return $this->belongsTo(Speaker::class);
    }
}
