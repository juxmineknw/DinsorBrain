<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Models\Document;
use App\Models\Collection;
use App\Models\Team;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;

class AdminController extends Controller
{
    /**
     * Check if user is admin
     */
    /**
     * Check if user is admin
     */
    private function checkAdmin()
    {
        /** @var \App\Models\User|null $user */
        $user = auth()->user();

        if (!$user || !$user->isAdmin()) {
            abort(403, 'Admin access required');
        }
    }

    /**
     * Get system statistics
     */
    public function getStats()
    {
        $this->checkAdmin();

        // Calculate storage usage (sum of CreativeAsset file sizes)
        $storageUsed = \App\Models\CreativeAsset::sum('file_size') ?: 0;
        $storageLimit = 10 * 1024 * 1024 * 1024; // 10GB Limit placeholder

        // Calculate peak time (busiest hour in the last 30 days)
        $driver = \Illuminate\Support\Facades\DB::getDriverName();
        $hourFunc = $driver === 'sqlite' ? 'strftime("%H", created_at)' : 'HOUR(created_at)';

        $peakHourData = \App\Models\ActivityLog::where('created_at', '>=', now()->subDays(30))
            ->selectRaw("$hourFunc as hour, count(*) as count")
            ->groupBy('hour')
            ->orderBy('count', 'desc')
            ->first();

        $peakTime = $peakHourData ? [
            'hour' => $peakHourData->hour,
            'count' => $peakHourData->count,
            'label' => sprintf('%02d:00 - %02d:00', $peakHourData->hour, ($peakHourData->hour + 1) % 24)
        ] : null;

        return response()->json([
            'users' => [
                'total' => User::count(),
                'admins' => User::where('status', 'admin')->count(),
                'leads' => User::where('status', 'lead')->count(),
                'members' => User::where('status', 'member')->count(),
                'recent' => User::where('created_at', '>=', now()->subDays(7))->count(),
            ],
            'documents' => [
                'total' => Document::count(),
                'published' => Document::where('is_published', true)->count(),
                'archived' => Document::onlyTrashed()->count(),
                'recent' => Document::where('created_at', '>=', now()->subDays(7))->count(),
            ],
            'storage' => [
                'used_bytes' => (int) $storageUsed,
                'limit_bytes' => (int) $storageLimit,
                'percentage' => round(($storageUsed / $storageLimit) * 100, 2),
                'formatted' => round($storageUsed / (1024 * 1024 * 1024), 2) . ' GB'
            ],
            'peak_time' => $peakTime,
            'collections' => [
                'total' => Collection::whereNull('deleted_at')->count(),
                'public' => Collection::whereNull('deleted_at')->where('is_public', true)->count(),
                'recent' => Collection::whereNull('deleted_at')->where('created_at', '>=', now()->subDays(7))->count(),
            ],
            'teams' => [
                'total' => Team::count(),
                'members' => User::whereNotNull('team_id')->count(),
                'recent' => Team::where('created_at', '>=', now()->subDays(7))->count(),
            ],
            'analytics' => [
                'top_searches' => \App\Models\SearchLog::select('query', \DB::raw('count(*) as count'))
                    ->where('query', '!=', '')
                    ->groupBy('query')
                    ->orderBy('count', 'desc')
                    ->limit(5)
                    ->get(),
                'zero_results' => \App\Models\SearchLog::select('query', \DB::raw('count(*) as count'))
                    ->where('results_count', 0)
                    ->where('query', '!=', '')
                    ->groupBy('query')
                    ->orderBy('count', 'desc')
                    ->limit(5)
                    ->get(),
                'popular_docs' => Document::withCount('views')
                    ->orderBy('views_count', 'desc')
                    ->limit(5)
                    ->get(['id', 'title', 'icon', 'icon_type', 'color']),
                'popular_collections' => Collection::withCount('views')
                    ->orderBy('views_count', 'desc')
                    ->limit(5)
                    ->get(['id', 'name', 'icon', 'icon_type', 'color']),
                'orphan_documents' => Document::whereNull('collection_id')->count(),

                // New Advanced Analytics
                'user_engagement' => [
                    'dau' => \App\Models\ActivityLog::where('created_at', '>=', now()->subDay())
                        ->distinct('user_id')
                        ->count('user_id'),
                    'wau' => \App\Models\ActivityLog::where('created_at', '>=', now()->subWeek())
                        ->distinct('user_id')
                        ->count('user_id'),
                ],
                'profile_completion' => $this->getSpeakerCompletionStats(),
                'department_usage' => \App\Models\ActivityLog::join('users', 'activity_logs.user_id', '=', 'users.id')
                    ->join('departments', 'users.department_id', '=', 'departments.id')
                    ->select('departments.name', \DB::raw('count(activity_logs.id) as activity_count'))
                    ->groupBy('departments.id', 'departments.name')
                    ->orderBy('activity_count', 'desc')
                    ->get(),
                'top_contributors' => \App\Models\ActivityLog::with('user:id,name,avatar')
                    ->select('user_id', \DB::raw('count(*) as count'))
                    ->where('created_at', '>=', now()->subDays(7))
                    ->whereNotNull('user_id')
                    ->groupBy('user_id')
                    ->orderBy('count', 'desc')
                    ->limit(5)
                    ->get()
                    ->map(function ($log) {
                        return [
                            'user' => $log->user,
                            'count' => $log->count
                        ];
                    }),
                'system_health' => [
                    'status' => 'healthy',
                    'message' => 'All systems go! ' . (User::where('created_at', '>=', now()->subDays(7))->count()) . ' new users this week.'
                ]
            ],
            'latest_activities' => \App\Models\ActivityLog::with(['user:id,name,avatar', 'loggable'])
                ->orderBy('created_at', 'desc')
                ->limit(5)
                ->get()
                ->map(function ($log) {
                    $actor = $log->user;

                    // Fallback for login activities where user might be in loggable relation
                    if (!$actor && $log->action === 'login' && $log->loggable instanceof \App\Models\User) {
                        $actor = $log->loggable;
                    }

                    return [
                        'id' => $log->id,
                        'user' => $actor ? [
                            'id' => $actor->id,
                            'name' => $actor->name,
                            'avatar' => $actor->avatar,
                        ] : null,
                        'action' => $log->action,
                        'subject' => $log->subject_name,
                        'type' => $log->entity_type_label, // Uses accessor
                        'metadata' => $log->metadata,
                        'created_at' => $log->created_at,
                    ];
                }),
        ]);
    }

