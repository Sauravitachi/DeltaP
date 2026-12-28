<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('companies', function (Blueprint $table) {
            $table->id();
            $table->string('name', 150)->unique();
            $table->string('timezone', 64)->default('Asia/Kolkata');
            $table->timestamps();
        });

        foreach (['hr_departments', 'hr_designations'] as $name) {
            Schema::create($name, function (Blueprint $table) {
                $table->id();
                $table->foreignId('company_id')->constrained();
                $table->string('name', 100);
                $table->timestamps();
                $table->unique(['company_id', 'name']);
            });
        }

        Schema::create('hr_shifts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained();
            $table->string('name', 100);
            $table->time('starts_at');
            $table->time('ends_at'); // earlier than starts_at means the shift ends the next day
            $table->unsignedSmallInteger('grace_minutes')->default(0);
            $table->json('weekly_off'); // 0 (Sunday) to 6 (Saturday)
            $table->timestamps();
            $table->unique(['company_id', 'name']);
        });

        Schema::create('hr_employees', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained();
            $table->foreignId('user_id')->nullable()->unique()->constrained()->nullOnDelete();
            $table->string('code', 30);
            $table->string('name', 150);
            $table->string('email', 150)->nullable();
            $table->string('phone', 30)->nullable();
            $table->foreignId('department_id')->nullable()->constrained('hr_departments');
            $table->foreignId('designation_id')->nullable()->constrained('hr_designations');
            $table->foreignId('shift_id')->nullable()->constrained('hr_shifts');
            $table->foreignId('manager_id')->nullable()->constrained('hr_employees');
            $table->date('joined_on');
            $table->date('left_on')->nullable();
            $table->timestamps();
            $table->unique(['company_id', 'code']);
        });

        Schema::create('hr_attendances', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained();
            $table->foreignId('employee_id')->constrained('hr_employees');
            $table->date('date'); // the day the shift started
            $table->string('status', 20); // present, half_day, absent
            $table->dateTime('checked_in_at')->nullable();
            $table->dateTime('checked_out_at')->nullable();
            $table->unsignedSmallInteger('late_minutes')->default(0);
            $table->unsignedSmallInteger('worked_minutes')->default(0);
            $table->string('note')->nullable();
            $table->foreignId('marked_by')->nullable()->constrained('users')->nullOnDelete(); // set when HR entered it
            $table->timestamps();
            $table->unique(['employee_id', 'date']);
            $table->index(['company_id', 'date']);
        });

        Schema::create('hr_leave_types', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained();
            $table->string('name', 100);
            $table->decimal('days_per_year', 5, 1)->nullable(); // null means no limit
            $table->boolean('is_paid')->default(true);
            $table->timestamps();
            $table->unique(['company_id', 'name']);
        });

        Schema::create('hr_leaves', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained();
            $table->foreignId('employee_id')->constrained('hr_employees');
            $table->foreignId('leave_type_id')->constrained('hr_leave_types');
            $table->date('starts_on');
            $table->date('ends_on');
            $table->boolean('is_half_day')->default(false);
            $table->decimal('days', 5, 1);
            $table->string('reason', 500);
            $table->string('status', 20)->default('pending'); // pending, approved, rejected, cancelled
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('decided_at')->nullable();
            $table->string('decision_note')->nullable();
            $table->timestamps();
            $table->index(['employee_id', 'starts_on']);
            $table->index(['company_id', 'status']);
        });

        Schema::create('hr_holidays', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained();
            $table->string('name', 100);
            $table->date('date');
            $table->timestamps();
            $table->unique(['company_id', 'date']);
        });
    }

    public function down(): void
    {
        foreach (['hr_holidays', 'hr_leaves', 'hr_leave_types', 'hr_attendances', 'hr_employees', 'hr_shifts', 'hr_designations', 'hr_departments', 'companies'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
