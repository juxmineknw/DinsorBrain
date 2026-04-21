<?php

namespace App\Http\Controllers;

use App\Models\Team;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\Cache;

class TeamController extends Controller
{
    /**
     * Check if current user can manage the team.
     * Admin can manage all teams, Lead can manage their own team.
     */
    private function authorizeTeamManagement($teamId)
    {
        $user = auth()->user();

        // Admin can manage all teams
        if ($user->isAdmin()) {
            return true;
        }

        // Lead can manage their own team
        if ($user->isLead() && $user->team_id == $teamId) {
            return true;
        }

        abort(403, 'You do not have permission to manage this team.');
    }

    /**
     * Check if user is admin (for team creation/deletion).
     */
    private function authorizeAdmin()
    {
        if (!auth()->user()->isAdmin()) {
            abort(403, 'Only admins can perform this action.');
        }
    }

    /**
     * Get all teams with user counts.
     * Admin sees all, Lead sees only their team.
     */
    public function index()
    {
        $user = auth()->user();

        if ($user->isAdmin()) {
            return Cache::remember('teams', 600, function () {
                return Team::withCount(['users', 'leads', 'members'])
                    ->orderBy('name')
                    ->get();
            });
        }

        // Lead/Member only sees their own team
        if ($user->team_id) {
            return Team::withCount(['users', 'leads', 'members'])
                ->where('id', $user->team_id)
                ->get();
        }

        return [];
    }

    /**
     * Create a new team. Admin only.
     */
    public function store(Request $request)
    {
        $this->authorizeAdmin();

        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'description' => 'nullable|string',
            'color' => 'nullable|string|max:20',
        ]);

        $validated['slug'] = Str::slug($validated['name']);

        $team = Team::create($validated);
        Cache::forget('teams');

        // Log activity
        \App\Models\ActivityLog::log(
            Team::class,
            $team->id,
            'created',
            $team->name
        );

        return response()->json($team, 201);
    }

    /**
     * Get a specific team with users.
     */
    public function show($id)
    {
        $this->authorizeTeamManagement($id);

        $team = Team::with([
            'users' => function ($q) {
                $q->select('id', 'name', 'email', 'avatar', 'status', 'role', 'team_id')
                    ->orderByRaw("FIELD(status, 'lead', 'member')")
                    ->orderBy('name');
            }
        ])->findOrFail($id);

        return $team;
    }

    /**
     * Update a team. Admin only.
     */
    public function update(Request $request, $id)
    {
        $this->authorizeAdmin();

        $team = Team::findOrFail($id);

        $validated = $request->validate([
            'name' => 'sometimes|required|string|max:255',
            'description' => 'nullable|string',
            'color' => 'nullable|string|max:20',
        ]);

        if (isset($validated['name']) && $validated['name'] !== $team->name) {
            $validated['slug'] = Str::slug($validated['name']);
        }

        $team->update($validated);
        Cache::forget('teams');

        // Log activity
        \App\Models\ActivityLog::log(
            Team::class,
            $team->id,
            'updated',
            $team->name
        );

        return $team;
    }

    /**
     * Delete a team. Admin only.
     */
    public function destroy($id)
    {
        $this->authorizeAdmin();

        $team = Team::findOrFail($id);

        // Remove team_id from users (they become unassigned)
        User::where('team_id', $id)->update(['team_id' => null]);

        $teamName = $team->name;
        $team->delete();
        Cache::forget('teams');

        // Log activity
        \App\Models\ActivityLog::log(
            Team::class,
            $id,
            'deleted',
            $teamName
        );

        return response()->json(['message' => 'Team deleted successfully']);
    }

    /**
     * Add a user to a team. Admin or Lead of that team.
     */
    public function addUser(Request $request, $teamId)
    {
        $this->authorizeTeamManagement($teamId);

        $validated = $request->validate([
            'user_id' => 'required|exists:users,id',
            'status' => 'sometimes|in:lead,member',
        ]);

        // Lead cannot promote others to Lead (only Admin can)
        $currentUser = auth()->user();
        if (!$currentUser->isAdmin() && isset($validated['status']) && $validated['status'] === 'lead') {
            abort(403, 'Only admins can assign Lead role.');
        }

        $user = User::findOrFail($validated['user_id']);
        $user->team_id = $teamId;

        if (isset($validated['status'])) {
            $user->status = $validated['status'];
        } else {
            $user->status = 'member'; // Default to member
        }

        $user->save();
        Cache::forget('teams');

        // Log activity (log as team action with user info in metadata)
        $team = Team::find($teamId);
        \App\Models\ActivityLog::log(
            Team::class,
            $teamId,
            'member_added',
            $team ? $team->name : 'Team',
            ['added_user' => $user->name, 'added_user_id' => $user->id]
        );

        return response()->json(['message' => 'User added to team']);
    }

    /**
     * Remove a user from a team. Admin or Lead of that team.
     */
    public function removeUser($teamId, $userId)
    {
        $this->authorizeTeamManagement($teamId);

        $currentUser = auth()->user();

        // Lead cannot remove themselves or other leads (Admin can)
        $targetUser = User::findOrFail($userId);
        if (!$currentUser->isAdmin() && $targetUser->status === 'lead') {
            abort(403, 'Only admins can remove Lead members.');
        }

        $user = User::where('id', $userId)
            ->where('team_id', $teamId)
            ->firstOrFail();

        $user->team_id = null;
        $user->status = 'member'; // Reset to member
        $user->save();

        // Log activity
        $team = Team::find($teamId);
        \App\Models\ActivityLog::log(
            Team::class,
            $teamId,
            'member_removed',
            $team ? $team->name : 'Team',
            ['removed_user' => $user->name, 'removed_user_id' => $user->id]
        );

        Cache::forget('teams');

        return response()->json(['message' => 'User removed from team']);
    }

    /**
     * Update user's role in team (lead/member). Admin only.
     */
    public function updateUserRole(Request $request, $teamId, $userId)
    {
        $this->authorizeAdmin(); // Only admin can change roles

        $validated = $request->validate([
            'status' => 'required|in:lead,member',
        ]);

        $user = User::where('id', $userId)
            ->where('team_id', $teamId)
            ->firstOrFail();

        $user->status = $validated['status'];
        $user->save();

        Cache::forget('teams');

        return response()->json(['message' => 'User role updated']);
    }
}