    /**
     * Get all users
     */
    private function getSpeakerCompletionStats()
    {
        $speakers = \App\Models\Speaker::withCount('educations')->get();
        if ($speakers->isEmpty())
            return ['average_score' => 0, 'breakdown' => []];

        $totalScore = 0;
        $counts = [
            'bio' => 0,
            'avatar' => 0,
            'portfolio' => 0,
            'education' => 0,
            'work_experience' => 0,
        ];

        foreach ($speakers as $speaker) {
            $score = 0;
            if (!empty($speaker->bio)) {
                $score += 15;
                $counts['bio']++;
            }
            if (!empty($speaker->avatar)) {
                $score += 15;
                $counts['avatar']++;
            }
            if (!empty($speaker->portfolio) && count((array) $speaker->portfolio) > 0) {
                $score += 25;
                $counts['portfolio']++;
            }
            // Check both JSON field and relationship
            if ((!empty($speaker->education) && count((array) $speaker->education) > 0) || $speaker->educations_count > 0) {
                $score += 20;
                $counts['education']++;
            }
            if (!empty($speaker->work_experience) && count((array) $speaker->work_experience) > 0) {
                $score += 25;
                $counts['work_experience']++;
            }
            $totalScore += $score;
        }

        $speakerCount = $speakers->count();
        return [
            'average_score' => round($totalScore / $speakerCount, 2),
            'speaker_count' => $speakerCount,
            'breakdown' => [
                'bio_percent' => round(($counts['bio'] / $speakerCount) * 100, 2),
                'avatar_percent' => round(($counts['avatar'] / $speakerCount) * 100, 2),
                'portfolio_percent' => round(($counts['portfolio'] / $speakerCount) * 100, 2),
                'education_percent' => round(($counts['education'] / $speakerCount) * 100, 2),
                'work_experience_percent' => round(($counts['work_experience'] / $speakerCount) * 100, 2),
            ]
        ];
    }

