<?php

namespace App\Http\Controllers;

use App\Models\Collection;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class CollectionMemberController extends Controller
{
    /**
     * List members of a collection.
     */
    public function index($collectionId)
    {
        $collection = Collection::with('createdBy')->findOrFail($collectionId);

        // Authorization: Only members or owner can see members
        $this->authorizeView($collection);

        $members = $collection->members()->get()->map(function ($user) {
            return [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'avatar' => $user->avatar,
                'role' => $user->pivot->role,
                'joined_at' => $user->pivot->created_at,
            ];
        });

        // Add owner to the list if not already there (though usually owner isn't in pivot, but let's handle UI consistency)
        $owner = $collection->createdBy;
        if ($owner) {
            // Check if owner is already in members (unlikely if logic is correct)
            if (!$members->contains('id', $owner->id)) {
                $members->prepend([
                    'id' => $owner->id,
                    'name' => $owner->name,
                    'email' => $owner->email,
                    'avatar' => $owner->avatar,
                    'role' => 'owner', // Special role for display
                    'joined_at' => $collection->created_at,
                ]);
            }
        }

        return response()->json($members);
    }

    /**
     * Invite a user to the collection.
     */
    public function store(Request $request, $collectionId)
    {
        $request->validate([
            'email' => 'required_without:user_id|email',
            'user_id' => 'required_without:email|exists:users,id',
            'role' => 'required|in:viewer,commenter,editor,manager',
        ]);

        $collection = Collection::findOrFail($collectionId);

        // Authorization: Only owner or admin can invite
        $this->authorizeAdmin($collection);

        if ($request->has('user_id')) {
            $user = User::find($request->user_id);
        } else {
            $user = User::where('email', $request->email)->first();
        }

        if (!$user) {
            return response()->json(['message' => 'User not found'], 404);
        }

        if ($user->id === $collection->created_by) {
            return response()->json(['message' => 'Cannot invite the owner'], 422);
        }

        if ($collection->members()->where('user_id', $user->id)->exists()) {
            return response()->json(['message' => 'User is already a member'], 422);
        }

        $collection->members()->attach($user->id, ['role' => $request->role]);

        // Notify the invited user
        \App\Models\Notification::notify(
            $user->id,
            'member_added',
            'Added to ' . $collection->name,
            auth()->user()->name . ' added you as ' . $request->role . ' to "' . $collection->name . '"',
            '/collection/' . $collection->id,
            [
                'collection_id' => $collection->id,
                'collection_name' => $collection->name,
                'role' => $request->role,
                'triggered_by_user_id' => auth()->id(),
                'user_name' => auth()->user()->name,
                'user_avatar' => auth()->user()->avatar
            ]
        );

        return response()->json(['message' => 'Member added successfully']);
    }

    /**
     * Update a member's role.
     */
    public function update(Request $request, $collectionId, $userId)
    {
        $request->validate([
            'role' => 'required|in:viewer,commenter,editor,manager',
        ]);

        $collection = Collection::findOrFail($collectionId);

        // Authorization: Only owner or admin can update roles
        $this->authorizeAdmin($collection);

        // Cannot change owner's role
        if ($userId == $collection->created_by) {
            return response()->json(['message' => 'Cannot change owner role'], 403);
        }

        $collection->members()->updateExistingPivot($userId, ['role' => $request->role]);

        return response()->json(['message' => 'Role updated']);
    }

    /**
     * Remove a member.
     */
    public function destroy($collectionId, $userId)
    {
        $collection = Collection::findOrFail($collectionId);

        // Authorization: Only owner or admin can remove members
        // Or user removing themselves (leave collection)
        $currentUserId = auth()->id();
        if ($currentUserId != $userId) {
            $this->authorizeAdmin($collection);
        }

        if ($userId == $collection->created_by) {
            return response()->json(['message' => 'Cannot remove owner'], 403);
        }

        $collection->members()->detach($userId);

        return response()->json(['message' => 'Member removed']);
    }

    // --- Helpers (Should be Policies ideally) ---

    // Check if user is owner (creator) or system admin
    private function authorizeAdmin($collection)
    {
        $userId = auth()->id();

        // Admin Bypass
        if (auth()->user() && auth()->user()->isAdmin()) {
            return true;
        }

        if ($collection->created_by === $userId)
            return true;

        abort(403, 'Only the collection creator or admin can manage permissions.');
    }

    // Check if user is member (for viewing list)
    private function authorizeView($collection)
    {
        $userId = auth()->id();

        // Admin Bypass
        if (auth()->user() && auth()->user()->isAdmin()) {
            return true;
        }

        if ($collection->created_by === $userId)
            return true;
        if ($collection->members()->where('user_id', $userId)->exists())
            return true;

        abort(403, 'Unauthorized access.');
    }
}
