<?php

namespace App\Http\Controllers;

use App\Models\Hotel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

class HotelController extends Controller
{
    public function index(Request $request)
    {
        try {
            $query = Hotel::query();

            if ($request->has('department_id')) {
                $query->where('department_id', $request->department_id);
            }

            if ($request->has('collection_id')) {
                $collectionId = $request->collection_id;
                if (is_string($collectionId) && str_starts_with($collectionId, 'dept_')) {
                    $query->where('department_id', str_replace('dept_', '', $collectionId));
                }
            }

            return $query->orderBy('id', 'desc')->get();
        } catch (\Exception $e) {
            return response()->json([
                'message' => 'Error fetching hotels',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    public function store(Request $request)
    {
        Log::info('Hotel Store Request:', $request->all());

        try {
            $validated = $request->validate([
                'name' => 'required|string|max:255',
                'name_th' => 'nullable|string|max:255',
                'description' => 'nullable|string',
                'address' => 'nullable|string',
                'province' => 'nullable|string|max:255',
                'star_rating' => 'nullable|integer|min:1|max:5',
                'phone' => 'nullable|string|max:50',
                'email' => 'nullable|email|max:255',
                'website' => 'nullable|string|max:500',
                'price_min' => 'nullable|numeric|min:0',
                'price_max' => 'nullable|numeric|min:0',
                'room_types' => 'nullable',
                'facilities' => 'nullable',
                'contact' => 'nullable',
                'custom_fields' => 'nullable',
                'category_id' => 'nullable|integer',
                'cover' => 'nullable|image|max:5120',
                'logo' => 'nullable|image|max:2048',
                'department_id' => 'nullable',
            ]);

            $data = $request->except(['cover', 'logo', 'photos']);

            // Decode JSON strings
            foreach (['room_types', 'facilities', 'contact', 'custom_fields'] as $field) {
                if (isset($data[$field]) && is_string($data[$field])) {
                    $decoded = json_decode($data[$field], true);
                    if (json_last_error() === JSON_ERROR_NONE) {
                        $data[$field] = $decoded;
                    }
                }
            }

            // Handle file uploads
            if ($request->hasFile('cover')) {
                $data['cover'] = $request->file('cover')->store('hotels/covers', 'public');
            }

            if ($request->hasFile('logo')) {
                $data['logo'] = $request->file('logo')->store('hotels/logos', 'public');
            }

            // Handle multiple photo uploads
            $photos = [];
            if ($request->hasFile('photos')) {
                foreach ($request->file('photos') as $photo) {
                    $photos[] = $photo->store('hotels/photos', 'public');
                }
            }
            $data['photos'] = $photos;

            $hotel = Hotel::create($data);

            Cache::forget('hotels_list');

            return response()->json([
                'message' => 'Hotel added successfully!',
                'data' => $hotel
            ], 201);
        } catch (ValidationException $e) {
            return response()->json([
                'message' => 'Validation failed',
                'errors' => $e->errors()
            ], 422);
        } catch (\Exception $e) {
            Log::error('Hotel Store Error:', [
                'message' => $e->getMessage(),
                'file' => $e->getFile(),
                'line' => $e->getLine(),
            ]);
            return response()->json([
                'message' => 'Failed to add hotel.',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    public function show($id)
    {
        return Hotel::findOrFail($id);
    }

    public function update(Request $request, $id)
    {
        $hotel = Hotel::findOrFail($id);

        $validated = $request->validate([
            'name' => 'sometimes|required|string|max:255',
            'name_th' => 'nullable|string|max:255',
            'description' => 'nullable|string',
            'address' => 'nullable|string',
            'province' => 'nullable|string|max:255',
            'star_rating' => 'nullable|integer|min:1|max:5',
            'phone' => 'nullable|string|max:50',
            'email' => 'nullable|email|max:255',
            'website' => 'nullable|string|max:500',
            'price_min' => 'nullable|numeric|min:0',
            'price_max' => 'nullable|numeric|min:0',
            'room_types' => 'nullable',
            'facilities' => 'nullable',
            'contact' => 'nullable',
            'custom_fields' => 'nullable',
            'category_id' => 'nullable|integer',
            'cover' => 'nullable|image|max:5120',
            'logo' => 'nullable|image|max:2048',
            'department_id' => 'nullable',
        ]);

        $data = $request->except(['cover', 'logo', 'photos']);

        // Decode JSON strings
        foreach (['room_types', 'facilities', 'contact', 'custom_fields'] as $field) {
            if (isset($data[$field]) && is_string($data[$field])) {
                $decoded = json_decode($data[$field], true);
                if (json_last_error() === JSON_ERROR_NONE) {
                    $data[$field] = $decoded;
                }
            }
        }

        // Handle file uploads
        if ($request->hasFile('cover')) {
            $data['cover'] = $request->file('cover')->store('hotels/covers', 'public');
        }

        if ($request->hasFile('logo')) {
            $data['logo'] = $request->file('logo')->store('hotels/logos', 'public');
        }

        // Handle multiple photo uploads (append to existing)
        if ($request->hasFile('photos')) {
            $existingPhotos = $hotel->photos ?? [];
            foreach ($request->file('photos') as $photo) {
                $existingPhotos[] = $photo->store('hotels/photos', 'public');
            }
            $data['photos'] = $existingPhotos;
        }

        $hotel->update($data);

        Cache::forget('hotels_list');

        return response()->json([
            'message' => 'Hotel updated successfully!',
            'data' => $hotel
        ]);
    }

    public function deletePhoto($id, $index)
    {
        $hotel = Hotel::findOrFail($id);
        $photos = $hotel->photos ?? [];

        if (isset($photos[$index])) {
            array_splice($photos, $index, 1);
            $hotel->photos = $photos;
            $hotel->save();

            return response()->json([
                'message' => 'Photo deleted successfully',
                'photos' => $photos
            ]);
        }

        return response()->json(['message' => 'Photo not found'], 404);
    }

    public function destroy($id)
    {
        try {
            $hotel = Hotel::findOrFail($id);
            $hotelName = $hotel->name;
            $hotel->delete();

            \App\Models\ActivityLog::log(
                Hotel::class,
                $hotel->id,
                'trashed',
                "Trashed hotel: $hotelName"
            );

            Cache::forget('hotels_list');

            return response()->json(['message' => 'Hotel trashed successfully']);
        } catch (\Exception $e) {
            return response()->json([
                'message' => 'Failed to delete hotel',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    public function trash()
    {
        $hotels = Hotel::onlyTrashed()
            ->with(['deletedBy:id,name,avatar'])
            ->orderBy('deleted_at', 'desc')
            ->get()
            ->map(function ($hotel) {
                if ($hotel->deletedBy) {
                    $hotel->deleted_by_user = [
                        'id' => $hotel->deletedBy->id,
                        'name' => $hotel->deletedBy->name,
                        'avatar' => $hotel->deletedBy->avatar
                    ];
                }
                return $hotel;
            });

        return response()->json($hotels);
    }

    public function restore($id)
    {
        $hotel = Hotel::onlyTrashed()->findOrFail($id);
        $hotel->restore();
        Cache::forget('hotels_list');
        return response()->json(['message' => 'Hotel restored successfully']);
    }

    public function forceDelete($id)
    {
        $hotel = Hotel::onlyTrashed()->findOrFail($id);

        if ($hotel->cover) {
            \Illuminate\Support\Facades\Storage::disk('public')->delete($hotel->cover);
        }
        if ($hotel->logo) {
            \Illuminate\Support\Facades\Storage::disk('public')->delete($hotel->logo);
        }
        if ($hotel->photos) {
            foreach ($hotel->photos as $photo) {
                \Illuminate\Support\Facades\Storage::disk('public')->delete($photo);
            }
        }

        $hotel->forceDelete();
        Cache::forget('hotels_list');

        return response()->json(['message' => 'Hotel permanently deleted']);
    }
}
