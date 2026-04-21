<?php

namespace App\Services;

use App\Models\Permission;
use App\Models\User;
use App\Models\Document;
use App\Models\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

class PermissionService
{
    /**
     * Check if user can perform action on a resource
     */
    /**
     * Check if user can perform action on a resource
     */
    public function can(?User $user, string $action, $resource): bool
    {
        if (!$user) {
            // Guest access logic
            if ($action === 'view') {
                if ($resource instanceof Document) {
                    return $resource->is_published;
                } elseif ($resource instanceof Collection) {
                    return $resource->is_public;
                }
            }
            return false;
        }

        if ($user->isAdmin()) {
            return true;
        }

        if ($resource instanceof Document) {
            return $this->canOnDocument($user, $action, $resource);
        } elseif ($resource instanceof Collection) {
            return $this->canOnCollection($user, $action, $resource);
        }

        return false;
    }

    /**
     * Check permission on a document with inheritance
     */
    public function canOnDocument(User $user, string $action, Document $document): bool
    {
        // 0. Admin (handled in can) & Document Owner
        if ($document->created_by === $user->id)
            return true;

        // 1. Published (View only)
        if ($action === 'view' && $document->is_published)
            return true;

        // 2. Document Member Role
        try {
            $member = $document->members()->where('user_id', $user->id)->first();
            if ($member) {
                if ($this->roleAllows($member->pivot->role, $action))
                    return true;
            }
        } catch (\Exception $e) {
            Log::warning("canOnDocument: members query failed for doc {$document->id}: " . $e->getMessage());
        }

        // 3. Document Department Permission
        if ($user->department_id) {
            try {
                $deptPerm = $document->departments()->where('departments.id', $user->department_id)->first();
                if ($deptPerm) {
                    if ($this->defaultPermissionAllows($deptPerm->pivot->permission ?? 'no_access', $action))
                        return true;
                }
            } catch (\Exception $e) {
                Log::warning("canOnDocument: departments query failed for doc {$document->id}: " . $e->getMessage());
            }
        }

        // 4. Document Specific User Permission
        $docPermission = $this->getPermission($user->id, 'document', $document->id);
        if ($docPermission && $docPermission->allows($action))
            return true;

        // 5. Collection Context (ROLES are always inherited, GLOBAL depends on toggle)
        if ($document->collection_id) {
            if (!$document->relationLoaded('collection')) {
                $document->load('collection');
            }
            $collection = $document->collection;

            if ($collection) {
                // 5a. Collection Owner
                if ($collection->created_by === $user->id)
                    return true;

                // 5b. Collection Member Role
                try {
                    $colMember = $collection->members()->where('user_id', $user->id)->first();
                    if ($colMember) {
                        if ($this->roleAllows($colMember->pivot->role, $action))
                            return true;
                    }
                } catch (\Exception $e) {
                    Log::warning("canOnDocument: collection members query failed: " . $e->getMessage());
                }

                // 5c. Collection Specific User Permission
                $colPermission = $this->getPermission($user->id, 'collection', $collection->id);
                if ($colPermission && $colPermission->allows($action))
                    return true;

                // 5d. Collection Department Permission (If inheriting)
                if ($document->inherit_permissions && $user->department_id) {
                    try {
                        $colDeptPerm = $collection->departments()->where('departments.id', $user->department_id)->first();
                        if ($colDeptPerm) {
                            if ($this->defaultPermissionAllows($colDeptPerm->pivot->permission ?? 'no_access', $action))
                                return true;
                        }
                    } catch (\Exception $e) {
                        Log::warning("canOnDocument: collection departments query failed: " . $e->getMessage());
                    }
                }

                // 6. Global Permission
                $globalSource = $document->inherit_permissions ? $collection->global_permission : $document->global_permission;
                if ($globalSource && $this->defaultPermissionAllows($globalSource, $action))
                    return true;
            }
        } else {
            // No collection, use doc global
            if ($document->global_permission && $this->defaultPermissionAllows($document->global_permission, $action))
                return true;
        }

        return false;
    }

