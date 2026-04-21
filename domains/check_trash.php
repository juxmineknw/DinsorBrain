<?php

use App\Models\Speaker;
use Illuminate\Support\Facades\Log;

require __DIR__ . '/vendor/autoload.php';

$app = require_once __DIR__ . '/bootstrap/app.php';
$kernel = $app->make(Illuminate\Contracts\Console\Kernel::class);
$kernel->bootstrap();

echo "Checking for soft deleted speakers...\n";

$deletedCount = Speaker::onlyTrashed()->count();
echo "Found " . $deletedCount . " deleted speakers.\n";

$speakers = Speaker::onlyTrashed()->get();
foreach ($speakers as $speaker) {
    echo "Deleted Speaker: " . $speaker->id . " - " . $speaker->name . " (Deleted at: " . $speaker->deleted_at . ")\n";
}

echo "Done.\n";
