<?php

namespace App\Http\Controllers;

use App\Models\Post;
use App\Models\PostComment;
use App\Models\PostAttachment;
use App\Models\PostReaction;
use App\Models\Notification;
use App\Models\User;
use Illuminate\Http\Request;

class PostCommentController extends Controller
{
    /**
     * Add a comment/reply to a post.
     */
    public function store(Request $request, $postId)
    {
        $request->validate([
            'content' => 'required|string',
            'parent_id' => 'nullable|exists:post_comments,id',
            'attachments' => 'nullable|array',
            'attachments.*' => 'file|max:10240',
        ]);

        $post = Post::findOrFail($postId);

        $comment = PostComment::create([
            'post_id' => $post->id,
            'user_id' => $request->user()->id,
            'parent_id' => $request->parent_id,
            'content' => $request->content,
        ]);

        // Handle file attachments
        if ($request->hasFile('attachments')) {
            foreach ($request->file('attachments') as $file) {
                $path = $file->store('posts/comment-attachments', 'public');
                PostAttachment::create([
                    'comment_id' => $comment->id,
                    'user_id' => $request->user()->id,
                    'file_name' => $file->getClientOriginalName(),
                    'file_path' => $path,
                    'file_type' => $file->getMimeType(),
                    'file_size' => $file->getSize(),
                ]);
            }
        }

        // Notify post author about the reply
        if ($post->user_id !== $request->user()->id) {
            Notification::create([
                'user_id' => $post->user_id,
                'type' => 'post_reply',
                'title' => $request->user()->name . ' replied to your post',
                'message' => strip_tags(mb_substr($request->content, 0, 100)),
                'data' => json_encode([
                    'post_id' => $post->id,
                    'comment_id' => $comment->id,
                    'department_id' => $post->department_id,
                ]),
            ]);
        }

        // If replying to a comment, also notify the parent comment author
        if ($request->parent_id) {
            $parentComment = PostComment::find($request->parent_id);
            if ($parentComment && $parentComment->user_id !== $request->user()->id && $parentComment->user_id !== $post->user_id) {
                Notification::create([
                    'user_id' => $parentComment->user_id,
                    'type' => 'post_reply',
                    'title' => $request->user()->name . ' replied to your comment',
                    'message' => strip_tags(mb_substr($request->content, 0, 100)),
                    'data' => json_encode([
                        'post_id' => $post->id,
                        'comment_id' => $comment->id,
                        'department_id' => $post->department_id,
                    ]),
                ]);
            }
        }

        // Handle @mentions
        $this->handleMentions($comment, $post, $request->content, $request->user());

        $comment->load(['user:id,name,first_name,last_name,avatar', 'reactions', 'attachments']);

        return response()->json($comment, 201);
    }

    /**
     * Update a comment.
     */
    public function update(Request $request, $commentId)
    {
        $comment = PostComment::findOrFail($commentId);

        if ($comment->user_id !== $request->user()->id && $request->user()->status !== 'admin') {
            return response()->json(['message' => 'Unauthorized'], 403);
        }

        $request->validate(['content' => 'required|string']);

        $comment->update([
            'content' => $request->content,
            'is_edited' => true,
        ]);

        $comment->load(['user:id,name,first_name,last_name,avatar', 'reactions']);

        return response()->json($comment);
    }

    /**
     * Delete a comment.
     */
    public function destroy(Request $request, $commentId)
    {
        $comment = PostComment::findOrFail($commentId);

        if ($comment->user_id !== $request->user()->id && $request->user()->status !== 'admin') {
            return response()->json(['message' => 'Unauthorized'], 403);
        }

        $comment->delete();

        return response()->json(['message' => 'Comment deleted']);
    }

    /**
     * Toggle a reaction on a comment.
     */
    public function toggleReaction(Request $request, $commentId)
    {
        $request->validate(['emoji' => 'required|string|max:32']);

        $comment = PostComment::findOrFail($commentId);
        $userId = $request->user()->id;
        $emoji = $request->emoji;

        $existing = PostReaction::where('user_id', $userId)
            ->where('reactable_id', $comment->id)
            ->where('reactable_type', PostComment::class)
            ->where('emoji', $emoji)
            ->first();

        if ($existing) {
            $existing->delete();
            $removed = true;
        } else {
            PostReaction::create([
                'user_id' => $userId,
                'reactable_id' => $comment->id,
                'reactable_type' => PostComment::class,
                'emoji' => $emoji,
            ]);
            $removed = false;
        }

        $reactions = $comment->reactions()->with('user:id,name')->get();

        return response()->json([
            'removed' => $removed,
            'reactions' => $reactions,
        ]);
    }

    /**
     * Handle @mentions in comment content.
     */
    protected function handleMentions($comment, $post, $content, $author)
    {
        preg_match_all('/@(\w+)/', $content, $matches);
        if (empty($matches[1]))
            return;

        $mentionedUsers = User::whereIn('name', $matches[1])
            ->orWhereIn('first_name', $matches[1])
            ->where('id', '!=', $author->id)
            ->get();

        foreach ($mentionedUsers as $user) {
            Notification::create([
                'user_id' => $user->id,
                'type' => 'post_mention',
                'title' => $author->name . ' mentioned you in a comment',
                'message' => strip_tags(mb_substr($content, 0, 100)),
                'data' => json_encode([
                    'post_id' => $post->id,
                    'comment_id' => $comment->id,
                    'department_id' => $post->department_id,
                ]),
            ]);
        }
    }
}
