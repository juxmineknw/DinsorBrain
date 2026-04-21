<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use App\Notifications\NewNotification;

class Notification extends Model
{
    protected $guarded = [];

    protected $casts = [
        'is_read' => 'boolean',
        'data' => 'array',
    ];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    // Scopes
    public function scopeUnread($query)
    {
        return $query->where('is_read', false);
    }

    public function scopeRecent($query, $limit = 20)
    {
        return $query->orderBy('created_at', 'desc')->limit($limit);
    }

    // Helper to create notification AND send push
    public static function notify($userId, $type, $title, $message = null, $link = null, $data = null)
    {
        // Save to database
        $notification = self::create([
            'user_id' => $userId,
            'type' => $type,
            'title' => $title,
            'message' => $message,
            'link' => $link,
            'data' => $data,
        ]);

        // Send Web Push notification (async via try-catch to prevent blocking)
        try {
            $user = User::find($userId);
            if ($user && $user->pushSubscriptions()->count() > 0) {
                $user->notify(new NewNotification($title, $message, $link));
            }
        } catch (\Exception $e) {
            \Log::warning('Push notification failed: ' . $e->getMessage());
        }

        return $notification;
    }
}
