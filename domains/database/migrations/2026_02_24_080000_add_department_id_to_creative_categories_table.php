<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('creative_categories', function (Blueprint $table) {
            $table->foreignId('department_id')->nullable()->after('collection_id')
                ->constrained('departments')->onDelete('set null');
        });
    }

    public function down(): void
    {
        Schema::table('creative_categories', function (Blueprint $table) {
            $table->dropForeign(['department_id']);
            $table->dropColumn('department_id');
        });
    }
};
