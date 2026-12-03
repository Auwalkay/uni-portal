<?php

namespace Tests\Feature\Student;

use App\Models\Course;
use App\Models\CourseRegistration;
use App\Models\Department;
use App\Models\Faculty;
use App\Models\Invoice;
use App\Models\Programme;
use App\Models\Semester;
use App\Models\Session;
use App\Models\Student;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class CourseRegistrationDeadlineEnforcementTest extends TestCase
{
    use RefreshDatabase;

    private User $studentUser;
    private Student $student;
    private Session $session;
    private Semester $firstSemester;
    private Course $course1;
    private Course $course2;

    protected function setUp(): void
    {
        parent::setUp();

        Permission::firstOrCreate(['name' => 'access_student_portal', 'guard_name' => 'web']);
        Role::firstOrCreate(['name' => 'student', 'guard_name' => 'web']);

        $this->session = Session::create([
            'name' => '2026/2027',
            'start_date' => now()->subMonth(),
            'end_date' => now()->addMonths(10),
            'is_current' => true,
            'registration_enabled' => true,
        ]);

        $this->firstSemester = Semester::create([
            'session_id' => $this->session->id,
            'name' => '1st Semester',
            'is_current' => true,
            'registration_starts_at' => now()->subWeeks(2)->toDateString(),
            'registration_ends_at' => now()->subDay()->toDateString(),
        ]);

        Semester::create([
            'session_id' => $this->session->id,
            'name' => '2nd Semester',
            'is_current' => false,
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

        $this->course1 = Course::create([
            'department_id' => $dept->id,
            'code' => 'CSC 101',
            'title' => 'Intro to CS',
            'units' => 3,
            'level' => '100',
            'semester' => '1',
            'is_active' => true,
        ]);

        $this->course2 = Course::create([
            'department_id' => $dept->id,
            'code' => 'CSC 103',
            'title' => 'Logic Design',
            'units' => 3,
            'level' => '100',
            'semester' => '1',
            'is_active' => true,
        ]);

        $this->studentUser = User::factory()->create(['email_verified_at' => now()]);
        $this->studentUser->assignRole('student');
        $this->studentUser->givePermissionTo('access_student_portal');

        $this->student = Student::create([
            'user_id' => $this->studentUser->id,
            'matriculation_number' => 'MIU/UG/CSC/001',
            'department_id' => $dept->id,
            'program_id' => $programme->id,
            'academic_stream' => 'UG',
            'current_level' => '100',
            'admitted_session_id' => $this->session->id,
        ]);

        Invoice::create([
            'user_id' => $this->studentUser->id,
            'reference' => 'INV-SCH-001',
            'type' => 'school_fee',
            'session_id' => $this->session->id,
            'amount' => 100000,
            'paid_amount' => 100000,
            'status' => 'paid',
        ]);

        CourseRegistration::create([
            'student_id' => $this->student->id,
            'course_id' => $this->course1->id,
            'session_id' => $this->session->id,
            'semester_id' => $this->firstSemester->id,
        ]);
    }

    public function test_student_can_preview_and_download_but_cannot_edit_after_deadline(): void
    {
        // Index shows registration is closed (view/download only)
        $this->withoutMiddleware()
            ->actingAs($this->studentUser)
            ->get(route('student.courses.index'))
            ->assertStatus(200)
            ->assertInertia(fn ($page) => $page
                ->component('Student/Courses/Index')
                ->where('isRegistrationOpen', false)
            );

        // Preview/Download form still works after deadline
        $this->withoutMiddleware()
            ->actingAs($this->studentUser)
            ->get(route('student.courses.form'))
            ->assertStatus(200);

        // Edit page redirects back to index with error
        $this->withoutMiddleware()
            ->actingAs($this->studentUser)
            ->get(route('student.courses.create'))
            ->assertRedirect(route('student.courses.index'))
            ->assertSessionHas('error');

        // Store rejects modification and keeps existing registration unchanged
        $this->withoutMiddleware()
            ->actingAs($this->studentUser)
            ->post(route('student.courses.store'), [
                'courses' => [$this->course1->id, $this->course2->id],
            ])
            ->assertRedirect()
            ->assertSessionHas('error');

        $this->assertDatabaseHas('course_registrations', [
            'student_id' => $this->student->id,
            'course_id' => $this->course1->id,
        ]);
        $this->assertDatabaseMissing('course_registrations', [
            'student_id' => $this->student->id,
            'course_id' => $this->course2->id,
        ]);
    }

    public function test_student_can_modify_when_deadline_is_in_future(): void
    {
        $this->firstSemester->update([
            'registration_ends_at' => now()->addDays(5)->toDateString(),
        ]);

        $this->withoutMiddleware()
            ->actingAs($this->studentUser)
            ->get(route('student.courses.index'))
            ->assertStatus(200)
            ->assertInertia(fn ($page) => $page->where('isRegistrationOpen', true));

        $this->withoutMiddleware()
            ->actingAs($this->studentUser)
            ->post(route('student.courses.store'), [
                'courses' => [$this->course1->id, $this->course2->id],
            ])
            ->assertRedirect(route('student.courses.index'));

        $this->assertDatabaseHas('course_registrations', [
            'student_id' => $this->student->id,
            'course_id' => $this->course2->id,
        ]);
    }
}
