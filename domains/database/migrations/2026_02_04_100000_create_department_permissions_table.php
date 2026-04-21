<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (!Schema::hasTable('document_department')) {
            Schema::create('document_department', function (Blueprint $table) {
                $table->id();
                $table->foreignId('document_id')->constrained()->onDelete('cascade');
                $table->foreignId('department_id')->constrained()->onDelete('cascade');
                $table->string('permission')->default('view'); // view, comment, edit
                $table->timestamps();
                $table->unique(['document_id', 'department_id']);
            });
        }

        if (!Schema::hasTable('collection_department')) {
            Schema::create('collection_department', function (Blueprint $table) {
                $table->id();
                $table->foreignId('collection_id')->constrained()->onDelete('cascade');
                $table->foreignId('department_id')->constrained()->onDelete('cascade');
                $table->string('permission')->default('view');
                $table->timestamps();
                $table->unique(['collection_id', 'department_id']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('document_department');
        Schema::dropIfExists('collection_department');
    }
};
