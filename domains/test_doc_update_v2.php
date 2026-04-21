<?php

require __DIR__ . '/vendor/autoload.php';
$app = require_once __DIR__ . '/bootstrap/app.php';
$kernel = $app->make(Illuminate\Contracts\Http\Kernel::class);

try {
    echo "Starting Document Update Test...\n";

    // 1. Login as user
    $user = \App\Models\User::first();
    if (!$user)
        die("No user found.\n");
    \Illuminate\Support\Facades\Auth::login($user);
    echo "Logged in as: " . $user->name . " (ID: " . $user->id . ")\n";

    // 2. Find a document
    $doc = \App\Models\Document::where('created_by', $user->id)->first();
    if (!$doc) {
        // Create one if not exists
        $col = \App\Models\Collection::where('created_by', $user->id)->first();
        if (!$col) {
            $col = \App\Models\Collection::create([
                'name' => 'Test Col',
                'created_by' => $user->id,
                'updated_by' => $user->id
            ]);
        }
        $doc = \App\Models\Document::create([
            'title' => 'Test Doc',
            'collection_id' => $col->id,
            'created_by' => $user->id,
            'updated_by' => $user->id
        ]);
        echo "Created new document: " . $doc->id . "\n";
    } else {
        echo "Using existing document: " . $doc->id . "\n";
    }

    // 3. Prepare Request
    $data = [
        'title' => $doc->title . ' Updated ' . time(),
        'content' => '{"ops":[{"insert":"Test content update ' . time() . '\\n"}]}',
        'tags' => [] // Empty tags for now
    ];

    $request = \Illuminate\Http\Request::create(
        '/api/documents/' . $doc->id,
        'PUT',
        $data
    );
    $request->setUserResolver(function () use ($user) {
        return $user;
    });

    // 4. Call Controller
    $controller = app(\App\Http\Controllers\DocumentController::class);
    $response = $controller->update($request, $doc->id);

    echo "Response Status: " . $response->getStatusCode() . "\n";
    echo "Response Content: " . substr($response->getContent(), 0, 500) . "...\n";

} catch (\Throwable $e) {
    echo "ERROR: " . $e->getMessage() . "\n";
    echo "File: " . $e->getFile() . ":" . $e->getLine() . "\n";
    echo "Trace:\n" . $e->getTraceAsString() . "\n";
}
