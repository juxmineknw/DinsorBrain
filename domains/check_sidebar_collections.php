<?php

use App\Models\Collection;
use App\Models\User;
use Illuminate\Support\Facades\DB;

require __DIR__ . '/vendor/autoload.php';
$app = require_once __DIR__ . '/bootstrap/app.php';

$kernel = $app->make(Illuminate\Contracts\Console\Kernel::class);
$kernel->bootstrap();

echo "--- Sidebar Collection Check ---\n";

$totalCollections = Collection::count();
$rootCollections = Collection::whereNull('parent_id')->count();
$archivedCollections = Collection::where('is_archived', true)->count();
$deletedCollections = Collection::onlyTrashed()->count();

echo "Total Collections: $totalCollections\n";
echo "Root Collections (parent_id is null): $rootCollections\n";
echo "Archived Collections: $archivedCollections\n";
echo "Deleted Collections (SoftDelete): $deletedCollections\n";

echo "\n--- Root Collections List ---\n";
$roots = Collection::whereNull('parent_id')->get();
foreach ($roots as $root) {
    echo "ID: {$root->id} | Name: {$root->name} | Archived: " . ($root->is_archived ? 'YES' : 'NO') . " | Public: " . ($root->is_public ? 'YES' : 'NO') . "\n";
}

echo "\n--- Checking filtering logic for Admin ---\n";
$admin = User::where('status', 'admin')->first();
if ($admin) {
    echo "Testing as Admin: {$admin->email} (ID: {$admin->id})\n";

    $query = Collection::whereNull('parent_id')
        ->where('is_archived', false);

    // Mimic the controller logic
    $userId = $admin->id;
    $query->where(function ($q) use ($userId) {
        $q->where('created_by', $userId)
            ->orWhereHas('members', function ($m) use ($userId) {
                $m->where('user_id', $userId);
            })
            ->orWhere('is_public', true);
    });

    $filteredCount = $query->count();
    echo "Filtered Count for Admin: $filteredCount\n";

    if ($filteredCount < $rootCollections) {
        echo "WARNING: Admin sees fewer than total root collections!\n";
        echo "Missing IDs (Root but filtered out for this user):\n";
        $filteredIds = $query->pluck('id')->toArray();
        $allRootIds = Collection::whereNull('parent_id')->where('is_archived', false)->pluck('id')->toArray();
        $missing = array_diff($allRootIds, $filteredIds);
        foreach ($missing as $id) {
            $c = Collection::find($id);
            echo "- ID: $id | Name: {$c->name} (Creator: {$c->created_by})\n";
        }
    }
} else {
    echo "No admin user found to test with.\n";
}
