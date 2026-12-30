<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Databases set up before these migrations may already have the table.
     */
    public function up(): void
    {
        if (Schema::hasTable('scam_status_files')) {
            return;
        }

        Schema::create('scam_status_files', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('scam_id')->index();
            $table->unsignedBigInteger('status_id')->nullable()->index();
            $table->unsignedBigInteger('file_id')->index();
            $table->string('batch_id', 32)->nullable()->index();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        // Kept: the table may be older than this migration
    }
};
