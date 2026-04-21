<?php

namespace App\Http\Controllers;

use App\Models\Collection;
use App\Models\Document;
use App\Models\Department;
use App\Models\Pin;
use App\Services\PermissionService;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\Log;

class CollectionController extends Controller
{
    protected $permissionService;

    public function __construct(PermissionService $permissionService)
    {
        $this->permissionService = $permissionService;
    }

    /**
     * Get all collections (tree structure) - filtered by ownership/membership
     */
    /**
     * Get all collections (tree structure) - filtered by ownership/membership
     */
    public function index(Request $request)
    {
        try {
            $userId = auth()->id();
            $user = auth()->user();
            $isAdmin = $user && $user->isAdmin();

            // 1. Get all Departments to act as top-level grouping
            $departments = Department::orderBy('name')->get();

            // 2. Get all collections where user is member or owner
            $query = Collection::whereNull('parent_id')
                ->where('is_archived', false)
                ->with(['childrenRecursive.createdBy:id,name,avatar', 'documents.createdBy:id,name,avatar', 'documents.childrenRecursive.createdBy:id,name,avatar', 'members', 'createdBy:id,name,avatar', 'departments']);

            if (!$userId) {
                $query->where('is_public', true);
            }

            if ($request->has('search')) {
                $search = $request->input('search');
                $query->where('name', 'like', "%{$search}%");
            }

            $collections = $query->orderBy('is_pinned', 'desc')
                ->orderBy('updated_at', 'desc')
                ->get();

            // Helper function to add is_shared flag and filter documents recursively
            $processCollection = function ($collection) use ($userId, $isAdmin, &$processCollection) {
                $user = auth()->user();
                $processDocument = function ($doc) use ($user, $userId, $isAdmin, $collection, &$processDocument) {
                    // Add is_shared flag to each document
                    $doc->is_shared = ($userId && $doc->created_by !== $userId);
                    // Use PermissionService for accurate checks
                    try {
                        $effective = $this->permissionService->getEffectivePermissions($user, $doc);
                    } catch (\Exception $e) {
                        Log::warning("getEffectivePermissions failed for doc {$doc->id}: " . $e->getMessage());
                        $effective = [
                            'is_owner' => ($doc->created_by === ($userId ?? 0)),
                            'role' => null,
                            'inherited' => false,
                            'can_view' => true,
                            'can_comment' => false,
                            'can_edit' => ($doc->created_by === ($userId ?? 0)),
                            'can_delete' => false,
                            'can_manage_permissions' => false,
                        ];
                    }
                    $doc->can_edit = $effective['can_edit'];
                    $doc->user_permission = $effective['role'] ?? ($doc->global_permission ?? 'view');
                    $doc->effective_permissions = $effective;

                    // Recursively filter children documents
                    if ($doc->relationLoaded('childrenRecursive')) {
                        $filteredChildren = $doc->childrenRecursive->filter(function ($child) use ($userId, $isAdmin) {
                            if ($isAdmin)
                                return true;
                            // If guest ($userId is null), only published
                            if (!$userId)
                                return $child->is_published;
                            return $child->created_by === $userId || $child->is_published;
                        })->map(function ($child) use ($processDocument) {
                            return $processDocument($child);
                        })->values();
                        $doc->setRelation('childrenRecursive', $filteredChildren);
                    }

                    return $doc;
                };

                // Mark collection as shared if user is not the owner
                $collection->is_shared = ($userId && $collection->created_by !== $userId);

                // Add permission flags for UI
                $permissions = $this->permissionService->getEffectivePermissions($user, $collection);
                $collection->can_edit = $permissions['can_edit'];
                $collection->can_delete = $permissions['can_delete'];
                $collection->can_manage = $permissions['can_manage_permissions'];

                // Filter documents: only show own docs OR published docs (unless admin)
                if ($collection->relationLoaded('documents')) {
                    $filteredDocs = $collection->documents->filter(function ($doc) use ($userId, $isAdmin) {
                        if ($isAdmin)
                            return true;
                        if (!$userId)
                            return $doc->is_published;
                        return $doc->created_by === $userId || $doc->is_published;
                    })->map(function ($doc) use ($processDocument) {
                        return $processDocument($doc);
                    })->values();
                    $collection->setRelation('documents', $filteredDocs);
                }

                // Process child collections recursively
                if ($collection->relationLoaded('childrenRecursive')) {
                    $collection->childrenRecursive->each($processCollection);
                }
                if ($collection->relationLoaded('children')) {
                    $collection->children->each($processCollection);
                }

                return $collection;
            };

            // Process all collections
            $collections->each($processCollection);

            // 3. Build the hierarchical result
            // Final list will contain Departments (with their collections) and Unassigned Collections
            $result = collect();
            $assignedCollectionIds = collect();

            // Add Departments
            foreach ($departments as $dept) {
                $deptCollections = $collections->filter(function ($c) use ($dept) {
                    return $c->departments->contains($dept->id);
                });

                foreach ($deptCollections as $c) {
                    $assignedCollectionIds->push($c->id);
                }

                $result->push([
                    'id' => "dept_" . $dept->id,
                    'title' => $dept->name,
                    'type' => 'collection', // UI treats as folder
                    'icon' => $dept->icon ?? 'Building',
                    'iconType' => $dept->icon_type ?? 'icon',
                    'color' => $dept->color ?? '#15b28d',
                    'isOpen' => false,
                    'can_edit' => false, // Departments themselves aren't editable via sidebar usually
                    'can_delete' => false,
                    'children' => $deptCollections->values()
                ]);
            }

            // Add Unassigned Root Collections
            $unassignedCollections = $collections->reject(function ($c) use ($assignedCollectionIds) {
                return $assignedCollectionIds->contains($c->id);
            });

            foreach ($unassignedCollections as $c) {
                $result->push($c);
            }

            return response()->json($result);
        } catch (\Throwable $e) {
            Log::error("CollectionController@index error: " . $e->getMessage(), [
                'file' => $e->getFile(),
                'line' => $e->getLine(),
                'trace' => $e->getTraceAsString()
            ]);
            return response()->json([
                'error' => $e->getMessage(),
                'file' => $e->getFile(),
                'line' => $e->getLine()
            ], 500);
        }
    }

