<?php

namespace Tests\Feature;

use App\Models\Course;
use App\Models\CourseAllocation;
use App\Models\CourseRegistration;
use App\Models\Department;
use App\Models\Faculty;
use App\Models\GradingScale;
use App\Models\Invoice;
use App\Models\Programme;
use App\Models\Semester;
use App\Models\Session;
use App\Models\Staff;
use App\Models\Student;
use App\Models\User;
use App\Services\GradingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class FlexibleGradingAndCarryoverTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;
    protected User $lecturerUser;
    protected User $studentUser;
    protected Student $student;
    protected Session $session;
    protected Semester $firstSemester;
    protected Course $course100;
    protected Course $course200;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(\Database\Seeders\RolesAndPermissionsSeeder::class);

        $faculty = Faculty::create(['name' => 'Sciences', 'code' => 'SCI', 'is_active' => true]);
        $dept = Department::create(['name' => 'Computer Science', 'code' => 'CSC', 'faculty_id' => $faculty->id, 'is_active' => true]);
        $prog = Programme::create(['name' => 'B.Sc Computer Science', 'type' => 'UG', 'department_id' => $dept->id, 'max_credit_units' => 24, 'is_active' => true]);

        $this->admin = User::create([
            'name' => 'Exams Admin',
            'email' => 'exams-admin@portal.com',
            'password' => Hash::make('password'),
            'email_verified_at' => now(),
        ]);
        $this->admin->assignRole('admin');

        $this->lecturerUser = User::create([
            'name' => 'Lecturer User',
            'email' => 'lecturer@portal.com',
            'password' => Hash::make('password'),
            'email_verified_at' => now(),
        ]);
        $this->lecturerUser->assignRole('lecturer');

        Staff::create([
            'user_id' => $this->lecturerUser->id,
            'staff_number' => 'STF-001',
            'department_id' => $dept->id,
        ]);

        $this->studentUser = User::create([
            'name' => 'Test Student',
            'email' => 'student-co@portal.com',
            'password' => Hash::make('password'),
            'email_verified_at' => now(),
        ]);
        $this->studentUser->assignRole('student');

        $this->student = Student::create([
            'user_id' => $this->studentUser->id,
            'matric_number' => 'MIU2026100',
            'matriculation_number' => 'MIU2026100',
            'current_level' => 200,
            'programme_id' => $prog->id,
            'department_id' => $dept->id,
            'faculty_id' => $faculty->id,
            'academic_stream' => 'UG',
        ]);
        Cache::put("student_profile_completed_{$this->student->id}", true, 3600);

        $this->session = Session::create([
            'name' => '2025/2026',
            'start_date' => '2025-09-01',
            'end_date' => '2026-08-31',
            'type' => 'regular',
            'academic_stream' => 'UG',
            'calendar_type' => 'semester',
            'is_current' => true,
            'registration_enabled' => true,
        ]);

        $this->firstSemester = Semester::create([
            'session_id' => $this->session->id,
            'name' => 'First Semester',
            'is_current' => true,
        ]);

        Invoice::create([
            'user_id' => $this->studentUser->id,
            'session_id' => $this->session->id,
            'type' => 'school_fee',
            'reference' => 'SCH-CO-001',
            'invoice_number' => 'INV-CO-001',
            'amount' => 200000,
            'paid_amount' => 200000,
            'status' => 'paid',
        ]);

        $this->course100 = Course::create([
            'code' => 'CSC 101',
            'title' => 'Intro to Computing',
            'units' => 3,
            'department_id' => $dept->id,
            'level' => 100,
            'semester' => '1',
            'is_active' => true,
        ]);

        $this->course200 = Course::create([
            'code' => 'CSC 201',
            'title' => 'Data Structures',
            'units' => 3,
            'department_id' => $dept->id,
            'level' => 200,
            'semester' => '1',
            'is_active' => true,
        ]);

        $staff = Staff::where('user_id', $this->lecturerUser->id)->firstOrFail();
        CourseAllocation::create([
            'course_id' => $this->course200->id,
            'staff_id' => $staff->id,
            'session_id' => $this->session->id,
        ]);
    }

    public function test_exam_settings_permissions_and_custom_grading_scale(): void
    {
        // Lecturer cannot access Exam Settings
        $this->actingAs($this->lecturerUser)
            ->get(route('admin.exams.settings.index'))
            ->assertForbidden();

        // Admin can access and update 30/70 split
        $this->actingAs($this->admin)
            ->get(route('admin.exams.settings.index'))
            ->assertOk();

        $this->post(route('admin.exams.settings.update'), [
            'result_max_ca_score' => 30,
            'result_max_exam_score' => 70,
            'lecturers_can_enter_exam_scores' => false,
        ])->assertRedirect();

        // Admin can add a custom 4.0 Grading Scale and make it default
        $this->post(route('admin.exams.settings.scales.store'), [
            'name' => 'Custom 4.0 Scale',
            'stream' => 'UG',
            'is_default' => true,
            'is_active' => true,
            'rules' => [
                ['grade' => 'A', 'min' => 75, 'max' => 100, 'point' => 4.0],
                ['grade' => 'B', 'min' => 60, 'max' => 74, 'point' => 3.0],
                ['grade' => 'C', 'min' => 50, 'max' => 59, 'point' => 2.0],
                ['grade' => 'F', 'min' => 0, 'max' => 49, 'point' => 0.0],
            ],
        ])->assertRedirect();

        $grading = app(GradingService::class);
        $this->assertEquals(['grade' => 'A', 'point' => 4.0], $grading->calculate(75, 'UG'));
        $this->assertEquals(['grade' => 'B', 'point' => 3.0], $grading->calculate(70, 'UG'));
        $this->assertEquals(['grade' => 'F', 'point' => 0.0], $grading->calculate(45, 'UG'));
    }

    public function test_lecturer_can_only_enter_ca_scores_up_to_30_while_admin_enters_exam_70(): void
    {
        $reg = CourseRegistration::create([
            'student_id' => $this->student->id,
            'course_id' => $this->course200->id,
            'session_id' => $this->session->id,
            'semester_id' => $this->firstSemester->id,
            'ca_score' => 0,
            'exam_score' => 45,
        ]);

        // Lecturer submitting ca_score > 30 is rejected
        $this->actingAs($this->lecturerUser)
            ->post(route('admin.results.update', $this->course200->id), [
                'scores' => [
                    ['id' => $reg->id, 'ca_score' => 35, 'exam_score' => 60, 'is_absent' => false],
                ],
            ])->assertSessionHasErrors('scores.0.ca_score');

        // Lecturer submitting ca_score = 25 and tampered exam_score = 60 -> only ca_score updates; exam_score stays 45
        $this->post(route('admin.results.update', $this->course200->id), [
            'scores' => [
                ['id' => $reg->id, 'ca_score' => 25, 'exam_score' => 60, 'is_absent' => false],
            ],
        ])->assertRedirect();

        $reg->refresh();
        $this->assertEquals(25.0, (float) $reg->ca_score);
        $this->assertEquals(45.0, (float) $reg->exam_score);
        $this->assertEquals(70.0, (float) $reg->score);
        $this->assertEquals('A', $reg->grade);

        // Admin / Exams Officer can update exam_score up to 70
        $this->actingAs($this->admin)
            ->post(route('admin.results.update', $this->course200->id), [
                'scores' => [
                    ['id' => $reg->id, 'ca_score' => 20, 'exam_score' => 22, 'is_absent' => false],
                ],
            ])->assertRedirect();

        $reg->refresh();
        $this->assertEquals(42.0, (float) $reg->score);
        $this->assertEquals('E', $reg->grade);
        $this->assertEquals(1.0, (float) $reg->grade_point);
    }

    public function test_carryover_detection_registration_and_passed_course_block(): void
    {
        $prevSession = Session::create([
            'name' => '2024/2025',
            'start_date' => '2024-09-01',
            'end_date' => '2025-08-31',
            'type' => 'regular',
            'academic_stream' => 'UG',
            'calendar_type' => 'semester',
            'is_current' => false,
        ]);
        $prevSem = Semester::create([
            'session_id' => $prevSession->id,
            'name' => 'First Semester',
            'is_current' => false,
        ]);

        // Failed CSC 101 in previous session
        CourseRegistration::create([
            'student_id' => $this->student->id,
            'course_id' => $this->course100->id,
            'session_id' => $prevSession->id,
            'semester_id' => $prevSem->id,
            'ca_score' => 10,
            'exam_score' => 15,
            'score' => 25,
            'grade' => 'F',
            'grade_point' => 0.0,
            'is_published' => true,
        ]);

        $this->actingAs($this->studentUser);
        $page = $this->get(route('student.courses.create'))->assertOk()->viewData('page');
        $this->assertContains($this->course100->id, $page['props']['carryoverCourseIds']);

        // Register CSC 101 (carryover) + CSC 201 (200 level)
        $this->post(route('student.courses.store'), [
            'courses' => [$this->course100->id, $this->course200->id],
        ])->assertRedirect(route('student.courses.index'));

        $this->assertDatabaseHas('course_registrations', [
            'student_id' => $this->student->id,
            'course_id' => $this->course100->id,
            'session_id' => $this->session->id,
            'is_carryover' => 1,
        ]);

        // Once CSC 101 is passed and published, it disappears from carryovers and cannot be re-registered
        CourseRegistration::where('student_id', $this->student->id)
            ->where('course_id', $this->course100->id)
            ->where('session_id', $this->session->id)
            ->update([
                'score' => 65,
                'grade' => 'B',
                'grade_point' => 4.0,
                'is_published' => true,
            ]);

        $nextSession = Session::create([
            'name' => '2026/2027',
            'start_date' => '2026-09-01',
            'end_date' => '2027-08-31',
            'type' => 'regular',
            'academic_stream' => 'UG',
            'calendar_type' => 'semester',
            'is_current' => true,
            'registration_enabled' => true,
        ]);
        $this->session->update(['is_current' => false]);
        Semester::create(['session_id' => $nextSession->id, 'name' => 'First Semester', 'is_current' => true]);
        Invoice::create([
            'user_id' => $this->studentUser->id,
            'session_id' => $nextSession->id,
            'type' => 'school_fee',
            'reference' => 'SCH-CO-002',
            'invoice_number' => 'INV-CO-002',
            'amount' => 200000,
            'paid_amount' => 200000,
            'status' => 'paid',
        ]);
        \App\Services\AcademicCacheService::clearAll();

        $this->post(route('student.courses.store'), [
            'courses' => [$this->course100->id],
        ])->assertSessionHas('error');
    }

    public function test_admin_can_open_and_close_ca_upload_window_for_lecturers(): void
    {
        $reg = CourseRegistration::create([
            'student_id' => $this->student->id,
            'course_id' => $this->course200->id,
            'session_id' => $this->session->id,
            'semester_id' => $this->firstSemester->id,
            'ca_score' => 0,
            'exam_score' => 0,
        ]);

        // Admin disables CA upload
        $this->actingAs($this->admin)
            ->post(route('admin.exams.settings.update'), [
                'result_max_ca_score' => 30,
                'result_max_exam_score' => 70,
                'lecturers_can_enter_exam_scores' => false,
                'ca_upload_enabled' => false,
            ])->assertRedirect();

        // Lecturer is blocked from saving CA
        $this->actingAs($this->lecturerUser)
            ->post(route('admin.results.update', $this->course200->id), [
                'scores' => [
                    ['id' => $reg->id, 'ca_score' => 20, 'exam_score' => 0, 'is_absent' => false],
                ],
            ])->assertSessionHas('error');

        $this->assertEquals(0.0, (float) $reg->fresh()->ca_score);

        // Admin re-enables CA upload with an open window -> Lecturer succeeds
        $this->actingAs($this->admin)
            ->post(route('admin.exams.settings.update'), [
                'result_max_ca_score' => 30,
                'result_max_exam_score' => 70,
                'lecturers_can_enter_exam_scores' => false,
                'ca_upload_enabled' => true,
                'ca_upload_starts_at' => now()->subDay()->format('Y-m-d\TH:i'),
                'ca_upload_ends_at' => now()->addDay()->format('Y-m-d\TH:i'),
            ])->assertRedirect();

        $this->actingAs($this->lecturerUser)
            ->post(route('admin.results.update', $this->course200->id), [
                'scores' => [
                    ['id' => $reg->id, 'ca_score' => 20, 'exam_score' => 0, 'is_absent' => false],
                ],
            ])->assertRedirect();

        $this->assertEquals(20.0, (float) $reg->fresh()->ca_score);
    }
}
