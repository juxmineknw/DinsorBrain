<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up()
    {
        Schema::table('speakers', function (Blueprint $table) {
            $table->renameColumn('name', 'first_name');
            $table->string('last_name')->nullable()->after('name');

            $table->renameColumn('name_th', 'first_name_th');
            $table->string('last_name_th')->nullable()->after('name_th');
        });
    }

    public function down()
    {
        Schema::table('speakers', function (Blueprint $table) {
            $table->renameColumn('first_name', 'name');
            $table->dropColumn('last_name');

            $table->renameColumn('first_name_th', 'name_th');
            $table->dropColumn('last_name_th');
        });
    }
};
