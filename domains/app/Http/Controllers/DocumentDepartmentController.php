<?php

namespace App\Http\Controllers;

use App\Models\Department;
use App\Models\Document;
use Illuminate\Http\Request;

class DocumentDepartmentController extends Controller
{
    /**
     * List departments with access to a document.
     */
    public function index($documentId)
    {
        $document = Document::findOrFail($documentId);
        $this->authorizeView($document);

        $departments = $document->departments->map(function ($dept) {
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
    public function store(Request $request, $documentId)
    {
        $request->validate([
            'department_id' => 'required|exists:departments,id',
            'permission' => 'required|in:view,comment,edit,manager',
        ]);

        $document = Document::findOrFail($documentId);
        $this->authorizeAdmin($document);

        if ($document->departments()->where('departments.id', $request->department_id)->exists()) {
            $document->departments()->updateExistingPivot($request->department_id, [
                'permission' => $request->permission
            ]);
        } else {
            $document->departments()->attach($request->department_id, [
                'permission' => $request->permission
            ]);
        }

        return response()->json(['message' => 'Permission updated successfully']);
    }

    /**
     * Remove a department's access.
     */
    public function destroy($documentId, $departmentId)
    {
        $document = Document::findOrFail($documentId);
        $this->authorizeAdmin($document);
        $document->departments()->detach($departmentId);
        return response()->json(['message' => 'Permission removed']);
    }

    private function authorizeAdmin($document)
    {
        $userId = auth()->id();

        if (auth()->user() && auth()->user()->isAdmin()) {
            return true;
        }

        if (intval($document->created_by) === intval($userId)) {
            return true;
        }

        abort(403, 'Unauthorized action.');
    }

    private function authorizeView($document)
    {
        $userId = auth()->id();

        if (auth()->user() && auth()->user()->isAdmin()) {
            return true;
        }

        if ($document->collection && intval($document->collection->created_by) === intval($userId)) {
            return true;
        }

        if (intval($document->created_by) === intval($userId)) {
            return true;
        }

        if ($document->members()->where('user_id', $userId)->exists()) {
            return true;
        }

        if ($document->collection && $document->collection->members()->where('user_id', $userId)->exists()) {
            return true;
        }

        abort(403, 'Unauthorized access.');
    }
}