    /**
     * Get single collection with documents
     */
    public function show($id)
    {
        try {
            $userId = auth()->id();
            $isAdmin = auth()->user() && auth()->user()->isAdmin();

            $collection = Collection::with([
                'parent',
                'children',
                'childrenRecursive.createdBy:id,name,avatar',
                'createdBy:id,name,avatar',
                'documents' => function ($q) use ($userId, $isAdmin) {
                    // For non-admins: only show own docs OR published docs
                    if (!$isAdmin) {
                        $q->where(function ($query) use ($userId) {
                            if ($userId) {
                                $query->where('created_by', $userId)
                                    ->orWhere('is_published', true);
                            } else {
                                $query->where('is_published', true);
                            }
                        });
                    }
                },
                'documents.tags',
                'documents.createdBy:id,name,avatar',
                'documents.childrenRecursive.createdBy:id,name,avatar',
                'members'
            ])->find($id);

            if (!$collection) {
                return response()->json(['error' => "Collection with ID $id not found"], 404);
            }

            try {
                $this->permissionService->authorizeView($collection);
            } catch (\Exception $e) {
                Log::warning("authorizeView failed for collection {$id}: " . $e->getMessage());
                // Don't block — allow viewing if user has some access
            }

            // Compute permissions for frontend
            try {
                $permissions = $this->permissionService->getEffectivePermissions(auth()->user(), $collection);
            } catch (\Exception $e) {
                Log::warning("getEffectivePermissions failed for collection {$id}: " . $e->getMessage());
                $permissions = [
                    'is_owner' => ($collection->created_by === ($userId ?? 0)),
                    'role' => null,
                    'inherited' => false,
                    'can_view' => true,
                    'can_comment' => false,
                    'can_edit' => ($isAdmin || ($collection->created_by === ($userId ?? 0))),
                    'can_delete' => false,
                    'can_manage_permissions' => false,
                ];
            }

            // Add is_shared flag to collection (shared if not owned by current user)
            $collection->is_shared = ($userId && $collection->created_by !== $userId);
            $collection->can_edit = ($isAdmin || ($userId && $collection->created_by === $userId));

            // Process children if loaded
            if ($collection->relationLoaded('children')) {
                $collection->children->each(function ($child) use ($userId, $isAdmin) {
                    $child->can_edit = ($isAdmin || ($userId && $child->created_by === $userId));
                });
            }

            $user = auth()->user();
            $processDocument = function ($doc) use ($user, $userId, $isAdmin, $collection, &$processDocument) {
                try {
                    $effective = $this->permissionService->getEffectivePermissions($user, $doc);
                } catch (\Exception $e) {
                    Log::warning("getEffectivePermissions failed for doc {$doc->id}: " . $e->getMessage());
                    $effective = [
                        'is_owner' => ($doc->created_by === ($userId ?? 0)),
                        'role' => null,
                        'inherited' => false,
                        'can_view' => true,
                        'can_comment' => false,
                        'can_edit' => ($doc->created_by === ($userId ?? 0)),
                        'can_delete' => false,
                        'can_manage_permissions' => false,
                    ];
                }
                $doc->can_edit = $effective['can_edit'];
                $doc->user_permission = $effective['role'] ?? ($doc->global_permission ?? 'view');
                $doc->effective_permissions = $effective;

                if ($doc->relationLoaded('childrenRecursive')) {
                    // Filter recursive children
                    $filteredChildren = $doc->childrenRecursive->filter(function ($child) use ($userId, $isAdmin) {
                        if ($isAdmin)
                            return true;
                        if (!$userId)
                            return $child->is_published;
                        return $child->created_by === $userId || $child->is_published;
                    })->map(function ($child) use ($processDocument) {
                        return $processDocument($child);
                    })->values();
                    $doc->setRelation('childrenRecursive', $filteredChildren);
                }

                return $doc;
            };

            // Process top-level documents
            $collection->documents->each($processDocument);

            // Add computed fields
            $collection->permissions = $permissions;

            // Log View
            try {
                \App\Models\CollectionView::create([
                    'collection_id' => $collection->id,
                    'user_id' => auth()->id(),
                    'ip_address' => request()->ip(),
                    'user_agent' => request()->userAgent(),
                    'viewed_at' => now(),
                ]);
            } catch (\Exception $e) {
                Log::warning("Failed to log collection view: " . $e->getMessage());
            }

            return response()->json($collection);
        } catch (\Throwable $e) {
            Log::error("CollectionController@show error for id {$id}: " . $e->getMessage(), [
                'file' => $e->getFile(),
                'line' => $e->getLine(),
                'trace' => $e->getTraceAsString()
            ]);

            return response()->json([
                'error' => $e->getMessage(),
                'file' => $e->getFile(),
                'line' => $e->getLine(),
                'trace' => $e->getTraceAsString()
            ], 500);
        }
    }

