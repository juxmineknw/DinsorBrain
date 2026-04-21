<?php

namespace App\Http\Controllers;

use App\Models\Document;
use App\Models\Collection;
use App\Models\DocumentActivity;
use App\Models\DocumentView;
use Illuminate\Http\Request;
use App\Services\PermissionService;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class DocumentController extends Controller
{
    protected $permissionService;

    public function __construct(PermissionService $permissionService)
    {
        $this->permissionService = $permissionService;
    }

    /**
     * Get user's documents (recent or searched)
     */
    public function index(Request $request)
    {
        $userId = auth()->id();
        $isAdmin = auth()->user() && auth()->user()->isAdmin();

        $query = Document::with(['collection:id,name', 'createdBy:id,name,avatar'])
            ->where('is_archived', false)
            ->withCount('views')
            ->orderBy('views_count', 'desc')
            ->orderBy('updated_at', 'desc');

        if ($isAdmin) {
            // Admin sees all documents
        } elseif ($userId) {
            // Member sees: own docs, published docs, or docs shared with them
            $query->where(function ($q) use ($userId) {
                $q->where('created_by', $userId)
                    ->orWhere('is_published', true)
                    ->orWhereHas('members', function ($m) use ($userId) {
                        $m->where('user_id', $userId);
                    });
            });
        } else {
            // Guest: only published
            $query->where('is_published', true);
        }

        if ($request->has('search')) {
            $search = $request->input('search');
            $query->where('title', 'like', "%{$search}%");
        }

        $limit = $request->input('limit', 5);
        $query->limit($limit);

        return response()->json($query->get());
    }

    /**
     * Create a new document
     */
    public function store(Request $request)
    {
        $validated = $request->validate([
            'title' => 'required|string|max:255',
            'collection_id' => 'required|exists:collections,id',
            'parent_id' => 'nullable|exists:documents,id',
            'content' => 'nullable|string',
            'icon' => 'nullable|string',
            'icon_type' => 'nullable|string|in:icon,emoji',
            'color' => 'nullable|string|max:20',
            'is_published' => 'boolean',
            'global_permission' => 'in:no_access,view,comment,edit'
        ]);

        $collection = Collection::findOrFail($validated['collection_id']);

        // Check permission to create in this collection
        $this->permissionService->authorizeEdit($collection);

        $document = Document::create([
            'title' => $validated['title'],
            'collection_id' => $validated['collection_id'],
            'parent_id' => $validated['parent_id'] ?? null,
            'content' => $validated['content'] ?? '',
            'icon' => $validated['icon'] ?? '📄',
            'icon_type' => $validated['icon_type'] ?? 'icon',
            'color' => $validated['color'] ?? null,
            'is_published' => $request->input('is_published', false), // CRITICAL: Default to false
            'inherit_permissions' => $request->input('inherit_permissions', true),
            'global_permission' => $validated['global_permission'] ?? 'no_access',
            'created_by' => auth()->id(),
            'updated_by' => auth()->id()
        ]);

        // Log activity
        DocumentActivity::log($document->id, auth()->id(), 'created', [
            'title' => $document->title,
            'is_published' => $document->is_published
        ]);

        return response()->json($document->load('createdBy'), 201);
    }

    /**
     * Get a single document
     */
    /**
     * Get a single document
     */
    public function show($id)
    {
        try {
            $userId = auth()->id();
            $isAdmin = auth()->user() && auth()->user()->isAdmin();

            $document = Document::with([
                'collection',
                'parent',
                'childrenRecursive.createdBy:id,name,avatar',
                'createdBy:id,name,avatar',
                'tags',
                'members'
            ])->findOrFail($id);

            // Try to load departments safely (table might not exist)
            try {
                $document->load('departments');
            } catch (\Exception $e) {
                Log::warning("Could not load departments for doc {$id}: " . $e->getMessage());
            }

            try {
                $this->permissionService->authorizeView($document);
            } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
                // Re-throw HTTP exceptions (403, 404) as they are intentional
                throw $e;
            } catch (\Exception $e) {
                Log::warning("authorizeView failed for doc {$id}: " . $e->getMessage());
            }

            // Calculate permissions for the UI - Service now handles null user
            try {
                $permissions = $this->permissionService->getEffectivePermissions(auth()->user(), $document);
                $logData = [
                    'user_id' => $userId,
                    'is_admin' => $isAdmin,
                    'user_status' => auth()->user() ? auth()->user()->status : 'null',
                    'doc_creator' => $document->created_by,
                    'can_edit_result' => $permissions['can_edit'] ?? 'not set',
                    'permissions' => $permissions
                ];
                file_put_contents(storage_path('logs/custom_debug.log'), json_encode($logData, JSON_PRETTY_PRINT) . "\n", FILE_APPEND);
                Log::info("Document permission check for user " . $userId, $logData);
            } catch (\Exception $e) {
                Log::warning("getEffectivePermissions failed for doc {$id}: " . $e->getMessage());
                $permissions = [
                    'is_owner' => ($document->created_by === ($userId ?? 0)),
                    'role' => null,
                    'inherited' => false,
                    'can_view' => true,
                    'can_comment' => false,
                    'can_edit' => ($isAdmin || ($document->created_by === ($userId ?? 0))),
                    'can_delete' => false,
                    'can_manage_permissions' => false,
                ];
            }

            // Generate breadcrumb
            $breadcrumb = [];
            $current = $document;
            // Traverse up
            while ($current->parent_id) {
                $current = $current->parent ?? Document::find($current->parent_id);
                if (!$current)
                    break;
                array_unshift($breadcrumb, [
                    'id' => $current->id,
                    'title' => $current->title,
                    'type' => 'document'
                ]);
            }

            if ($document->collection) {
                array_unshift($breadcrumb, [
                    'id' => $document->collection->id,
                    'title' => $document->collection->name,
                    'type' => 'collection'
                ]);
            }

            // Active viewers
            $activeViewers = DocumentView::where('document_id', $document->id)
                ->where('viewed_at', '>=', now()->subMinutes(5))
                ->with('user:id,name,avatar')
                ->get()
                ->pluck('user')
                ->unique('id')
                ->values();

            return response()->json([
                'document' => $document,
                'breadcrumb' => $breadcrumb,
                'can_read' => $permissions['can_view'] ?? false,
                'can_edit' => $permissions['can_edit'] ?? false,
                'can_comment' => $permissions['can_comment'] ?? false,
                'can_share' => $permissions['can_manage_permissions'] ?? false,
                'view_count' => DocumentView::where('document_id', $document->id)->count(),
                'active_viewers' => $activeViewers
            ]);
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
            throw $e; // Let Laravel handle 403/404 normally
        } catch (\Exception $e) {
            Log::error("DocumentController@show error for id {$id}: " . $e->getMessage(), [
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
     * Update a document
     */
    public function update(Request $request, $id)
    {
        $document = Document::findOrFail($id);

        $this->permissionService->authorizeEdit($document);

        $validated = $request->validate([
            'title' => 'string|max:255',
            'content' => 'nullable|string',
            'icon' => 'nullable|string',
            'icon_type' => 'nullable|string|in:icon,emoji',
            'color' => 'nullable|string|max:20',
            'is_published' => 'boolean',
            'inherit_permissions' => 'boolean',
            'global_permission' => 'in:no_access,view,comment,edit,manager',
            'collection_id' => 'exists:collections,id',
            'parent_id' => 'nullable|exists:documents,id',
            'tags' => 'nullable|array',
            'tags.*' => 'exists:tags,id'
        ]);

        $changes = [];
        if (isset($validated['is_published']) && $validated['is_published'] !== $document->is_published) {
            $changes['is_published'] = [
                'old' => $document->is_published,
                'new' => $validated['is_published']
            ];
        }

        if (isset($validated['inherit_permissions']) && $validated['inherit_permissions'] !== $document->inherit_permissions) {
            $changes['inherit_permissions'] = [
                'old' => $document->inherit_permissions,
                'new' => $validated['inherit_permissions']
            ];
        }

        $document->update($validated);

        if ($request->has('tags')) {
            try {
                $document->tags()->sync($validated['tags']);
            } catch (\Exception $e) {
                Log::error("Failed to sync tags for doc {$id}: " . $e->getMessage());
                // Don't fail the request, just log it
            }
        }

        // Update updated_by
        $document->updated_by = auth()->id();
        $document->save();

        if (!empty($changes)) {
            DocumentActivity::log($document->id, auth()->id(), 'updated', $changes);
        } else {
            if ($request->has('content')) {
                DocumentActivity::log($document->id, auth()->id(), 'updated_content');
            }
        }

        // Notify subscribers about the update
        if ($request->has('content') || !empty($changes)) {
            $userId = auth()->id();
            $subscribers = \App\Models\Subscription::where('subscribable_type', Document::class)
                ->where('subscribable_id', $document->id)
                ->where('user_id', '!=', $userId) // Don't notify the person making the change
                ->pluck('user_id');

            foreach ($subscribers as $subUserId) {
                \App\Models\Notification::notify(
                    $subUserId,
                    'doc_updated',
                    'Document Updated',
                    auth()->user()->name . ' updated "' . $document->title . '"',
                    '/doc/' . $document->id,
                    [
                        'document_id' => $document->id,
                        'triggered_by_user_id' => $userId,
                        'user_name' => auth()->user()->name,
                        'user_avatar' => auth()->user()->avatar
                    ]
                );
            }
        }

        return response()->json($document->load('tags'));
    }

    /**
     * Update document permissions (Global, Link, Inheritance)
     */
    public function updatePermission(Request $request, $id)
    {
        $document = Document::findOrFail($id);
        $this->permissionService->authorizeAdmin($document);

        $validated = $request->validate([
            'global_permission' => 'nullable|in:no_access,view,comment,edit',
            'link_permission' => 'nullable|in:no_access,view,comment,edit',
            'inherit_permissions' => 'boolean',
            'is_published' => 'boolean',
            'public_token' => 'nullable|string|max:64',
        ]);

        $changes = [];
        foreach ($validated as $key => $value) {
            if ($document->$key !== $value) {
                $changes[$key] = [
                    'old' => $document->$key,
                    'new' => $value
                ];
            }
        }

        $document->update($validated);

        if (!empty($changes)) {
            DocumentActivity::log($document->id, auth()->id(), 'permission_updated', $changes);
        }

        return response()->json($document);
    }

    /**
     * Soft delete a document
     */
    public function destroy($id)
    {
        $document = Document::findOrFail($id);

        // Fix: check if user exists
        $user = auth()->user();
        if (!$user) {
            abort(403, 'Unauthorized');
        }

        if ($user->id !== $document->created_by && !$user->isAdmin()) {
            $this->permissionService->authorizeEdit($document);
        }

        $document->delete();

        DocumentActivity::log($document->id, $user->id, 'deleted');

        return response()->json(['message' => 'Document moved to trash']);
    }

    /**
     * Get recent activities
     */
    public function getActivities($id)
    {
        $document = Document::findOrFail($id);
        $this->permissionService->authorizeView($document);

        $activities = $document->activities()
            ->with('user:id,name,avatar')
            ->limit(50)
            ->get();

        return response()->json($activities);
    }

    /**
     * Heartbeat / View tracking
     */
    public function heartbeat(Request $request, $id)
    {
        $document = Document::findOrFail($id);
        $this->permissionService->authorizeView($document);

        $user = auth()->user();

        // Skip tracking for guests for now, or track with null user_id if DB allows
        if (!$user) {
            return response()->json(['status' => 'ignored']);
        }

        // Update view count / record view
        $view = DocumentView::where('document_id', $document->id)
            ->where('user_id', $user->id)
            ->first();

        if ($view) {
            $view->viewed_at = now();
            $view->save();
        } else {
            DocumentView::create([
                'document_id' => $document->id,
                'user_id' => $user->id,
                'ip_address' => $request->ip(),
                'viewed_at' => now()
            ]);
        }

        return response()->json(['status' => 'ok']);
    }

    /**
     * Toggle pin status
     */
    public function pin($id)
    {
        $document = Document::findOrFail($id);
        $user = auth()->user();

        // Pin is personal, so any viewer can pin for themselves
        $this->permissionService->authorizeView($document);

        $existingPin = $document->pins()->where('user_id', $user->id)->first();

        if ($existingPin) {
            $existingPin->delete();
            $document->is_pinned = false; // For response
        } else {
            $document->pins()->create(['user_id' => $user->id]);
            $document->is_pinned = true; // For response
        }

        // Return updated document with is_pinned state
        $response = $document->toArray();
        $response['is_pinned'] = !$existingPin;

        return response()->json($response);
    }
}
