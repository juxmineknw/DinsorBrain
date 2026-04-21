<?php

namespace App\Http\Controllers;

use App\Models\SpeakerCategory;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

class SpeakerCategoryController extends Controller
{
    public function index(Request $request)
    {
        $collectionId = $request->query('collection_id');
        $cacheKey = $collectionId ? "speaker_categories_coll_{$collectionId}" : 'speaker_categories_global';

        return Cache::remember($cacheKey, 600, function () use ($collectionId) {
            $query = SpeakerCategory::withCount('speakers');

            if ($collectionId) {
                if (str_starts_with($collectionId, 'dept_')) {
                    $query->where('department_id', str_replace('dept_', '', $collectionId));
                } else {
                    $query->where('collection_id', $collectionId);
                }
            } else {
                $query->whereNull('collection_id')->whereNull('department_id');
            }

            return $query->orderBy('name')->get();
        });
    }

    public function store(Request $request)
    {
        try {
            $validated = $request->validate([
                'name' => 'required|string|max:255',
                'icon' => 'nullable|string|max:255',
                'description' => 'nullable|string',
                'bg' => 'nullable|string|max:50',
                'color' => 'nullable|string|max:50',
                'collection_id' => 'nullable|exists:collections,id',
                'department_id' => 'nullable|exists:departments,id',
            ]);

            $category = new SpeakerCategory();
            $category->fill($validated);
            $category->save();

            $this->clearCategoryCache($category->collection_id, $category->department_id);

            return response()->json([
                'message' => 'Category created successfully!',
                'data' => $category
            ], 201);
        } catch (\Exception $e) {
            return response()->json([
                'message' => 'Failed to save category: ' . $e->getMessage(),
                'error' => $e->getMessage()
            ], 500);
        }
    }

    public function show($id)
    {
        $category = SpeakerCategory::with('speakers')->findOrFail($id);
        return $category;
    }

    public function showBySlug($slug)
    {
        $category = SpeakerCategory::with('speakers')->where('slug', $slug)->firstOrFail();
        return $category;
    }

    public function update(Request $request, $id)
    {
        $category = SpeakerCategory::findOrFail($id);
        $oldCollectionId = $category->collection_id;

        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'icon' => 'nullable|string|max:255',
            'description' => 'nullable|string',
            'bg' => 'nullable|string|max:50',
            'color' => 'nullable|string|max:50',
            'collection_id' => 'nullable|exists:collections,id',
            'department_id' => 'nullable|exists:departments,id',
        ]);

        $category->fill($validated);
        $category->save();

        $this->clearCategoryCache($oldCollectionId, $category->getOriginal('department_id'));
        if ($oldCollectionId !== $category->collection_id || $category->getOriginal('department_id') !== $category->department_id) {
            $this->clearCategoryCache($category->collection_id, $category->department_id);
        }

        return response()->json([
            'message' => 'Category updated successfully!',
            'data' => $category
        ]);
    }

    public function destroy($id)
    {
        $category = SpeakerCategory::findOrFail($id);
        $collectionId = $category->collection_id;
        $departmentId = $category->department_id;
        $category->delete();

        $this->clearCategoryCache($collectionId, $departmentId);

        return response()->json(['message' => 'Category deleted successfully']);
    }

    protected function clearCategoryCache($collectionId = null, $departmentId = null)
    {
        if ($collectionId) {
            Cache::forget("speaker_categories_coll_{$collectionId}");
        }
        if ($departmentId) {
            Cache::forget("speaker_categories_coll_dept_{$departmentId}");
        }
        if (!$collectionId && !$departmentId) {
            Cache::forget('speaker_categories_global');
        }
        Cache::forget('speaker_categories');
    }
}
