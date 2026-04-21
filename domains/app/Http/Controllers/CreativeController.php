<?php

namespace App\Http\Controllers;

use App\Models\CreativeCategory;
use App\Models\CreativeAsset;
use App\Models\SocialFormat;
use App\Models\SocialPlatform;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\Storage;

class CreativeController extends Controller
{
    // ดึงหมวดหมู่ทั้งหมด + นับจำนวนไฟล์
    public function categories(Request $request)
    {
        try {
            $collectionId = $request->query('collection_id');
            $departmentId = $request->query('department_id');

            // Get Root Categories with assets count and children (folders) count
            $query = CreativeCategory::whereNull('parent_id')
                ->withCount('assets')
                ->withCount('children');

            if ($departmentId) {
                $query->where('department_id', $departmentId);
            } elseif ($collectionId) {
                if (is_string($collectionId) && str_starts_with($collectionId, 'dept_')) {
                    $query->where('department_id', str_replace('dept_', '', $collectionId));
                } else {
                    $query->where('collection_id', $collectionId);
                }
            } else {
                $query->whereNull('collection_id')->whereNull('department_id');
            }

            $categories = $query->get();

            // Fetch Root Assets (assets not assigned to any category)
            $assetQuery = CreativeAsset::whereNull('category_id');
            if ($departmentId) {
                $assetQuery->where('department_id', $departmentId);
            } elseif ($collectionId) {
                if (is_string($collectionId) && str_starts_with($collectionId, 'dept_')) {
                    $assetQuery->where('department_id', str_replace('dept_', '', $collectionId));
                } else {
                    $assetQuery->where('collection_id', $collectionId);
                }
            } else {
                $assetQuery->whereNull('collection_id')->whereNull('department_id');
            }
            $rootAssets = $assetQuery->latest()->get();

            // Special case: For 'social' category, count formats and platforms
            $formatCount = 0;
            $platformCount = 0;
            try {
                $formatCount = SocialFormat::count();
                $platformCount = SocialPlatform::count();
            } catch (\Exception $e) {
                // Table might not exist yet, continue without format count
                \Log::warning('SocialFormat/SocialPlatform table might not exist: ' . $e->getMessage());
            }

            $categories = $categories->map(function ($cat) use ($formatCount, $platformCount) {
                if (in_array($cat->slug, ['social', 'social-canvas'])) {
                    $cat->assets_count = $formatCount;
                    $cat->children_count = $platformCount; // Show platforms as folders
                    $cat->folders_count = $platformCount;
                }
                return $cat;
            });

            return response()->json([
                'categories' => $categories,
                'assets' => $rootAssets
            ]);
        } catch (\Exception $e) {
            \Log::error('categories() error: ' . $e->getMessage());
            return response()->json(['message' => 'Database error: ' . $e->getMessage()], 500);
        }
    }

    // Search Assets & Categories
    public function search(Request $request)
    {
        $query = $request->input('q');

        if (!$query) {
            return response()->json([
                'assets' => [],
                'children' => []
            ]);
        }

        $qLower = strtolower($query);

        // Search in Assets
        $assets = CreativeAsset::whereRaw('LOWER(name) LIKE ?', ["%{$qLower}%"])
            ->with('category') // Include category info
            ->latest()
            ->get();

        // Search in Categories
        $categories = CreativeCategory::whereRaw('LOWER(name) LIKE ?', ["%{$qLower}%"])
            ->withCount('assets')
            ->withCount('children')
            ->get();

        // Add dummy category structure for frontend compatibility if needed
        return response()->json([
            'category' => null, // No specific category context for global search
            'assets' => $assets,
            'children' => $categories
        ]);
    }

