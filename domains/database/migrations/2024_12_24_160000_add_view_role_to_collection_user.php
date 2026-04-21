<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    /**
     * Run the migrations.
     * Add 'view' and 'reader' roles to existing enum
     * Roles: view (see list only), reader (read content), editor (write), admin (full)
     */
    public function up(): void
    {
        // Change enum to include new roles
        DB::statement("ALTER TABLE collection_user MODIFY COLUMN role ENUM('view', 'viewer', 'reader', 'editor', 'admin') DEFAULT 'viewer'");

        // Migrate 'viewer' to 'reader' (existing viewers should be able to read content)
        DB::statement("UPDATE collection_user SET role = 'reader' WHERE role = 'viewer'");
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // Migrate back
        DB::statement("UPDATE collection_user SET role = 'viewer' WHERE role IN ('view', 'reader')");
        DB::statement("ALTER TABLE collection_user MODIFY COLUMN role ENUM('viewer', 'editor', 'admin') DEFAULT 'viewer'");
    }
};
