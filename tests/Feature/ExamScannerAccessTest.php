<?php

namespace Tests\Feature;

use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class ExamScannerAccessTest extends TestCase
{
    use RefreshDatabase;

    public function test_staff_with_scan_exam_cards_can_access_scanner_without_access_admin_dashboard(): void
    {
        $this->seed(\Database\Seeders\RolesAndPermissionsSeeder::class);

        $staffRole = Role::findByName('staff');
        $perm = Permission::firstOrCreate(['name' => 'scan_exam_cards', 'guard_name' => 'web']);
        $staffRole->givePermissionTo($perm);

        $staffUser = User::create([
            'name' => 'Staff Invigilator',
            'email' => 'invigilator-staff@portal.com',
            'password' => Hash::make('password'),
            'email_verified_at' => now(),
        ]);
        $staffUser->assignRole('staff');

        $this->assertFalse($staffUser->can('access_admin_dashboard'));
        $this->assertTrue($staffUser->can('scan_exam_cards'));

        $this->actingAs($staffUser);

        $this->get(route('admin.exams.scanner'))->assertOk();
        $this->get(route('admin.exams.verify_pass', ['token' => 'INVALID-TOKEN']))->assertRedirect();
    }
}
