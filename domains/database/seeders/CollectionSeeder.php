<?php

namespace Database\Seeders;

use App\Models\Collection;
use Illuminate\Database\Seeder;

class CollectionSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        // Create Welcome collection if not exists
        Collection::firstOrCreate(
            ['name' => 'Welcome'],
            [
                'icon' => '👋',
                'is_archived' => false,
            ]
        );
    }
}
