<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up()
    {
        Schema::table('speakers', function (Blueprint $table) {
            $table->string('nickname')->nullable()->after('name');
            $table->string('skills')->nullable()->after('topics'); // comma separated skills
        });
    }

    public function down(): void
    {
        Schema::table('speakers', function (Blueprint $table) {
            $table->dropColumn(['nickname', 'skills']);
        });
    }
};
