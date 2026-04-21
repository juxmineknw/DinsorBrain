<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Api\AuthController;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use App\Models\User;

Route::get('/health', function () {
    return response()->json(['status' => 'ok']);
});

// Debug route removed for security

Route::post('/login', [AuthController::class, 'login']);
Route::post('/register', [AuthController::class, 'register']);
Route::middleware('auth:sanctum')->post('/logout-all', [AuthController::class, 'logoutAllDevices']);

// Password Reset Routes
use App\Http\Controllers\Api\PasswordResetController;

Route::post('/password/email', [PasswordResetController::class, 'sendResetLink']);
Route::post('/password/reset', [PasswordResetController::class, 'reset']);

Route::middleware('auth:sanctum')->get('/user', function (Request $request) {
    return $request->user()->load('department');
});

use App\Http\Controllers\Api\ProfileController;
use App\Http\Controllers\FavoriteController;
use App\Http\Controllers\ArchiveController;

Route::middleware('auth:sanctum')->group(function () {
    Route::put('/user/profile', [ProfileController::class, 'update']);
    Route::post('/user/avatar', [ProfileController::class, 'updateAvatar']);

    // Departments CRUD
    Route::get('/departments', function () {
        return \App\Models\Department::withCount('users')->orderBy('name')->get();
    });
    Route::post('/departments', function (Request $request) {
        $request->validate([
            'name' => 'required|string|max:255',
            'icon' => 'nullable|string',
            'icon_type' => 'nullable|string',
            'color' => 'nullable|string',
        ]);
        $dept = \App\Models\Department::create($request->only(['name', 'icon', 'icon_type', 'color']));
        return response()->json($dept->load('users'), 201);
    });
    Route::get('/departments/{id}', function ($id) {
        $dept = \App\Models\Department::with([
            'users:id,name,email,avatar,status,department_id',
            'collections' => function ($q) {
                $q->whereNull('parent_id')->where('is_archived', false);
            }
        ])->findOrFail($id);

        // Map for frontend compatibility (Department -> Collection)
        $dept->title = $dept->name;
        $dept->children = $dept->collections;
        $dept->type = 'collection';
        $dept->icon = $dept->icon ?? 'Building';
        $dept->icon_type = $dept->icon_type ?? 'icon';
        $dept->color = $dept->color ?? '#15b28d';

        return $dept;
    });
    Route::put('/departments/{id}', function (Request $request, $id) {
        $request->validate([
            'name' => 'required|string|max:255',
            'icon' => 'nullable|string',
            'icon_type' => 'nullable|string',
            'color' => 'nullable|string',
        ]);
        $dept = \App\Models\Department::findOrFail($id);
        $dept->update($request->only(['name', 'icon', 'icon_type', 'color']));
        return response()->json($dept);
    });
    Route::delete('/departments/{id}', function ($id) {
        $dept = \App\Models\Department::findOrFail($id);
        // Remove department_id from users before deleting
        \App\Models\User::where('department_id', $id)->update(['department_id' => null]);
        $dept->delete();
        return response()->json(['message' => 'Deleted']);
    });

    // ===== POSTS (MS Teams-style) =====
    Route::prefix('departments/{departmentId}/posts')->group(function () {
        Route::get('/', [\App\Http\Controllers\PostController::class, 'index']);
        Route::post('/', [\App\Http\Controllers\PostController::class, 'store']);
    });
    Route::put('/posts/{postId}', [\App\Http\Controllers\PostController::class, 'update']);
    Route::delete('/posts/{postId}', [\App\Http\Controllers\PostController::class, 'destroy']);
    Route::post('/posts/{postId}/pin', [\App\Http\Controllers\PostController::class, 'togglePin']);
    Route::post('/posts/{postId}/reactions', [\App\Http\Controllers\PostController::class, 'toggleReaction']);

    // Post Comments
    Route::post('/posts/{postId}/comments', [\App\Http\Controllers\PostCommentController::class, 'store']);
    Route::put('/post-comments/{commentId}', [\App\Http\Controllers\PostCommentController::class, 'update']);
    Route::delete('/post-comments/{commentId}', [\App\Http\Controllers\PostCommentController::class, 'destroy']);
    Route::post('/post-comments/{commentId}/reactions', [\App\Http\Controllers\PostCommentController::class, 'toggleReaction']);

    // DEBUG LOGS
    Route::get('/debug/logs', function () {
        return \App\Models\ActivityLog::latest()->take(20)->get()->map(function ($log) {
            return [
                'id' => $log->id,
                'loggable_type' => $log->loggable_type, // Crucial: see exact string
                'loggable_id' => $log->loggable_id,
                'action' => $log->action,
                'user_id' => $log->user_id,
                'user' => $log->user,
            ];
        });
    });
    Route::put('/user/font', function (Request $request) {
        $request->validate(['font' => 'required|in:small,medium,large']);

        $user = $request->user();
        $user->font_preference = $request->font;
        $user->save();

        return response()->json(['font_preference' => $user->font_preference]);
    });
    Route::put('/user/theme', function (Request $request) {
        $request->validate(['theme' => 'required|in:light,dark,system']);

        $user = $request->user();
        $user->theme_preference = $request->theme;
        $user->save();

        return response()->json(['theme_preference' => $user->theme_preference]);
    });
    Route::put('/user/vibe', function (Request $request) {
        $request->validate(['vibe' => 'required|string']);

        $user = $request->user();
        $user->vibe = $request->vibe;
        $user->save();

        return response()->json(['vibe' => $user->vibe]);
    });
    Route::put('/user/locale', function (Request $request) {
        $request->validate(['locale' => 'required|in:th,en']);
        $request->user()->update(['locale' => $request->input('locale')]);
        return response()->json(['locale' => $request->input('locale')]);
    });
    Route::put('/user/password', function (Request $request) {
        $request->validate([
            'current_password' => 'required',
            'new_password' => 'required|min:6',
            'confirm_password' => 'required|same:new_password',
        ]);

        $user = $request->user();

        if (!Hash::check($request->current_password, $user->password)) {
            return response()->json(['message' => 'Current password is incorrect'], 422);
        }

        $user->update(['password' => Hash::make($request->new_password)]);

        // Log password change
        \App\Models\ActivityLog::log(
            \App\Models\User::class,
            $user->id,
            'password_updated',
            $user->name,
            null,
            ['ip' => $request->ip()],
            $user->id
        );

        return response()->json(['message' => 'Password updated successfully']);
    });
    // User Profile (public within org)
    Route::get('/users/{id}/profile', function ($id) {
        $user = \App\Models\User::select('id', 'name', 'email', 'avatar', 'role', 'status', 'department_id', 'created_at')
            ->with('department:id,name')
            ->findOrFail($id);
        return response()->json($user);
    });
    Route::get('/users/search', [App\Http\Controllers\Api\UserController::class, 'search']);
    Route::get('/search', [App\Http\Controllers\SearchController::class, 'search']);
    Route::get('/search/creators', [App\Http\Controllers\SearchController::class, 'getCreators']);
    Route::get('/favorites', [FavoriteController::class, 'index']);
    Route::get('/subscriptions', [FavoriteController::class, 'subscriptions']);

    // Pinned Items (Combined Collections & Documents)
    Route::get('/pinned', function (Request $request) {
        $user = $request->user();
        $isAdmin = $user && $user->isAdmin();

        // Use logic similar to index but filter by is_pinned and merge
        $pinnedCollections = \App\Models\Collection::where('is_pinned', true)
            ->where('is_archived', false)
            ->whereNull('parent_id')
            ->orderBy('updated_at', 'desc')
            ->get()
            ->filter(function ($c) use ($user, $isAdmin) {
                if ($isAdmin)
                    return true;
                if ($c->is_public)
                    return true;
                return $user && ($c->created_by == $user->id || $c->members->contains($user->id));
            })->map(function ($c) {
                $c->type = 'collection';
                return $c;
            });

        $pinnedDocs = \App\Models\Document::where('is_pinned', true)
            ->where('is_archived', false)
            ->whereNull('parent_id') // Only root docs pinned? Or any? Usually any.
            // Actually, sidebar usually shows pinned items at top level.
            ->orderBy('updated_at', 'desc')
            ->get()
            ->filter(function ($d) use ($user, $isAdmin) {
                if ($isAdmin)
                    return true;
                if ($d->is_published)
                    return true;
                return $user && ($d->created_by == $user->id || $d->members->contains($user->id));
            })->map(function ($d) {
                $d->type = 'document';
                return $d;
            });

        return $pinnedCollections->concat($pinnedDocs)->values();
    });

    // Members listing (for settings page)
    Route::get('/members', function () {
        return \App\Models\User::select('id', 'name', 'email', 'role', 'status', 'location', 'avatar', 'created_at')
            ->orderBy('name')
            ->get();
    });

    // Member Management
    Route::put('/members/{id}', [App\Http\Controllers\Api\MemberController::class, 'update']);
    Route::delete('/members/{id}', [App\Http\Controllers\Api\MemberController::class, 'destroy']);

    // Activity Logs (for all authenticated users)
    Route::get('/activity-logs', function (Request $request) {
        $user = $request->user();

        $query = \App\Models\ActivityLog::with(['user:id,name,avatar'])
            ->orderBy('created_at', 'desc');

        // In Settings page, all users only see their own activities
        // Admin can see all logs via /api/admin/activity-logs endpoint
        $query->where('user_id', $user->id);

        // Filter by entity type
        if ($request->has('type') && $request->type && $request->type !== 'all') {
            $typeMap = [
                'document' => 'App\Models\Document',
                'collection' => 'App\Models\Collection',
                'team' => 'App\Models\Team',
                'user' => 'App\Models\User',
                'creative_category' => 'App\Models\CreativeCategory',
                'creative_asset' => 'App\Models\CreativeAsset',
            ];
            if (isset($typeMap[$request->type])) {
                $query->where('loggable_type', $typeMap[$request->type]);
            }
        }

        $activities = $query->limit(200)
            ->get()
            ->map(function ($activity) {
                return [
                    'id' => $activity->id,
                    'action' => $activity->action,
                    'user' => $activity->user,
                    'entity_type' => $activity->entity_type,
                    'entity_type_label' => $activity->entity_type_label,
                    'subject_name' => $activity->subject_name,
                    'loggable_id' => $activity->loggable_id,
                    'changes' => $activity->changes,
                    'created_at' => $activity->created_at,
                ];
            });

        return response()->json($activities);
    });

    // Shared Links - Documents and Collections that have been shared by the current user
    Route::get('/shared-links', function (Request $request) {
        $user = $request->user();

        // Get documents with public_token (shared) created by current user
        $sharedDocs = \App\Models\Document::whereNotNull('public_token')
            ->where('created_by', $user->id)
            ->with(['createdBy:id,name,avatar'])
            ->select(['id', 'title', 'public_token', 'created_by', 'created_at', 'updated_at'])
            ->withCount('views')
            ->get()
            ->map(function ($doc) {
                return [
                    'id' => 'doc_' . $doc->id,
                    'doc_id' => $doc->id,
                    'name' => $doc->title ?? 'Untitled',
                    'target_type' => 'document',
                    'url' => config('app.url') . '/public/' . $doc->public_token,
                    'views' => $doc->views_count ?? 0,
                    'created_at' => $doc->created_at,
                    'expires_at' => null,
                    'has_password' => false,
                    'allow_download' => true,
                    'shared_by' => $doc->createdBy ? [
                        'id' => $doc->createdBy->id,
                        'name' => $doc->createdBy->name,
                        'avatar' => $doc->createdBy->avatar
                    ] : null
                ];
            });

        // Get collections with share token (shared) created by current user
        $sharedCollections = \App\Models\Collection::whereNotNull('share_token')
            ->where('created_by', $user->id)
            ->with(['createdBy:id,name,avatar'])
            ->select(['id', 'name', 'share_token', 'created_by', 'created_at'])
            ->get()
            ->map(function ($col) {
                return [
                    'id' => 'col_' . $col->id,
                    'collection_id' => $col->id,
                    'name' => $col->name ?? 'Untitled Collection',
                    'target_type' => 'collection',
                    'url' => config('app.url') . '/s/' . $col->share_token,
                    'views' => 0,
                    'created_at' => $col->created_at,
                    'expires_at' => null,
                    'has_password' => false,
                    'allow_download' => true,
                    'shared_by' => $col->createdBy ? [
                        'id' => $col->createdBy->id,
                        'name' => $col->createdBy->name,
                        'avatar' => $col->createdBy->avatar
                    ] : null
                ];
            });

        // Merge and sort by created_at desc
        $allLinks = $sharedDocs->concat($sharedCollections)
            ->sortByDesc('created_at')
            ->values();

        return response()->json($allLinks);
    });

    // Admin Routes
    // Route::post('/admin/users', [AuthController::class, 'createUser']);

    // Admin Panel Routes (TODO: Re-enable admin middleware after debugging)
    // Route::prefix('admin')->middleware('admin')->group(function () {
    Route::prefix('admin')->group(function () {
        Route::get('/stats', [App\Http\Controllers\AdminController::class, 'getStats']);
        Route::get('/users', [App\Http\Controllers\AdminController::class, 'getUsers']);
        Route::get('/users/{id}', [App\Http\Controllers\AdminController::class, 'getUser']);
        Route::put('/users/{id}', [App\Http\Controllers\AdminController::class, 'updateUser']);
        Route::delete('/users/{id}', [App\Http\Controllers\AdminController::class, 'deleteUser']);
        Route::get('/content', [App\Http\Controllers\AdminController::class, 'getAllContent']);
        Route::get('/logs', [App\Http\Controllers\AdminController::class, 'getActivityLogs']);
        Route::get('/departments', [App\Http\Controllers\AdminController::class, 'getDepartments']);
        Route::get('/popular-content', [App\Http\Controllers\AdminController::class, 'getPopularContent']);

        // Teams Management
        Route::get('/teams', [App\Http\Controllers\TeamController::class, 'index']);
        Route::post('/teams', [App\Http\Controllers\TeamController::class, 'store']);
        Route::get('/teams/{id}', [App\Http\Controllers\TeamController::class, 'show']);
        Route::put('/teams/{id}', [App\Http\Controllers\TeamController::class, 'update']);
        Route::delete('/teams/{id}', [App\Http\Controllers\TeamController::class, 'destroy']);
        Route::post('/teams/{teamId}/users', [App\Http\Controllers\TeamController::class, 'addUser']);
        Route::delete('/teams/{teamId}/users/{userId}', [App\Http\Controllers\TeamController::class, 'removeUser']);
        Route::put('/teams/{teamId}/users/{userId}/role', [App\Http\Controllers\TeamController::class, 'updateUserRole']);
    });
});

