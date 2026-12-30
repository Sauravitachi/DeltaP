<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    /**
     * Databases set up before these migrations may already have the column.
     */
    public function up(): void
    {
        if (! Schema::hasColumn('permissions', 'label')) {
            Schema::table('permissions', function (Blueprint $table) {
                $table->string('label')->nullable()->after('name');
            });
        }

        foreach (DB::table('permissions')->whereNull('label')->get(['id', 'name']) as $permission) {
            DB::table('permissions')->where('id', $permission->id)
                ->update(['label' => Str::headline(str_replace(':', ' ', $permission->name))]);
        }
    }

    public function down(): void
    {
        // Kept: the column may be older than this migration
    }
};
