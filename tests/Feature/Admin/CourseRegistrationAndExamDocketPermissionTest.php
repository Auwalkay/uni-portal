<?php

namespace Tests\Feature\Admin;

use App\Models\Course;
use App\Models\CourseRegistration;
use App\Models\Department;
use App\Models\Faculty;
use App\Models\Invoice;
use App\Models\Programme;
use App\Models\Semester;
use App\Models\Session;
use App\Models\Student;
use App\Models\SystemSetting;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class CourseRegistrationAndExamDocketPermissionTest extends TestCase
{
    use RefreshDatabase;

    private Session $session;
    private Semester $semester;
    private Student $student;
    private Course $course;

    protected function setUp(): void
    {
        parent::setUp();

        Permission::firstOrCreate(['name' => 'access_admin_dashboard', 'guard_name' => 'web']);
        Permission::firstOrCreate(['name' => 'view_student_registrations', 'guard_name' => 'web']);
        Permission::firstOrCreate(['name' => 'manage_student_registrations', 'guard_name' => 'web']);
        Permission::firstOrCreate(['name' => 'download_student_exam_docket', 'guard_name' => 'web']);
        Role::firstOrCreate(['name' => 'student', 'guard_name' => 'web']);

        $this->session = Session::create([
            'name' => '2026/2027',
            'start_date' => now()->subMonth(),
            'end_date' => now()->addMonths(10),
            'is_current' => true,
        ]);

        $this->semester = Semester::create([
            'session_id' => $this->session->id,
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

        $this->course = Course::create([
            'department_id' => $dept->id,
            'code' => 'CSC 101',
            'title' => 'Intro to CS',
            'units' => 3,
            'level' => '100',
            'semester' => '1',
            'is_active' => true,
        ]);

        $studentUser = User::factory()->create();
        $studentUser->assignRole('student');

        $this->student = Student::create([
            'user_id' => $studentUser->id,
            'matriculation_number' => 'MIU/UG/CSC/001',
            'department_id' => $dept->id,
            'program_id' => $programme->id,
            'academic_stream' => 'UG',
            'current_level' => '100',
            'admitted_session_id' => $this->session->id,
        ]);

        Invoice::create([
            'user_id' => $studentUser->id,
            'reference' => 'INV-SCH-001',
            'type' => 'school_fee',
            'session_id' => $this->session->id,
            'amount' => 100000,
            'paid_amount' => 100000,
            'status' => 'paid',
        ]);

        CourseRegistration::create([
            'student_id' => $this->student->id,
            'course_id' => $this->course->id,
            'session_id' => $this->session->id,
            'semester_id' => $this->semester->id,
        ]);
    }

    public function test_view_student_registrations_allows_viewing_but_blocks_performing_registration(): void
    {
        $viewer = User::factory()->create();
        $viewer->givePermissionTo(['access_admin_dashboard', 'view_student_registrations']);

        $this->actingAs($viewer)
            ->get(route('admin.course_registration.index'))
            ->assertStatus(200)
            ->assertInertia(fn ($page) => $page
                ->component('Admin/Courses/RegistrationManager')
                ->where('canManageRegistration', false)
                ->where('canDownloadExamDocket', false)
            );

        $this->actingAs($viewer)
            ->get(route('admin.course_registration.manage', $this->student))
            ->assertStatus(200)
            ->assertInertia(fn ($page) => $page
                ->component('Admin/Students/CourseRegistration')
                ->where('canManageRegistration', false)
            );

        $formResp = $this->actingAs($viewer)->get(route('admin.course_registration.form', $this->student));
        $formResp->assertStatus(200)
            ->assertInertia(fn ($page) => $page->component('Admin/Students/CourseRegistrationFormView'));

        $this->actingAs($viewer)
            ->post(route('admin.course_registration.store', $this->student), ['courses' => [$this->course->id]])
            ->assertStatus(403);
    }

    public function test_manage_student_registrations_allows_performing_course_registration(): void
    {
        $manager = User::factory()->create();
        $manager->givePermissionTo(['access_admin_dashboard', 'manage_student_registrations']);

        $this->actingAs($manager)
            ->get(route('admin.course_registration.index'))
            ->assertStatus(200)
            ->assertInertia(fn ($page) => $page->where('canManageRegistration', true));

        $this->actingAs($manager)
            ->post(route('admin.course_registration.store', $this->student), ['courses' => [$this->course->id]])
            ->assertRedirect();
    }

    public function test_download_student_exam_docket_permission_and_seeder_roles(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);

        $adminRole = Role::findByName('admin');
        $superAdminRole = Role::findByName('super_admin');
        $hodRole = Role::findByName('hod');

        $this->assertTrue($adminRole->hasPermissionTo('download_student_exam_docket'));
        $this->assertTrue($superAdminRole->hasPermissionTo('download_student_exam_docket'));
        $this->assertFalse($hodRole->hasPermissionTo('download_student_exam_docket'));

        // Even when student download toggle is disabled, authorized staff can download
        SystemSetting::set('enable_exam_card_download', '0');

        $admin = User::factory()->create();
        $admin->assignRole('admin');

        $docketResp = $this->actingAs($admin)->get(route('admin.students.exam_docket', $this->student));
        $docketResp->assertStatus(200);
        $this->assertSame('application/pdf', $docketResp->headers->get('content-type'));

        $hod = User::factory()->create();
        $hod->assignRole('hod');
        $this->actingAs($hod)->get(route('admin.students.exam_docket', $this->student))->assertStatus(403);
    }
}
