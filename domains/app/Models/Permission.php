<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Permission extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id',
        'resource_type',
        'resource_id',
        'role',
        'can_view',
        'can_comment',
        'can_edit',
        'can_delete',
        'can_manage_permissions',
    ];

    protected $casts = [
        'can_view' => 'boolean',
        'can_comment' => 'boolean',
        'can_edit' => 'boolean',
        'can_delete' => 'boolean',
        'can_manage_permissions' => 'boolean',
    ];

    /**
     * Role action mappings - default actions for each role
     */
    const ROLE_ACTIONS = [
        'owner' => [
            'can_view' => true,
            'can_comment' => true,
            'can_edit' => true,
            'can_delete' => true,
            'can_manage_permissions' => true,
        ],
        'manager' => [
            'can_view' => true,
            'can_comment' => true,
            'can_edit' => true,
            'can_delete' => false,
            'can_manage_permissions' => true,
        ],
        'lead' => [
            'can_view' => true,
            'can_comment' => true,
            'can_edit' => true,
            'can_delete' => false,
            'can_manage_permissions' => false,
        ],
        'editor' => [
            'can_view' => true,
            'can_comment' => true,
            'can_edit' => true,
            'can_delete' => false,
            'can_manage_permissions' => false,
        ],
        'commenter' => [
            'can_view' => true,
            'can_comment' => true,
            'can_edit' => false,
            'can_delete' => false,
            'can_manage_permissions' => false,
        ],
        'viewer' => [
            'can_view' => true,
            'can_comment' => false,
            'can_edit' => false,
            'can_delete' => false,
            'can_manage_permissions' => false,
        ],
    ];

    /**
     * Get the user for this permission
     */
    public function user()
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Get the resource (polymorphic)
     */
    public function resource()
    {
        return $this->morphTo('resource', 'resource_type', 'resource_id');
    }

    /**
     * Check if this permission allows an action
     * Individual override takes precedence over role default
     */
    public function allows(string $action): bool
    {
        $field = 'can_' . $action;

        // Check individual override first
        if ($this->$field !== null) {
            return (bool) $this->$field;
        }

        // Fall back to role default
        $roleActions = self::ROLE_ACTIONS[$this->role] ?? self::ROLE_ACTIONS['viewer'];
        return $roleActions[$field] ?? false;
    }

    /**
     * Get all effective actions for this permission
     */
    public function getEffectiveActions(): array
    {
        $actions = [];
        $roleDefaults = self::ROLE_ACTIONS[$this->role] ?? self::ROLE_ACTIONS['viewer'];

        foreach (['can_view', 'can_comment', 'can_edit', 'can_delete', 'can_manage_permissions'] as $field) {
            // Use override if set, otherwise use role default
            $actions[$field] = $this->$field !== null ? (bool) $this->$field : ($roleDefaults[$field] ?? false);
        }

        return $actions;
    }

    /**
     * Scope: Get permissions for a specific resource
     */
    public function scopeForResource($query, string $type, int $id)
    {
        return $query->where('resource_type', $type)->where('resource_id', $id);
    }

    /**
     * Scope: Get permissions for a specific user
     */
    public function scopeForUser($query, int $userId)
    {
        return $query->where('user_id', $userId);
    }
}
