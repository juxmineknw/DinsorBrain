<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use App\Models\User;
use App\Models\ActivityLog;

class AuthController extends Controller
{
    public function login(Request $request)
    {
        $credentials = $request->validate([
            'email' => 'required|email',
            'password' => 'required',
        ]);

        $user = User::where('email', $request->email)->first();

        if ($user && \Illuminate\Support\Facades\Hash::check($request->password, $user->password)) {
            $token = $user->createToken('auth_token')->plainTextToken;

            // Log login activity — always store a meaningful avatar
            $avatar = $user->avatar
                ? $user->avatar
                : 'https://api.dicebear.com/7.x/avataaars/svg?seed=' . urlencode($user->name);

            ActivityLog::log(
                User::class,
                $user->id,
                'login',
                $user->name,
                null,
                [
                    'ip' => $request->ip(),
                    'user_agent' => $request->userAgent(),
                    'avatar' => $avatar
                ],
                $user->id
            );

            return response()->json([
                'message' => 'Login successful',
                'access_token' => $token,
                'user' => $user
            ], 200);
        }

        return response()->json([
            'message' => 'อีเมลหรือรหัสผ่านไม่ถูกต้อง'
        ], 401);
    }
    public function register(Request $request)
    {
        $fields = $request->validate([
            'name' => 'required|string',
            'first_name' => 'nullable|string',
            'last_name' => 'nullable|string',
            'email' => 'required|string|unique:users,email',
            'phone' => 'nullable|string',
            'role' => 'nullable|string', // Job position
            'password' => 'required|string|confirmed'
        ]);

        $user = User::create([
            'name' => $fields['name'],
            'first_name' => $fields['first_name'] ?? null,
            'last_name' => $fields['last_name'] ?? null,
            'email' => $fields['email'],
            'phone' => $fields['phone'] ?? null,
            'role' => $fields['role'] ?? null,
            'password' => bcrypt($fields['password']),
        ]);

        return response()->json([
            'message' => 'User created successfully',
            'user' => $user
        ], 201);
    }

    public function createUser(Request $request)
    {
        // Require Admin
        if (!auth()->user() || !auth()->user()->isAdmin()) {
            return response()->json(['message' => 'Unauthorized'], 403);
        }

        $fields = $request->validate([
            'name' => 'required|string',
            'email' => 'required|string|unique:users,email',
            'password' => 'required|string|min:6', // Admin sets password directly
            'status' => 'sometimes|in:member,admin'
        ]);

        $user = User::create([
            'name' => $fields['name'],
            'email' => $fields['email'],
            'password' => bcrypt($fields['password']),
            'status' => $fields['status'] ?? 'member',
            'email_verified_at' => now(), // Auto verify for admin created users
        ]);

        return response()->json([
            'message' => 'User created successfully',
            'user' => $user
        ], 201);
    }
    public function logoutAllDevices(Request $request)
    {
        $user = $request->user();
        if ($user) {
            $user->tokens()->delete();

            \App\Models\ActivityLog::log(
                \App\Models\User::class,
                $user->id,
                'logout_all_devices',
                $user->name,
                null,
                ['ip' => $request->ip()],
                $user->id
            );

            return response()->json(['message' => 'Successfully logged out from all devices']);
        }

        return response()->json(['message' => 'Unauthorized'], 401);
    }
}
