<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Models\Invite;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class MemberController extends Controller
{
    /**
     * Update member role.
     */
    public function update(Request $request, $id)
    {
        $user = User::findOrFail($id);
        $currentUser = $request->user();

        // Check if current user has permission to update roles
        // Assuming 'admin' or 'owner' can update roles
        if (!($currentUser->status === 'admin' || $currentUser->status === 'owner' || $currentUser->is_owner)) {
            return response()->json(['message' => 'Unauthorized'], 403);
        }

        // Prevent updating own role via this endpoint if needed, or allow it
        // Prevent changing Owner's role
        if ($user->is_owner) {
            return response()->json(['message' => 'Cannot change owner role'], 403);
        }

        $validated = $request->validate([
            'status' => 'required|in:member,lead,admin',
        ]);

        $user->status = $validated['status'];
        // Align 'role' column if it exists in DB schema with 'status'
        $user->role = $validated['status'];
        $user->save();

        return response()->json($user);
    }

    /**
     * Remove member.
     */
    public function destroy(Request $request, $id)
    {
        $user = User::findOrFail($id);
        $currentUser = $request->user();

        if (!($currentUser->status === 'admin' || $currentUser->status === 'owner' || $currentUser->is_owner)) {
            return response()->json(['message' => 'Unauthorized'], 403);
        }

        if ($user->is_owner) {
            return response()->json(['message' => 'Cannot remove owner'], 403);
        }

        $user->delete();

        return response()->json(['message' => 'Member removed']);
    }
}
