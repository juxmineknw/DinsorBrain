<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up()
{
    Schema::create('creative_assets', function (Blueprint $table) {
        $table->id();
        $table->foreignId('category_id')->constrained('creative_categories')->onDelete('cascade');
        $table->string('name');
        $table->text('description')->nullable();
        $table->string('file_path');
        $table->string('file_type')->nullable(); // image/png, application/pdf
        $table->integer('width')->nullable();
        $table->integer('height')->nullable();
        $table->json('metadata')->nullable();
        $table->timestamps();
    });
}

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('creative_assets');
    }
};
