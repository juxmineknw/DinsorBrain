<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use App\Models\Document;
use App\Models\Collection;
use Carbon\Carbon;

class PruneTrash extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'app:prune-trash';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Permanently delete archived items older than 30 days';

    /**
     * Execute the console command.
     */
    public function handle()
    {
        $cutoffDate = Carbon::now()->subDays(30);

        $this->info("Pruning trash items older than {$cutoffDate->toDateTimeString()}...");

        // Prune Documents
        $deletedDocs = Document::where('is_archived', true)
            ->where('updated_at', '<', $cutoffDate)
            ->delete();

        $this->info("Deleted {$deletedDocs} documents.");

        // Prune Collections
        $deletedCollections = Collection::where('is_archived', true)
            ->where('updated_at', '<', $cutoffDate)
            ->delete();

        $this->info("Deleted {$deletedCollections} collections.");

        $this->info('Trash pruning completed successfully.');
    }
}
