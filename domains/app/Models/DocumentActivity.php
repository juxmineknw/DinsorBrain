<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class DocumentActivity extends Model
{
    use HasFactory;

    protected $fillable = [
        'document_id',
        'user_id',
        'action',
        'changes',
        'old_value',
        'new_value',
    ];

    protected $casts = [
        'changes' => 'array',
    ];

    /**
     * Get the document that this activity belongs to.
     */
    public function document()
    {
        return $this->belongsTo(Document::class);
    }

    /**
     * Get the user who performed this activity.
     */
    public function user()
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Log a new activity for a document.
     */
    public static function log($documentId, $userId, $action, $changes = null, $oldValue = null, $newValue = null)
    {
        return self::create([
            'document_id' => $documentId,
            'user_id' => $userId,
            'action' => $action,
            'changes' => $changes,
            'old_value' => $oldValue,
            'new_value' => $newValue,
        ]);
    }
}
