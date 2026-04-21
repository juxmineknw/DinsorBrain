<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('archive_categories', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('icon')->default('Folder');
            $table->string('color')->default('text-gray-500');
            $table->string('bg')->default('bg-gray-50');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('archive_categories');
    }
};