//speaker
use App\Http\Controllers\SpeakerController;
use App\Http\Controllers\SpeakerCategoryController;

// Speaker Categories - Public read, Protected write
Route::get('/speaker-categories', [SpeakerCategoryController::class, 'index']);
Route::get('/speaker-categories/{id}', [SpeakerCategoryController::class, 'show']);
Route::get('/speaker-categories/slug/{slug}', [SpeakerCategoryController::class, 'showBySlug']);

// Speakers - Public read routes
Route::get('/speakers', [SpeakerController::class, 'index']);
Route::get('/speakers/{id}', [SpeakerController::class, 'show'])->where('id', '[0-9]+');

// Protected routes - require authentication
Route::middleware('auth:sanctum')->group(function () {
    // Speaker Categories write operations
    Route::post('/speaker-categories', [SpeakerCategoryController::class, 'store']);
    Route::put('/speaker-categories/{id}', [SpeakerCategoryController::class, 'update']);
    Route::delete('/speaker-categories/{id}', [SpeakerCategoryController::class, 'destroy']);

    // Speakers write operations
    Route::post('/speakers', [SpeakerController::class, 'store']);
    Route::put('/speakers/{id}', [SpeakerController::class, 'update']);
    Route::post('/speakers/{id}', [SpeakerController::class, 'update']); // File upload support
    Route::delete('/speakers/{id}/portfolio/{index}', [SpeakerController::class, 'deletePortfolio']);
    Route::delete('/speakers/{id}', [SpeakerController::class, 'destroy']);

    // Speakers trash operations
    Route::get('/speakers/trash', [SpeakerController::class, 'trash']);
    Route::post('/speakers/{id}/restore', [SpeakerController::class, 'restore']);
    Route::delete('/speakers/{id}/force-delete', [SpeakerController::class, 'forceDelete']);
});

