<?php

require __DIR__ . '/vendor/autoload.php';
$app = require_once __DIR__ . '/bootstrap/app.php';
$kernel = $app->make(Illuminate\Contracts\Http\Kernel::class);

use App\Models\User;
use App\Models\Collection;
use App\Http\Controllers\CollectionController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

// Mock user login (admin to bypass permissions for now, or use specific user)
try {
    $user = User::first();
    if ($user) {
        Auth::login($user);
        echo "Logged in as: " . $user->name . " (ID: " . $user->id . ")\n";
    } else {
        echo "No users found. Running as guest.\n";
    }
} catch (\Exception $e) {
    echo "Error logging in: " . $e->getMessage() . "\n";
}

$id = 173; // The ID from the user report

echo "Attempting to fetch Collection ID: $id\n";

try {
    // resolve controller
    $controller = $app->make(CollectionController::class);

    // call show
    $response = $controller->show($id);

    echo "Response Status: " . $response->getStatusCode() . "\n";

    if ($response->getStatusCode() !== 200) {
        echo "Error Content:\n";
        print_r($response->getData(true));
    } else {
        echo "Success!\n";
        // print_r($response->getData(true));
    }

} catch (\Throwable $e) {
    echo "CAUGHT EXCEPTION:\n";
    echo get_class($e) . ": " . $e->getMessage() . "\n";
    echo "File: " . $e->getFile() . " (" . $e->getLine() . ")\n";
    echo "Trace:\n" . $e->getTraceAsString() . "\n";
}
