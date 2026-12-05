<?php

namespace Tests\Feature\Admin;

use App\Models\Course;
use App\Models\CourseRegistration;
use App\Models\Department;
use App\Models\Exam;
use App\Models\Faculty;
use App\Models\Programme;
use App\Models\Semester;
use App\Models\Session;
use App\Models\Student;
use App\Models\StudentCourseAttendance;
use App\Models\SystemSetting;
use App\Models\User;
use App\Services\ExamManagementService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class ExamDocketAndAttendanceToggleTest extends TestCase
{
    use RefreshDatabase;

    private User $examOfficer;
    private User $studentUser;
    private Student $student;
    private Session $session;
    private Semester $semester;
    private Course $course;
    private CourseRegistration $registration;
    private Exam $exam;

    protected function setUp(): void
    {
        parent::setUp();

        Role::firstOrCreate(['name' => 'exams_officer']);
        Role::firstOrCreate(['name' => 'student']);
        Permission::firstOrCreate(['name' => 'access_admin_dashboard']);
        Permission::firstOrCreate(['name' => 'access_student_portal']);
        Permission::firstOrCreate(['name' => 'manage_exams']);
        Permission::firstOrCreate(['name' => 'publish_exams']);

        $this->examOfficer = User::factory()->create();
        $this->examOfficer->assignRole('exams_officer');
        $this->examOfficer->givePermissionTo(['access_admin_dashboard', 'manage_exams', 'publish_exams']);

        $this->session = Session::create([
            'name' => '2026/2027',
            'academic_stream' => 'UG',
            'calendar_type' => 'semester',
            'start_date' => '2026-09-01',
            'end_date' => '2027-07-31',
            'is_current' => true,
        ]);

        $this->semester = Semester::create([
            'session_id' => $this->session->id,
            'name' => 'First',
            'is_current' => true,
        ]);

        $faculty = Faculty::create(['name' => 'Science', 'code' => 'SCI']);
        $dept = Department::create(['faculty_id' => $faculty->id, 'name' => 'Computer Science', 'code' => 'CSC']);
        $prog = Programme::create([
            'department_id' => $dept->id,
            'name' => 'B.Sc Computer Science',
            'type' => 'UG',
            'academic_stream' => 'UG',
            'duration' => 4,
            'is_active' => true,
        ]);

        $this->course = Course::create([
            'department_id' => $dept->id,
            'code' => 'CSC101',
            'title' => 'Intro to CS',
            'units' => 3,
            'level' => '100',
            'semester' => '1',
        ]);

        $this->studentUser = User::factory()->create();
        $this->studentUser->assignRole('student');
        $this->studentUser->givePermissionTo('access_student_portal');
        $this->student = Student::create([
            'user_id' => $this->studentUser->id,
            'matriculation_number' => 'MIU26001',
            'department_id' => $dept->id,
            'program_id' => $prog->id,
            'current_level' => '100',
            'admitted_session_id' => $this->session->id,
        ]);

        $this->registration = CourseRegistration::create([
            'student_id' => $this->student->id,
            'course_id' => $this->course->id,
            'session_id' => $this->session->id,
            'semester_id' => $this->semester->id,
        ]);

        $this->exam = Exam::create([
            'reference_id' => 'EX-2026-01',
            'title' => '2026/2027 First Semester Exams',
            'session_id' => $this->session->id,
            'semester_id' => $this->semester->id,
            'exam_type' => 'final',
            'is_published' => true,
            'docket_printing_enabled' => true,
            'enforce_attendance_clearance' => false,
            'min_attendance_percentage' => 75,
        ]);
    }

    public function test_exam_officer_can_toggle_docket_printing_and_student_download_is_blocked_when_disabled(): void
    {
        // Disable docket printing for this scheduled exam
        $this->actingAs($this->examOfficer)
            ->post(route('admin.exams.exercises.toggle_docket', $this->exam->id))
            ->assertRedirect();

        $this->assertFalse($this->exam->fresh()->docket_printing_enabled);

        // Student lock blocks PDF generation
        $studentResult = ExamManagementService::generateExamCardPdf($this->student, $this->session->id, $this->semester->id, true);
        $this->assertSame(403, $studentResult['status']);

        // Admin override still succeeds
        $adminResult = ExamManagementService::generateExamCardPdf($this->student, $this->session->id, $this->semester->id, false);
        $this->assertArrayHasKey('pdf', $adminResult);

        // Re-enable docket printing
        $this->actingAs($this->examOfficer)
            ->post(route('admin.exams.exercises.toggle_docket', $this->exam->id))
            ->assertRedirect();

        $this->assertTrue($this->exam->fresh()->docket_printing_enabled);
    }

    public function test_exam_officer_can_toggle_per_exam_and_global_attendance_clearance(): void
    {
        // Record 50% attendance (1 present, 1 absent)
        StudentCourseAttendance::create([
            'course_registration_id' => $this->registration->id,
            'student_id' => $this->student->id,
            'course_id' => $this->course->id,
            'session_id' => $this->session->id,
            'attendance_date' => '2026-10-01',
            'status' => 'present',
        ]);
        StudentCourseAttendance::create([
            'course_registration_id' => $this->registration->id,
            'student_id' => $this->student->id,
            'course_id' => $this->course->id,
            'session_id' => $this->session->id,
            'attendance_date' => '2026-10-02',
            'status' => 'absent',
        ]);

        // Toggle per-exam attendance clearance ON (min 75%)
        $this->actingAs($this->examOfficer)
            ->post(route('admin.exams.exercises.toggle_attendance', $this->exam->id), [
                'min_attendance_percentage' => 75,
            ])
            ->assertRedirect();

        $this->assertTrue($this->exam->fresh()->enforce_attendance_clearance);

        // Student at 50% is blocked from PDF download
        $blocked = ExamManagementService::generateExamCardPdf($this->student, $this->session->id, $this->semester->id, true);
        $this->assertSame(403, $blocked['status']);

        // Toggle global attendance clearance ON (min 60%)
        $this->actingAs($this->examOfficer)
            ->post(route('admin.exams.toggle_global_attendance'), [
                'enabled' => true,
                'min_percentage' => 60,
            ])
            ->assertRedirect();

        $this->assertSame('1', SystemSetting::get('enforce_attendance_for_exam_docket'));
        $this->assertSame('60', SystemSetting::get('attendance_exam_docket_min_percentage'));
    }

    public function test_student_cannot_toggle_exam_docket_or_attendance_clearance(): void
    {
        $this->actingAs($this->studentUser)
            ->post(route('admin.exams.exercises.toggle_docket', $this->exam->id))
            ->assertForbidden();

        $this->actingAs($this->studentUser)
            ->post(route('admin.exams.exercises.toggle_attendance', $this->exam->id))
            ->assertForbidden();

        $this->actingAs($this->studentUser)
            ->post(route('admin.exams.toggle_global_docket'))
            ->assertForbidden();
    }

    public function test_global_docket_access_toggle_disables_student_docket_page_and_pdf(): void
    {
        \Illuminate\Support\Facades\Cache::put("student_profile_completed_{$this->student->id}", true, 3600);

        $this->actingAs($this->examOfficer)
            ->post(route('admin.exams.toggle_global_docket'))
            ->assertRedirect();

        $this->assertSame('0', SystemSetting::get('enable_exam_card_download'));

        $this->actingAs($this->studentUser)
            ->get(route('student.exam_docket.index'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('docketAccessEnabled', false)
            );

        $blocked = ExamManagementService::generateExamCardPdf($this->student, $this->session->id, $this->semester->id, true);
        $this->assertSame(403, $blocked['status']);
    }

    public function test_student_cannot_view_or_download_docket_when_no_exam_exists_for_session(): void
    {
        \Illuminate\Support\Facades\Cache::put("student_profile_completed_{$this->student->id}", true, 3600);

        // Remove the 2026/2027 exam exercise and create a published exam only in an older session
        $this->exam->delete();

        $oldSession = Session::create([
            'name' => '2025/2026',
            'academic_stream' => 'UG',
            'calendar_type' => 'semester',
            'start_date' => '2025-09-01',
            'end_date' => '2026-07-31',
            'is_current' => false,
        ]);
        $oldSemester = Semester::create([
            'session_id' => $oldSession->id,
            'name' => 'First',
            'is_current' => false,
        ]);
        Exam::create([
            'reference_id' => 'EX-2025-01',
            'title' => '2025/2026 Exams',
            'session_id' => $oldSession->id,
            'semester_id' => $oldSemester->id,
            'exam_type' => 'final',
            'is_published' => true,
            'docket_printing_enabled' => true,
        ]);

        // 2026/2027 docket must NOT be marked published just because 2025/2026 was published
        $this->actingAs($this->studentUser)
            ->get(route('student.exam_docket.index'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('isPublished', false)
            );

        $blocked = ExamManagementService::generateExamCardPdf($this->student, $this->session->id, $this->semester->id, true);
        $this->assertSame(403, $blocked['status']);
    }

    public function test_creating_exam_exercise_auto_generates_title_from_session_and_semester(): void
    {
        Permission::firstOrCreate(['name' => 'create_exams']);
        $this->examOfficer->givePermissionTo('create_exams');

        $this->actingAs($this->examOfficer)
            ->post(route('admin.exams.exercises.store'), [
                'session_id' => $this->session->id,
                'semester_id' => $this->semester->id,
                'exam_type' => 'final',
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('exams', [
            'session_id' => $this->session->id,
            'semester_id' => $this->semester->id,
            'title' => '2026/2027 First Semester Examinations',
        ]);
    }
}
