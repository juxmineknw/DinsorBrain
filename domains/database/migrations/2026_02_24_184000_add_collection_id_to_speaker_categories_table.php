<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('speaker_categories', function (Blueprint $table) {
            $table->foreignId('collection_id')->nullable()->after('id')->constrained('collections')->onDelete('cascade');
        });
    }

    public function down(): void
    {
        Schema::table('speaker_categories', function (Blueprint $table) {
            $table->dropForeign(['collection_id']);
            $table->dropColumn('collection_id');
        });
    }
};
