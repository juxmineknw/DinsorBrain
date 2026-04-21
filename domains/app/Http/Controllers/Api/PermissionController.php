<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Permission;
use App\Models\User;
use App\Models\Document;
use App\Models\Collection;
use App\Services\PermissionService;
use Illuminate\Http\Request;

class PermissionController extends Controller
{
    protected PermissionService $permissionService;

    public function __construct(PermissionService $permissionService)
    {
        $this->permissionService = $permissionService;
    }

    /**
     * Get all permissions for a resource
     * GET /api/permissions/{type}/{id}
     */
    public function index(Request $request, string $type, int $id)
    {
        $resource = $this->getResource($type, $id);
        if (!$resource) {
            return response()->json(['error' => 'Resource not found'], 404);
        }

        $user = $request->user();

        // Check if user can manage permissions
        $canManage = $this->permissionService->can($user, 'manage_permissions', $resource);

        $permissions = $this->permissionService->getResourcePermissions($resource);

        // Get owner info
        $owner = User::find($resource->created_by);

        return response()->json([
            'permissions' => $permissions->map(function ($perm) {
                return [
                    'id' => $perm->id,
                    'user' => [
                        'id' => $perm->user->id,
                        'name' => $perm->user->name,
                        'email' => $perm->user->email,
                        'avatar' => $perm->user->avatar,
                    ],
                    'role' => $perm->role,
                    ...$perm->getEffectiveActions(),
                ];
            }),
            'owner' => $owner ? [
                'id' => $owner->id,
                'name' => $owner->name,
                'email' => $owner->email,
                'avatar' => $owner->avatar,
            ] : null,
            'can_manage' => $canManage,
            'inherit_permissions' => $type === 'document' ? $resource->inherit_permissions : null,
            'global_permission' => $type === 'collection' ? $resource->global_permission : null,
        ]);
    }

    /**
     * Add permission for a user on a resource
     * POST /api/permissions/{type}/{id}
     */
    public function store(Request $request, string $type, int $id)
    {
        $request->validate([
            'user_id' => 'required_without:email|integer|exists:users,id',
            'email' => 'required_without:user_id|email|exists:users,email',
            'role' => 'required|string|in:viewer,editor,commenter,admin',
        ]);

        $resource = $this->getResource($type, $id);
        if (!$resource) {
            return response()->json(['error' => 'Resource not found'], 404);
        }

        $currentUser = $request->user();

        // Check permission
        if (!$this->permissionService->can($currentUser, 'manage_permissions', $resource)) {
            return response()->json(['error' => 'You do not have permission to manage permissions'], 403);
        }

        // Get target user
        if ($request->has('user_id')) {
            $targetUser = User::find($request->user_id);
        } else {
            $targetUser = User::where('email', $request->email)->first();
        }

        if (!$targetUser) {
            return response()->json(['error' => 'User not found'], 404);
        }

        // Cannot change owner's permission
        if ($targetUser->id === $resource->created_by) {
            return response()->json(['error' => 'Cannot modify owner permissions'], 400);
        }

        $permission = $this->permissionService->grant($targetUser, $resource, $request->role);

        return response()->json([
            'message' => 'Permission granted',
            'permission' => [
                'id' => $permission->id,
                'user' => [
                    'id' => $targetUser->id,
                    'name' => $targetUser->name,
                    'email' => $targetUser->email,
                    'avatar' => $targetUser->avatar,
                ],
                'role' => $permission->role,
                ...$permission->getEffectiveActions(),
            ],
        ], 201);
    }

    /**
     * Update permission for a user
     * PUT /api/permissions/{type}/{id}/{userId}
     */
    public function update(Request $request, string $type, int $id, int $userId)
    {
        $request->validate([
            'role' => 'sometimes|in:owner,editor,commenter,viewer',
            'can_view' => 'sometimes|boolean',
            'can_comment' => 'sometimes|boolean',
            'can_edit' => 'sometimes|boolean',
            'can_delete' => 'sometimes|boolean',
            'can_manage_permissions' => 'sometimes|boolean',
        ]);

        $resource = $this->getResource($type, $id);
        if (!$resource) {
            return response()->json(['error' => 'Resource not found'], 404);
        }

        $currentUser = $request->user();

        if (!$this->permissionService->can($currentUser, 'manage_permissions', $resource)) {
            return response()->json(['error' => 'You do not have permission to manage permissions'], 403);
        }

        // Cannot change owner's permission
        if ($userId === $resource->created_by) {
            return response()->json(['error' => 'Cannot modify owner permissions'], 400);
        }

        $targetUser = User::find($userId);
        if (!$targetUser) {
            return response()->json(['error' => 'User not found'], 404);
        }

        $overrides = null;
        foreach (['can_view', 'can_comment', 'can_edit', 'can_delete', 'can_manage_permissions'] as $field) {
            if ($request->has($field)) {
                $overrides[$field] = $request->$field;
            }
        }

        $role = $request->role ?? 'viewer';
        $permission = $this->permissionService->grant($targetUser, $resource, $role, $overrides);

        return response()->json([
            'message' => 'Permission updated',
            'permission' => [
                'id' => $permission->id,
                'role' => $permission->role,
                ...$permission->getEffectiveActions(),
            ],
        ]);
    }

