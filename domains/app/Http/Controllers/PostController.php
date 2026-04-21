<?php

namespace App\Http\Controllers;

use App\Models\Post;
use App\Models\PostAttachment;
use App\Models\PostReaction;
use App\Models\Notification;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class PostController extends Controller
{
    public function getRecentActivity(Request $request)
    {
        $since = now()->subHours(48);

        $activities = \App\Models\Department::select('id', 'name', 'icon', 'icon_type', 'color')
            ->withCount([
                'collections as new_posts_count' => function ($query) use ($since) {
                    // This is a bit tricky since Department doesn't directly have Posts.
                    // But it has Collections, and Collections have Posts? 
                    // Wait, looking at the schema again: Post has department_id.
                }
            ])
            ->get();

        // Let's use a more direct query for Post grouping by Department
        $postActivities = Post::select('department_id', \DB::raw('count(*) as count'))
            ->where('created_at', '>=', $since)
            ->groupBy('department_id')
            ->get()
            ->keyBy('department_id');

        $activeDepartments = \App\Models\Department::whereIn('id', $postActivities->keys())
            ->get()
            ->map(function ($dept) use ($postActivities) {
                return [
                    'id' => $dept->id,
                    'name' => $dept->name,
                    'icon' => $dept->icon ?? 'Building',
                    'icon_type' => $dept->icon_type ?? 'icon',
                    'color' => $dept->color ?? '#15b28d',
                    'new_posts_count' => $postActivities[$dept->id]->count
                ];
            });

        return response()->json($activeDepartments);
    }

    /**
     * List posts for a department.
     */
    public function index(Request $request, $departmentId)
    {
        // Strip dept_ prefix if present
        $deptId = is_string($departmentId) && str_starts_with($departmentId, 'dept_')
            ? str_replace('dept_', '', $departmentId)
            : $departmentId;

        $posts = Post::where('department_id', $deptId)
            ->with([
                'user:id,name,first_name,last_name,avatar,department_id',
                'comments' => function ($q) {
                    $q->with([
                        'user:id,name,first_name,last_name,avatar',
                        'replies.user:id,name,first_name,last_name,avatar',
                        'replies.reactions.user:id,name',
                        'reactions.user:id,name',
                        'attachments',
                    ]);
                },
                'reactions.user:id,name',
                'attachments',
            ])
            ->withCount('allComments')
            ->orderByDesc('is_pinned')
            ->orderByDesc('created_at')
            ->paginate($request->get('per_page', 20));

        return response()->json($posts);
    }

    /**
     * Create a new post.
     */
    public function store(Request $request, $departmentId)
    {
        $request->validate([
            'title' => 'nullable|string|max:500',
            'content' => 'required|string',
            'attachments' => 'nullable|array',
            'attachments.*' => 'file|max:10240', // 10MB max per file
        ]);

        // Strip dept_ prefix if present
        $deptId = is_string($departmentId) && str_starts_with($departmentId, 'dept_')
            ? str_replace('dept_', '', $departmentId)
            : $departmentId;

        $post = Post::create([
            'department_id' => $deptId,
            'user_id' => $request->user()->id,
            'title' => $request->title,
            'content' => $request->content,
        ]);

        // Handle file attachments
        if ($request->hasFile('attachments')) {
            foreach ($request->file('attachments') as $file) {
                $path = $file->store('posts/attachments', 'public');
                PostAttachment::create([
                    'post_id' => $post->id,
                    'user_id' => $request->user()->id,
                    'file_name' => $file->getClientOriginalName(),
                    'file_path' => $path,
                    'file_type' => $file->getMimeType(),
                    'file_size' => $file->getSize(),
                ]);
            }
        }

        // Handle @mentions
        $this->handleMentions($post, $request->content, $request->user());

        $post->load([
            'user:id,name,first_name,last_name,avatar,department_id',
            'comments',
            'reactions',
            'attachments',
        ]);
        $post->loadCount('allComments');

        return response()->json($post, 201);
    }

    /**
     * Update a post.
     */
    public function update(Request $request, $postId)
    {
        $post = Post::findOrFail($postId);

        if ($post->user_id !== $request->user()->id && $request->user()->status !== 'admin') {
            return response()->json(['message' => 'Unauthorized'], 403);
        }

        $request->validate([
            'title' => 'nullable|string|max:500',
            'content' => 'required|string',
        ]);

        $post->update([
            'title' => $request->title,
            'content' => $request->content,
            'is_edited' => true,
        ]);

        $post->load([
            'user:id,name,first_name,last_name,avatar,department_id',
            'comments.user:id,name,first_name,last_name,avatar',
            'reactions.user:id,name',
            'attachments',
        ]);

        return response()->json($post);
    }

    /**
     * Delete a post.
     */
    public function destroy(Request $request, $postId)
    {
        $post = Post::findOrFail($postId);

        if ($post->user_id !== $request->user()->id && $request->user()->status !== 'admin') {
            return response()->json(['message' => 'Unauthorized'], 403);
        }

        $post->delete();

        return response()->json(['message' => 'Post deleted']);
    }

    /**
     * Toggle pin on a post.
     */
    public function togglePin(Request $request, $postId)
    {
        $post = Post::findOrFail($postId);
        $post->update(['is_pinned' => !$post->is_pinned]);

        return response()->json(['is_pinned' => $post->is_pinned]);
    }

    /**
     * Toggle a reaction on a post.
     */
    public function toggleReaction(Request $request, $postId)
    {
        $request->validate(['emoji' => 'required|string|max:32']);

        $post = Post::findOrFail($postId);
        $userId = $request->user()->id;
        $emoji = $request->emoji;

        $existing = PostReaction::where('user_id', $userId)
            ->where('reactable_id', $post->id)
            ->where('reactable_type', Post::class)
            ->where('emoji', $emoji)
            ->first();

        if ($existing) {
            $existing->delete();
            $removed = true;
        } else {
            PostReaction::create([
                'user_id' => $userId,
                'reactable_id' => $post->id,
                'reactable_type' => Post::class,
                'emoji' => $emoji,
            ]);
            $removed = false;

            // Notify post author
            if ($post->user_id !== $userId) {
                Notification::create([
                    'user_id' => $post->user_id,
                    'type' => 'post_reaction',
                    'title' => $request->user()->name . ' reacted ' . $emoji . ' to your post',
                    'message' => strip_tags(mb_substr($post->content, 0, 100)),
                    'data' => json_encode([
                        'post_id' => $post->id,
                        'department_id' => $post->department_id,
                        'emoji' => $emoji,
                    ]),
                ]);
            }
        }

        // Return updated reactions
        $reactions = $post->reactions()->with('user:id,name')->get();

        return response()->json([
            'removed' => $removed,
            'reactions' => $reactions,
        ]);
    }

    /**
     * Handle @mentions in post content.
     */
    protected function handleMentions($post, $content, $author)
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
                'title' => $author->name . ' mentioned you in a post',
                'message' => strip_tags(mb_substr($content, 0, 100)),
                'data' => json_encode([
                    'post_id' => $post->id,
                    'department_id' => $post->department_id,
                ]),
            ]);
        }
    }
}
