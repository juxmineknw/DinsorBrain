<?php

require __DIR__ . '/vendor/autoload.php';

$app = require_once __DIR__ . '/bootstrap/app.php';
$kernel = $app->make(Illuminate\Contracts\Http\Kernel::class);
$response = $kernel->handle(
    $request = Illuminate\Http\Request::capture()
);

// Check Speakers
echo "Checking Speakers:\n";
$speakers = App\Models\Speaker::whereNotNull('avatar')->take(5)->get();
if ($speakers->isEmpty()) {
    echo "No speakers with avatars found.\n";
    // Check speakers without avatar to see if column is used
    $anySpeaker = App\Models\Speaker::first();
    if ($anySpeaker) {
        echo "Found a speaker: " . $anySpeaker->name . ", Avatar: " . ($anySpeaker->avatar ?? 'NULL') . "\n";
    }
} else {
    foreach ($speakers as $speaker) {
        echo "ID: {$speaker->id}, Name: {$speaker->name}, Avatar: {$speaker->avatar}\n";
    }
}

echo "\nChecking Users:\n";
$users = App\Models\User::whereNotNull('avatar')->take(5)->get();
foreach ($users as $user) {
    echo "ID: {$user->id}, Name: {$user->name}, Avatar: {$user->avatar}\n";
}
