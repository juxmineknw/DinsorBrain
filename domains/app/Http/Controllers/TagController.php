<?php

namespace App\Http\Controllers;

use App\Models\Tag;
use App\Models\Post;
use App\Models\Speaker;
use App\Models\CreativeAsset;
use App\Models\Document;
use App\Models\Collection;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class TagController extends Controller
{
    /**
     * Global tag list — everyone sees the same tags.
     */
    public function index()
    {
        return Tag::orderBy('name')->get();
    }

    /**
     * Create a new tag (any user can create).
     */
    public function store(Request $request)
    {
        $request->validate([
            'name' => 'required|string|max:255',
            'color' => 'nullable|string|max:7',
        ]);

        $tag = Tag::create([
            'name' => $request->name,
            'color' => $request->color ?? '#64748b',
            'user_id' => Auth::id(),
        ]);

        return $tag;
    }

    /**
     * Update a tag.
     */
    public function update(Request $request, $id)
    {
        $tag = Tag::findOrFail($id);

        $request->validate([
            'name' => 'required|string|max:255',
            'color' => 'nullable|string|max:7',
        ]);

        $tag->update($request->only('name', 'color'));

        return $tag;
    }

    /**
     * Delete a tag.
     */
    public function destroy($id)
    {
        $tag = Tag::findOrFail($id);
        $tag->delete();

        return response()->noContent();
    }

    // ── Cross-Content Tagging ──

    /**
     * Map taggable_type string to model class.
     */
    private function resolveModel(string $type)
    {
        return match ($type) {
            'post' => Post::class,
            'speaker' => Speaker::class,
            'creative_asset' => CreativeAsset::class,
            'document' => Document::class,
            'collection' => Collection::class,
            default => null,
        };
    }

    /**
     * Attach a tag to a content item.
     * POST /api/tags/{id}/attach
     * Body: { taggable_type: 'post', taggable_id: 123 }
     */
    public function attach(Request $request, $id)
    {
        $request->validate([
            'taggable_type' => 'required|string',
            'taggable_id' => 'required|integer',
        ]);

        $tag = Tag::findOrFail($id);
        $modelClass = $this->resolveModel($request->taggable_type);

        if (!$modelClass) {
            return response()->json(['error' => 'Invalid taggable_type'], 422);
        }

        $item = $modelClass::findOrFail($request->taggable_id);
        $item->tags()->syncWithoutDetaching([$tag->id => ['user_id' => Auth::id()]]);

        return response()->json([
            'message' => 'Tag attached',
            'tags' => $item->tags()->get(),
        ]);
    }

    /**
     * Detach a tag from a content item.
     * DELETE /api/tags/{id}/detach
     * Body: { taggable_type: 'post', taggable_id: 123 }
     */
    public function detach(Request $request, $id)
    {
        $request->validate([
            'taggable_type' => 'required|string',
            'taggable_id' => 'required|integer',
        ]);

        $tag = Tag::findOrFail($id);
        $modelClass = $this->resolveModel($request->taggable_type);

        if (!$modelClass) {
            return response()->json(['error' => 'Invalid taggable_type'], 422);
        }

        $item = $modelClass::findOrFail($request->taggable_id);
        $item->tags()->detach($tag->id);

        return response()->json([
            'message' => 'Tag detached',
            'tags' => $item->tags()->get(),
        ]);
    }

    /**
     * Get all related content that shares this tag.
     * GET /api/tags/{id}/related
     */
    public function related($id)
    {
        $tag = Tag::findOrFail($id);

        return response()->json([
            'tag' => $tag,
            'posts' => $tag->posts()->with('user')->get()->map(fn($p) => [
                'id' => $p->id,
                'type' => 'post',
                'title' => $p->title ?: mb_substr(strip_tags($p->content), 0, 60) . '…',
                'url' => "/department/{$p->department_id}/posts",
                'created' => $p->created_at,
            ]),
            'speakers' => $tag->speakers()->get()->map(fn($s) => [
                'id' => $s->id,
                'type' => 'speaker',
                'title' => $s->name,
                'avatar' => $s->avatar,
                'url' => "/speakers/{$s->id}",
                'created' => $s->created_at,
            ]),
            'creative_assets' => $tag->creativeAssets()->with('category')->get()->map(fn($c) => [
                'id' => $c->id,
                'type' => 'creative_asset',
                'title' => $c->title ?: $c->file_name,
                'thumb' => $c->thumbnail_path ?: $c->file_path,
                'url' => "/creative",
                'created' => $c->created_at,
            ]),
            'documents' => $tag->documents()->get()->map(fn($d) => [
                'id' => $d->id,
                'type' => 'document',
                'title' => $d->title,
                'url' => "/doc/{$d->id}",
                'created' => $d->created_at,
            ]),
        ]);
    }

    /**
     * Get tags for a specific content item.
     * GET /api/tags/for?type=post&id=123
     */
    public function forItem(Request $request)
    {
        $request->validate([
            'type' => 'required|string',
            'id' => 'required|integer',
        ]);

        $modelClass = $this->resolveModel($request->type);

        if (!$modelClass) {
            return response()->json(['error' => 'Invalid type'], 422);
        }

        $item = $modelClass::findOrFail($request->id);

        return $item->tags()->get();
    }
}
