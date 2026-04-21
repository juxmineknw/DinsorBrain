<?php

require __DIR__ . '/vendor/autoload.php';
$app = require_once __DIR__ . '/bootstrap/app.php';
$kernel = $app->make(Illuminate\Contracts\Console\Kernel::class);
$kernel->bootstrap();

use App\Models\User;
use App\Http\Controllers\CollectionController;
use Illuminate\Http\Request;

// Login as first user
$user = User::first();
\Illuminate\Support\Facades\Auth::login($user);

$controller = new CollectionController();
$response = $controller->index();

// Depending on return type (Response or Collection), get data
if ($response instanceof \Illuminate\Http\JsonResponse) {
    $data = $response->getData(true);
} else {
    $data = $response->toArray();
}

// Helper to pretty print type info
function printTypes($items, $level = 0)
{
    foreach ($items as $item) {
        $indent = str_repeat("  ", $level);
        $type = $item['type'] ?? 'MISSING';
        $id = $item['id'];
        $title = $item['title'] ?? $item['name'] ?? 'Unknown';
        $isDoc = isset($item['collection_id']) ? ' (Has col_id)' : '';
        echo "{$indent}[{$id}] {$title} - Type: {$type} {$isDoc}\n";

        if (!empty($item['children'])) {
            // Sub-collections
            printTypes($item['children'], $level + 1);
        }
        if (!empty($item['documents'])) {
            // Documents
            echo "{$indent}  (Documents list):\n";
            printTypes($item['documents'], $level + 1);
        }
    }
}

printTypes($data);
