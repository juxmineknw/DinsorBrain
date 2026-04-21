<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    /**
     * Simplify roles to Google Drive style: viewer, commenter, editor
     * First modify the enum to accept ALL values (old + new), then update data, then clean up
     */
    public function up(): void
    {
        // Step 1: Expand enum columns to accept ALL values (old + new)
        // Include all possible old values: view, viewer, reader, editor, admin, commenter

        // Expand collection_user role enum (had: viewer, editor, admin, view)
        DB::statement("ALTER TABLE collection_user MODIFY COLUMN role ENUM('view', 'viewer', 'commenter', 'editor', 'admin', 'reader') DEFAULT 'viewer'");

        // Expand document_user role enum (had: view, reader, editor, admin)
        DB::statement("ALTER TABLE document_user MODIFY COLUMN role ENUM('view', 'viewer', 'commenter', 'editor', 'admin', 'reader') DEFAULT 'viewer'");

        // Step 2: Update existing data - map old roles to new ones
        // collection_user: view -> viewer, admin -> editor
        DB::statement("UPDATE collection_user SET role = 'viewer' WHERE role = 'view'");
        DB::statement("UPDATE collection_user SET role = 'editor' WHERE role = 'admin'");
        DB::statement("UPDATE collection_user SET role = 'viewer' WHERE role = 'reader'");

        // document_user: view -> viewer, reader -> viewer, admin -> editor
        DB::statement("UPDATE document_user SET role = 'viewer' WHERE role = 'view'");
        DB::statement("UPDATE document_user SET role = 'viewer' WHERE role = 'reader'");
        DB::statement("UPDATE document_user SET role = 'editor' WHERE role = 'admin'");

        // Step 3: Clean up enum - keep only new values
        DB::statement("ALTER TABLE collection_user MODIFY COLUMN role ENUM('viewer', 'commenter', 'editor') DEFAULT 'viewer'");
        DB::statement("ALTER TABLE document_user MODIFY COLUMN role ENUM('viewer', 'commenter', 'editor') DEFAULT 'viewer'");
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // Restore old enum values
        DB::statement("ALTER TABLE collection_user MODIFY COLUMN role ENUM('viewer', 'editor', 'admin', 'view') DEFAULT 'viewer'");
        DB::statement("ALTER TABLE document_user MODIFY COLUMN role ENUM('view', 'reader', 'editor', 'admin') DEFAULT 'reader'");
    }
};
