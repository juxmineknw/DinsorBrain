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
        Schema::create('social_formats', function (Blueprint $table) {
            $table->id();
            $table->string('platform'); // e.g. Instagram, Facebook
            $table->string('name');     // e.g. Post, Story, Cover
            $table->integer('width');
            $table->integer('height');
            $table->string('color')->default('text-gray-500');
            $table->string('bg')->default('bg-gray-100');
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('social_formats');
    }
};
