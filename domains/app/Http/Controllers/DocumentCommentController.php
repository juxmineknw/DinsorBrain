<?php

namespace App\Http\Controllers;

use App\Models\Document;
use App\Models\DocumentComment;
use App\Models\Subscription;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class DocumentCommentController extends Controller
{
    public function __construct(protected \App\Services\PermissionService $permissionService)
    {
    }

    /**
     * Get document comments
     */
    public function index($id)
    {
        $document = Document::with('collection')->findOrFail($id);

        // Use central permission service
        $this->permissionService->authorizeView($document);

        $userId = auth()->id();

        $comments = DocumentComment::where('document_id', $id)
            ->whereNull('parent_id')
            ->with([
                'user:id,name,avatar',
                'replies.user:id,name,avatar',
                'replies' => function ($q) use ($userId) {
                    $q->withCount('likes');
                    $q->withExists([
                        'likes as is_liked' => function ($q2) use ($userId) {
                            $q2->where('user_id', $userId);
                        }
                    ]);
                }
            ])
            ->withCount('likes')
            ->withExists([
                'likes as is_liked' => function ($q) use ($userId) {
                    $q->where('user_id', $userId);
                }
            ])
            ->orderBy('created_at', 'desc')
            ->get();

        return response()->json($comments);
    }

    /**
     * Store comment
     */
    public function store(Request $request, $id)
    {
        $document = Document::findOrFail($id);

        if (!$this->permissionService->can(auth()->user(), 'comment', $document)) {
            abort(403, 'Commenting not allowed');
        }

        $validated = $request->validate([
            'content' => 'required|string|max:1000',
            'parent_id' => 'nullable|exists:document_comments,id'
        ]);

        $comment = DocumentComment::create([
            'document_id' => $id,
            'user_id' => auth()->id(),
            'content' => $validated['content'],
            'parent_id' => $validated['parent_id'] ?? null,
        ]);

        // Notify users about the comment
        $this->notifyAboutComment($comment, $document, $validated['content']);

        return response()->json($comment->load('user'), 201);
    }

    /**
     * Update a comment
     */
    public function update(Request $request, $commentId)
    {
        $comment = DocumentComment::findOrFail($commentId);

        // Only allow owner or admin to edit
        if ($comment->user_id !== auth()->id() && !(auth()->user() && auth()->user()->isAdmin())) {
            return response()->json(['message' => 'Unauthorized'], 403);
        }

        $request->validate([
            'content' => 'required|string|max:2000',
        ]);

        $comment->update([
            'content' => $request->input('content'),
        ]);

        $comment->load('user:id,name');

        return response()->json([
            'id' => $comment->id,
            'content' => $comment->content,
            'user' => $comment->user ? ['id' => $comment->user->id, 'name' => $comment->user->name] : null,
            'created_at' => $comment->created_at,
        ]);
    }

    /**
     * Delete a comment
     */
    public function destroy($commentId)
    {
        $comment = DocumentComment::findOrFail($commentId);

        // Only allow owner or admin to delete
        if ($comment->user_id !== auth()->id() && !(auth()->user() && auth()->user()->isAdmin())) {
            return response()->json(['message' => 'Unauthorized'], 403);
        }

        $comment->delete();

        return response()->json(['message' => 'Comment deleted successfully']);
    }

    /**
     * Toggle Like on Comment
     */
    public function toggleLike($commentId)
    {
        $comment = DocumentComment::findOrFail($commentId);
        $document = Document::findOrFail($comment->document_id);

        // Check access to document
        $this->authorizeViewDocument($document);

        $userId = auth()->id();

        $like = DB::table('comment_likes')
            ->where('comment_id', $commentId)
            ->where('user_id', $userId)
            ->first();

        if ($like) {
            DB::table('comment_likes')
                ->where('comment_id', $commentId)
                ->where('user_id', $userId)
                ->delete();
            $liked = false;
        } else {
            DB::table('comment_likes')->insert([
                'comment_id' => $commentId,
                'user_id' => $userId,
                'created_at' => now(),
                'updated_at' => now()
            ]);
            $liked = true;

            // Notify comment owner
            if ($comment->user_id && intval($comment->user_id) !== intval($userId)) {
                $docTitle = $document->title ?? 'document';

                \App\Models\Notification::notify(
                    $comment->user_id,
                    'comment_like',
                    'New Like!',
                    auth()->user()->name . ' liked your comment in "' . $docTitle . '"',
                    '/doc/' . $comment->document_id . '?panel=comments',
                    [
                        'document_id' => $comment->document_id,
                        'comment_id' => $comment->id,
                        'triggered_by_user_id' => $userId,
                        'user_name' => auth()->user()->name,
                        'user_avatar' => auth()->user()->avatar,
                    ]
                );
            }
        }

        return response()->json([
            'liked' => $liked,
            'likes_count' => $comment->likes()->count()
        ]);
    }

    /**
     * Authorize view access to document
     */
    private function authorizeViewDocument($document)
    {
        $this->permissionService->authorizeView($document);
    }

    /**
     * Notify users about a new comment
     */
    private function notifyAboutComment($comment, $document, $content)
    {
        $userId = auth()->id();
        $notifiedUsers = [$userId];
        $commentPreview = mb_strlen($content) > 80
            ? mb_substr($content, 0, 80) . '...'
            : $content;

        // If this is a reply, notify the parent comment owner and anyone mentioned in the parent comment
        if ($comment->parent_id) {
            $parentComment = DocumentComment::find($comment->parent_id);
            if ($parentComment) {
                // 1. Notify the parent comment owner
                if (!in_array($parentComment->user_id, $notifiedUsers)) {
                    \App\Models\Notification::notify(
                        $parentComment->user_id,
                        'comment_reply',
                        'Reply to your comment',
                        auth()->user()->name . ' replied: "' . $commentPreview . '"',
                        '/doc/' . $document->id . '?panel=comments',
                        [
                            'document_id' => $document->id,
                            'comment_id' => $comment->id,
                            'user_name' => auth()->user()->name,
                            'user_avatar' => auth()->user()->avatar,
                            'comment' => $commentPreview
                        ]
                    );
                    $notifiedUsers[] = $parentComment->user_id;
                }

                // 2. Notify users who were mentioned in the parent comment (Thread participants)
                $parentMentions = [];
                preg_match_all('/@\[([^\]]+)\]/', $parentComment->content, $bracketMentions);
                if (!empty($bracketMentions[1])) {
                    $parentMentions = array_merge($parentMentions, $bracketMentions[1]);
                }
                preg_match_all('/@(\w+)(?![^\[]*\])/', $parentComment->content, $simpleMentions);
                if (!empty($simpleMentions[1])) {
                    $parentMentions = array_merge($parentMentions, $simpleMentions[1]);
                }
                $parentMentions = array_unique($parentMentions);

                if (!empty($parentMentions)) {
                    $threadParticipants = \App\Models\User::where(function ($query) use ($parentMentions) {
                        $query->whereIn('name', $parentMentions);
                        $mentionsWithSpaces = array_map(fn($m) => str_replace('_', ' ', $m), $parentMentions);
                        $query->orWhereIn('name', $mentionsWithSpaces);
                        foreach ($parentMentions as $m) {
                            $query->orWhere('email', 'like', $m . '@%');
                        }
                    })
                        ->whereNotIn('id', $notifiedUsers)
                        ->get();

                    foreach ($threadParticipants as $participant) {
                        \App\Models\Notification::notify(
                            $participant->id,
                            'comment_reply',
                            'Reply in a thread you were mentioned',
                            auth()->user()->name . ' replied to a thread: "' . $commentPreview . '"',
                            '/doc/' . $document->id . '?panel=comments',
                            [
                                'document_id' => $document->id,
                                'comment_id' => $comment->id,
                                'user_name' => auth()->user()->name,
                                'user_avatar' => auth()->user()->avatar,
                                'comment' => $commentPreview
                            ]
                        );
                        $notifiedUsers[] = $participant->id;
                    }
                }
            }
        }

        // Notify document creator (if not the commenter)
        if (!in_array($document->created_by, $notifiedUsers)) {
            \App\Models\Notification::notify(
                $document->created_by,
                'doc_commented',
                'New comment on ' . $document->title,
                auth()->user()->name . ' commented: "' . $commentPreview . '"',
                '/doc/' . $document->id . '?panel=comments',
                [
                    'document_id' => $document->id,
                    'comment_id' => $comment->id,
                    'triggered_by_user_id' => auth()->id(),
                    'user_name' => auth()->user()->name,
                    'user_avatar' => auth()->user()->avatar,
                    'comment' => $commentPreview
                ]
            );
            $notifiedUsers[] = $document->created_by;
        }

        // Notify subscribers
        $subscribers = Subscription::where('subscribable_type', Document::class)
            ->where('subscribable_id', $document->id)
            ->whereNotIn('user_id', $notifiedUsers)
            ->pluck('user_id');

        foreach ($subscribers as $subUserId) {
            \App\Models\Notification::notify(
                $subUserId,
                'doc_commented',
                'New comment on ' . $document->title,
                auth()->user()->name . ' commented: "' . $commentPreview . '"',
                '/doc/' . $document->id . '?panel=comments',
                [
                    'document_id' => $document->id,
                    'comment_id' => $comment->id,
                    'triggered_by_user_id' => auth()->id(),
                    'user_name' => auth()->user()->name,
                    'user_avatar' => auth()->user()->avatar,
                    'comment' => $commentPreview
                ]
            );
        }

        // Handle @mentions
        $this->handleMentions($comment, $document, $content, $commentPreview, $notifiedUsers);
    }

    /**
     * Handle @mentions in comments
     */
    private function handleMentions($comment, $document, $content, $commentPreview, $notifiedUsers)
    {
        $mentions = [];
        // Match @[Name]
        preg_match_all('/@\[([^\]]+)\]/', $content, $bracketMentions);
        if (!empty($bracketMentions[1])) {
            $mentions = array_merge($mentions, $bracketMentions[1]);
        }
        // Match @Name (simple word chars)
        preg_match_all('/@(\w+)(?![^\[]*\])/', $content, $simpleMentions);
        if (!empty($simpleMentions[1])) {
            $mentions = array_merge($mentions, $simpleMentions[1]);
        }

        $mentions = array_unique($mentions);

        if (empty($mentions)) {
            return;
        }

        $mentionedUsers = \App\Models\User::where(function ($query) use ($mentions) {
            $query->whereIn('name', $mentions);
            $mentionsWithSpaces = array_map(fn($m) => str_replace('_', ' ', $m), $mentions);
            $query->orWhereIn('name', $mentionsWithSpaces);
            foreach ($mentions as $m) {
                $query->orWhere('email', 'like', $m . '@%');
            }
        })
            ->whereNotIn('id', $notifiedUsers)
            ->get();

        // Check for @all
        if (in_array('all', $mentions)) {
            $allParticipants = \App\Models\User::where(function ($q) use ($document) {
                $q->whereHas('documentMembers', function ($dm) use ($document) {
                    $dm->where('document_id', $document->id);
                });
                if ($document->collection_id) {
                    $q->orWhereHas('collectionMembers', function ($cm) use ($document) {
                        $cm->where('collection_id', $document->collection_id);
                    });
                    $q->orWhere('id', $document->collection->created_by);
                }
                $q->orWhere('id', $document->created_by);
            })
                ->whereNotIn('id', $notifiedUsers)
                ->get();

            $mentionedUsers = $mentionedUsers->merge($allParticipants)->unique('id');
        }

        foreach ($mentionedUsers as $mentionedUser) {
            \App\Models\Notification::notify(
                $mentionedUser->id,
                'mentioned',
                'You were mentioned in ' . $document->title,
                auth()->user()->name . ' mentioned you: "' . $commentPreview . '"',
                '/doc/' . $document->id . '?panel=comments',
                [
                    'document_id' => $document->id,
                    'comment_id' => $comment->id,
                    'triggered_by_user_id' => auth()->id(),
                    'user_name' => auth()->user()->name,
                    'user_avatar' => auth()->user()->avatar,
                    'comment' => $commentPreview
                ]
            );
        }
    }
}