    /**
     * Check permission on a collection
     */
    public function canOnCollection(User $user, string $action, Collection $collection): bool
    {
        // 0. Admin (handled in can()) & Owner
        if ($collection->created_by === $user->id)
            return true;

        // 1. Universal Visibility for Root Collections (Departments)
        // If it's a root collection, everyone can view it.
        if ($action === 'view' && $collection->parent_id === null) {
            return true;
        }

        // 2. Public (View only)
        if ($action === 'view' && $collection->is_public)
            return true;

        // 3. Collection Member Role
        try {
            $member = $collection->members()->where('user_id', $user->id)->first();
            if ($member) {
                if ($this->roleAllows($member->pivot->role, $action))
                    return true;
            }
        } catch (\Exception $e) {
            Log::warning("canOnCollection: members query failed for collection {$collection->id}: " . $e->getMessage());
        }

        // 4. Department Permission
        // Check if the user's department is linked to this collection
        if ($user->department_id) {
            try {
                $deptPerm = $collection->departments()->where('departments.id', $user->department_id)->first();
                if ($deptPerm) {
                    if ($this->defaultPermissionAllows($deptPerm->pivot->permission ?? 'no_access', $action))
                        return true;
                }
            } catch (\Exception $e) {
                Log::warning("canOnCollection: departments query failed for collection {$collection->id}: " . $e->getMessage());
            }
        }

        // 5. Specific User Permission
        $colPermission = $this->getPermission($user->id, 'collection', $collection->id);
        if ($colPermission) {
            return $colPermission->allows($action);
        }

        // 6. Global/Default Permission
        if ($collection->global_permission) {
            if ($this->defaultPermissionAllows($collection->global_permission, $action))
                return true;
        }

        return false;
    }

    /**
     * Check if role allows action
     */
    private function roleAllows(?string $role, string $action): bool
    {
        if ($role === 'owner' || $role === 'admin')
            return true;

        if (!$role)
            $role = 'viewer';

        $actions = $this->getActionsFromRole($role);
        $field = 'can_' . $action;

        return $actions[$field] ?? false;
    }

    /**
     * Get permission record for user on resource
     */
    public function getPermission(int $userId, string $resourceType, int $resourceId): ?Permission
    {
        return Permission::where('user_id', $userId)
            ->where('resource_type', $resourceType)
            ->where('resource_id', $resourceId)
            ->first();
    }

