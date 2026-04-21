<?php
require 'vendor/autoload.php';
$app = require_once 'bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use App\Models\Document;
use App\Models\Collection;
use App\Models\User;

echo "--- Documents ---\n";
$docs = Document::where('title', 'like', '%ddfs%')->get(['id', 'title', 'is_published', 'created_by']);
foreach ($docs as $doc) {
    echo "ID: {$doc->id}, Title: {$doc->title}, Published: " . ($doc->is_published ? 'Yes' : 'No') . ", Created By: {$doc->created_by}\n";
}
echo "Total Documents for 'ddfs': " . $docs->count() . "\n\n";

echo "--- All Documents (First 5) ---\n";
$allDocs = Document::limit(5)->get(['id', 'title', 'is_published', 'created_by']);
foreach ($allDocs as $doc) {
    echo "ID: {$doc->id}, Title: {$doc->title}, Published: " . ($doc->is_published ? 'Yes' : 'No') . ", Created By: {$doc->created_by}\n";
}
echo "\n";

echo "--- Collections ---\n";
$cols = Collection::where('name', 'like', '%ddfs%')->get(['id', 'name', 'created_by']);
foreach ($cols as $col) {
    echo "ID: {$col->id}, Name: {$col->name}, Created By: {$col->created_by}\n";
}
echo "Total Collections for 'ddfs': " . $cols->count() . "\n\n";

echo "--- Users ---\n";
$users = User::where('name', 'like', '%ddfs%')->get(['id', 'name', 'status']);
foreach ($users as $u) {
    echo "ID: {$u->id}, Name: {$u->name}, Status: {$u->status}\n";
}
echo "Total Users for 'ddfs': " . $users->count() . "\n";
