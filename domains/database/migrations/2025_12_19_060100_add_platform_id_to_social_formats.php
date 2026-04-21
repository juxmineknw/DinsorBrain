<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('social_formats', function (Blueprint $table) {
            // Add platform_id column
            $table->unsignedBigInteger('platform_id')->nullable()->after('id');

            // Add foreign key constraint
            $table->foreign('platform_id')
                ->references('id')
                ->on('social_platforms')
                ->onDelete('cascade');
        });

        // Remove old platform column (after migrating data)
        // Note: Run data migration first before uncommenting this
        // Schema::table('social_formats', function (Blueprint $table) {
        //     $table->dropColumn('platform');
        // });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('social_formats', function (Blueprint $table) {
            $table->dropForeign(['platform_id']);
            $table->dropColumn('platform_id');
        });
    }
};
