<?php

use App\Constants\Role;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Set only when the evening job switches a user off, so the morning job knows who to switch back on
        Schema::table('users', function (Blueprint $table) {
            $table->timestamp('auto_deactivated_at')->nullable();
        });

        // Between the morning and evening jobs, anyone switched off was switched off by a person.
        // Outside those hours everyone is off and we cannot tell who, so all are restored next morning as before.
        $time = now(config('app.schedule_timezone', config('app.timezone')))->format('H:i');

        if ($time >= '09:30' && $time < '20:00') {
            return;
        }

        $superAdmins = DB::table('model_has_roles')
            ->join('roles', 'roles.id', '=', 'model_has_roles.role_id')
            ->where('roles.name', Role::SUPER_ADMIN->value)
            ->where('model_type', App\Models\User::class)
            ->pluck('model_id');

        DB::table('users')->where('status', 0)->whereNotIn('id', $superAdmins)->update(['auto_deactivated_at' => now()]);
    }

    public function down(): void
    {
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('auto_deactivated_at'));
    }
};
