<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    /**
     * Add permission fields to documents table
     * - global_permission: What everyone in the system can do
     * - link_permission: What anyone with the link can do
     */
    public function up(): void
    {
        Schema::table('documents', function (Blueprint $table) {
            // Global permission for everyone in the system
            // no_access (default), view, comment, edit
            $table->enum('global_permission', ['no_access', 'view', 'comment', 'edit'])
                ->default('no_access')
                ->after('is_published');

            // Link permission - what anyone with the link can do
            // none (link disabled), view, comment, edit
            $table->enum('link_permission', ['none', 'view', 'comment', 'edit'])
                ->default('none')
                ->after('global_permission');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('documents', function (Blueprint $table) {
            $table->dropColumn(['global_permission', 'link_permission']);
        });
    }
};
