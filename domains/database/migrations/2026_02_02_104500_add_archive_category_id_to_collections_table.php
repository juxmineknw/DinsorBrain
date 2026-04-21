<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up()
    {
        Schema::table('collections', function (Blueprint $table) {
            $table->foreignId('archive_category_id')->nullable()->constrained('archive_categories')->nullOnDelete();
        });
    }

    public function down()
    {
        Schema::table('collections', function (Blueprint $table) {
            $table->dropForeign(['archive_category_id']);
            $table->dropColumn('archive_category_id');
        });
    }
};
