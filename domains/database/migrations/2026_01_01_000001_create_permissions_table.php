<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    /**
     * Create permissions table with action-based permissions
     * Supports inheritance from Collection to Document
     */
    public function up(): void
    {
        Schema::create('permissions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->onDelete('cascade');
            $table->string('resource_type', 50); // 'collection' or 'document'
            $table->unsignedBigInteger('resource_id');

            // Role preset: owner, editor, commenter, viewer
            // If set, provides default actions for that role
            $table->enum('role', ['owner', 'editor', 'commenter', 'viewer'])->default('viewer');

            // Individual action overrides (null = use role default, true/false = explicit override)
            $table->boolean('can_view')->nullable();
            $table->boolean('can_comment')->nullable();
            $table->boolean('can_edit')->nullable();
            $table->boolean('can_delete')->nullable();
            $table->boolean('can_manage_permissions')->nullable();

            $table->timestamps();

            // Unique constraint: one permission record per user per resource
            $table->unique(['user_id', 'resource_type', 'resource_id'], 'permissions_unique');

            // Index for faster lookups by resource
            $table->index(['resource_type', 'resource_id'], 'permissions_resource_idx');
        });

        // Add inherit_permissions to documents table
        Schema::table('documents', function (Blueprint $table) {
            $table->boolean('inherit_permissions')->default(true)->after('link_permission');
        });

        // Add default_permission to collections table
        Schema::table('collections', function (Blueprint $table) {
            $table->enum('default_permission', ['no_access', 'view', 'comment', 'edit'])
                ->default('no_access')
                ->after('is_archived');
        });

        // Migrate existing data from collection_user to permissions
        $collectionUsers = DB::table('collection_user')->get();
        foreach ($collectionUsers as $cu) {
            $role = $this->mapOldRoleToNew($cu->role);
            DB::table('permissions')->insert([
                'user_id' => $cu->user_id,
                'resource_type' => 'collection',
                'resource_id' => $cu->collection_id,
                'role' => $role,
                'created_at' => $cu->created_at ?? now(),
                'updated_at' => $cu->updated_at ?? now(),
            ]);
        }

        // Migrate existing data from document_user to permissions
        $documentUsers = DB::table('document_user')->get();
        foreach ($documentUsers as $du) {
            $role = $this->mapOldRoleToNew($du->role);
            DB::table('permissions')->insert([
                'user_id' => $du->user_id,
                'resource_type' => 'document',
                'resource_id' => $du->document_id,
                'role' => $role,
                'created_at' => $du->created_at ?? now(),
                'updated_at' => $du->updated_at ?? now(),
            ]);
        }

        // Auto-create owner permissions for document creators
        $documents = DB::table('documents')->whereNotNull('created_by')->get();
        foreach ($documents as $doc) {
            // Check if permission already exists
            $exists = DB::table('permissions')
                ->where('user_id', $doc->created_by)
                ->where('resource_type', 'document')
                ->where('resource_id', $doc->id)
                ->exists();

            if (!$exists) {
                DB::table('permissions')->insert([
                    'user_id' => $doc->created_by,
                    'resource_type' => 'document',
                    'resource_id' => $doc->id,
                    'role' => 'owner',
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        }

        // Auto-create owner permissions for collection creators
        $collections = DB::table('collections')->whereNotNull('created_by')->get();
        foreach ($collections as $col) {
            $exists = DB::table('permissions')
                ->where('user_id', $col->created_by)
                ->where('resource_type', 'collection')
                ->where('resource_id', $col->id)
                ->exists();

            if (!$exists) {
                DB::table('permissions')->insert([
                    'user_id' => $col->created_by,
                    'resource_type' => 'collection',
                    'resource_id' => $col->id,
                    'role' => 'owner',
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        }
    }

    /**
     * Map old role names to new ones
     */
    private function mapOldRoleToNew(string $oldRole): string
    {
        return match ($oldRole) {
            'admin' => 'owner',
            'editor' => 'editor',
            'commenter' => 'commenter',
            'viewer', 'view', 'reader' => 'viewer',
            default => 'viewer',
        };
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('documents', function (Blueprint $table) {
            $table->dropColumn('inherit_permissions');
        });

        Schema::table('collections', function (Blueprint $table) {
            $table->dropColumn('default_permission');
        });

        Schema::dropIfExists('permissions');
    }
};
