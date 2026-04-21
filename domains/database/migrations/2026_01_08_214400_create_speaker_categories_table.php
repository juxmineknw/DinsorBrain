<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        // Create speaker_categories table
        Schema::create('speaker_categories', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('slug')->unique();
            $table->text('description')->nullable();
            $table->string('bg')->nullable(); // e.g., 'bg-pink-100'
            $table->string('color')->nullable(); // e.g., 'text-pink-500'
            $table->timestamps();
        });

        // Add category_id to speakers table
        Schema::table('speakers', function (Blueprint $table) {
            $table->foreignId('category_id')->nullable()->after('id')->constrained('speaker_categories')->onDelete('set null');
        });
    }

    public function down(): void
    {
        Schema::table('speakers', function (Blueprint $table) {
            $table->dropForeign(['category_id']);
            $table->dropColumn('category_id');
        });

        Schema::dropIfExists('speaker_categories');
    }
};
