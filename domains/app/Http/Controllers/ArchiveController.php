<?php

namespace App\Http\Controllers;

use App\Models\ArchiveCategory;
use App\Models\Document;
use App\Models\Collection;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class ArchiveController extends Controller
{
    // Get all archive categories with document counts
    public function categories()
    {
        $categories = ArchiveCategory::withCount(['documents', 'collections'])->get();
        // Calculate total items (docs + collections)
        $categories->each(function ($category) {
            $category->documents_count += $category->collections_count;
        });
        return response()->json($categories);
    }

    // Create a new archive category
    public function createCategory(Request $request)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'icon' => 'nullable|string',
            'color' => 'nullable|string',
            'bg' => 'nullable|string',
        ]);

        $category = ArchiveCategory::create([
            'name' => $validated['name'],
            'icon' => $validated['icon'] ?? 'Folder',
            'color' => $validated['color'] ?? 'text-gray-500',
            'bg' => $validated['bg'] ?? 'bg-gray-50',
        ]);

        return response()->json($category, 201);
    }

    // Delete an archive category
    public function deleteCategory($id)
    {
        $category = ArchiveCategory::findOrFail($id);

        // Unarchive all documents in this category before deleting
        Document::where('archive_category_id', $id)->update([
            'is_archived' => false,
            'archive_category_id' => null
        ]);

        // Unarchive all collections
        Collection::where('archive_category_id', $id)->update([
            'is_archived' => false,
            'archive_category_id' => null
        ]);

        $category->delete();
        return response()->json(['message' => 'Category deleted']);
    }

    // Get all archived items (documents + collections)
    public function documents(Request $request)
    {
        // 1. Fetch Documents
        $docQuery = Document::where('is_archived', true)
            ->with(['collection', 'archiveCategory', 'createdBy', 'updatedBy']);

        if ($request->has('category_id') && $request->category_id !== 'all') {
            $docQuery->where('archive_category_id', $request->category_id);
        }

        $documents = $docQuery->orderBy('updated_at', 'desc')->get();

        // 2. Fetch Collections
        $colQuery = Collection::where('is_archived', true)
            ->with(['parent', 'archiveCategory', 'createdBy', 'updatedBy'])
            ->withCount('documents');

        if ($request->has('category_id') && $request->category_id !== 'all') {
            $colQuery->where('archive_category_id', $request->category_id);
        }

        $collections = $colQuery->orderBy('updated_at', 'desc')->get();

        // 3. Merge and Sort
        $merged = $collections->concat($documents)->sortByDesc('updated_at')->values();

        return response()->json($merged);
    }

    // Archive a document
    public function archiveDocument(Request $request, $id)
    {
        $validated = $request->validate([
            'category_id' => 'required|exists:archive_categories,id',
        ]);

        $document = Document::findOrFail($id);
        $document->update([
            'is_archived' => true,
            'archive_category_id' => $validated['category_id'],
        ]);

        Log::info('Document archived', ['id' => $id, 'category' => $validated['category_id']]);

        return response()->json(['message' => 'Document archived', 'document' => $document]);
    }

    // Restore (unarchive) a document
    public function restoreDocument($id)
    {
        try {
            // Include trashed in case it was both archived AND then deleted
            $document = Document::withTrashed()->findOrFail($id);

            $document->update([
                'is_archived' => false,
                'archive_category_id' => null
            ]);

            if ($document->trashed()) {
                $document->restore();
            }

            return response()->json([
                'success' => true,
                'message' => 'Document restored successfully'
            ]);
        } catch (\Exception $e) {
            \Log::error('Restore document failed: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'Failed to restore document'
            ], 500);
        }
    }

    // Restore (unarchive) a collection
    public function restoreCollection($id)
    {
        try {
            $collection = Collection::withTrashed()->findOrFail($id);

            $collection->update([
                'is_archived' => false,
                'archive_category_id' => null
            ]);

            if ($collection->trashed()) {
                $collection->restore();
            }

            return response()->json([
                'success' => true,
                'message' => 'Collection restored successfully'
            ]);
        } catch (\Exception $e) {
            \Log::error('Restore collection failed: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'Failed to restore collection'
            ], 500);
        }
    }

    // Permanently delete a document
    public function deleteDocument($id)
    {
        $document = Document::findOrFail($id);
        $document->forceDelete();
        return response()->json(['message' => 'Document permanently deleted']);
    }

    // Permanently delete a collection
    public function deleteCollection($id)
    {
        $collection = Collection::findOrFail($id);
        $collection->forceDelete();
        return response()->json(['message' => 'Collection permanently deleted']);
    }
}