    /**
     * Remove permission for a user
     * DELETE /api/permissions/{type}/{id}/{userId}
     */
    public function destroy(Request $request, string $type, int $id, int $userId)
    {
        $resource = $this->getResource($type, $id);
        if (!$resource) {
            return response()->json(['error' => 'Resource not found'], 404);
        }

        $currentUser = $request->user();

        if (!$this->permissionService->can($currentUser, 'manage_permissions', $resource)) {
            return response()->json(['error' => 'You do not have permission to manage permissions'], 403);
        }

        // Cannot remove owner's permission
        if ($userId === $resource->created_by) {
            return response()->json(['error' => 'Cannot remove owner permissions'], 400);
        }

        $targetUser = User::find($userId);
        if (!$targetUser) {
            return response()->json(['error' => 'User not found'], 404);
        }

        $this->permissionService->revoke($targetUser, $resource);

        return response()->json(['message' => 'Permission removed']);
    }

    /**
     * Update document's inherit_permissions setting
     * PUT /api/permissions/document/{id}/inherit
     */
    public function updateInherit(Request $request, int $id)
    {
        $request->validate([
            'inherit_permissions' => 'required|boolean',
        ]);

        $document = Document::find($id);
        if (!$document) {
            return response()->json(['error' => 'Document not found'], 404);
        }

        $currentUser = $request->user();

        if (!$this->permissionService->can($currentUser, 'manage_permissions', $document)) {
            return response()->json(['error' => 'You do not have permission to manage permissions'], 403);
        }

        $document->inherit_permissions = $request->inherit_permissions;
        $document->save();

        return response()->json([
            'message' => 'Inheritance setting updated',
            'inherit_permissions' => $document->inherit_permissions,
        ]);
    }

    /**
     * Update collection's global_permission
     * PUT /api/permissions/collection/{id}/default
     */
    public function updateGlobal(Request $request, int $id)
    {
        $request->validate([
            'global_permission' => 'required|in:no_access,view,comment,edit',
        ]);

        $collection = Collection::find($id);
        if (!$collection) {
            return response()->json(['error' => 'Collection not found'], 404);
        }

        $currentUser = $request->user();

        if (!$this->permissionService->can($currentUser, 'manage_permissions', $collection)) {
            return response()->json(['error' => 'You do not have permission to manage permissions'], 403);
        }

        $collection->global_permission = $request->global_permission;
        $collection->save();

        return response()->json([
            'message' => 'Global permission updated',
            'global_permission' => $collection->global_permission,
        ]);
    }

    /**
     * Get effective permissions for current user on a resource
     * GET /api/permissions/{type}/{id}/my
     */
    public function myPermissions(Request $request, string $type, int $id)
    {
        $resource = $this->getResource($type, $id);
        if (!$resource) {
            return response()->json(['error' => 'Resource not found'], 404);
        }

        $user = $request->user();
        $permissions = $this->permissionService->getEffectivePermissions($user, $resource);

        return response()->json($permissions);
    }

    /**
     * Helper: Get resource by type and id
     */
    private function getResource(string $type, int $id)
    {
        return match ($type) {
            'document' => Document::find($id),
            'collection' => Collection::find($id),
            default => null,
        };
    }

    // Collection shortcuts
    public function indexCollection(Request $request, int $id)
    {
        return $this->index($request, 'collection', $id);
    }

    public function storeCollection(Request $request, int $id)
    {
        return $this->store($request, 'collection', $id);
    }

    public function updateCollection(Request $request, int $id, int $userId)
    {
        return $this->update($request, 'collection', $id, $userId);
    }

    public function destroyCollection(Request $request, int $id, int $userId)
    {
        return $this->destroy($request, 'collection', $id, $userId);
    }

    public function myCollectionPermissions(Request $request, int $id)
    {
        return $this->myPermissions($request, 'collection', $id);
    }

    // Document shortcuts
    public function indexDocument(Request $request, int $id)
    {
        return $this->index($request, 'document', $id);
    }

    public function storeDocument(Request $request, int $id)
    {
        return $this->store($request, 'document', $id);
    }

    public function updateDocument(Request $request, int $id, int $userId)
    {
        return $this->update($request, 'document', $id, $userId);
    }

    public function destroyDocument(Request $request, int $id, int $userId)
    {
        return $this->destroy($request, 'document', $id, $userId);
    }

    public function myDocumentPermissions(Request $request, int $id)
    {
        return $this->myPermissions($request, 'document', $id);
    }
}
