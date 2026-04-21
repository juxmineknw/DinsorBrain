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
        Schema::table('creative_assets', function (Blueprint $table) {
            $table->foreignId('department_id')->nullable()->after('category_id')->constrained('departments')->nullOnDelete();
            $table->foreignId('collection_id')->nullable()->after('department_id')->constrained('collections')->nullOnDelete();
            $table->unsignedBigInteger('category_id')->nullable()->change();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('creative_assets', function (Blueprint $table) {
            $table->dropForeign(['department_id']);
            $table->dropForeign(['collection_id']);
            $table->dropColumn(['department_id', 'collection_id']);
            $table->unsignedBigInteger('category_id')->nullable(false)->change();
        });
    }
};
