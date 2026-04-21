<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class UploadController extends Controller
{
    public function store(Request $request)
    {
        $request->validate([
            'file' => 'required|file|max:512000',
            'type' => 'required|in:image,video',
        ]);

        $file = $request->file('file');
        $type = $request->input('type');

        // Validate MIME type based on declared type
        if ($type === 'image' && !Str::startsWith($file->getMimeType(), 'image/')) {
            return response()->json(['message' => 'Invalid image file'], 422);
        }

        if ($type === 'video' && !Str::startsWith($file->getMimeType(), 'video/')) {
            return response()->json(['message' => 'Invalid video file'], 422);
        }

        $path = $file->store('uploads/' . $type . 's', 'public');

        // DEBUG: Write to public folder
        try {
            $debugParams = [
                'path' => $path,
                'full_path' => storage_path('app/public/' . $path),
                'exists' => file_exists(storage_path('app/public/' . $path)),
                'public_path' => public_path(),
                'storage_path_config' => config('filesystems.disks.public.root'),
            ];
            file_put_contents(public_path('upload_debug.txt'), json_encode($debugParams));
        } catch (\Exception $e) {
            // ignore
        }

        // Return relative path for Nuxt proxy to handle
        // Nuxt is configured to proxy /storage/** to the backend
        $url = '/storage/' . $path;

        return response()->json([
            'url' => $url,
            'fileName' => $file->getClientOriginalName(),
            'mimeType' => $file->getMimeType(),
        ]);
    }
}