// Hotels
use App\Http\Controllers\HotelController;
use App\Http\Controllers\HotelCategoryController;

// Hotels - Public read
Route::get('/hotels', [HotelController::class, 'index']);
Route::get('/hotels/{id}', [HotelController::class, 'show'])->where('id', '[0-9]+');
Route::get('/hotel-categories', [HotelCategoryController::class, 'index']);
Route::get('/hotel-categories/{id}', [HotelCategoryController::class, 'show']);

// Hotels - Protected write
Route::middleware('auth:sanctum')->group(function () {
    Route::post('/hotels', [HotelController::class, 'store']);
    Route::put('/hotels/{id}', [HotelController::class, 'update']);
    Route::post('/hotels/{id}', [HotelController::class, 'update']); // File upload support
    Route::delete('/hotels/{id}/photos/{index}', [HotelController::class, 'deletePhoto']);
    Route::delete('/hotels/{id}', [HotelController::class, 'destroy']);

    Route::get('/hotels/trash', [HotelController::class, 'trash']);
    Route::post('/hotels/{id}/restore', [HotelController::class, 'restore']);
    Route::delete('/hotels/{id}/force-delete', [HotelController::class, 'forceDelete']);

    Route::post('/hotel-categories', [HotelCategoryController::class, 'store']);
    Route::put('/hotel-categories/{id}', [HotelCategoryController::class, 'update']);
    Route::delete('/hotel-categories/{id}', [HotelCategoryController::class, 'destroy']);
});

