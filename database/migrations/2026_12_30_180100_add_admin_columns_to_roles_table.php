<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Databases set up before these migrations may already have the columns.
     */
    public function up(): void
    {
        $missing = array_filter(
            ['is_admin', 'user_creatable_roles', 'priority'],
            fn (string $column) => ! Schema::hasColumn('roles', $column)
        );

        Schema::table('roles', function (Blueprint $table) use ($missing) {
            if (in_array('is_admin', $missing)) {
                $table->boolean('is_admin')->default(false);
            }

            // Decides which role is shown first for a user with several
            if (in_array('priority', $missing)) {
                $table->unsignedInteger('priority')->default(0);
            }

            if (in_array('user_creatable_roles', $missing)) {
                $table->json('user_creatable_roles')->nullable();
            }
        });
    }

    public function down(): void
    {
        // Kept: the columns may be older than this migration
    }
};
