<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ActivityLog extends Model
{
    protected $fillable = [
        'user_id',
        'loggable_type',
        'loggable_id',
        'action',
        'subject_name',
        'changes',
        'metadata',
    ];

    protected $casts = [
        'changes' => 'array',
        'metadata' => 'array',
    ];

    /**
     * Get the user who performed this activity.
     */
    public function user()
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Get the loggable model (polymorphic).
     */
    public function loggable()
    {
        return $this->morphTo();
    }

    /**
     * Log a new activity.
     *
     * @param string $loggableType Model class name (e.g., Document::class)
     * @param int $loggableId Model ID
     * @param string $action Action performed (created, updated, deleted, etc.)
     * @param string|null $subjectName Name of the subject for display
     * @param array|null $changes Changes made
     * @param array|null $metadata Additional metadata
     * @param int|null $userId User performing the action (defaults to authenticated user)
     * @return static
     */
    public static function log($loggableType, $loggableId, $action, $subjectName = null, $changes = null, $metadata = null, $userId = null)
    {
        return self::create([
            'user_id' => $userId ?? auth()->id(),
            'loggable_type' => $loggableType,
            'loggable_id' => $loggableId,
            'action' => $action,
            'subject_name' => $subjectName,
            'changes' => $changes,
            'metadata' => $metadata,
        ]);
    }

    /**
     * Get human-readable entity type.
     */
    public function getEntityTypeAttribute(): string
    {
        $map = [
            'App\Models\Document' => 'document',
            'App\Models\Collection' => 'collection',
            'App\Models\Team' => 'team',
            'App\Models\User' => 'user',
            'App\Models\CreativeCategory' => 'creative_category',
            'App\Models\CreativeAsset' => 'creative_asset',
            'App\Models\Speaker' => 'speaker',
            'App\Models\SpeakerCategory' => 'speaker_category',
            'App\Models\SocialPlatform' => 'social_platform',
            'App\Models\SocialFormat' => 'social_format',
            'App\Models\Department' => 'department',
        ];

        return $map[$this->loggable_type] ?? 'unknown';
    }

    /**
     * Get human-readable entity type label.
     */
    public function getEntityTypeLabelAttribute(): string
    {
        $map = [
            'App\Models\Document' => 'Document',
            'App\Models\Collection' => 'Collection',
            'App\Models\Team' => 'Team',
            'App\Models\User' => 'User',
            'App\Models\CreativeCategory' => 'Creative Category',
            'App\Models\CreativeAsset' => 'Creative Asset',
            'App\Models\Speaker' => 'Speaker',
            'App\Models\SpeakerCategory' => 'Speaker Category',
            'App\Models\SocialPlatform' => 'Social Platform',
            'App\Models\SocialFormat' => 'Social Format',
            'App\Models\Department' => 'Department',
        ];

        return $map[$this->loggable_type] ?? 'Unknown';
    }
}