    // สร้างหมวดหมู่ใหม่
    public function addCategory(Request $request)
    {
        \Log::debug('Category save attempt data:', $request->all());

        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'icon' => 'nullable|string',
            'color' => 'nullable|string',
            'bg' => 'nullable|string',
            'parent_id' => 'nullable|exists:creative_categories,id',
            'collection_id' => 'nullable|exists:collections,id',
            'department_id' => 'nullable|exists:departments,id'
        ]);

        try {
            \Log::info('addCategory called', $request->all());

            $slug = Str::slug($validated['name']);
            if (empty($slug)) {
                $slug = 'cat-' . uniqid();
            }

            // Simple & Robust Unique Slug Generation
            $originalSlug = $slug;
            $count = 1;
            // Check if slug exists (even soft deleted if applicable, though model currently doesn't use it)
            // Using while loop to find first available slot
            while (CreativeCategory::where('slug', $slug)->exists()) {
                $slug = $originalSlug . '-' . $count;
                $count++;
            }

            $category = CreativeCategory::create([
                'name' => $validated['name'],
                'slug' => $slug,
                'icon' => $validated['icon'] ?? 'Layout',
                'color' => $validated['color'] ?? 'text-gray-500',
                'bg' => $validated['bg'] ?? 'bg-gray-50',
                'parent_id' => $validated['parent_id'] ?? null,
                'collection_id' => $validated['collection_id'] ?? null,
                'department_id' => $validated['department_id'] ?? null,
            ]);

            // Log activity
            \App\Models\ActivityLog::log(
                CreativeCategory::class,
                $category->id,
                'created',
                $category->name
            );

            // \Log::info('Category created', ['id' => $category->id]);

            return response()->json($category, 201);
        } catch (\Exception $e) {
            \Log::error('Failed to add category', ['error' => $e->getMessage()]);
            return response()->json(['message' => 'Failed to create category: ' . $e->getMessage()], 500);
        }
    }

    // อัพเดทหมวดหมู่
    public function updateCategory(Request $request, $id)
    {
        \Log::debug('Category update attempt data:', $request->all());

        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'icon' => 'nullable|string',
            'color' => 'nullable|string',
            'bg' => 'nullable|string',
            'collection_id' => 'nullable|exists:collections,id',
            'department_id' => 'nullable|exists:departments,id'
        ]);

        try {
            $category = CreativeCategory::findOrFail($id);

            // Update slug if name changes
            if ($category->name !== $validated['name']) {
                $slug = Str::slug($validated['name']);
                if (empty($slug))
                    $slug = 'cat-' . uniqid();

                // Unique check
                $originalSlug = $slug;
                $count = 1;
                while (CreativeCategory::where('slug', $slug)->where('id', '!=', $id)->exists()) {
                    $slug = $originalSlug . '-' . $count;
                    $count++;
                }
                $category->slug = $slug;
            }

            $category->update([
                'name' => $validated['name'],
                'icon' => $validated['icon'] ?? $category->icon,
                'color' => $validated['color'] ?? $category->color,
                'bg' => $validated['bg'] ?? $category->bg,
                'collection_id' => $validated['collection_id'] ?? $category->collection_id,
                'department_id' => $validated['department_id'] ?? $category->department_id,
            ]);

            // Log activity
            \App\Models\ActivityLog::log(
                CreativeCategory::class,
                $category->id,
                'updated',
                $category->name
            );

            return response()->json($category);
        } catch (\Exception $e) {
            return response()->json(['message' => 'Failed to update category: ' . $e->getMessage()], 500);
        }
    }

    // ลบหมวดหมู่
    public function deleteCategory($id)
    {
        try {
            $category = CreativeCategory::findOrFail($id);

            // Protect Social Canvas (system category) from deletion
            $protectedSlugs = ['social', 'social-canvas', 'social_canvas'];
            if (in_array($category->slug, $protectedSlugs) || $category->is_system) {
                return response()->json(['message' => 'ไม่สามารถลบหมวดหมู่ระบบนี้ได้'], 403);
            }

            $categoryName = $category->name;
            $categoryId = $category->id;
            $category->delete();

            // Log activity
            \App\Models\ActivityLog::log(
                CreativeCategory::class,
                $categoryId,
                'deleted',
                $categoryName
            );

            return response()->json(['message' => 'Category deleted successfully']);
        } catch (\Exception $e) {
            return response()->json(['message' => 'Failed to delete category: ' . $e->getMessage()], 500);
        }
    }

    // ดึง Assets ตาม Category Slug (เช่น templates, logos)
    public function assets($categorySlug)
    {
        $category = CreativeCategory::with('parent')->where('slug', $categorySlug)->firstOrFail();

        // Special case: For social categories, return formats as "assets"
        if (in_array($categorySlug, ['social', 'social-canvas'])) {
            $formats = SocialFormat::with('platformRelation')
                ->orderBy('platform_id')
                ->orderBy('name')
                ->get()
                ->map(function ($format) {
                    return [
                        'id' => $format->id,
                        'name' => $format->name,
                        'platform' => $format->platformRelation ? $format->platformRelation->name : ($format->platform ?? 'Unknown'),
                        'width' => $format->width,
                        'height' => $format->height,
                        'file_type' => 'social/format',
                        'file_path' => null,
                        'thumbnail_path' => null,
                    ];
                });

            return response()->json([
                'category' => $category,
                'assets' => $formats,
                'children' => []
            ]);
        }

        $assets = $category->assets()->latest()->get();
        $children = $category->children()->withCount('assets')->withCount('children')->get();

        return response()->json([
            'category' => $category,
            'assets' => $assets,
            'children' => $children
        ]);
    }

    // อัปโหลดไฟล์ (Asset)
    public function storeAsset(Request $request)
    {
        \Log::info('storeAsset called', [
            'all' => $request->all(),
            'has_file' => $request->hasFile('file'),
            'has_thumbnail' => $request->hasFile('thumbnail'),
        ]);

        try {
            $request->validate([
                'category_id' => 'nullable|exists:creative_categories,id',
                'department_id' => 'nullable|exists:departments,id',
                'collection_id' => 'nullable|exists:collections,id',
                'file' => 'required|file|max:1048576', // Max 1GB for video support
                'thumbnail' => 'nullable|image|max:10240', // Max 10MB
                'name' => 'required|string',
            ]);

            $file = $request->file('file');
            $path = $file->store('creative-assets', 'public');

            // Handle Thumbnail
            $thumbnail_path = null;
            if ($request->hasFile('thumbnail')) {
                $thumbFile = $request->file('thumbnail');
                $thumbPath = $thumbFile->store('creative-thumbnails', 'public');
                $thumbnail_path = '/storage/' . $thumbPath;
            }

            // หา Width/Height ถ้าเป็นรูปภาพ
            $width = null;
            $height = null;
            if (str_starts_with($file->getMimeType(), 'image/')) {
                $imageSize = @getimagesize($file->getRealPath());
                if ($imageSize) {
                    [$width, $height] = $imageSize;
                }
            }

            // Detect MIME type with fallback for Office/Design/Font/Video/Audio files
            $mimeType = $file->getMimeType();
            if ($mimeType === 'application/octet-stream') {
                $extension = strtolower($file->getClientOriginalExtension());
                $mimeMap = [
                    // Documents
                    'pptx' => 'application/vnd.openxmlformats-officedocument.presentationml.presentation',
                    'ppt' => 'application/vnd.ms-powerpoint',
                    'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
                    'doc' => 'application/msword',
                    'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                    'xls' => 'application/vnd.ms-excel',
                    'pdf' => 'application/pdf',
                    // Design
                    'ai' => 'application/illustrator',
                    'eps' => 'application/postscript',
                    'svg' => 'image/svg+xml',
                    'psd' => 'image/vnd.adobe.photoshop',
                    // Fonts
                    'ttf' => 'font/ttf',
                    'otf' => 'font/otf',
                    'woff' => 'font/woff',
                    'woff2' => 'font/woff2',
                    // Video
                    'mp4' => 'video/mp4',
                    'mov' => 'video/quicktime',
                    'avi' => 'video/x-msvideo',
                    'webm' => 'video/webm',
                    'mkv' => 'video/x-matroska',
                    'wmv' => 'video/x-ms-wmv',
                    'flv' => 'video/x-flv',
                    'm4v' => 'video/x-m4v',
                    // Audio
                    'mp3' => 'audio/mpeg',
                    'wav' => 'audio/wav',
                    'ogg' => 'audio/ogg',
                    'm4a' => 'audio/mp4',
                    'aac' => 'audio/aac',
                    'flac' => 'audio/flac',
                    'wma' => 'audio/x-ms-wma',
                    // Archives
                    'zip' => 'application/zip',
                    'rar' => 'application/x-rar-compressed',
                    '7z' => 'application/x-7z-compressed',
                    'tar' => 'application/x-tar',
                    'gz' => 'application/gzip',
                ];
                $mimeType = $mimeMap[$extension] ?? $mimeType;
            }

            $asset = CreativeAsset::create([
                'category_id' => $request->category_id,
                'department_id' => $request->department_id,
                'collection_id' => $request->collection_id,
                'name' => $request->name,
                'description' => $request->description,
                'file_path' => '/storage/' . $path,
                'thumbnail_path' => $thumbnail_path,
                'file_type' => $mimeType,
                'file_size' => $file->getSize(),
                'width' => $width,
                'height' => $height,
            ]);

            // Log activity
            \App\Models\ActivityLog::log(
                CreativeAsset::class,
                $asset->id,
                'created',
                $asset->name
            );

            \Log::info('Asset created successfully', ['asset_id' => $asset->id]);

            return response()->json($asset, 201);
        } catch (\Exception $e) {
            \Log::error('storeAsset failed', [
                'message' => $e->getMessage()
            ]);
            return response()->json(['message' => $e->getMessage()], 500);
        }
    }

    // Create Design (Empty Asset)
    public function storeDesign(Request $request)
    {
        try {
            $request->validate([
                'category_id' => 'required|exists:creative_categories,id',
                'name' => 'required|string',
                'width' => 'required|integer',
                'height' => 'required|integer',
            ]);

            $asset = CreativeAsset::create([
                'category_id' => $request->category_id,
                'name' => $request->name,
                'description' => $request->description,
                'file_path' => null, // Design assets might not have a file initially
                'thumbnail_path' => null, // Can be generated later from canvas
                'file_type' => 'design/canvas', // Special type for internal editor
                'width' => $request->width,
                'height' => $request->height,
            ]);

            return response()->json($asset, 201);
        } catch (\Exception $e) {
            return response()->json(['message' => $e->getMessage()], 500);
        }
    }

    // Get Single Asset
    public function show($id)
    {
        try {
            $asset = CreativeAsset::with('category')->findOrFail($id);
            return response()->json($asset);
        } catch (\Exception $e) {
            return response()->json(['message' => 'Asset not found'], 404);
        }
    }

    // อัพเดท Asset
    public function updateAsset(Request $request, $id)
    {
        $asset = CreativeAsset::findOrFail($id);

        $request->validate([
            'category_id' => 'nullable|exists:creative_categories,id',
            'department_id' => 'nullable|exists:departments,id',
            'collection_id' => 'nullable|exists:collections,id',
            'name' => 'required|string|max:255',
            'description' => 'nullable|string',
            'file' => 'nullable|file|max:1048576' // Max 1GB
        ]);

        $asset->fill($request->only(['name', 'description', 'category_id', 'department_id', 'collection_id']));

        // Handle Duplicate Name on Update (Auto-rename)
        // Check if name or category is changing, or just ensure uniqueness
        $targetCategoryId = $request->category_id ?? $asset->category_id;
        $originalName = $request->name;
        $name = $originalName;
        $counter = 1;

        while (
            CreativeAsset::where('category_id', $targetCategoryId)
                ->where('name', $name)
                ->where('id', '!=', $id) // Exclude self
                ->exists()
        ) {
            $name = $originalName . "($counter)";
            $counter++;
        }
        $updateData['name'] = $name;

        // Handle file replacement
        if ($request->hasFile('file')) {
            // Delete old file
            $oldPath = str_replace('/storage/', '', $asset->file_path);
            Storage::disk('public')->delete($oldPath);

            // Store new file
            $file = $request->file('file');
            $path = $file->store('creative-assets', 'public');

            // Detect MIME type with fallback
            $mimeType = $file->getMimeType();
            if ($mimeType === 'application/octet-stream') {
                $extension = strtolower($file->getClientOriginalExtension());
                $mimeMap = [
                    'pptx' => 'application/vnd.openxmlformats-officedocument.presentationml.presentation',
                    'ppt' => 'application/vnd.ms-powerpoint',
                    'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
                    'doc' => 'application/msword',
                    'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                    'xls' => 'application/vnd.ms-excel',
                    'pdf' => 'application/pdf',
                    'ai' => 'application/illustrator',
                    'eps' => 'application/postscript',
                    'svg' => 'image/svg+xml',
                    'ttf' => 'font/ttf',
                    'otf' => 'font/otf',
                    'woff' => 'font/woff',
                    'woff2' => 'font/woff2',
                ];
                $mimeType = $mimeMap[$extension] ?? $mimeType;
            }

            $updateData['file_path'] = '/storage/' . $path;
            $updateData['file_type'] = $mimeType;
            $updateData['file_size'] = $file->getSize();
        }

        $asset->update($updateData);

        // Log activity
        \App\Models\ActivityLog::log(
            CreativeAsset::class,
            $asset->id,
            'updated',
            $asset->name
        );

        return response()->json($asset);
    }

    // ลบ Asset (Soft Delete - ไปอยู่ใน Trash)
    public function deleteAsset($id)
    {
        $asset = CreativeAsset::findOrFail($id);
        $assetName = $asset->name;

        // Soft delete (ไม่ลบไฟล์จริง เก็บไว้กู้คืน)
        $asset->delete();

        // Log activity
        \App\Models\ActivityLog::log(
            CreativeAsset::class,
            $id,
            'trashed',
            $assetName
        );

        return response()->json(['message' => 'Moved to trash']);
    }

    // ================== Trash Management ==================

    // ดึง Assets ที่ถูกลบ (Trash)
    // ดึง Assets ที่ถูกลบ (Trash)
    public function getTrashedAssets()
    {
        $assets = CreativeAsset::onlyTrashed()
            ->with('category')
            ->latest('deleted_at')
            ->get()
            ->map(function ($asset) {
                // Find who deleted it from logs
                $log = \App\Models\ActivityLog::where('loggable_type', CreativeAsset::class)
                    ->where('loggable_id', $asset->id)
                    ->whereIn('action', ['trashed', 'deleted'])
                    ->latest()
                    ->with('user')
                    ->first();

                $asset->deleted_by_user = $log ? $log->user : null;
                return $asset;
            });

        return response()->json($assets);
    }

    // ดึง Categories ที่ถูกลบ (Trash)
    public function getTrashedCategories()
    {
        $categories = CreativeCategory::onlyTrashed()
            ->latest('deleted_at')
            ->get()
            ->map(function ($cat) {
                // Find who deleted it from logs
                $log = \App\Models\ActivityLog::where('loggable_type', CreativeCategory::class)
                    ->where('loggable_id', $cat->id)
                    ->whereIn('action', ['trashed', 'deleted'])
                    ->latest()
                    ->with('user')
                    ->first();

                $cat->deleted_by_user = $log ? $log->user : null;
                return $cat;
            });

        return response()->json($categories);
    }

    // กู้คืน Asset จาก Trash
    public function restoreAsset($id)
    {
        $asset = CreativeAsset::onlyTrashed()->findOrFail($id);
        $asset->restore();

        \App\Models\ActivityLog::log(
            CreativeAsset::class,
            $id,
            'restored',
            $asset->name
        );

        return response()->json(['message' => 'Asset restored', 'asset' => $asset]);
    }

    // กู้คืน Category จาก Trash
    public function restoreCategory($id)
    {
        $category = CreativeCategory::onlyTrashed()->findOrFail($id);
        $category->restore();

        \App\Models\ActivityLog::log(
            CreativeCategory::class,
            $id,
            'restored',
            $category->name
        );

        return response()->json(['message' => 'Category restored', 'category' => $category]);
    }

    // ลบ Asset ถาวร (Force Delete)
    public function forceDeleteAsset($id)
    {
        $asset = CreativeAsset::onlyTrashed()->findOrFail($id);

        // ลบไฟล์จริงออกจาก Storage
        if ($asset->file_path) {
            $relativePath = str_replace('/storage/', '', $asset->file_path);
            Storage::disk('public')->delete($relativePath);
        }
        if ($asset->thumbnail_path) {
            $thumbPath = str_replace('/storage/', '', $asset->thumbnail_path);
            Storage::disk('public')->delete($thumbPath);
        }

        $assetName = $asset->name;
        $asset->forceDelete();

        \App\Models\ActivityLog::log(
            CreativeAsset::class,
            $id,
            'permanently_deleted',
            $assetName
        );

        return response()->json(['message' => 'Asset permanently deleted']);
    }

    // ลบ Category ถาวร (Force Delete)
    public function forceDeleteCategory($id)
    {
        $category = CreativeCategory::onlyTrashed()->findOrFail($id);
        $categoryName = $category->name;
        $category->forceDelete();

        \App\Models\ActivityLog::log(
            CreativeCategory::class,
            $id,
            'permanently_deleted',
            $categoryName
        );

        return response()->json(['message' => 'Category permanently deleted']);
    }

    // ดึง Formats ทั้งหมด
    public function getFormats()
    {
        $formats = SocialFormat::with('platformRelation')
            ->orderBy('platform_id')
            ->orderBy('name')
            ->get()
            ->map(function ($format) {
                // Include platform data in response
                return [
                    'id' => $format->id,
                    'platform_id' => $format->platform_id,
                    'platform' => $format->platformRelation ? $format->platformRelation->name : ($format->platform ?? 'Unknown'),
                    'name' => $format->name,
                    'width' => $format->width,
                    'height' => $format->height,
                    'unit' => $format->unit,
                    'color' => $format->platformRelation ? $format->platformRelation->color : 'text-gray-500',
                    'bg' => $format->platformRelation ? $format->platformRelation->bg : 'bg-gray-100',
                ];
            });
        return response()->json($formats);
    }

    // เพิ่ม Format ใหม่
    public function addFormat(Request $request)
    {
        \Log::info('addFormat Payload:', $request->all());

        $validated = $request->validate([
            'platform_id' => 'required|exists:social_platforms,id',
            'name' => 'required|string|max:255',
            'width' => 'required|integer|min:1',
            'height' => 'required|integer|min:1',
            'unit' => 'nullable|string|max:10',
        ]);

        $format = SocialFormat::create([
            'platform_id' => $validated['platform_id'],
            'name' => $validated['name'],
            'width' => $validated['width'],
            'height' => $validated['height'],
            'unit' => $validated['unit'] ?? 'px',
        ]);

        $format->load('platformRelation');
        return response()->json($format, 201);
    }

    public function updateFormat(Request $request, $id)
    {
        \Log::info('updateFormat Payload:', $request->all());

        $format = SocialFormat::findOrFail($id);

        $validated = $request->validate([
            'platform_id' => 'required|exists:social_platforms,id',
            'name' => 'required|string|max:255',
            'width' => 'required|integer|min:1',
            'height' => 'required|integer|min:1',
            'unit' => 'nullable|string|max:10',
        ]);

        $format->update([
            'platform_id' => $validated['platform_id'],
            'name' => $validated['name'],
            'width' => $validated['width'],
            'height' => $validated['height'],
            'unit' => $validated['unit'] ?? $format->unit ?? 'px',
        ]);

        $format->load('platformRelation');
        return response()->json($format);
    }

    // ลบ Format
    public function deleteFormat($id)
    {
        $format = SocialFormat::findOrFail($id);
        $format->delete();
        return response()->json(['message' => 'Format deleted successfully']);
    }

    // ================== Social Platforms ==================

    // ดึง Platforms ทั้งหมด
    public function getPlatforms()
    {
        $platforms = SocialPlatform::withCount('formats')->orderBy('name')->get();
        return response()->json($platforms);
    }

    // Add Platform
    public function addPlatform(Request $request)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255|unique:social_platforms,name',
            'color' => 'nullable|string',
            'bg' => 'nullable|string',
        ]);

        $platform = SocialPlatform::create([
            'name' => $validated['name'],
            'color' => $validated['color'] ?? 'text-gray-500',
            'bg' => $validated['bg'] ?? 'bg-gray-100',
        ]);

        return response()->json($platform, 201);
    }

    // Update Platform
    public function updatePlatform(Request $request, $id)
    {
        $platform = SocialPlatform::findOrFail($id);

        $validated = $request->validate([
            'name' => 'required|string|max:255|unique:social_platforms,name,' . $id,
            'color' => 'nullable|string',
            'bg' => 'nullable|string',
        ]);

        $platform->update([
            'name' => $validated['name'],
            'color' => $validated['color'] ?? $platform->color,
            'bg' => $validated['bg'] ?? $platform->bg,
        ]);

        return response()->json($platform);
    }

    // ลบ Platform
    public function deletePlatform($id)
    {
        $platform = SocialPlatform::findOrFail($id);
        $platform->delete();
        return response()->json(['message' => 'Platform deleted successfully']);
    }
}
