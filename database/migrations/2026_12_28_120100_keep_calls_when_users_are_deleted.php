<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('calls', function (Blueprint $table) {
            $table->dropForeign(['host_id']);
            $table->unsignedBigInteger('host_id')->nullable()->change();
            $table->string('host_name')->nullable(); // filled when the host's account is deleted
            $table->foreign('host_id')->references('id')->on('users')->nullOnDelete();
        });

        Schema::table('call_participants', function (Blueprint $table) {
            $table->dropForeign(['user_id']);
            $table->unsignedBigInteger('user_id')->nullable()->change();
            $table->string('user_name')->nullable(); // filled when the person's account is deleted
            $table->foreign('user_id')->references('id')->on('users')->nullOnDelete();
        });
    }

    /**
     * The columns stay nullable, because calls of deleted users would not fit otherwise.
     */
    public function down(): void
    {
        Schema::table('calls', function (Blueprint $table) {
            $table->dropForeign(['host_id']);
            $table->dropColumn('host_name');
            $table->foreign('host_id')->references('id')->on('users')->cascadeOnDelete();
        });

        Schema::table('call_participants', function (Blueprint $table) {
            $table->dropForeign(['user_id']);
            $table->dropColumn('user_name');
            $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
        });
    }
};
