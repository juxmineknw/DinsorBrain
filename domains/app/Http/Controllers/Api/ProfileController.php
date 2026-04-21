<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class ProfileController extends Controller
{
    public function update(Request $request)
    {
        $user = $request->user();

        $validated = $request->validate([
            'first_name' => 'nullable|string|max:255',
            'last_name' => 'nullable|string|max:255',
            'role' => 'nullable|string|max:255',
            'department_id' => 'nullable|exists:departments,id',
            'phone' => 'nullable|string|max:20',
            'location' => 'nullable|string|max:255',
            'bio' => 'nullable|string|max:500',
            // 'avatar' => 'nullable|string' // Avatar upload usually handled separately or as a URL string
        ]);

        $user->update($validated);

        // Update main name if both first and last exist
        if ($request->has('first_name') || $request->has('last_name')) {
            $firstName = $request->input('first_name', $user->first_name);
            $lastName = $request->input('last_name', $user->last_name);
            $user->name = trim("$firstName $lastName");
            $user->save();
        }

        return response()->json([
            'message' => 'Profile updated successfully',
            'user' => $user
        ]);
    }

    public function updateAvatar(Request $request)
    {
        $request->validate([
            'avatar' => 'required|image|max:2048', // 2MB Max
        ]);

        $user = $request->user();

        if ($request->hasFile('avatar')) {
            $path = $request->file('avatar')->store('avatars', 'public');
            // Assuming storage link is set up, or return full URL
            $url = asset('storage/' . $path);
            // Or if using S3/Cloudinary, adjust accordingly. 
            // For local relative path:
            $user->avatar = '/storage/' . $path;
            $user->save();

            return response()->json(['url' => $user->avatar]);
        }

        return response()->json(['message' => 'No file uploaded'], 400);
    }
}
