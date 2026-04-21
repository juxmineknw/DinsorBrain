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
        Schema::create('items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->onDelete('cascade');
            $table->foreignId('parent_id')->nullable()->constrained('items')->onDelete('cascade');
            $table->string('title');
            $table->string('type')->default('document'); // collection, document
            $table->longText('content')->nullable();
            
            // Metadata
            $table->string('icon')->nullable();
            $table->string('icon_type')->nullable(); // icon, emoji
            $table->string('color')->nullable();
            
            // Flags
            $table->boolean('is_starred')->default(false);
            $table->boolean('is_subscribed')->default(false);
            
            // Ordering
            $table->integer('position')->default(0);

            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('items');
    }
};
