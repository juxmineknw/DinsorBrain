<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\Request;

class UserController extends Controller
{
    /**
     * Search users by name or email
     */
    public function search(Request $request)
    {
        $query = $request->input('q');

        if (!$query) {
            $users = User::select('id', 'name', 'email', 'avatar')
                ->limit(20)
                ->get();
            return response()->json($users);
        }

        $users = User::where('name', 'like', "%{$query}%")
            ->orWhere('email', 'like', "%{$query}%")
            ->select('id', 'name', 'email', 'avatar')
            ->limit(10)
            ->get();

        return response()->json($users);
    }
}
