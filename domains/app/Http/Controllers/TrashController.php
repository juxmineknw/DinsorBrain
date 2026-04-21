<?php

namespace App\Http\Controllers;

use App\Models\Document;
use App\Models\Collection;
use App\Models\Speaker;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class TrashController extends Controller
{
    /**
     * Get all trashed documents and collections
     */
    public function index()
    {
        try {
            $userId = auth()->id();
            $isAdmin = auth()->user() && auth()->user()->isAdmin();

            // Fetch Trashed Documents
            $docQuery = Document::onlyTrashed()
                ->with(['deletedBy:id,name,avatar', 'createdBy:id,name,avatar']);

            if (!$isAdmin) {
                $docQuery->where('created_by', $userId);
            }
            $trashedDocs = $docQuery->get()->map(function ($doc) {
                $doc->type = 'document';
                if ($doc->deletedBy) {
                    $doc->deleted_by_user = [
                        'id' => $doc->deletedBy->id,
                        'name' => $doc->deletedBy->name,
                        'avatar' => $doc->deletedBy->avatar
                    ];
                }
                return $doc;
            });

            // Fetch Trashed Collections
            $colQuery = Collection::onlyTrashed()
                ->with(['deletedBy:id,name,avatar', 'createdBy:id,name,avatar']);

            if (!$isAdmin) {
                $colQuery->where('created_by', $userId);
            }
            $trashedCols = $colQuery->get()->map(function ($col) {
                $col->type = 'collection';
                if ($col->deletedBy) {
                    $col->deleted_by_user = [
                        'id' => $col->deletedBy->id,
                        'name' => $col->deletedBy->name,
                        'avatar' => $col->deletedBy->avatar
                    ];
                }
                return $col;
            });

            // Merge and Sort by deleted_at
            $merged = $trashedDocs->concat($trashedCols)
                ->sortByDesc('deleted_at')
                ->values();

            return response()->json($merged);
        } catch (\Exception $e) {
            Log::error('TrashController@index error: ' . $e->getMessage());
            return response()->json(['error' => 'Failed to fetch trash items'], 500);
        }
    }

    /**
     * Restore a trashed item
     */
    public function restore($type, $id)
    {
        try {
            $item = null;
            if ($type === 'documents' || $type === 'document') {
                $item = Document::onlyTrashed()->findOrFail($id);
            } elseif ($type === 'collections' || $type === 'collection') {
                $item = Collection::onlyTrashed()->findOrFail($id);
            } elseif ($type === 'speaker_category') {
                // SpeakerCategory doesn't seem to have SoftDeletes in its model 
                // but let's be safe if it's added later
                return response()->json(['error' => 'Speaker category restoration not implemented'], 400);
            }

            if (!$item) {
                return response()->json(['error' => 'Item not found'], 404);
            }

            // Check permission (only owner or admin)
            if ($item->created_by !== auth()->id() && !auth()->user()->isAdmin()) {
                return response()->json(['error' => 'Unauthorized'], 403);
            }

            $item->restore();

            // Clear deleted_by after restore
            $item->deleted_by = null;
            $item->save();

            return response()->json(['message' => 'Restored successfully']);
        } catch (\Exception $e) {
            Log::error('TrashController@restore error: ' . $e->getMessage());
            return response()->json(['error' => 'Failed to restore item'], 500);
        }
    }

    /**
     * Permanently delete an item
     */
    public function forceDelete($type, $id)
    {
        try {
            $item = null;
            if ($type === 'documents' || $type === 'document') {
                $item = Document::onlyTrashed()->findOrFail($id);
            } elseif ($type === 'collections' || $type === 'collection') {
                $item = Collection::onlyTrashed()->findOrFail($id);
            }

            if (!$item) {
                return response()->json(['error' => 'Item not found'], 404);
            }

            // Check permission
            if ($item->created_by !== auth()->id() && !auth()->user()->isAdmin()) {
                return response()->json(['error' => 'Unauthorized'], 403);
            }

            $item->forceDelete();

            return response()->json(['message' => 'Permanently deleted']);
        } catch (\Exception $e) {
            Log::error('TrashController@forceDelete error: ' . $e->getMessage());
            return response()->json(['error' => 'Failed to delete item permanently'], 500);
        }
    }
}
