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
        if (Schema::hasTable('customer_enquiry_statuses')) {
            return;
        }

        Schema::create('customer_enquiry_statuses', function (Blueprint $table) {
            $table->id();
            $table->string('slug')->unique();
            $table->string('title');
            $table->enum('type', ['drafting', 'sales'])->index();
            $table->boolean('is_remark_required')->default(false);
            $table->boolean('consider_resolved')->default(false);
            $table->boolean('unassign_scam')->default(false);
            $table->unsignedSmallInteger('unassign_scam_in_days')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        // Kept: the table may be older than this migration
    }
};
