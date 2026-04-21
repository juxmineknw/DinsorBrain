<?php

namespace App\Http\Controllers;

use App\Models\Document;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class PublicController extends Controller
{
    /**
     * Publish a document
     */
    public function publish($id)
    {
        // Load document with collection (even if trashed)
        $document = Document::with([
            'collection' => function ($q) {
                $q->withTrashed();
            }
        ])->findOrFail($id);

        $user = auth()->user();
        $userId = $user->id;

        // Permission Check:
        // 1. Document Creator
        // 2. Admin (Model + Inline Backup)
        // 3. Collection Creator

        $isCreator = intval($document->created_by) === intval($userId);
        $isAdmin = $user && ($user->isAdmin() || $user->status === 'admin' || strtolower($user->role ?? '') === 'admin');
        $isCollectionOwner = $document->collection && intval($document->collection->created_by) === intval($userId);

        if (!$isCreator && !$isAdmin && !$isCollectionOwner) {
            return response()->json([
                'message' => 'Unauthorized',
                'debug' => [
                    'user_id' => $userId,
                    'is_admin' => $isAdmin,
                    'is_creator' => $isCreator,
                    'is_collection_owner' => $isCollectionOwner,
                    'status' => $user->status,
                    'role' => $user->role
                ]
            ], 403);
        }

        if (!$document->public_token) {
            $document->public_token = Str::random(32);
        }
        $document->is_published = true;
        $document->save();

        // Log activity
        \App\Models\ActivityLog::log(
            Document::class,
            $document->id,
            'published',
            $document->title,
            ['is_published' => ['from' => false, 'to' => true]]
        );

        return response()->json([
            'is_published' => true,
            'public_token' => $document->public_token,
            'url' => config('app.url') . '/p/' . $document->public_token
        ]);
    }

    /**
     * Unpublish a document
     */
    public function unpublish($id)
    {
        // Load document with collection (even if trashed)
        $document = Document::with([
            'collection' => function ($q) {
                $q->withTrashed();
            }
        ])->findOrFail($id);

        $user = auth()->user();
        $userId = $user->id;

        // 1. Check Creator
        $isCreator = intval($document->created_by) === intval($userId);

        // 2. Check Admin (Model + Inline Backup)
        $isAdmin = $user && ($user->isAdmin() || $user->status === 'admin' || strtolower($user->role ?? '') === 'admin');

        // Collection Owner check removed as per requirement: only Creator and Admin can unpublish
        // $isCollectionOwner = $document->collection && intval($document->collection->created_by) === intval($userId);

        if (!$isCreator && !$isAdmin) {
            return response()->json([
                'message' => 'Unauthorized',
                'debug' => [
                    'user_id' => $userId,
                    'is_admin' => $isAdmin,
                    'is_creator' => $isCreator,
                    // 'is_collection_owner' => $isCollectionOwner,
                    'status' => $user->status,
                    'role' => $user->role
                ]
            ], 403);
        }

        $document->is_published = false;
        $document->save();

        // Log activity
        \App\Models\ActivityLog::log(
            Document::class,
            $document->id,
            'unpublished',
            $document->title,
            ['is_published' => ['from' => true, 'to' => false]]
        );

        return response()->json(['is_published' => false]);
    }

    /**
     * Get published document by token (Public Access)
     */
    public function show($token)
    {
        $document = Document::where('public_token', $token)
            ->where('is_published', true)
            ->where('is_archived', false)
            ->with(['createdBy:id,name', 'tags']) // Load basic relations
            ->firstOrFail();

        // Return only safe data
        return response()->json([
            'title' => $document->title,
            'content' => $document->content,
            'icon' => $document->icon,
            'created_at' => $document->created_at,
            'author' => $document->createdBy ? $document->createdBy->name : 'Anonymous',
            'tags' => $document->tags
        ]);
    }
}