    /**
     * Get effective permissions for user on resource
     * Returns array of all actions and whether they're allowed
     */
    public function getEffectivePermissions(?User $user, $resource): array
    {
        if (!$user) {
            // Guest permissions
            $canView = ($resource instanceof Document && $resource->is_published) ||
                ($resource instanceof Collection && $resource->is_public);

            return [
                'is_owner' => false,
                'role' => null,
                'inherited' => false,
                'can_view' => $canView,
                'can_comment' => false,
                'can_edit' => false,
                'can_delete' => false,
                'can_manage_permissions' => false,
            ];
        }

        // Admin always has full access
        if ($user->isAdmin()) {
            return [
                'is_owner' => ($resource->created_by === $user->id),
                'role' => 'admin',
                'inherited' => false,
                'can_view' => true,
                'can_comment' => true,
                'can_edit' => true,
                'can_delete' => true,
                'can_manage_permissions' => true,
            ];
        }

        $actions = [
            'can_view' => false,
            'can_comment' => false,
            'can_edit' => false,
            'can_delete' => false,
            'can_manage_permissions' => false,
        ];

        // 0. Published/Public (View only) - Always true for everyone
        if (
            ($resource instanceof Document && $resource->is_published) ||
            ($resource instanceof Collection && $resource->is_public)
        ) {
            $actions['can_view'] = true;
        }

        $isOwner = false;
        $role = null;
        $inherited = false;

        // Check ownership first
        if ($resource->created_by === $user->id) {
            $isOwner = true;
            $role = 'owner';
            $actions = Permission::ROLE_ACTIONS['owner'];
            return [
                'is_owner' => $isOwner,
                'role' => $role,
                'inherited' => $inherited,
                ...$actions,
            ];
        }

        // --- Stack Permissions (OR logic) ---

        if ($resource instanceof Document) {
            // 1. Collection Context (Roles are always checked, Global depends on inherit toggle)
            if ($resource->collection_id) {
                if (!$resource->relationLoaded('collection')) {
                    try {
                        $resource->load(['collection', 'collection.members', 'collection.departments']);
                    } catch (\Exception $e) {
                        try {
                            $resource->load(['collection', 'collection.members']);
                        } catch (\Exception $e2) {
                            $resource->load('collection');
                        }
                    }
                }
                $collection = $resource->collection;

                if ($collection) {
                    // 1a. Collection Specific User Permission (Always respected)
                    $colSpecPerm = $this->getPermission($user->id, 'collection', $collection->id);
                    if ($colSpecPerm) {
                        $this->mergeActions($actions, $colSpecPerm->getEffectiveActions());
                        $role = $colSpecPerm->role;
                    }

                    // 1b. Collection Member Role (Always respected)
                    try {
                        if ($collection->relationLoaded('members')) {
                            $colMember = $collection->members->firstWhere('id', $user->id);
                        } else {
                            $colMember = $collection->members()->where('user_id', $user->id)->first();
                        }
                        if ($colMember) {
                            $roleVals = $this->getActionsFromRole($colMember->pivot->role);
                            $this->mergeActions($actions, $roleVals);
                            $role = $colMember->pivot->role;
                        }
                    } catch (\Exception $e) {
                    }

                    // 1c. Collection Owner (Always respected)
                    if ($collection->created_by === $user->id) {
                        $this->mergeActions($actions, Permission::ROLE_ACTIONS['owner']);
                        $role = 'owner';
                    }

                    // 1d. Collection Global Permission (IF inheriting)
                    if ($resource->inherit_permissions) {
                        $colDefault = $collection->global_permission ?? 'no_access';
                        $this->mergeActions($actions, $this->getActionsFromDefault($colDefault));
                        $inherited = true;
                    }

                    // 1e. Collection Department (IF inheriting)
                    if ($resource->inherit_permissions && $user->department_id) {
                        try {
                            if ($collection->relationLoaded('departments')) {
                                $colDeptPerm = $collection->departments->firstWhere('id', $user->department_id);
                            } else {
                                $colDeptPerm = $collection->departments()->where('departments.id', $user->department_id)->first();
                            }
                            if ($colDeptPerm) {
                                $this->mergeActions($actions, $this->getActionsFromDefault($colDeptPerm->pivot->permission ?? 'no_access'));
                            }
                        } catch (\Exception $e) {
                        }
                    }
                }
            }

            // 2. Document Context
            // 2a. Document Global (Only if NOT inheriting)
            if (!$resource->inherit_permissions) {
                $default = $resource->global_permission ?? 'no_access';
                $this->mergeActions($actions, $this->getActionsFromDefault($default));
            }

            // 2b. Document Department (Always respected)
            if ($user->department_id) {
                try {
                    if ($resource->relationLoaded('departments')) {
                        $deptPerm = $resource->departments->firstWhere('id', $user->department_id);
                    } else {
                        $deptPerm = $resource->departments()->where('departments.id', $user->department_id)->first();
                    }

                    if ($deptPerm) {
                        $deptActions = $this->getActionsFromDefault($deptPerm->pivot->permission ?? 'no_access');
                        $this->mergeActions($actions, $deptActions);
                    }
                } catch (\Exception $e) {
                }
            }

            // 2c. Published status (Always respected)
            if ($resource->is_published) {
                $actions['can_view'] = true;
            }
        } elseif ($resource instanceof Collection) {
            // 1. Universal Visibility for Root Collections (Departments)
            if ($resource->parent_id === null) {
                $actions['can_view'] = true;
            }

            // 2. Public status
            if ($resource->is_public)
                $actions['can_view'] = true;

            // 3. Department Link
            if ($user->department_id) {
                try {
                    // Try to use loaded relation if available
                    if ($resource->relationLoaded('departments')) {
                        $deptPerm = $resource->departments->firstWhere('id', $user->department_id);
                    } else {
                        $deptPerm = $resource->departments()->where('departments.id', $user->department_id)->first();
                    }
                    if ($deptPerm) {
                        $this->mergeActions($actions, $this->getActionsFromDefault($deptPerm->pivot->permission ?? 'no_access'));
                    }
                } catch (\Exception $e) {
                }
            }

            // 4. Global/Default Permission
            $default = $resource->global_permission ?? 'no_access';
            $this->mergeActions($actions, $this->getActionsFromDefault($default));
        }

        // 3. Direct Member Role (On Document or Collection)
        try {
            $member = $resource->members()->where('user_id', $user->id)->first();
            if ($member) {
                $roleVals = $this->getActionsFromRole($member->pivot->role);
                $this->mergeActions($actions, $roleVals);
                $role = $member->pivot->role;
            }
        } catch (\Exception $e) {
        }

        // 4. Specific Permission Object
        $type = $resource instanceof Document ? 'document' : 'collection';
        $perm = $this->getPermission($user->id, $type, $resource->id);
        if ($perm) {
            $this->mergeActions($actions, $perm->getEffectiveActions());
            $role = $perm->role;
        }

        return [
            'is_owner' => $isOwner,
            'role' => $role,
            'inherited' => $inherited,
            ...$actions,
        ];
    }

