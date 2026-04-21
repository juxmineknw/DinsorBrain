<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('documents', function (Blueprint $table) {
            $table->unsignedBigInteger('archive_category_id')->nullable()->after('is_archived');

            $table->foreign('archive_category_id')
                ->references('id')
                ->on('archive_categories')
                ->onDelete('set null');
        });
    }

    public function down(): void
    {
        Schema::table('documents', function (Blueprint $table) {
            $table->dropForeign(['archive_category_id']);
            $table->dropColumn('archive_category_id');
        });
    }
};
