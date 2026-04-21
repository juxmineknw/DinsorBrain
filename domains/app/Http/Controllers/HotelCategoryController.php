<?php

namespace App\Http\Controllers;

use App\Models\HotelCategory;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

class HotelCategoryController extends Controller
{
    public function index(Request $request)
    {
        $departmentId = $request->query('department_id');
        $cacheKey = $departmentId ? "hotel_categories_dept_{$departmentId}" : 'hotel_categories_global';

        return Cache::remember($cacheKey, 600, function () use ($departmentId) {
            $query = HotelCategory::withCount('hotels');

            if ($departmentId) {
                $query->where('department_id', $departmentId);
            } else {
                $query->whereNull('department_id');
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
                'department_id' => 'nullable|exists:departments,id',
            ]);

            $category = new HotelCategory();
            $category->fill($validated);
            $category->save();

            $this->clearCache($category->department_id);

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
        return HotelCategory::with('hotels')->findOrFail($id);
    }

    public function update(Request $request, $id)
    {
        $category = HotelCategory::findOrFail($id);
        $oldDeptId = $category->department_id;

        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'icon' => 'nullable|string|max:255',
            'department_id' => 'nullable|exists:departments,id',
        ]);

        $category->fill($validated);
        $category->save();

        $this->clearCache($oldDeptId);
        if ($oldDeptId !== $category->department_id) {
            $this->clearCache($category->department_id);
        }

        return response()->json([
            'message' => 'Category updated successfully!',
            'data' => $category
        ]);
    }

    public function destroy($id)
    {
        $category = HotelCategory::findOrFail($id);
        $departmentId = $category->department_id;
        $category->delete();

        $this->clearCache($departmentId);

        return response()->json(['message' => 'Category deleted successfully']);
    }

    protected function clearCache($departmentId = null)
    {
        if ($departmentId) {
            Cache::forget("hotel_categories_dept_{$departmentId}");
        }
        Cache::forget('hotel_categories_global');
        Cache::forget('hotel_categories');
    }
}