    private function mergeActions(array &$current, array $new): void
    {
        foreach ($new as $key => $val) {
            if (isset($current[$key]) && $val === true) {
                $current[$key] = true;
            }
        }
    }

    private function getActionsFromRole(?string $role): array
    {
        if (!$role) {
            return Permission::ROLE_ACTIONS['viewer'];
        }

        return Permission::ROLE_ACTIONS[$role] ?? Permission::ROLE_ACTIONS['viewer'];
    }

    /**
     * Grant permission to user on resource
     */
    public function grant(User $user, $resource, string $role, ?array $overrides = null): Permission
    {
        $resourceType = $resource instanceof Document ? 'document' : 'collection';
        $resourceId = $resource->id;

        $data = [
            'user_id' => $user->id,
            'resource_type' => $resourceType,
            'resource_id' => $resourceId,
            'role' => $role,
        ];

        // Apply individual overrides if provided
        if ($overrides) {
            foreach (['can_view', 'can_comment', 'can_edit', 'can_delete', 'can_manage_permissions'] as $field) {
                if (isset($overrides[$field])) {
                    $data[$field] = $overrides[$field];
                }
            }
        }

        return Permission::updateOrCreate(
            [
                'user_id' => $user->id,
                'resource_type' => $resourceType,
                'resource_id' => $resourceId,
            ],
            $data
        );
    }

    /**
     * Revoke permission from user on resource
     */
    public function revoke(User $user, $resource): bool
    {
        $resourceType = $resource instanceof Document ? 'document' : 'collection';

        return Permission::where('user_id', $user->id)
            ->where('resource_type', $resourceType)
            ->where('resource_id', $resource->id)
            ->delete() > 0;
    }

    /**
     * Get all permissions for a resource
     */
    public function getResourcePermissions($resource): \Illuminate\Database\Eloquent\Collection
    {
        $resourceType = $resource instanceof Document ? 'document' : 'collection';

        return Permission::where('resource_type', $resourceType)
            ->where('resource_id', $resource->id)
            ->with('user')
            ->get();
    }

    /**
     * Check if default permission level allows an action
     */
    private function defaultPermissionAllows(?string $default, string $action): bool
    {
        $default = strtolower($default ?? 'view');
        $allowed = match ($default) {
            'edit' => ['view', 'comment', 'edit'],
            'comment' => ['view', 'comment'],
            'view' => ['view'],
            default => [],
        };

        return in_array($action, $allowed);
    }

    /**
     * Convert default permission to action array
     */
    private function getActionsFromDefault(?string $default): array
    {
        $default = strtolower($default ?? 'view');
        return match ($default) {
            'editor' => [
                'can_view' => true,
                'can_comment' => true,
                'can_edit' => true,
                'can_delete' => false,
                'can_manage_permissions' => false,
            ],
            'edit' => [
                'can_view' => true,
                'can_comment' => true,
                'can_edit' => true,
                'can_delete' => false,
                'can_manage_permissions' => false,
            ],
            'comment' => [
                'can_view' => true,
                'can_comment' => true,
                'can_edit' => false,
                'can_delete' => false,
                'can_manage_permissions' => false,
            ],
            'view' => [
                'can_view' => true,
                'can_comment' => false,
                'can_edit' => false,
                'can_delete' => false,
                'can_manage_permissions' => false,
            ],
            default => [
                'can_view' => false,
                'can_comment' => false,
                'can_edit' => false,
                'can_delete' => false,
                'can_manage_permissions' => false,
            ],
        };
    }
    /**
     * Authorize view access (throws 403)
     */
    public function authorizeView($resource)
    {
        if (!$this->can(auth()->user(), 'view', $resource)) {
            abort(403, 'Unauthorized access.');
        }
        return true;
    }

    /**
     * Authorize edit access (throws 403)
     */
    public function authorizeEdit($resource)
    {
        if (!$this->can(auth()->user(), 'edit', $resource)) {
            abort(403, 'Unauthorized action.');
        }
        return true;
    }

    /**
     * Authorize admin/manage access (throws 403)
     */
    public function authorizeAdmin($resource)
    {
        // owner always has access (checked in can/canOn*)
        // check for manage_permissions capability
        if (!$this->can(auth()->user(), 'manage_permissions', $resource)) {
            abort(403, 'Unauthorized action.');
        }
        return true;
    }
}