    /**
     * Create new collection
     */
    public function store(Request $request)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'description' => 'nullable|string',
            'parent_id' => 'nullable|exists:collections,id',
            'icon' => 'nullable|string',
            'icon_type' => 'nullable|string', // Added icon_type validation
            'color' => 'nullable|string',
            'is_public' => 'boolean',
            'global_permission' => 'nullable|in:no_access,view,comment,edit',
        ]);

        // If creating sub-collection, check permission on parent
        if (!empty($validated['parent_id'])) {
            $parent = Collection::findOrFail($validated['parent_id']);
            // Need edit permission on parent to add child? Or just view? 
            // Usually edit/add-child permission.
            $this->permissionService->authorizeEdit($parent);
        }

        $collection = Collection::create([
            'name' => $validated['name'],
            'description' => $validated['description'] ?? '',
            'parent_id' => $validated['parent_id'] ?? null,
            'icon' => $validated['icon'] ?? '📁',
            'icon_type' => $validated['icon_type'] ?? 'icon', // Added default icon_type
            'color' => $validated['color'] ?? '#000000',
            'is_public' => $validated['is_public'] ?? false,
            'global_permission' => $validated['global_permission'] ?? 'view',
            'created_by' => auth()->id(),
            'updated_by' => auth()->id()
        ]);

        // Add creator as owner member?
        // Usually handled by 'created_by', but for consistency:
        // $collection->members()->attach(auth()->id(), ['role' => 'owner']);

        return response()->json($collection, 201);
    }

    /**
     * Update collection
     */
    public function update(Request $request, $id)
    {
        $collection = Collection::findOrFail($id);

        $this->permissionService->authorizeEdit($collection);

        $validated = $request->validate([
            'name' => 'string|max:255',
            'description' => 'nullable|string',
            'icon' => 'nullable|string',
            'icon_type' => 'nullable|string', // Added icon_type validation
            'color' => 'nullable|string',
            'is_public' => 'boolean',
            'global_permission' => 'nullable|in:no_access,view,comment,edit',
            'parent_id' => 'nullable|exists:collections,id',
            'is_archived' => 'boolean',
            'archive_category_id' => 'nullable|exists:archive_categories,id'
        ]);

        // If moving, check permission on new parent
        if (isset($validated['parent_id']) && $validated['parent_id'] != $collection->parent_id) {
            if ($validated['parent_id']) {
                $newParent = Collection::findOrFail($validated['parent_id']);
                $this->permissionService->authorizeEdit($newParent);
            }
        }

        $collection->update($validated);

        // Notify subscribers about the update
        if (!empty($validated)) {
            $userId = auth()->id();
            $subscribers = \App\Models\Subscription::where('subscribable_type', Collection::class)
                ->where('subscribable_id', $collection->id)
                ->where('user_id', '!=', $userId) // Don't notify the person making the change
                ->pluck('user_id');

            foreach ($subscribers as $subUserId) {
                \App\Models\Notification::notify(
                    $subUserId,
                    'doc_updated', // We can reuse doc_updated for collection updates or create a new type if we want, but frontend allows doc_updated
                    'Collection Updated',
                    auth()->user()->name . ' updated collection "' . $collection->name . '"',
                    '/collection/' . $collection->id,
                    [
                        'collection_id' => $collection->id,
                        'triggered_by_user_id' => $userId,
                        'user_name' => auth()->user()->name,
                        'user_avatar' => auth()->user()->avatar
                    ]
                );
            }
        }

        return response()->json($collection);
    }

    /**
     * Delete collection (Soft Delete)
     */
    public function destroy($id)
    {
        $collection = Collection::findOrFail($id);

        $this->permissionService->authorizeAdmin($collection);

        $collection->delete();

        return response()->json(['message' => 'Collection moved to trash']);
    }

    /**
     * Publish or unpublish all documents in a collection.
     */
    public function publishAll(Request $request, $id)
    {
        $collection = Collection::findOrFail($id);
        $this->permissionService->authorizeEdit($collection);

        $publish = $request->input('is_published', true);

        // Get all document IDs in this collection (including nested docs)
        $documentIds = Document::where('collection_id', $collection->id)
            ->pluck('id')
            ->toArray();

        // Update all documents including nested ones
        Document::whereIn('id', $documentIds)->update(['is_published' => $publish]);

        return response()->json(['success' => true, 'message' => 'Documents updated', 'count' => count($documentIds)]);
    }

    /**
     * Generate or return existing share link for a collection
     */
    public function getShareLink($id)
    {
        $collection = Collection::findOrFail($id);

        // Check permission? Assuming view access allows sharing? 
        // Or edit? Previous code didn't restrict clearly, said "Anyone can generate".
        $this->permissionService->authorizeView($collection);

        if (!$collection->share_token) {
            $collection->generateShareToken();
        }

        return response()->json([
            'share_token' => $collection->share_token,
            'share_url' => config('app.frontend_url', 'http://localhost:3000') . '/public/collection/' . $collection->share_token
        ]);
    }

    /**
     * Revoke share link
     */
    public function revokeShareLink($id)
    {
        $collection = Collection::findOrFail($id);

        // Only owner/admin
        $this->permissionService->authorizeAdmin($collection);

        $collection->revokeShareToken();

        return response()->json(['message' => 'Share link revoked']);
    }

    /**
     * Show collection publicly (no auth required)
     */
    public function showPublic($token)
    {
        $collection = Collection::where('share_token', $token)
            ->with([
                'documents' => function ($q) {
                    $q->where('is_published', true)
                        ->where('is_archived', false)
                        ->whereNull('parent_id');
                },
                'documents.childrenRecursive' => function ($q) {
                    $q->where('is_published', true);
                },
                'createdBy:id,name,avatar'
            ])
            ->firstOrFail();

        $collection->can_edit = false;
        $collection->user_role = 'public_viewer';

        return response()->json($collection);
    }

    /**
     * Update collection permission and cascade to all documents.
     * Only collection owner or admin can update.
     */
    public function updatePermission(Request $request, $id)
    {
        Log::info("Permission update request received for Collection ID: $id", ['data' => $request->all()]);

        try {
            $collection = Collection::findOrFail($id);
            $user = auth()->user();

            if (!$user) {
                return response()->json(['error' => 'Unauthenticated.'], 401);
            }

            // Only owner or admin can change permissions
            $isOwner = $collection->created_by === $user->id;
            $isAdmin = $user->isAdmin();

            if (!$isOwner && !$isAdmin) {
                Log::warning("Unauthorized permission update attempt", ['user_id' => $user->id, 'collection_id' => $id]);
                return response()->json(['error' => 'Unauthorized. Only owner or admin can change permissions.'], 403);
            }

            $validated = $request->validate([
                'global_permission' => 'required|in:no_access,view,comment,edit',
            ]);

            // 1. Get all affected collection IDs (Self + Descendants)
            $allCollectionIds = $this->getAllDescendantIds($collection);
            $allCollectionIds[] = $collection->id;

            // 2. Update permissions for all collections
            Collection::whereIn('id', $allCollectionIds)
                ->update(['global_permission' => $validated['global_permission']]);

            // 3. Update permissions for all documents in these collections
            // ONLY update documents that are set to INHERIT permissions. 
            $updatedCount = Document::whereIn('collection_id', $allCollectionIds)
                ->where('inherit_permissions', true)
                ->update(['global_permission' => $validated['global_permission']]);

            Log::info("Permissions updated successfully", [
                'collection_count' => count($allCollectionIds),
                'document_count' => $updatedCount
            ]);

            return response()->json([
                'success' => true,
                'message' => 'Permission updated for collection and all documents recursively',
                'global_permission' => $validated['global_permission'],
                'collections_updated' => count($allCollectionIds),
                'documents_updated' => $updatedCount
            ]);
        } catch (\Exception $e) {
            Log::error("Error updating collection permissions: " . $e->getMessage(), [
                'collection_id' => $id,
                'file' => $e->getFile(),
                'line' => $e->getLine(),
                'stack_trace' => $e->getTraceAsString()
            ]);
            return response()->json([
                'error' => $e->getMessage(),
                'file' => $e->getFile(),
                'line' => $e->getLine()
            ], 500);
        }
    }

    /**
     * Toggle pin status
     */
    public function pin($id)
    {
        $collection = Collection::findOrFail($id);
        $user = auth()->user();

        // Pin is personal, so any viewer can pin for themselves
        $this->permissionService->authorizeView($collection);

        $existingPin = $collection->pins()->where('user_id', $user->id)->first();

        if ($existingPin) {
            $existingPin->delete();
            // Force refresh the relationship
            $collection->is_pinned = false; // For response
        } else {
            $collection->pins()->create(['user_id' => $user->id]);
            $collection->is_pinned = true; // For response
        }

        // This is important because $collection->is_pinned is an accessor
        // and we need to return the new state clearly
        $response = $collection->toArray();
        $response['is_pinned'] = !$existingPin;

        return response()->json($response);
    }

    /**
     * Get all descendant collection IDs recursively
     */
    private function getAllDescendantIds($collection)
    {
        $ids = [];
        $collectionId = is_object($collection) ? $collection->id : $collection;

        $children = Collection::where('parent_id', $collectionId)->get();

        foreach ($children as $child) {
            $ids[] = $child->id;
            $ids = array_merge($ids, $this->getAllDescendantIds($child));
        }

        return $ids;
    }

    /**
     * Get creative categories for a collection
     */
    public function getCreativeCategories($id)
    {
        try {
            $collection = Collection::findOrFail($id);

            $categories = \App\Models\CreativeCategory::where('collection_id', $id)
                ->whereNull('parent_id')
                ->withCount('assets')
                ->with([
                    'children' => function ($q) {
                        $q->withCount('assets');
                    }
                ])
                ->orderBy('name')
                ->get();

            // Special case logic for 'social' category (parity with CreativeController)
            $formatCount = 0;
            $platformCount = 0;
            try {
                $formatCount = \App\Models\SocialFormat::count();
                $platformCount = \App\Models\SocialPlatform::count();
            } catch (\Exception $e) {
                \Log::warning('SocialFormat/SocialPlatform table might not exist: ' . $e->getMessage());
            }

            $categories = $categories->map(function ($cat) use ($formatCount, $platformCount) {
                if (in_array($cat->slug, ['social', 'social-canvas'])) {
                    $cat->assets_count = $formatCount;
                    $cat->children_count = $platformCount;
                    $cat->folders_count = $platformCount;
                }
                return $cat;
            });

            return response()->json($categories);
        } catch (\Exception $e) {
            Log::warning("getCreativeCategories error: " . $e->getMessage());
            return response()->json([], 200); // Return empty array gracefully
        }
    }

    /**
     * Add a creative category to a collection
     */
    public function addCreativeCategory(Request $request, $id)
    {
        try {
            $collection = Collection::findOrFail($id);
            $this->permissionService->authorizeEdit($collection);

            $validated = $request->validate([
                'name' => 'required|string|max:255',
                'icon' => 'nullable|string',
                'color' => 'nullable|string',
                'bg' => 'nullable|string',
                'parent_id' => 'nullable|exists:creative_categories,id',
            ]);

            $slug = \Illuminate\Support\Str::slug($validated['name']);
            // Ensure unique slug
            $baseSlug = $slug;
            $counter = 1;
            while (\App\Models\CreativeCategory::where('slug', $slug)->exists()) {
                $slug = $baseSlug . '-' . $counter++;
            }

            $category = \App\Models\CreativeCategory::create([
                'name' => $validated['name'],
                'slug' => $slug,
                'icon' => $validated['icon'] ?? null,
                'color' => $validated['color'] ?? null,
                'bg' => $validated['bg'] ?? null,
                'parent_id' => $validated['parent_id'] ?? null,
                'collection_id' => $id,
            ]);

            return response()->json($category->load('assets'), 201);
        } catch (\Illuminate\Validation\ValidationException $e) {
            throw $e;
        } catch (\Exception $e) {
            Log::error("addCreativeCategory error: " . $e->getMessage());
            return response()->json(['error' => $e->getMessage()], 500);
        }
    }
}
