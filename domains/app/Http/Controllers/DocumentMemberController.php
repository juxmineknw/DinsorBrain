<?php

namespace App\Http\Controllers;

use App\Models\Document;
use App\Models\User;
use Illuminate\Http\Request;

class DocumentMemberController extends Controller
{
    /**
     * List members of a document.
     */
    public function index($documentId)
    {
        $document = Document::with(['createdBy', 'collection.createdBy'])->findOrFail($documentId);

        // Authorization: Only members or collection owner can see members
        $this->authorizeView($document);

        $members = $document->members()->get()->map(function ($user) {
            return [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'avatar' => $user->avatar,
                'role' => $user->pivot->role,
                'joined_at' => $user->pivot->created_at,
            ];
        });

        // Add Collection Owner at top (as owner)
        if ($document->collection && $document->collection->createdBy) {
            $collectionOwner = $document->collection->createdBy;
            if (!$members->contains('id', $collectionOwner->id)) {
                $members->prepend([
                    'id' => $collectionOwner->id,
                    'name' => $collectionOwner->name,
                    'email' => $collectionOwner->email,
                    'avatar' => $collectionOwner->avatar,
                    'role' => 'owner', // Collection owner = Document owner
                    'is_collection_owner' => true,
                    'joined_at' => $document->collection->created_at,
                ]);
            }
        }

        // Add Document Creator if different from collection owner
        if ($document->createdBy) {
            $creator = $document->createdBy;
            $collectionOwnerId = $document->collection?->created_by;

            if ($creator->id !== $collectionOwnerId && !$members->contains('id', $creator->id)) {
                // Add creator with special badge but inherit collection role
                $existingMember = $members->firstWhere('id', $creator->id);
                if (!$existingMember) {
                    $members->push([
                        'id' => $creator->id,
                        'name' => $creator->name,
                        'email' => $creator->email,
                        'avatar' => $creator->avatar,
                        'role' => 'creator', // Special role to display badge
                        'is_creator' => true,
                        'joined_at' => $document->created_at,
                    ]);
                }
            } else {
                // Mark existing member as creator
                $members = $members->map(function ($m) use ($creator) {
                    if ($m['id'] === $creator->id) {
                        $m['is_creator'] = true;
                    }
                    return $m;
                });
            }
        }

        return response()->json($members);
    }

    /**
     * Invite a user to the document.
     */
    public function store(Request $request, $documentId)
    {
        $request->validate([
            'email' => 'required_without:user_id|email',
            'user_id' => 'required_without:email|exists:users,id',
            'role' => 'required|in:viewer,commenter,editor,manager',
        ]);

        $document = Document::with('collection')->findOrFail($documentId);

        // Authorization: Only collection owner or document admin can invite
        $this->authorizeAdmin($document);

        if ($request->has('user_id')) {
            $user = User::find($request->user_id);
        } else {
            $user = User::where('email', $request->email)->first();
        }

        if (!$user) {
            return response()->json(['message' => 'User not found'], 404);
        }

        // Cannot invite collection owner (already has full access)
        if ($document->collection && $user->id === $document->collection->created_by) {
            return response()->json(['message' => 'Cannot invite the collection owner'], 422);
        }

        if ($document->members()->where('user_id', $user->id)->exists()) {
            return response()->json(['message' => 'User is already a member'], 422);
        }

        $document->members()->attach($user->id, ['role' => $request->role]);

        // Notify the invited user
        \App\Models\Notification::notify(
            $user->id,
            'member_added',
            'Shared with you: ' . $document->title,
            auth()->user()->name . ' shared "' . $document->title . '" with you as ' . $request->role,
            '/doc/' . $document->id,
            [
                'document_id' => $document->id,
                'document_title' => $document->title,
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
    public function update(Request $request, $documentId, $userId)
    {
        $request->validate([
            'role' => 'required|in:viewer,commenter,editor,manager',
        ]);

        $document = Document::with('collection')->findOrFail($documentId);

        // Authorization: Only collection owner or document admin can update roles
        $this->authorizeAdmin($document);

        // Cannot change collection owner's role
        if ($document->collection && $userId == $document->collection->created_by) {
            return response()->json(['message' => 'Cannot change collection owner role'], 403);
        }

        $document->members()->updateExistingPivot($userId, ['role' => $request->role]);

        // Notify user about role change
        \App\Models\Notification::notify(
            $userId,
            'permission_changed',
            'Permission updated',
            'Your role on "' . $document->title . '" changed to ' . $request->role,
            '/doc/' . $document->id,
            [
                'document_id' => $document->id,
                'document_title' => $document->title,
                'new_role' => $request->role,
                'triggered_by_user_id' => auth()->id(),
                'user_name' => auth()->user()->name
            ]
        );

        return response()->json(['message' => 'Role updated']);
    }

    /**
     * Remove a member.
     */
    public function destroy($documentId, $userId)
    {
        $document = Document::with('collection')->findOrFail($documentId);

        // Authorization check
        $currentUserId = auth()->id();
        if ($currentUserId != $userId) {
            $this->authorizeAdmin($document);
        }

        // Cannot remove collection owner
        if ($document->collection && $userId == $document->collection->created_by) {
            return response()->json(['message' => 'Cannot remove collection owner'], 403);
        }

        $document->members()->detach($userId);

        return response()->json(['message' => 'Member removed']);
    }

    // --- Helpers ---

    // Check if user is collection owner or document admin
    private function authorizeAdmin($document)
    {
        $userId = auth()->id();

        // Admin Bypass
        if (auth()->user() && auth()->user()->isAdmin()) {
            return true;
        }

        // Collection owner has full access
        if ($document->collection && intval($document->collection->created_by) === intval($userId)) {
            return true;
        }

        // Document creator has full access ONLY in their own collection or standalone docs
        if (intval($document->created_by) === intval($userId)) {
            if (!$document->collection || intval($document->collection->created_by) === intval($userId)) {
                return true;
            }
            // In someone else's collection, creator doesn't auto-get manage_permissions
        }

        // Check document-level manager
        $member = $document->members()->where('user_id', $userId)->first();
        if ($member && $member->pivot->role === 'manager') {
            return true;
        }

        // Check collection-level manager/owner
        if ($document->collection) {
            $collectionMember = $document->collection->members()->where('user_id', $userId)->first();
            if ($collectionMember && in_array($collectionMember->pivot->role, ['manager', 'owner'])) {
                return true;
            }
        }

        abort(403, 'Only the owner, manager, or document creator can manage permissions.');
    }

    // Check if user can view document members
    private function authorizeView($document)
    {
        $userId = auth()->id();

        // Admin Bypass
        if (auth()->user() && auth()->user()->isAdmin()) {
            return true;
        }

        // Collection owner
        if ($document->collection && intval($document->collection->created_by) === intval($userId)) {
            return true;
        }

        // Document member
        if ($document->members()->where('user_id', $userId)->exists()) {
            return true;
        }

        // Collection member
        if ($document->collection && $document->collection->members()->where('user_id', $userId)->exists()) {
            return true;
        }

        abort(403, 'Unauthorized access.');
    }
}
