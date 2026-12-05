<?php

namespace Tests\Feature\Admin;

use App\Models\Course;
use App\Models\CourseRegistration;
use App\Models\Department;
use App\Models\Exam;
use App\Models\ExamAttendance;
use App\Models\ExamInvigilator;
use App\Models\ExamSchedule;
use App\Models\Faculty;
use App\Models\Invoice;
use App\Models\Programme;
use App\Models\Semester;
use App\Models\Session;
use App\Models\Staff;
use App\Models\Student;
use App\Models\User;
use App\Services\ExamManagementService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class SafeExamBatchTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private Session $ugSession;
    private Semester $ugSemester;
    private Department $dept;
    private Programme $ugProg;

    protected function setUp(): void
    {
        parent::setUp();

        Role::firstOrCreate(['name' => 'super_admin']);
        Role::firstOrCreate(['name' => 'admin']);
        Role::firstOrCreate(['name' => 'student']);
        Permission::firstOrCreate(['name' => 'manage_exams']);

        $this->admin = User::factory()->create();
        $this->admin->assignRole('super_admin');

        $this->ugSession = Session::create([
            'name' => '2026/2027',
            'academic_stream' => 'UG',
            'calendar_type' => 'semester',
            'start_date' => '2026-09-01',
            'end_date' => '2027-07-31',
            'is_current' => true,
        ]);

        $this->ugSemester = Semester::create([
            'session_id' => $this->ugSession->id,
            'name' => 'First',
            'is_current' => true,
        ]);

        $faculty = Faculty::create(['name' => 'Science', 'code' => 'SCI']);
        $this->dept = Department::create([
            'faculty_id' => $faculty->id,
            'name' => 'Computer Science',
            'code' => 'CSC',
        ]);
        $this->ugProg = Programme::create([
            'department_id' => $this->dept->id,
            'name' => 'B.Sc Computer Science',
            'type' => 'UG',
            'academic_stream' => 'UG',
            'duration' => 4,
            'is_active' => true,
        ]);
    }

    public function test_detect_all_conflicts_identifies_invigilator_student_and_capacity_issues(): void
    {
        $course1 = Course::create([
            'department_id' => $this->dept->id,
            'code' => 'CSC101',
            'title' => 'Intro to CS',
            'units' => 3,
            'level' => '100',
            'semester' => '1',
        ]);
        $course2 = Course::create([
            'department_id' => $this->dept->id,
            'code' => 'MTH101',
            'title' => 'Calculus I',
            'units' => 3,
            'level' => '100',
            'semester' => '1',
        ]);

        $s1 = ExamSchedule::create([
            'reference_id' => 'EXM-TST1',
            'session_id' => $this->ugSession->id,
            'semester_id' => $this->ugSemester->id,
            'department_id' => $this->dept->id,
            'level' => '100',
            'course_id' => $course1->id,
            'exam_date' => '2026-12-10',
            'start_time' => '09:00',
            'end_time' => '12:00',
            'venue' => 'Hall A',
            'max_capacity' => 1,
        ]);

        $s2 = ExamSchedule::create([
            'reference_id' => 'EXM-TST2',
            'session_id' => $this->ugSession->id,
            'semester_id' => $this->ugSemester->id,
            'department_id' => $this->dept->id,
            'level' => '100',
            'course_id' => $course2->id,
            'exam_date' => '2026-12-10',
            'start_time' => '10:00',
            'end_time' => '13:00',
            'venue' => 'Hall B',
            'max_capacity' => 50,
        ]);

        // Double-book same invigilator
        $staffUser = User::factory()->create(['name' => 'Dr. Invigilator']);
        $staff = Staff::create([
            'user_id' => $staffUser->id,
            'staff_number' => 'STF-INV-01',
            'department_id' => $this->dept->id,
        ]);
        ExamInvigilator::create(['exam_schedule_id' => $s1->id, 'staff_id' => $staff->id, 'role' => 'chief']);
        ExamInvigilator::create(['exam_schedule_id' => $s2->id, 'staff_id' => $staff->id, 'role' => 'assistant']);

        // Register 2 students for course1 (exceeds max_capacity=1) and 1 shared student for course2 (student clash)
        $stuUser1 = User::factory()->create();
        $stu1 = Student::create([
            'user_id' => $stuUser1->id,
            'matriculation_number' => 'MIU26001',
            'department_id' => $this->dept->id,
            'program_id' => $this->ugProg->id,
            'current_level' => '100',
            'admitted_session_id' => $this->ugSession->id,
        ]);
        $stuUser2 = User::factory()->create();
        $stu2 = Student::create([
            'user_id' => $stuUser2->id,
            'matriculation_number' => 'MIU26002',
            'department_id' => $this->dept->id,
            'program_id' => $this->ugProg->id,
            'current_level' => '100',
            'admitted_session_id' => $this->ugSession->id,
        ]);

        CourseRegistration::create([
            'student_id' => $stu1->id,
            'course_id' => $course1->id,
            'session_id' => $this->ugSession->id,
            'semester_id' => $this->ugSemester->id,
        ]);
        CourseRegistration::create([
            'student_id' => $stu2->id,
            'course_id' => $course1->id,
            'session_id' => $this->ugSession->id,
            'semester_id' => $this->ugSemester->id,
        ]);
        CourseRegistration::create([
            'student_id' => $stu1->id,
            'course_id' => $course2->id,
            'session_id' => $this->ugSession->id,
            'semester_id' => $this->ugSemester->id,
        ]);

        $conflicts = app(ExamManagementService::class)->detectAllConflicts($this->ugSession->id, $this->ugSemester->id);

        $this->assertCount(1, $conflicts['invigilator_conflicts']);
        $this->assertCount(1, $conflicts['student_conflicts']);
        $this->assertSame(1, $conflicts['student_conflicts'][0]['affected_students']);
        $this->assertCount(1, $conflicts['capacity_warnings']);
        $this->assertSame('CSC 101', $conflicts['capacity_warnings'][0]['course_code']);
    }

    public function test_verify_pass_does_not_mutate_invoices_and_local_qr_works_offline(): void
    {
        Http::fake(); // Ensure zero external HTTP calls for QR

        $qrUri = ExamManagementService::generateLocalQrDataUri('EXM-2026-S1-MIU26001-ABCD');
        $this->assertStringStartsWith('data:image/svg+xml;base64,', $qrUri);
        Http::assertNothingSent();

        $stuUser = User::factory()->create();
        $student = Student::create([
            'user_id' => $stuUser->id,
            'matriculation_number' => 'MIU26003',
            'academic_stream' => 'UG',
            'department_id' => $this->dept->id,
            'program_id' => $this->ugProg->id,
            'current_level' => '100',
            'admitted_session_id' => $this->ugSession->id,
        ]);

        $expiredOtherInvoice = Invoice::create([
            'user_id' => $stuUser->id,
            'session_id' => $this->ugSession->id,
            'reference' => 'INV-EXP-001',
            'type' => 'other_fee',
            'amount' => 5000,
            'paid_amount' => 0,
            'status' => 'pending',
            'due_date' => now()->subDays(2),
        ]);

        Invoice::create([
            'user_id' => $stuUser->id,
            'session_id' => $this->ugSession->id,
            'reference' => 'INV-SCH-001',
            'type' => 'school_fee',
            'amount' => 100000,
            'paid_amount' => 100000,
            'status' => 'paid',
        ]);

        $course = Course::create([
            'department_id' => $this->dept->id,
            'code' => 'CSC102',
            'title' => 'Algorithms',
            'units' => 3,
            'level' => '100',
            'semester' => '1',
        ]);

        CourseRegistration::create([
            'student_id' => $student->id,
            'course_id' => $course->id,
            'session_id' => $this->ugSession->id,
            'semester_id' => $this->ugSemester->id,
        ]);

        $result = app(ExamManagementService::class)->verifyStudentPass('MIU26003', $this->ugSession->id, $this->ugSemester->id);

        $this->assertNotNull($result);
        $this->assertTrue($result['is_cleared']);
        $this->assertSame('UG', $result['student']['academic_stream']);

        // Read-only verification must NOT mutate the expired invoice status
        $this->assertSame('pending', $expiredOtherInvoice->fresh()->status);
    }

    public function test_attendance_sheet_pdf_and_script_reconciliation_work(): void
    {
        $course = Course::create([
            'department_id' => $this->dept->id,
            'code' => 'CSC201',
            'title' => 'Data Structures',
            'units' => 3,
            'level' => '200',
            'semester' => '1',
        ]);

        $schedule = ExamSchedule::create([
            'reference_id' => 'EXM-REC1',
            'session_id' => $this->ugSession->id,
            'semester_id' => $this->ugSemester->id,
            'department_id' => $this->dept->id,
            'level' => '200',
            'course_id' => $course->id,
            'exam_date' => '2026-12-12',
            'start_time' => '09:00',
            'end_time' => '12:00',
            'venue' => 'Main Hall',
            'max_capacity' => 100,
        ]);

        $stuUser = User::factory()->create();
        $student = Student::create([
            'user_id' => $stuUser->id,
            'matriculation_number' => 'MIU26009',
            'department_id' => $this->dept->id,
            'program_id' => $this->ugProg->id,
            'current_level' => '200',
            'admitted_session_id' => $this->ugSession->id,
        ]);

        CourseRegistration::create([
            'student_id' => $student->id,
            'course_id' => $course->id,
            'session_id' => $this->ugSession->id,
            'semester_id' => $this->ugSemester->id,
        ]);

        ExamAttendance::create([
            'exam_schedule_id' => $schedule->id,
            'student_id' => $student->id,
            'verified_by' => $this->admin->id,
            'verified_at' => now(),
            'status' => 'present',
        ]);

        // Download printable attendance sheet PDF
        $this->actingAs($this->admin)
            ->get(route('admin.exams.attendance_sheet', $schedule->id))
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf');

        // Reconcile scripts
        $this->actingAs($this->admin)
            ->post(route('admin.exams.reconcile', $schedule->id), [
                'scripts_collected' => 1,
                'reconciliation_notes' => 'All scripts accounted for.',
            ])
            ->assertRedirect();

        $schedule->refresh();
        $this->assertSame(1, (int) $schedule->scripts_collected);
        $this->assertSame($this->admin->id, $schedule->reconciled_by);
        $this->assertNotNull($schedule->reconciled_at);
    }
}
