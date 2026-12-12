<?php

use App\Models\Permission;
use App\Models\Role;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    public function up(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $permission = Permission::firstOrCreate([
            'name' => 'manage_virtual_classes',
            'guard_name' => 'web',
        ]);

        foreach (['admin', 'super_admin'] as $roleName) {
            $role = Role::where('name', $roleName)->where('guard_name', 'web')->first();
            if ($role && ! $role->hasPermissionTo($permission)) {
                $role->givePermissionTo($permission);
            }
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();

        Schema::table('course_lecture_sessions', function (Blueprint $table) {
            $table->index(['is_virtual', 'session_id', 'lecture_date', 'start_time'], 'idx_cls_virtual_session_date');
        });
    }

    public function down(): void
    {
        Schema::table('course_lecture_sessions', function (Blueprint $table) {
            $table->dropIndex('idx_cls_virtual_session_date');
        });

        Permission::where('name', 'manage_virtual_classes')->where('guard_name', 'web')->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
