<?php

namespace Tests\Feature\Student;

use App\Models\Department;
use App\Models\Exam;
use App\Models\Faculty;
use App\Models\Programme;
use App\Models\Semester;
use App\Models\Session;
use App\Models\Student;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class ExamDocketDashboardNoticeTest extends TestCase
{
    use RefreshDatabase;

    public function test_student_dashboard_shows_notice_only_when_exam_docket_is_opened_and_invalidates_cache_on_toggle(): void
    {
        Cache::flush();

        Permission::firstOrCreate(['name' => 'access_student_portal', 'guard_name' => 'web']);
        Permission::firstOrCreate(['name' => 'access_admin_dashboard', 'guard_name' => 'web']);
        Permission::firstOrCreate(['name' => 'manage_exams', 'guard_name' => 'web']);
        Permission::firstOrCreate(['name' => 'publish_exams', 'guard_name' => 'web']);
        Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'web']);
        Role::firstOrCreate(['name' => 'student', 'guard_name' => 'web']);

        $session = Session::create([
            'name' => '2026/2027',
            'start_date' => now()->subMonth(),
            'end_date' => now()->addMonths(10),
            'is_current' => true,
        ]);

        $semester = Semester::create([
            'session_id' => $session->id,
            'name' => 'First Semester',
            'is_current' => true,
        ]);

        $faculty = Faculty::create(['name' => 'Science', 'code' => 'SCI']);
        $dept = Department::create(['faculty_id' => $faculty->id, 'name' => 'Computer Science', 'code' => 'CSC']);
        $programme = Programme::create([
            'department_id' => $dept->id,
            'name' => 'B.Sc. Computer Science',
            'type' => 'BSC',
            'academic_stream' => 'UG',
            'duration' => 4.0,
            'is_active' => true,
        ]);

        $studentUser = User::factory()->create([
            'email_verified_at' => now(),
        ]);
        $studentUser->assignRole('student');
        $studentUser->givePermissionTo('access_student_portal');

        Student::create([
            'user_id' => $studentUser->id,
            'matriculation_number' => 'MIU/UG/CSC/001',
            'department_id' => $dept->id,
            'program_id' => $programme->id,
            'academic_stream' => 'UG',
            'current_level' => '100',
            'admitted_session_id' => $session->id,
            'phone_number' => '08012345678',
            'address' => 'Masaka',
            'next_of_kin_name' => 'Test Kin',
            'passport_photo_path' => 'passports/test.jpg',
        ]);

        $admin = User::factory()->create([
            'email_verified_at' => now(),
        ]);
        $admin->assignRole('admin');
        $admin->givePermissionTo(['access_admin_dashboard', 'manage_exams', 'publish_exams']);

        $exam = Exam::create([
            'reference_id' => 'EXM-TEST01',
            'title' => 'First Semester Examinations 2026',
            'session_id' => $session->id,
            'semester_id' => $semester->id,
            'is_published' => false,
            'docket_printing_enabled' => false,
            'created_by' => $admin->id,
        ]);

        // 1. Closed initially
        $this->withoutMiddleware()
            ->actingAs($studentUser)
            ->get(route('student.dashboard'))
            ->assertStatus(200)
            ->assertInertia(fn ($page) => $page
                ->component('Student/Dashboard')
                ->where('showExamDocketNotification', false)
            );

        // 2. Admin opens docket for download -> cache invalidated, notice appears
        $this->withMiddleware()
            ->actingAs($admin)
            ->post(route('admin.exams.exercises.toggle_docket', $exam))
            ->assertRedirect();

        $this->withoutMiddleware()
            ->actingAs($studentUser)
            ->get(route('student.dashboard'))
            ->assertStatus(200)
            ->assertInertia(fn ($page) => $page
                ->component('Student/Dashboard')
                ->where('showExamDocketNotification', true)
                ->where('examDocketMessage', fn ($msg) => str_contains($msg, 'First Semester Examinations 2026'))
            );

        // 3. Admin closes docket -> cache invalidated, notice disappears
        $this->withMiddleware()
            ->actingAs($admin)
            ->post(route('admin.exams.exercises.toggle_docket', $exam))
            ->assertRedirect();

        $this->withoutMiddleware()
            ->actingAs($studentUser)
            ->get(route('student.dashboard'))
            ->assertStatus(200)
            ->assertInertia(fn ($page) => $page
                ->component('Student/Dashboard')
                ->where('showExamDocketNotification', false)
            );
    }
}
