<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('work_clients', function (Blueprint $table) {
            $table->id();
            $table->string('name', 150)->unique();
            $table->string('contact_name', 150)->nullable();
            $table->string('phone', 30)->nullable();
            $table->string('email', 150)->nullable();
            $table->string('note', 1000)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('work_projects', function (Blueprint $table) {
            $table->id();
            $table->foreignId('client_id')->constrained('work_clients');
            $table->foreignId('owner_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('name', 150);
            $table->decimal('value', 12, 2)->default(0);
            $table->decimal('paid', 12, 2)->default(0);
            $table->date('due_on')->nullable();
            $table->dateTime('delivered_at')->nullable();
            $table->dateTime('archived_at')->nullable();
            $table->timestamps();
        });

        Schema::create('work_deals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('client_id')->nullable()->constrained('work_clients')->nullOnDelete();
            $table->foreignId('owner_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('title', 150);
            $table->string('contact', 150)->nullable();
            $table->string('service', 60)->nullable();
            $table->decimal('value', 12, 2)->default(0);
            $table->unsignedTinyInteger('probability')->default(20);
            $table->string('stage', 20)->default('lead'); // the keys of Deal::STAGES
            $table->date('follow_up_on')->nullable();
            $table->dateTime('closed_at')->nullable(); // when it was won or lost
            $table->timestamps();
            $table->index(['stage', 'closed_at']);
        });

        // Done again every day, until ended_on
        Schema::create('work_checklist_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('title', 200);
            $table->date('starts_on');
            $table->date('ended_on')->nullable(); // the first day it is no longer on the list
            $table->timestamps();
        });

        Schema::create('work_checklist_ticks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('checklist_item_id')->constrained('work_checklist_items')->cascadeOnDelete();
            $table->date('date');
            $table->dateTime('ticked_at');
            $table->unique(['checklist_item_id', 'date']);
        });

        // Done once
        Schema::create('work_tasks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('project_id')->nullable()->constrained('work_projects')->nullOnDelete();
            $table->string('title', 200);
            $table->date('due_on')->nullable();
            $table->dateTime('completed_at')->nullable();
            $table->timestamps();
            $table->index(['user_id', 'completed_at']);
        });

        Schema::table('calls', function (Blueprint $table) {
            $table->foreignId('client_id')->nullable()->constrained('work_clients')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('calls', fn (Blueprint $table) => $table->dropConstrainedForeignId('client_id'));

        foreach (['tasks', 'checklist_ticks', 'checklist_items', 'deals', 'projects', 'clients'] as $name) {
            Schema::dropIfExists("work_$name");
        }
    }
};
