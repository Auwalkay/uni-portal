<?php

namespace Tests\Feature\Staff;

use App\Models\Course;
use App\Models\CourseAllocation;
use App\Models\Department;
use App\Models\Faculty;
use App\Models\Session;
use App\Models\Staff;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class CourseStudentUploadRestrictionTest extends TestCase
{
    use RefreshDatabase;

    private Course $course;
    private Session $session;

    protected function setUp(): void
    {
        parent::setUp();

        Permission::firstOrCreate(['name' => 'access_admin_dashboard', 'guard_name' => 'web']);
        Permission::firstOrCreate(['name' => 'view_results', 'guard_name' => 'web']);
        Permission::firstOrCreate(['name' => 'manage_student_registrations', 'guard_name' => 'web']);
        Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'web']);
        Role::firstOrCreate(['name' => 'lecturer', 'guard_name' => 'web']);

        $this->session = Session::create([
            'name' => '2026/2027',
            'start_date' => now()->subMonth(),
            'end_date' => now()->addMonths(10),
            'is_current' => true,
        ]);

        $faculty = Faculty::create(['name' => 'Science', 'code' => 'SCI']);
        $dept = Department::create(['faculty_id' => $faculty->id, 'name' => 'Computer Science', 'code' => 'CSC']);
        $this->course = Course::create([
            'department_id' => $dept->id,
            'code' => 'CSC 201',
            'title' => 'Computer Programming I',
            'units' => 3,
            'level' => '200',
            'semester' => '1',
        ]);
    }

    public function test_lecturer_cannot_upload_students_or_download_upload_template_on_course_page(): void
    {
        $lecturerUser = User::factory()->create();
        $lecturerUser->assignRole('lecturer');
        $lecturerUser->givePermissionTo(['access_admin_dashboard', 'view_results']);

        $staff = Staff::create([
            'user_id' => $lecturerUser->id,
            'department_id' => $this->course->department_id,
            'staff_number' => 'STF-001',
            'is_academic' => true,
        ]);

        CourseAllocation::create([
            'course_id' => $this->course->id,
            'staff_id' => $staff->id,
            'session_id' => $this->session->id,
        ]);

        $this->actingAs($lecturerUser)
            ->get(route('admin.teaching.courses.show', $this->course))
            ->assertStatus(200)
            ->assertInertia(fn ($page) => $page
                ->component('Staff/Course/Show')
                ->where('canUploadStudents', false)
            );

        $file = UploadedFile::fake()->createWithContent('students.csv', "matriculation_number,student_name\nMIU/001,Test Student\n");

        $this->actingAs($lecturerUser)
            ->post(route('admin.teaching.courses.students.upload', $this->course), ['file' => $file])
            ->assertStatus(403);

        $this->actingAs($lecturerUser)
            ->get(route('admin.teaching.courses.students.template', $this->course))
            ->assertStatus(403);
    }

    public function test_authorized_admin_with_manage_student_registrations_can_access_upload_students(): void
    {
        $adminUser = User::factory()->create();
        $adminUser->assignRole('admin');
        $adminUser->givePermissionTo(['access_admin_dashboard', 'view_results', 'manage_student_registrations']);

        $this->actingAs($adminUser)
            ->get(route('admin.teaching.courses.show', $this->course))
            ->assertStatus(200)
            ->assertInertia(fn ($page) => $page
                ->component('Staff/Course/Show')
                ->where('canUploadStudents', true)
            );

        $this->actingAs($adminUser)
            ->get(route('admin.teaching.courses.students.template', $this->course))
            ->assertStatus(200);
    }
}
