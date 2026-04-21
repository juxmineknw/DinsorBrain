<?php

require __DIR__ . '/vendor/autoload.php';

$app = require_once __DIR__ . '/bootstrap/app.php';
$kernel = $app->make(Illuminate\Contracts\Http\Kernel::class);

// Create a dummy request to update a document
// We need a valid document ID. Let's find one first.
$document = App\Models\Document::first();

if (!$document) {
    echo "No documents found to test.\n";
    exit;
}

echo "Testing update for Document ID: " . $document->id . "\n";
echo "Current Title: " . $document->title . "\n";

// Simulate auth
auth()->login(App\Models\User::first());

$request = Illuminate\Http\Request::create(
    '/api/documents/' . $document->id,
    'PUT',
    [
        'title' => $document->title . ' (Updated)',
        'content' => $document->content,
        // 'tags' => [1, 2] // Test with tags to see if it fails
    ]
);

$response = $kernel->handle($request);

echo "Response Status: " . $response->getStatusCode() . "\n";
echo "Response Content: " . $response->getContent() . "\n";

if ($response->getStatusCode() == 200) {
    echo "Update successful!\n";
} else {
    echo "Update failed!\n";
}
