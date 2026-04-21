<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('speakers', function (Blueprint $table) {
            // Bilingual Names
            $table->string('name_th')->nullable()->after('name');
            $table->string('nickname_th')->nullable()->after('nickname');

            // Profile Info
            $table->json('education')->nullable()->after('bio');     // Array of schools/degrees
            $table->json('work_history')->nullable()->after('education'); // Array of past jobs (Year-Year)
            $table->integer('experience_year')->nullable()->after('work_history'); // Total years of experience
            $table->json('portfolio')->nullable()->after('experience_year'); // Array of works (Year, Title)
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('speakers', function (Blueprint $table) {
            $table->dropColumn([
                'name_th',
                'nickname_th',
                'education',
                'work_history',
                'experience_year',
                'portfolio'
            ]);
        });
    }
};
