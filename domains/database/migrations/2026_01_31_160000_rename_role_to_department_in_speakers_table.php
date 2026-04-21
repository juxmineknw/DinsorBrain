<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up()
    {
        Schema::table('speakers', function (Blueprint $table) {
            $table->renameColumn('role', 'department');
        });
    }

    public function down()
    {
        Schema::table('speakers', function (Blueprint $table) {
            $table->renameColumn('department', 'role');
        });
    }
};