//creative
use App\Http\Controllers\CreativeController;

// Public Creative Routes (Read-only, no auth required)
Route::prefix('creative')->group(function () {
    Route::get('/categories', [CreativeController::class, 'categories']);
    Route::get('/assets/slug/{slug}', [CreativeController::class, 'assets']);
    Route::get('/formats', [CreativeController::class, 'getFormats']);
    Route::get('/platforms', [CreativeController::class, 'getPlatforms']);
});

// Protected Creative Routes (Write operations, auth required for logging)
Route::middleware('auth:sanctum')->prefix('creative')->group(function () {
    Route::post('/categories', [CreativeController::class, 'addCategory']);
    Route::put('/categories/{id}', [CreativeController::class, 'updateCategory']);
    Route::delete('/categories/{id}', [CreativeController::class, 'deleteCategory']);

    Route::post('/assets', [CreativeController::class, 'storeAsset']);
    Route::post('/designs', [CreativeController::class, 'storeDesign']);
    Route::get('/assets/{id}', [CreativeController::class, 'show']); // Add show route
    Route::put('/assets/{id}', [CreativeController::class, 'updateAsset']); // Changed to PUT to match frontend spoofing
    Route::delete('/assets/{id}', [CreativeController::class, 'deleteAsset']);

    Route::post('/formats', [CreativeController::class, 'addFormat']);
    Route::put('/formats/{id}', [CreativeController::class, 'updateFormat']);
    Route::delete('/formats/{id}', [CreativeController::class, 'deleteFormat']);
    Route::post('/platforms', [CreativeController::class, 'addPlatform']);
    Route::put('/platforms/{id}', [CreativeController::class, 'updatePlatform']);
    Route::delete('/platforms/{id}', [CreativeController::class, 'deletePlatform']);

    // Trash Management (Creative)
    Route::get('/trash/assets', [CreativeController::class, 'getTrashedAssets']);
    Route::get('/trash/categories', [CreativeController::class, 'getTrashedCategories']);
    Route::post('/trash/assets/{id}/restore', [CreativeController::class, 'restoreAsset']);
    Route::post('/trash/categories/{id}/restore', [CreativeController::class, 'restoreCategory']);
    Route::delete('/trash/assets/{id}', [CreativeController::class, 'forceDeleteAsset']);
    Route::delete('/trash/categories/{id}', [CreativeController::class, 'forceDeleteCategory']);
});

