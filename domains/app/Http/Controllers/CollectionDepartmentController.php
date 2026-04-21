<?php

namespace App\Http\Controllers;

use App\Models\Department;
use App\Models\Collection;
use Illuminate\Http\Request;

class CollectionDepartmentController extends Controller
{
    /**
     * List departments with access to a collection.
     */
    public function index($collectionId)
    {
        $collection = Collection::find($collectionId);
        if (!$collection) {
            return response()->json(['error' => "Collection with ID $collectionId not found"], 404);
        }
        $this->authorizeView($collection);

        $departments = $collection->departments->map(function ($dept) {
            return [
                'id' => $dept->id,
                'name' => $dept->name,
                'permission' => $dept->pivot->permission,
            ];
        });

        return response()->json($departments);
    }

    /**
     * Add or update a department's permission.
     */
    public function store(Request $request, $collectionId)
    {
        $request->validate([
            'department_id' => 'required|exists:departments,id',
            'permission' => 'required|in:view,comment,edit,manager',
        ]);

        $collection = Collection::find($collectionId);
        if (!$collection) {
            return response()->json(['error' => "Collection with ID $collectionId not found"], 404);
        }
        $this->authorizeAdmin($collection);

        if ($collection->departments()->where('departments.id', $request->department_id)->exists()) {
            $collection->departments()->updateExistingPivot($request->department_id, [
                'permission' => $request->permission
            ]);
        } else {
            $collection->departments()->attach($request->department_id, [
                'permission' => $request->permission
            ]);
        }

        return response()->json(['message' => 'Permission updated successfully']);
    }

    /**
     * Remove a department's access.
     */
    public function destroy($collectionId, $departmentId)
    {
        $collection = Collection::find($collectionId);
        if (!$collection) {
            return response()->json(['error' => "Collection with ID $collectionId not found"], 404);
        }
        $this->authorizeAdmin($collection);
        $collection->departments()->detach($departmentId);
        return response()->json(['message' => 'Permission removed']);
    }

    private function authorizeAdmin($collection)
    {
        $userId = auth()->id();

        if (auth()->user() && auth()->user()->isAdmin()) {
            return true;
        }

        if (intval($collection->created_by) === intval($userId)) {
            return true;
        }

        abort(403, 'Unauthorized action.');
    }

    private function authorizeView($collection)
    {
        $userId = auth()->id();

        if (auth()->user() && auth()->user()->isAdmin()) {
            return true;
        }

        if (intval($collection->created_by) === intval($userId)) {
            return true;
        }

        if ($collection->members()->where('user_id', $userId)->exists()) {
            return true;
        }

        abort(403, 'Unauthorized access.');
    }
}
