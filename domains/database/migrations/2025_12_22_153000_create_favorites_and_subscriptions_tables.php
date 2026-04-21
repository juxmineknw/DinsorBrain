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
        Schema::create('favorites', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('favoritable_id');
            $table->string('favoritable_type'); // App\Models\Document or App\Models\Collection
            $table->timestamps();

            $table->unique(['user_id', 'favoritable_id', 'favoritable_type'], 'fav_user_item_unique');
        });

        Schema::create('subscriptions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('subscribable_id');
            $table->string('subscribable_type'); // App\Models\Document or App\Models\Collection
            $table->timestamps();

            $table->unique(['user_id', 'subscribable_id', 'subscribable_type'], 'sub_user_item_unique');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('subscriptions');
        Schema::dropIfExists('favorites');
    }
};