// Uploads
use App\Http\Controllers\Api\UploadController;

Route::middleware('auth:sanctum')->post('/upload', [UploadController::class, 'store']);

// Collections & Documents (protected routes)
use App\Http\Controllers\CollectionController;
use App\Http\Controllers\DocumentController;
use App\Http\Controllers\DocumentCommentController;
use App\Http\Controllers\TrashController;


Route::middleware('auth:sanctum')->group(function () {
    Route::get('/dashboard/activities', [\App\Http\Controllers\PostController::class, 'getRecentActivity']);
    // Archive System Routes
    Route::prefix('archive')->group(function () {
        Route::get('/stats', [ArchiveController::class, 'stats']);
        Route::get('/categories', [ArchiveController::class, 'categories']);
        Route::post('/categories', [ArchiveController::class, 'storeCategory']);
        Route::post('/documents/{id}/restore', [ArchiveController::class, 'restoreDocument']);
        Route::post('/collections/{id}/restore', [ArchiveController::class, 'restoreCollection']);
    });

    Route::prefix('collections')->group(function () {
        Route::get('/', [CollectionController::class, 'index']);
        Route::post('/', [CollectionController::class, 'store']);
        Route::get('/{id}', [CollectionController::class, 'show']);
        Route::put('/{id}', [CollectionController::class, 'update']);
        Route::delete('/{id}', [CollectionController::class, 'destroy']);
        Route::post('/{id}/share', [CollectionController::class, 'share']);
        Route::get('/{id}/documents', [DocumentController::class, 'getDocuments']);

        // Share Link
        Route::get('/{id}/share-link', [CollectionController::class, 'getShareLink']);
        Route::delete('/{id}/share-link', [CollectionController::class, 'revokeShareLink']);
        Route::post('/{id}/pin', [CollectionController::class, 'pin']);

        // Members
        Route::get('/{id}/members', [App\Http\Controllers\CollectionMemberController::class, 'index']);
        Route::post('/{id}/members', [App\Http\Controllers\CollectionMemberController::class, 'store']);
        Route::put('/{id}/members/{userId}', [App\Http\Controllers\CollectionMemberController::class, 'update']);
        Route::delete('/{id}/members/{userId}', [App\Http\Controllers\CollectionMemberController::class, 'destroy']);


        // Actions
        Route::post('/{id}/star', [FavoriteController::class, 'toggleStar'])->defaults('type', 'collection');
        Route::post('/{id}/subscribe', [FavoriteController::class, 'toggleSubscribe'])->defaults('type', 'collection');
        Route::post('/{id}/publish-all', [CollectionController::class, 'publishAll']);
        Route::put('/{id}/permission', [CollectionController::class, 'updatePermission']);
        Route::get('/{id}/departments', [App\Http\Controllers\CollectionDepartmentController::class, 'index']);
        Route::post('/{id}/departments', [App\Http\Controllers\CollectionDepartmentController::class, 'store']);
        Route::delete('/{id}/departments/{departmentId}', [App\Http\Controllers\CollectionDepartmentController::class, 'destroy']);

        // Creative Categories for Collection
        Route::get('/{id}/creative', [CollectionController::class, 'getCreativeCategories']);
        Route::post('/{id}/creative/categories', [CollectionController::class, 'addCreativeCategory']);
    });

    Route::prefix('documents')->group(function () {
        Route::get('/', [DocumentController::class, 'index']);
        Route::post('/', [DocumentController::class, 'store']);
        Route::get('/{id}', [DocumentController::class, 'show']);
        Route::put('/{id}', [DocumentController::class, 'update']);
        Route::delete('/{id}', [DocumentController::class, 'destroy']);
        Route::get('/{id}/activities', [DocumentController::class, 'getActivities']);
        Route::post('/{id}/heartbeat', [DocumentController::class, 'heartbeat']);

        // Comments
        Route::get('/{id}/comments', [DocumentCommentController::class, 'index']);
        Route::post('/{id}/comments', [DocumentCommentController::class, 'store']);
        Route::put('/comments/{commentId}', [DocumentCommentController::class, 'update']);
        Route::delete('/comments/{commentId}', [DocumentCommentController::class, 'destroy']);
        Route::post('/comments/{commentId}/like', [DocumentCommentController::class, 'toggleLike']);

        // Members (Document-level permissions)
        Route::get('/{id}/members', [App\Http\Controllers\DocumentMemberController::class, 'index']);
        Route::post('/{id}/members', [App\Http\Controllers\DocumentMemberController::class, 'store']);
        Route::put('/{id}/members/{userId}', [App\Http\Controllers\DocumentMemberController::class, 'update']);
        Route::delete('/{id}/members/{userId}', [App\Http\Controllers\DocumentMemberController::class, 'destroy']);


        // Actions
        Route::post('/{id}/star', [FavoriteController::class, 'toggleStar'])->defaults('type', 'document');
        Route::post('/{id}/subscribe', [FavoriteController::class, 'toggleSubscribe'])->defaults('type', 'document');
        Route::post('/{id}/pin', [DocumentController::class, 'pin']);

        // Group (Department) Permissions
        Route::get('/{id}/departments', [App\Http\Controllers\DocumentDepartmentController::class, 'index']);
        Route::post('/{id}/departments', [App\Http\Controllers\DocumentDepartmentController::class, 'store']);
        Route::delete('/{id}/departments/{departmentId}', [App\Http\Controllers\DocumentDepartmentController::class, 'destroy']);
        Route::put('/{id}/permission', [DocumentController::class, 'updatePermission']);
    });
});

