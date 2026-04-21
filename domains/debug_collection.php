<?php

use App\Models\Collection;
use App\Models\User;
use App\Services\PermissionService;
use Illuminate\Support\Facades\Auth;

require __DIR__ . '/vendor/autoload.php';
$app = require_once __DIR__ . '/bootstrap/app.php';

$kernel = $app->make(Illuminate\Contracts\Console\Kernel::class);
$kernel->bootstrap();

$id = 182; // The collection ID from the user's error

echo "Testing collection fetch for ID: $id\n";

try {
    $collection = Collection::find($id);
    if (!$collection) {
        die("Collection $id not found\n");
    }

    $user = User::first(); // Assuming at least one user exists
    if (!$user) {
        die("No users found in database\n");
    }

    echo "Acting as user: " . $user->email . " (ID: " . $user->id . ")\n";
    Auth::login($user);

    // Mimic the logic in CollectionController@show
    $collection = Collection::with([
        'parent',
        'children',
        'childrenRecursive.createdBy:id,name,avatar',
        'createdBy:id,name,avatar',
        'documents' => function ($q) {
            $q->with(['createdBy:id,name,avatar', 'collection']);
        },
        'documents.tags',
        'documents.createdBy:id,name,avatar',
        'documents.childrenRecursive.createdBy:id,name,avatar',
        'members'
    ])->findOrFail($id);

    echo "Collection loaded successfully.\n";

    $service = app(PermissionService::class);
    echo "Checking permissions...\n";
    $permissions = $service->getEffectivePermissions($user, $collection);
    echo "Permissions check passed.\n";

    header('Content-Type: application/json');
    echo json_encode($collection, JSON_PRETTY_PRINT);
    echo "\nSuccess!\n";

} catch (\Throwable $e) {
    echo "\nERROR CAUGHT:\n";
    echo "Message: " . $e->getMessage() . "\n";
    echo "File: " . $e->getFile() . "\n";
    echo "Line: " . $e->getLine() . "\n";
    echo "Trace:\n" . $e->getTraceAsString() . "\n";
}
