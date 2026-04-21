<?php

namespace App\Http\Controllers;

use Illuminate\Support\Str;

use Illuminate\Http\Request;
use App\Models\Document;
use App\Models\Collection;
use App\Models\User;
use App\Models\Speaker;
use App\Models\CreativeAsset;
use Illuminate\Support\Facades\Auth;

class SearchController extends Controller
{
    public function search(Request $request)
    {
        $query = $request->input('q');
        $type = $request->input('type', 'all'); // all, documents, collections, people
        $creatorId = $request->input('creator_id');

        $user = Auth::user();
        $results = [];

        \Log::info("Search called", [
            'q' => $query,
            'type' => $type,
            'creator_id' => $creatorId
        ]);

        $qLower = $query ? strtolower($query) : null;

        // Special handling for People Search (Grouped)
        if ($type === 'people') {
            \Log::info("Grouped People Search triggered for query: " . ($query ?? 'EMPTY'));
            $people = User::query()
                ->when($qLower, function ($q) use ($qLower) {
                    $q->whereRaw('LOWER(name) LIKE ?', ["%{$qLower}%"]);
                })
                ->limit(10)
                ->get();

            foreach ($people as $person) {
                // Fetch his documents
                $personDocs = Document::query()
                    ->where('created_by', $person->id)
                    ->when(!$user->isAdmin(), function ($q) use ($user) {
                        $q->where(function ($sub) use ($user) {
                            $sub->where('created_by', $user->id) // Allow seeing own documents
                                ->orWhere('is_published', true)
                                ->orWhereIn('global_permission', ['view', 'comment', 'edit'])
                                ->orWhereHas('members', function ($m) use ($user) {
                                    $m->where('user_id', $user->id);
                                });
                        });
                    })
                    ->orderBy('updated_at', 'desc')
                    ->limit(5)
                    ->get();

                $docsData = $personDocs->map(function ($doc) {
                    return [
                        'id' => $doc->id,
                        'title' => $doc->title ?? 'Untitled',
                        'type' => 'document',
                        'updated_at' => $doc->updated_at,
                        'icon' => $doc->icon,
                        'icon_type' => $doc->icon_type,
                        'color' => $doc->color,
                        'is_archived' => (bool) $doc->is_archived,
                        'route' => "/doc/{$doc->id}"
                    ];
                });

                // Fetch his collections
                $personCols = Collection::query()
                    ->where('created_by', $person->id)
                    ->when(!$user->isAdmin(), function ($q) use ($user) {
                        $q->where(function ($sub) use ($user) {
                            $sub->where('created_by', $user->id) // Allow seeing own collections
                                ->orWhere('is_public', true)
                                ->orWhereIn('global_permission', ['view', 'comment', 'edit'])
                                ->orWhereHas('members', function ($m) use ($user) {
                                    $m->where('user_id', $user->id);
                                });
                        });
                    })
                    ->orderBy('updated_at', 'desc')
                    ->limit(5)
                    ->get();

                $colsData = $personCols->map(function ($col) {
                    return [
                        'id' => $col->id,
                        'title' => $col->name,
                        'type' => 'collection',
                        'updated_at' => $col->updated_at,
                        'icon' => $col->icon,
                        'icon_type' => $col->icon_type,
                        'color' => $col->color,
                        'is_archived' => (bool) $col->is_archived,
                        'route' => "/collection/{$col->id}"
                    ];
                });

                $results[] = [
                    'id' => $person->id,
                    'title' => $person->name,
                    'desc' => $person->role ?? 'Member',
                    'type' => 'user',
                    'avatar' => $person->avatar,
                    'creations' => [
                        'documents' => $docsData,
                        'collections' => $colsData,
                    ]
                ];
            }

            return response()->json($results);
        }

        // Search Documents (Standard flat results for 'all' or 'documents')
        if ($type === 'all' || $type === 'documents') {
            $documents = Document::query()
                ->when($qLower, function ($q) use ($qLower) {
                    $q->where(function ($sub) use ($qLower) {
                        $sub->whereRaw('LOWER(title) LIKE ?', ["%{$qLower}%"])
                            ->orWhereRaw('LOWER(content) LIKE ?', ["%{$qLower}%"])
                            ->orWhereHas('createdBy', function ($u) use ($qLower) {
                                $u->whereRaw('LOWER(name) LIKE ?', ["%{$qLower}%"]);
                            });
                    });
                })
                ->when($creatorId, function ($q) use ($creatorId) {
                    $q->where('created_by', $creatorId);
                })
                ->when(!$user->isAdmin(), function ($q) use ($user) {
                    $q->where(function ($q) use ($user) {
                        // Check permissions: owner, shared, public, global, or department
                        $q->where('created_by', $user->id)
                            ->orWhere('is_published', true)
                            ->orWhereIn('global_permission', ['view', 'comment', 'edit'])
                            ->orWhereHas('members', function ($m) use ($user) {
                            $m->where('user_id', $user->id);
                        })
                            ->when($user->department_id, function ($q) use ($user) {
                            $q->orWhereHas('departments', function ($d) use ($user) {
                                $d->where('departments.id', $user->department_id)
                                    ->whereIn('document_department.permission', ['view', 'comment', 'edit']);
                            });
                        })
                            ->orWhereHas('collection', function ($c) use ($user) {
                            // Check if user has access to parent collection
                            $c->where('created_by', $user->id)
                                ->orWhere('is_public', true)
                                ->orWhereIn('global_permission', ['view', 'comment', 'edit'])
                                ->orWhereHas('members', function ($cm) use ($user) {
                                $cm->where('user_id', $user->id);
                            })
                                ->when($user->department_id, function ($q) use ($user) {
                                $q->orWhereHas('departments', function ($cd) use ($user) {
                                    $cd->where('departments.id', $user->department_id)
                                        ->whereIn('collection_department.permission', ['view', 'comment', 'edit']);
                                });
                            });
                        });
                    });
                })
                ->orderBy('updated_at', 'desc')
                ->limit(20)
                ->get();

            foreach ($documents as $doc) {
                // Generate Snippet safely
                $snippet = '';
                try {
                    if ($query && !empty($doc->content)) {
                        $cleanContent = strip_tags($doc->content);
                        // Use multibyte safe functions for Thai language
                        $pos = mb_stripos($cleanContent, $query);

                        if ($pos !== false) {
                            $start = max(0, $pos - 40);
                            $length = mb_strlen($query) + 80;
                            $extracted = mb_substr($cleanContent, $start, $length);
                            $snippet = ($start > 0 ? '...' : '') . $extracted . '...';
                        } else {
                            // Match in title, show start of content
                            $snippet = Str::limit($cleanContent, 100);
                        }
                    } elseif ($doc->createdBy && $qLower && mb_stripos($doc->createdBy->name, $query) !== false) {
                        $snippet = "Created by: " . ($doc->createdBy->name ?? 'Unknown');
                    }
                } catch (\Exception $e) {
                    \Log::warning("Snippet generation failed for doc {$doc->id}: " . $e->getMessage());
                    $snippet = '';
                }

                $results[] = [
                    'id' => $doc->id,
                    'title' => $doc->title ?? 'Untitled',
                    'desc' => 'Document',
                    'is_archived' => (bool) $doc->is_archived,
                    'snippet' => $snippet,
                    'type' => 'document',
                    'updated_at' => $doc->updated_at,
                    'collection_id' => $doc->collection_id,
                    'created_by' => $doc->created_by,
                    'icon' => $doc->icon,
                    'icon_type' => $doc->icon_type,
                    'color' => $doc->color,
                ];
            }
        }

        // Search Collections (Standard flat results for 'all' or 'collections')
        if ($type === 'all' || $type === 'collections') {
            $collections = Collection::query()
                ->when($qLower, function ($q) use ($qLower) {
                    $q->where(function ($sub) use ($qLower) {
                        $sub->whereRaw('LOWER(name) LIKE ?', ["%{$qLower}%"])
                            ->orWhereHas('createdBy', function ($u) use ($qLower) {
                                $u->whereRaw('LOWER(name) LIKE ?', ["%{$qLower}%"]);
                            });
                    });
                })
                ->when($creatorId, function ($q) use ($creatorId) {
                    $q->where('created_by', $creatorId);
                })
                ->when(!$user->isAdmin(), function ($q) use ($user) {
                    $q->where(function ($q) use ($user) {
                        $q->where('created_by', $user->id)
                            ->orWhere('is_public', true)
                            ->orWhereIn('global_permission', ['view', 'comment', 'edit'])
                            ->orWhereHas('members', function ($m) use ($user) {
                                $m->where('user_id', $user->id);
                            })
                            ->when($user->department_id, function ($q) use ($user) {
                                $q->orWhereHas('departments', function ($d) use ($user) {
                                    $d->where('departments.id', $user->department_id)
                                        ->whereIn('collection_department.permission', ['view', 'comment', 'edit']);
                                });
                            });
                    });
                })
                ->orderBy('updated_at', 'desc')
                ->limit(10)
                ->get();

            foreach ($collections as $col) {
                $results[] = [
                    'id' => $col->id,
                    'title' => $col->name,
                    'desc' => 'Collection',
                    'is_archived' => (bool) $col->is_archived,
                    'snippet' => ($query && $col->createdBy && mb_stripos($col->createdBy->name, $query) !== false)
                        ? "Created by: " . ($col->createdBy->name ?? 'Unknown')
                        : null,
                    'type' => 'collection',
                    'updated_at' => $col->updated_at,
                    'created_by' => $col->created_by,
                    'icon' => $col->icon,
                    'icon_type' => $col->icon_type,
                    'color' => $col->color,
                ];
            }
        }

        // Search Users (Standard flat results for 'all')
        if ($type === 'all') {
            $people = User::query()
                ->when($qLower, function ($q) use ($qLower) {
                    $q->whereRaw('LOWER(name) LIKE ?', ["%{$qLower}%"]);
                })
                ->limit(5)
                ->get();

            foreach ($people as $person) {
                $results[] = [
                    'id' => $person->id,
                    'title' => $person->name,
                    'desc' => $person->role ?? 'Member',
                    'type' => 'user',
                    'avatar' => $person->avatar,
                ];
            }
        }

        // Search Profiles (Speakers)
        if ($type === 'all' || $type === 'profiles') {
            $speakers = Speaker::query()
                ->when($qLower, function ($q) use ($qLower) {
                    $q->where(function ($sub) use ($qLower) {
                        $sub->whereRaw('LOWER(first_name) LIKE ?', ["%{$qLower}%"])
                            ->orWhereRaw('LOWER(last_name) LIKE ?', ["%{$qLower}%"])
                            ->orWhereRaw('LOWER(first_name_th) LIKE ?', ["%{$qLower}%"])
                            ->orWhereRaw('LOWER(last_name_th) LIKE ?', ["%{$qLower}%"])
                            ->orWhereRaw('LOWER(bio) LIKE ?', ["%{$qLower}%"])
                            ->orWhereRaw('LOWER(topics) LIKE ?', ["%{$qLower}%"]);
                    });
                })
                ->limit(5)
                ->get();

            foreach ($speakers as $speaker) {
                $results[] = [
                    'id' => $speaker->id,
                    'title' => $speaker->name,
                    'desc' => Str::limit(strip_tags($speaker->bio), 50) ?: 'Speaker Profile',
                    'type' => 'profile',
                    'avatar' => $speaker->avatar ? (str_starts_with($speaker->avatar, 'http') || str_starts_with($speaker->avatar, '/storage/') ? $speaker->avatar : '/storage/' . $speaker->avatar) : null,
                    'updated_at' => $speaker->updated_at,
                ];
            }
        }

        // Search Creative Studio (Assets)
        if ($type === 'all' || $type === 'creative') {
            $assets = CreativeAsset::query()
                ->when($qLower, function ($q) use ($qLower) {
                    $q->whereRaw('LOWER(name) LIKE ?', ["%{$qLower}%"])
                        ->orWhereRaw('LOWER(description) LIKE ?', ["%{$qLower}%"]);
                })
                ->latest()
                ->limit(10)
                ->get();

            foreach ($assets as $asset) {
                $results[] = [
                    'id' => $asset->id,
                    'title' => $asset->name,
                    'desc' => $asset->category ? $asset->category->name : 'Creative Asset',
                    'type' => 'creative',
                    'updated_at' => $asset->updated_at,
                    'avatar' => ($asset->thumbnail_path || (str_starts_with($asset->file_type ?? '', 'image/') && $asset->file_path))
                        ? (
                            ($asset->thumbnail_path ?? $asset->file_path) && (str_starts_with(($asset->thumbnail_path ?? $asset->file_path), 'http') || str_starts_with(($asset->thumbnail_path ?? $asset->file_path), '/storage/'))
                            ? ($asset->thumbnail_path ?? $asset->file_path)
                            : '/storage/' . ($asset->thumbnail_path ?? $asset->file_path)
                        )
                        : null,
                ];
            }
        }

        // Search Trash
        if ($type === 'trash') {
            $user = auth()->user();
            $isAdmin = $user && $user->isAdmin();

            // Trashed Documents
            $trashedDocs = Document::onlyTrashed()
                ->when($qLower, function ($q) use ($qLower) {
                    $q->whereRaw('LOWER(title) LIKE ?', ["%{$qLower}%"]);
                })
                ->when(!$isAdmin, function ($q) use ($user) {
                    $q->where('created_by', $user->id);
                })
                ->limit(10)
                ->get();

            foreach ($trashedDocs as $doc) {
                $results[] = [
                    'id' => $doc->id,
                    'title' => $doc->title,
                    'desc' => 'Trashed Document',
                    'type' => 'trash',
                    'sub_type' => 'document',
                    'updated_at' => $doc->deleted_at,
                    'icon' => $doc->icon,
                    'icon_type' => $doc->icon_type,
                    'color' => $doc->color,
                ];
            }

            // Trashed Collections
            $trashedCols = Collection::onlyTrashed()
                ->when($qLower, function ($q) use ($qLower) {
                    $q->whereRaw('LOWER(name) LIKE ?', ["%{$qLower}%"]);
                })
                ->when(!$isAdmin, function ($q) use ($user) {
                    $q->where('created_by', $user->id);
                })
                ->limit(10)
                ->get();

            foreach ($trashedCols as $col) {
                $results[] = [
                    'id' => $col->id,
                    'title' => $col->name,
                    'desc' => 'Trashed Collection',
                    'type' => 'trash',
                    'sub_type' => 'collection',
                    'updated_at' => $col->deleted_at,
                    'icon' => $col->icon,
                    'icon_type' => $col->icon_type,
                    'color' => $col->color,
                ];
            }
        }

        // Log Search
        try {
            \App\Models\SearchLog::create([
                'user_id' => Auth::id(),
                'query' => $query ?? '',
                'results_count' => count($results),
                'type' => $type,
            ]);
        } catch (\Exception $e) {
            \Log::warning("Failed to log search: " . $e->getMessage());
        }

        return response()->json($results);
    }

    public function getCreators()
    {
        $documentCreators = Document::select('created_by')->distinct()->pluck('created_by');
        $collectionCreators = Collection::select('created_by')->distinct()->pluck('created_by');

        $userIds = $documentCreators->merge($collectionCreators)->unique()->filter();

        $creators = User::whereIn('id', $userIds)
            ->select('id', 'name', 'avatar')
            ->orderBy('name')
            ->get();

        return response()->json($creators);
    }
}
