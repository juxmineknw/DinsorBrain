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
        Schema::table('speakers', function (Blueprint $table) {
            // Text/String fields
            if (!Schema::hasColumn('speakers', 'topics')) {
                $table->text('topics')->nullable();
            }
            if (!Schema::hasColumn('speakers', 'bio')) {
                // bio might exist, but ensure it's text
                // If it exists as string, we might want to change it? 
                // Assuming checking existence is enough for now.
                $table->text('bio')->nullable();
            }
            if (!Schema::hasColumn('speakers', 'experience_year')) {
                $table->integer('experience_year')->nullable();
            }

            // JSON fields
            if (!Schema::hasColumn('speakers', 'education')) {
                $table->json('education')->nullable();
            }
            if (!Schema::hasColumn('speakers', 'work_history')) {
                $table->json('work_history')->nullable();
            }
            if (!Schema::hasColumn('speakers', 'work_experience')) {
                $table->json('work_experience')->nullable();
            }
            if (!Schema::hasColumn('speakers', 'portfolio')) {
                $table->json('portfolio')->nullable();
            }
            if (!Schema::hasColumn('speakers', 'social')) {
                $table->json('social')->nullable();
            }
            if (!Schema::hasColumn('speakers', 'intro_video')) {
                $table->string('intro_video')->nullable();
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('speakers', function (Blueprint $table) {
            $table->dropColumn([
                'topics',
                'experience_year',
                'education',
                'work_history',
                'work_experience',
                'portfolio'
            ]);
        });
    }
};