Route::get('/collections/shared/{token}', [CollectionController::class, 'getShared']);

Route::middleware('auth:sanctum')->group(function () {
    Route::get('/trash', [TrashController::class, 'index']);


    Route::post('/trash/{type}/{id}/restore', [TrashController::class, 'restore'])->where('type', 'documents?|collections?|speaker_category');
    Route::delete('/trash/{type}/{id}', [TrashController::class, 'forceDelete'])->where('type', 'documents?|collections?|speaker_category');



    // Tags
    Route::get('/tags', [App\Http\Controllers\TagController::class, 'index']);
    Route::post('/tags', [App\Http\Controllers\TagController::class, 'store']);
    Route::put('/tags/{id}', [App\Http\Controllers\TagController::class, 'update']);
    Route::delete('/tags/{id}', [App\Http\Controllers\TagController::class, 'destroy']);

    // Publishing
    Route::post('/documents/{id}/publish', [App\Http\Controllers\PublicController::class, 'publish']);
    Route::post('/documents/{id}/unpublish', [App\Http\Controllers\PublicController::class, 'unpublish']);

    // Archive
    Route::prefix('archive')->group(function () {
        Route::get('/categories', [App\Http\Controllers\ArchiveController::class, 'categories']);
        Route::post('/categories', [App\Http\Controllers\ArchiveController::class, 'createCategory']);
        Route::delete('/categories/{id}', [App\Http\Controllers\ArchiveController::class, 'deleteCategory']);
        Route::get('/documents', [App\Http\Controllers\ArchiveController::class, 'documents']);
        Route::post('/documents/{id}', [App\Http\Controllers\ArchiveController::class, 'archiveDocument']);
        Route::post('/documents/{id}/restore', [App\Http\Controllers\ArchiveController::class, 'restoreDocument']);
        Route::post('/collections/{id}/restore', [App\Http\Controllers\ArchiveController::class, 'restoreCollection']);
        Route::delete('/documents/{id}', [App\Http\Controllers\ArchiveController::class, 'deleteDocument']);
        Route::delete('/collections/{id}', [App\Http\Controllers\ArchiveController::class, 'deleteCollection']);
    });

    // Notifications
    Route::prefix('notifications')->group(function () {
        Route::get('/', [App\Http\Controllers\NotificationController::class, 'index']);
        Route::get('/unread-count', [App\Http\Controllers\NotificationController::class, 'unreadCount']);
        Route::put('/{id}/read', [App\Http\Controllers\NotificationController::class, 'markAsRead']);
        Route::put('/read-all', [App\Http\Controllers\NotificationController::class, 'markAllAsRead']);
        Route::delete('/{id}', [App\Http\Controllers\NotificationController::class, 'destroy']);
        Route::post('/test-push', [App\Http\Controllers\NotificationController::class, 'sendTestPush']);
    });

    // Push Notifications Subscription
    Route::prefix('push')->group(function () {
        Route::get('/vapid-public-key', [App\Http\Controllers\PushSubscriptionController::class, 'vapidPublicKey']);
        Route::post('/subscribe', [App\Http\Controllers\PushSubscriptionController::class, 'store']);
        Route::post('/unsubscribe', [App\Http\Controllers\PushSubscriptionController::class, 'destroy']);
    });
    // Admin User Management
    Route::prefix('admin')->group(function () {
        Route::get('/users', [\App\Http\Controllers\AdminController::class, 'getUsers']);
        Route::post('/users', [\App\Http\Controllers\AdminController::class, 'storeUser']);
        Route::get('/users/{id}', [\App\Http\Controllers\AdminController::class, 'getUser']);
        Route::put('/users/{id}', [\App\Http\Controllers\AdminController::class, 'updateUser']);
        Route::delete('/users/{id}', [\App\Http\Controllers\AdminController::class, 'deleteUser']);
    });

    // Share link routes (inside auth middleware so we can track who generates)
    Route::get('/collections/{id}/share-link', [CollectionController::class, 'getShareLink']);
    Route::delete('/collections/{id}/share-link', [CollectionController::class, 'revokeShareLink']);

    // ── Tags (Cross-Content Tagging) ──
    Route::get('/tags', [\App\Http\Controllers\TagController::class, 'index']);
    Route::get('/tags/for', [\App\Http\Controllers\TagController::class, 'forItem']);
    Route::post('/tags', [\App\Http\Controllers\TagController::class, 'store']);
    Route::put('/tags/{id}', [\App\Http\Controllers\TagController::class, 'update']);
    Route::delete('/tags/{id}', [\App\Http\Controllers\TagController::class, 'destroy']);
    Route::post('/tags/{id}/attach', [\App\Http\Controllers\TagController::class, 'attach']);
    Route::delete('/tags/{id}/detach', [\App\Http\Controllers\TagController::class, 'detach']);
    Route::get('/tags/{id}/related', [\App\Http\Controllers\TagController::class, 'related']);

    // ── AI Chat ──
    Route::prefix('ai')->group(function () {
        Route::post('/chat', [\App\Http\Controllers\AIChatController::class, 'chat']);
        Route::get('/chat/history', [\App\Http\Controllers\AIChatController::class, 'history']);
        Route::get('/chat/history/{id}', [\App\Http\Controllers\AIChatController::class, 'show']);
        Route::delete('/chat/history/{id}', [\App\Http\Controllers\AIChatController::class, 'destroy']);
    });
});

// Public Routes (No Auth)
Route::get('/p/{token}', [App\Http\Controllers\PublicController::class, 'show']);
Route::get('/public/collection/{token}', [CollectionController::class, 'showPublic']);


Route::get('/public/document/{id}', [DocumentController::class, 'showPublic']);