    public function getUsers(Request $request)
    {
        $this->checkAdmin();

        $query = User::query();

        // Search
        if ($request->has('search') && $request->search) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%")
                    ->orWhere('first_name', 'like', "%{$search}%")
                    ->orWhere('last_name', 'like', "%{$search}%");
            });
        }

        // Filter by status
        if ($request->has('status') && $request->status) {
            $query->where('status', $request->status);
        }

        // Filter by role
        if ($request->has('role') && $request->role) {
            $query->where('role', $request->role);
        }

        if ($request->has('range') && $request->range === 'week') {
            $query->where('created_at', '>=', now()->subDays(7));
        }

        // Filter by department
        if ($request->has('department_id') && $request->department_id) {
            $query->where('department_id', $request->department_id);
        }

        // Sorting
        $sortBy = $request->get('sort_by', 'created_at');
        $sortOrder = $request->get('sort_order', 'desc');

        // Allowed sort fields
        $allowedSorts = ['name', 'created_at', 'email', 'status', 'role'];
        if (!in_array($sortBy, $allowedSorts)) {
            $sortBy = 'created_at';
        }

        $users = $query->with('department:id,name')
            ->orderBy($sortBy, $sortOrder)
            ->select(['id', 'name', 'first_name', 'last_name', 'email', 'status', 'role', 'phone', 'avatar', 'department_id', 'created_at'])
            ->paginate($request->get('per_page', 50));

        // Get all unique roles for filter dropdown
        $availableRoles = User::whereNotNull('role')
            ->where('role', '!=', '')
            ->distinct()
            ->pluck('role')
            ->sort()
            ->values();

        // Add available_roles to response
        $response = $users->toArray();
        $response['available_roles'] = $availableRoles;

        return response()->json($response);
    }

    /**
     * Get single user
     */
    public function getUser($id)
    {
        $this->checkAdmin();
        $user = User::findOrFail($id);
        return response()->json($user);
    }

    /**
     * Create a new user
     */
    public function storeUser(Request $request)
    {
        $this->checkAdmin();

        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'first_name' => 'nullable|string|max:255',
            'last_name' => 'nullable|string|max:255',
            'email' => 'required|email|unique:users,email',
            'password' => 'required|string|min:6',
            'status' => 'required|in:member,lead,admin',
            'role' => 'required|string|max:255',
            'phone' => 'required|string|regex:/^[0-9]{10}$/',
            'department_id' => 'required|exists:departments,id',
        ]);

        $user = User::create([
            'name' => $validated['name'],
            'first_name' => $validated['first_name'] ?? null,
            'last_name' => $validated['last_name'] ?? null,
            'email' => $validated['email'],
            'password' => Hash::make($validated['password']),
            'status' => $validated['status'] ?? 'member',
            'role' => $validated['role'] ?? null,
            'phone' => $validated['phone'] ?? null,
            'department_id' => $validated['department_id'] ?: null,
            'email_verified_at' => now(),
        ]);

        return response()->json($user, 201);
    }

    /**
     * Update user
     */
    public function updateUser(Request $request, $id)
    {
        $this->checkAdmin();

        $user = User::findOrFail($id);

        $validated = $request->validate([
            'name' => 'sometimes|string|max:255',
            'first_name' => 'nullable|string|max:255',
            'last_name' => 'nullable|string|max:255',
            'email' => 'sometimes|email|unique:users,email,' . $id,
            'password' => 'nullable|string|min:6',
            'status' => 'required|in:member,lead,admin',
            'role' => 'required|string|max:255',
            'phone' => 'required|string|regex:/^[0-9]{10}$/',
            'department_id' => 'required|exists:departments,id',
        ]);

        // Update basic fields
        if (isset($validated['name']))
            $user->name = $validated['name'];
        if (isset($validated['first_name']))
            $user->first_name = $validated['first_name'];
        if (isset($validated['last_name']))
            $user->last_name = $validated['last_name'];
        if (isset($validated['email']))
            $user->email = $validated['email'];
        if (isset($validated['status']))
            $user->status = $validated['status'];
        if (isset($validated['role']))
            $user->role = $validated['role'];
        if (isset($validated['phone']))
            $user->phone = $validated['phone'];

        // Update department
        if (array_key_exists('department_id', $validated)) {
            $user->department_id = $validated['department_id'] ?: null;
        }

        // Update password only if provided and not empty
        if (!empty($validated['password'])) {
            $user->password = Hash::make($validated['password']);
        }

        $user->save();

        return response()->json($user);
    }

    /**
     * Delete user
     */
    public function deleteUser($id)
    {
        $this->checkAdmin();

        $user = User::findOrFail($id);

        // Prevent self-deletion
        if ($user->id === auth()->id()) {
            return response()->json(['message' => 'Cannot delete yourself'], 400);
        }

        $user->delete();

        return response()->json(['message' => 'User deleted successfully']);
    }

    /**
     * Get all content (documents + collections)
     */
    public function getAllContent(Request $request)
    {
        $this->checkAdmin();

        $type = $request->get('type', 'all');

        $search = $request->get('search', '');
        $userId = $request->get('user_id');
        $range = $request->get('range');

        $result = [
            'documents' => [],
            'collections' => []
        ];

        if ($type === 'all' || $type === 'documents') {
            $docsQuery = Document::with(['createdBy:id,name', 'collection:id,name'])
                ->where('is_archived', false)
                ->whereNull('deleted_at') // Explicit check
                ->where(function ($q) {
                    // Include if no parent collection OR parent collection exists and is not deleted
                    $q->whereNull('collection_id')
                        ->orWhereHas('collection');
                })
                ->select(['id', 'title', 'collection_id', 'created_by', 'is_published', 'created_at', 'updated_at']);

            if ($search) {
                $docsQuery->where(function ($q) use ($search) {
                    $q->where('title', 'like', "%{$search}%")
                        ->orWhereHas('createdBy', function ($cq) use ($search) {
                            $cq->where('name', 'like', "%{$search}%");
                        });
                });
            }
            if ($userId) {
                $docsQuery->where('created_by', $userId);
            }
            if ($request->has('creator_role') && $request->creator_role) {
                $docsQuery->whereHas('createdBy', function ($q) use ($request) {
                    $q->where('role', $request->creator_role);
                });
            }
            if ($request->has('creator_department_id') && $request->creator_department_id) {
                $docsQuery->whereHas('createdBy', function ($q) use ($request) {
                    $q->where('department_id', $request->creator_department_id);
                });
            }
            // Removed separate search_user block as it's now merged into main search
            if ($range) {
                if ($range === 'today') {
                    $docsQuery->where('created_at', '>=', now()->startOfDay());
                } elseif ($range === 'week') {
                    $docsQuery->where('created_at', '>=', now()->subDays(7));
                } elseif ($range === 'month') {
                    $docsQuery->where('created_at', '>=', now()->subDays(30));
                }
            }

            $result['documents'] = $docsQuery->orderBy('updated_at', 'desc')->limit(50)->get();
        }

        if ($type === 'all' || $type === 'collections') {
            $collectionsQuery = Collection::with(['createdBy:id,name'])
                ->where('is_archived', false)  // Filter out archived/trashed
                ->whereNull('deleted_at') // Explicit check
                ->where(function ($q) {
                    // Include if no parent collection OR parent collection exists and is not deleted
                    $q->whereNull('parent_id')
                        ->orWhereHas('parent');
                });

            if ($search) {
                $collectionsQuery->where(function ($q) use ($search) {
                    $q->where('name', 'like', "%{$search}%")
                        ->orWhereHas('createdBy', function ($cq) use ($search) {
                            $cq->where('name', 'like', "%{$search}%");
                        });
                });
            }
            if ($userId) {
                $collectionsQuery->where('created_by', $userId);
            }
            if ($request->has('creator_role') && $request->creator_role) {
                $collectionsQuery->whereHas('createdBy', function ($q) use ($request) {
                    $q->where('role', $request->creator_role);
                });
            }
            if ($request->has('creator_department_id') && $request->creator_department_id) {
                $collectionsQuery->whereHas('createdBy', function ($q) use ($request) {
                    $q->where('department_id', $request->creator_department_id);
                });
            }
            // Removed separate search_user block
            if ($range) {
                if ($range === 'today') {
                    $collectionsQuery->where('created_at', '>=', now()->startOfDay());
                } elseif ($range === 'week') {
                    $collectionsQuery->where('created_at', '>=', now()->subDays(7));
                } elseif ($range === 'month') {
                    $collectionsQuery->where('created_at', '>=', now()->subDays(30));
                }
            }

            $result['collections'] = $collectionsQuery->orderBy('updated_at', 'desc')->limit(50)->get();
        }

        return response()->json($result);
    }

    /**
     * Get activity logs (system-wide) — Enhanced with detailed user info
     */
    public function getActivityLogs(Request $request)
    {
        $this->checkAdmin();

        $query = \App\Models\ActivityLog::with([
            'user:id,name,avatar,email,status,role,department_id',
            'user.department:id,name'
        ])
            ->orderBy('created_at', 'desc');

        if ($request->has('user_id')) {
            $query->where('user_id', $request->user_id);
        }

        // Filter by user name (search)
        if ($request->has('search_user') && $request->search_user) {
            $query->whereHas('user', function ($q) use ($request) {
                $q->where('name', 'like', "%{$request->search_user}%")
                    ->orWhere('email', 'like', "%{$request->search_user}%");
            });
        }

        // Filter by entity type
        if ($request->has('type') && $request->type && $request->type !== 'all') {
            if (in_array($request->type, ['login', 'password_reset', 'password_updated'])) {
                $query->where('action', $request->type);
            } else {
                $typeMap = [
                    'document' => 'App\Models\Document',
                    'collection' => 'App\Models\Collection',
                    'user' => 'App\Models\User',
                    'creative_asset' => 'App\Models\CreativeAsset',
                ];
                if (isset($typeMap[$request->type])) {
                    $query->where('loggable_type', $typeMap[$request->type]);
                }
            }
        }

        // Filter by user role (when type is user)
        if ($request->has('role') && $request->role && $request->type === 'user') {
            $query->whereHasMorph('loggable', [\App\Models\User::class], function ($q) use ($request) {
                $q->where('status', $request->role);
            });
        }

        // Filter by action
        if ($request->has('action') && $request->action) {
            $query->where('action', $request->action);
        }

        // Filter by ACTOR role (status)
        if ($request->has('actor_role') && $request->actor_role) {
            $query->where(function ($q) use ($request) {
                $q->whereHas('user', function ($uq) use ($request) {
                    $uq->where('status', $request->actor_role);
                })
                    ->orWhere(function ($oq) use ($request) {
                        $oq->where('action', 'login')
                            ->where('loggable_type', 'App\Models\User')
                            ->whereHasMorph('loggable', [\App\Models\User::class], function ($sq) use ($request) {
                                $sq->where('status', $request->actor_role);
                            });
                    });
            });
        }

        // Filter by ACTOR department
        if ($request->has('actor_department_id') && $request->actor_department_id) {
            $query->where(function ($q) use ($request) {
                $q->whereHas('user', function ($uq) use ($request) {
                    $uq->where('department_id', $request->actor_department_id);
                })
                    ->orWhere(function ($oq) use ($request) {
                        $oq->where('action', 'login')
                            ->where('loggable_type', 'App\Models\User')
                            ->whereHasMorph('loggable', [\App\Models\User::class], function ($sq) use ($request) {
                                $sq->where('department_id', $request->actor_department_id);
                            });
                    });
            });
        }

        // Filter by date range
        if ($request->has('range') && $request->range) {
            $range = $request->range;
            if ($range === 'today') {
                $query->where('created_at', '>=', now()->startOfDay());
            } elseif ($range === 'week') {
                $query->where('created_at', '>=', now()->subDays(7));
            } elseif ($range === 'month') {
                $query->where('created_at', '>=', now()->subDays(30));
            }
        }

        $activities = $query->limit(200)
            ->get()
            ->map(function ($activity) {
                return [
                    'id' => $activity->id,
                    'action' => $activity->action,
                    'user' => $activity->user ? [
                        'id' => $activity->user->id,
                        'name' => $activity->user->name,
                        'avatar' => $activity->user->avatar,
                        'email' => $activity->user->email,
                        'status' => $activity->user->status,
                        'role' => $activity->user->role,
                        'department' => $activity->user->department?->name,
                    ] : null,
                    'entity_type' => $activity->entity_type,
                    'entity_type_label' => $activity->entity_type_label,
                    'subject_name' => $activity->subject_name,
                    'loggable_id' => $activity->loggable_id,
                    'changes' => $activity->changes,
                    'metadata' => $activity->metadata,
                    'created_at' => $activity->created_at,
                ];
            });

        return response()->json($activities);
    }

    /**
     * Get popular content (most recently updated documents)
     */
    public function getPopularContent()
    {
        $this->checkAdmin();

        $documents = Document::with(['createdBy:id,name,avatar', 'collection:id,name'])
            ->select(['id', 'title', 'collection_id', 'created_by', 'is_published', 'updated_at'])
            ->orderBy('updated_at', 'desc')
            ->limit(5)
            ->get()
            ->map(function ($doc) {
                return [
                    'id' => $doc->id,
                    'title' => $doc->title ?? 'Untitled',
                    'is_published' => $doc->is_published,
                    'collection' => $doc->collection?->name ?? 'No Collection',
                    'updated_at' => $doc->updated_at,
                    'author' => [
                        'name' => $doc->createdBy?->name ?? 'Unknown',
                        'avatar' => $doc->createdBy?->avatar,
                    ],
                ];
            });

        return response()->json($documents);
    }

    /**
     * Get all departments
     */
    public function getDepartments()
    {
        $this->checkAdmin();
        return response()->json(\App\Models\Department::select('id', 'name')->get());
    }

    /**
     * Test Update method
     */
    public function testUpdate(Request $request, $id)
    {
        // Simple debug response
        return response()->json([
            'status' => 'success',
            'message' => 'Controller Method OK',
            'id' => $id,
            'received_input' => $request->all()
        ]);
    }
}
