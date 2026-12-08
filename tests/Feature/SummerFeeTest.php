<?php

namespace Tests\Feature;

use App\Models\Course;
use App\Models\CourseRegistration;
use App\Models\Department;
use App\Models\Faculty;
use App\Models\FeeConfiguration;
use App\Models\FeeType;
use App\Models\Invoice;
use App\Models\Programme;
use App\Models\Semester;
use App\Models\Session;
use App\Models\Student;
use App\Models\SystemSetting;
use App\Models\User;
use App\Services\ExamManagementService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class SummerFeeTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;
    protected User $studentUser;
    protected Student $student;
    protected Session $session;
    protected Semester $firstSemester;
    protected Semester $secondSemester;
    protected Semester $summerSemester;
    protected Course $course1;
    protected Course $course2;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(\Database\Seeders\RolesAndPermissionsSeeder::class);

        $this->admin = User::create([
            'name' => 'Admin User',
            'email' => 'admin-summer@portal.com',
            'password' => Hash::make('password'),
        ]);
        $this->admin->assignRole('admin');

        $this->studentUser = User::create([
            'name' => 'Summer Student',
            'email' => 'student-summer@portal.com',
            'password' => Hash::make('password'),
        ]);
        $this->studentUser->assignRole('student');

        $faculty = Faculty::create(['name' => 'Sciences', 'code' => 'SCI', 'is_active' => true]);
        $dept = Department::create(['name' => 'Computer Science', 'code' => 'CSC', 'faculty_id' => $faculty->id, 'is_active' => true]);
        $prog = Programme::create(['name' => 'B.Sc Computer Science', 'type' => 'UG', 'department_id' => $dept->id, 'max_credit_units' => 24, 'is_active' => true]);

        $this->student = Student::create([
            'user_id' => $this->studentUser->id,
            'matric_number' => 'MIU2026001',
            'matriculation_number' => 'MIU2026001',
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
            'is_current' => false,
        ]);

        $this->secondSemester = Semester::create([
            'session_id' => $this->session->id,
            'name' => 'Second Semester',
            'is_current' => false,
        ]);

        $this->summerSemester = Semester::create([
            'session_id' => $this->session->id,
            'name' => 'Summer Semester',
            'is_current' => true,
        ]);

        // Paid regular school fee
        Invoice::create([
            'user_id' => $this->studentUser->id,
            'session_id' => $this->session->id,
            'type' => 'school_fee',
            'reference' => 'SCH-TEST-001',
            'invoice_number' => 'INV-SCH-001',
            'amount' => 200000,
            'paid_amount' => 200000,
            'status' => 'paid',
        ]);

        $this->course1 = Course::create([
            'code' => 'CSC 201',
            'title' => 'Data Structures',
            'units' => 3,
            'department_id' => $dept->id,
            'level' => 200,
            'semester' => '1',
            'is_active' => true,
        ]);

        $this->course2 = Course::create([
            'code' => 'CSC 202',
            'title' => 'Algorithms',
            'units' => 3,
            'department_id' => $dept->id,
            'level' => 200,
            'semester' => '2',
            'is_active' => true,
        ]);

        // Existing First Semester registration that should stay untouched and not be billed in Summer
        CourseRegistration::create([
            'student_id' => $this->student->id,
            'course_id' => $this->course1->id,
            'session_id' => $this->session->id,
            'semester_id' => $this->firstSemester->id,
        ]);
    }

    public function test_summer_registration_generates_default_100k_base_fee_plus_per_course_fee(): void
    {
        $feeType = FeeType::create(['name' => 'Summer Course Fee']);
        FeeConfiguration::create([
            'session_id' => $this->session->id,
            'semester_id' => $this->summerSemester->id,
            'fee_type_id' => $feeType->id,
            'amount' => 15000,
            'is_per_course' => true,
        ]);

        $this->actingAs($this->studentUser);

        $this->get(route('student.courses.index'))->assertOk();
        $this->get(route('student.courses.create'))->assertOk();

        // Submit both CSC 201 (retake from 1st sem) and CSC 202 (2nd sem) for Summer
        $response = $this->post(route('student.courses.store'), [
            'courses' => [$this->course1->id, $this->course2->id],
        ]);

        $response->assertRedirect(route('student.payments.index'));

        // Both CSC 201 and CSC 202 enrolled in Summer Semester, while CSC 201 also stays in First Semester
        $this->assertDatabaseHas('course_registrations', [
            'student_id' => $this->student->id,
            'course_id' => $this->course2->id,
            'semester_id' => $this->summerSemester->id,
        ]);
        $this->assertDatabaseHas('course_registrations', [
            'student_id' => $this->student->id,
            'course_id' => $this->course1->id,
            'semester_id' => $this->summerSemester->id,
        ]);
        $this->assertDatabaseHas('course_registrations', [
            'student_id' => $this->student->id,
            'course_id' => $this->course1->id,
            'semester_id' => $this->firstSemester->id,
        ]);

        // Invoice = 100,000 base + (15,000 * 2 summer courses) = 130,000
        $invoice = Invoice::where('user_id', $this->studentUser->id)
            ->where('type', 'summer_fee')
            ->first();

        $this->assertNotNull($invoice);
        $this->assertEquals(130000.0, (float) $invoice->amount);
        $this->assertEquals('pending', $invoice->status);
        $this->assertCount(3, $invoice->items);
    }

    public function test_admin_can_configure_global_and_session_summer_fee_amount(): void
    {
        $this->actingAs($this->admin);

        // Global SystemSetting update
        $this->post(route('admin.settings.update'), [
            'key' => 'summer_fee_amount',
            'value' => '120000',
        ])->assertRedirect();

        $this->assertEquals('120000', SystemSetting::get('summer_fee_amount'));
        $this->assertEquals(120000.0, $this->session->fresh()->resolveSummerFeeAmount());

        // Per-session override
        $this->put(route('admin.sessions.settings', $this->session->id), [
            'registration_enabled' => true,
            'applications_enabled' => false,
            'admissions_enabled' => false,
            'school_fee_payment_enabled' => true,
            'summer_fee_amount' => 150000,
        ])->assertRedirect();

        $this->assertEquals(150000.0, $this->session->fresh()->resolveSummerFeeAmount());
    }

    public function test_summer_fee_payment_is_required_for_course_form_and_exam_docket(): void
    {
        $this->actingAs($this->studentUser);

        $this->post(route('student.courses.store'), [
            'courses' => [$this->course1->id, $this->course2->id],
        ])->assertRedirect(route('student.payments.index'));

        $invoice = Invoice::where('user_id', $this->studentUser->id)
            ->where('type', 'summer_fee')
            ->firstOrFail();

        $this->assertEquals(100000.0, (float) $invoice->amount);

        // Course form download for First Semester is allowed even while Summer Fee is pending
        $this->get(route('student.courses.form', [
            'session_id' => $this->session->id,
            'semester_id' => $this->firstSemester->id,
        ]))->assertOk();

        // Course form download for active Summer Semester or All Semesters is blocked while pending
        $this->get(route('student.courses.form', ['session_id' => $this->session->id]))
            ->assertRedirect(route('student.payments.index'));
        $this->get(route('student.courses.form', [
            'session_id' => $this->session->id,
            'semester_id' => 'all',
        ]))->assertRedirect(route('student.payments.index'));

        // Exam docket blocked while summer_fee is pending
        $examService = app(ExamManagementService::class);
        $token = ExamManagementService::generatePassToken($this->student, $this->session, $this->summerSemester);
        $docketBefore = $examService->verifyStudentPass($token, $this->session->id, $this->summerSemester->id);
        $this->assertFalse($docketBefore['is_fee_cleared']);

        // Mark summer_fee paid
        $invoice->update(['status' => 'paid', 'paid_amount' => $invoice->amount]);

        $docketAfter = $examService->verifyStudentPass($token, $this->session->id, $this->summerSemester->id);
        $this->assertTrue($docketAfter['is_fee_cleared']);
    }

    public function test_summer_sidenav_prop_and_configurable_max_units_default_20(): void
    {
        $this->assertEquals(20, $this->session->resolveSummerMaxUnits());

        // Student sees summerRegistrationOpen = true when Summer Semester is active
        $this->actingAs($this->studentUser);
        $page = $this->get(route('student.courses.index'))->assertOk()->viewData('page');
        $this->assertTrue($page['props']['summerRegistrationOpen']);

        // Admin configures summer_max_units = 5 globally, then overrides to 4 on session
        $this->actingAs($this->admin);
        $this->post(route('admin.settings.update'), [
            'key' => 'summer_max_units',
            'value' => '5',
        ])->assertRedirect();
        $this->assertEquals(5, $this->session->fresh()->resolveSummerMaxUnits());

        $this->put(route('admin.sessions.settings', $this->session->id), [
            'registration_enabled' => true,
            'applications_enabled' => false,
            'admissions_enabled' => false,
            'school_fee_payment_enabled' => true,
            'summer_max_units' => 4,
        ])->assertRedirect();
        $this->assertEquals(4, $this->session->fresh()->resolveSummerMaxUnits());

        // Student trying to register 6 units (3 + 3) when max is 4 is blocked
        $this->actingAs($this->studentUser);
        $this->post(route('student.courses.store'), [
            'courses' => [$this->course1->id, $this->course2->id],
        ])->assertSessionHas('error', 'Maximum of 4 units allowed for Summer Semester.');
    }

    public function test_student_can_clear_summer_courses_and_cancel_pending_invoice(): void
    {
        $this->actingAs($this->studentUser);

        // Register 2 courses in Summer -> creates pending summer_fee invoice
        $this->post(route('student.courses.store'), [
            'courses' => [$this->course1->id, $this->course2->id],
        ])->assertRedirect(route('student.payments.index'));

        $this->assertDatabaseHas('course_registrations', [
            'student_id' => $this->student->id,
            'course_id' => $this->course2->id,
            'semester_id' => $this->summerSemester->id,
        ]);

        // Clear all Summer courses (submit empty array)
        $this->post(route('student.courses.store'), [
            'courses' => [],
        ])->assertRedirect(route('student.courses.index'));

        // Summer registrations & pending summer_fee invoice are gone; First Semester stays intact
        $this->assertDatabaseMissing('course_registrations', [
            'student_id' => $this->student->id,
            'semester_id' => $this->summerSemester->id,
        ]);
        $this->assertDatabaseHas('course_registrations', [
            'student_id' => $this->student->id,
            'course_id' => $this->course1->id,
            'semester_id' => $this->firstSemester->id,
        ]);
        $this->assertSoftDeleted('invoices', [
            'user_id' => $this->studentUser->id,
            'session_id' => $this->session->id,
            'type' => 'summer_fee',
            'status' => 'cancelled',
        ]);
    }

    public function test_student_cannot_clear_summer_courses_after_paying_summer_fee(): void
    {
        $this->actingAs($this->studentUser);

        $this->post(route('student.courses.store'), [
            'courses' => [$this->course2->id],
        ])->assertRedirect(route('student.payments.index'));

        $invoice = Invoice::where('user_id', $this->studentUser->id)
            ->where('type', 'summer_fee')
            ->firstOrFail();
        $invoice->update(['status' => 'paid', 'paid_amount' => $invoice->amount]);

        $this->post(route('student.courses.store'), [
            'courses' => [],
        ])->assertSessionHas('error');

        $this->assertDatabaseHas('course_registrations', [
            'student_id' => $this->student->id,
            'course_id' => $this->course2->id,
            'semester_id' => $this->summerSemester->id,
        ]);
    }

    public function test_global_summer_per_course_fee_fallback_and_ug_entry_mode_expansion(): void
    {
        SystemSetting::set('summer_per_course_fee', '20000');

        $this->actingAs($this->studentUser);
        $this->post(route('student.courses.store'), [
            'courses' => [$this->course2->id],
        ])->assertRedirect(route('student.payments.index'));

        $invoice = Invoice::where('user_id', $this->studentUser->id)
            ->where('type', 'summer_fee')
            ->firstOrFail();

        // 100,000 base + 20,000 global per-course = 120,000
        $this->assertEquals(120000.0, (float) $invoice->amount);

        // Verify Undergraduate entry mode expansion
        $modes = \App\Services\Finance\FeeService::expandEntryModes('UTME', 'UG', false);
        $this->assertContains('Undergraduate', $modes);
        $this->assertContains('UG', $modes);
    }

    public function test_paid_summer_courses_cannot_be_unregistered_and_adding_more_charges_balance(): void
    {
        SystemSetting::set('summer_per_course_fee', '20000');
        $this->actingAs($this->studentUser);

        // 1. Register 1 course (100,000 + 20,000 = 120,000) and pay it
        $this->post(route('student.courses.store'), [
            'courses' => [$this->course2->id],
        ])->assertRedirect(route('student.payments.index'));

        $invoice = Invoice::where('user_id', $this->studentUser->id)
            ->where('type', 'summer_fee')
            ->firstOrFail();
        $invoice->update(['status' => 'paid', 'paid_amount' => 120000]);

        // 2. Trying to unregister the paid course (selecting only course1 instead of course2) is blocked
        $this->post(route('student.courses.store'), [
            'courses' => [$this->course1->id],
        ])->assertSessionHas('error', 'You cannot unregister Summer courses that have already been paid for.');

        // 3. Adding course1 alongside paid course2 updates invoice to 140,000 (partial, balance 20,000 due)
        $this->post(route('student.courses.store'), [
            'courses' => [$this->course2->id, $this->course1->id],
        ])->assertRedirect(route('student.payments.index'));

        $invoice->refresh();
        $this->assertEquals(140000.0, (float) $invoice->amount);
        $this->assertEquals(120000.0, (float) $invoice->paid_amount);
        $this->assertEquals('partial', $invoice->status);
    }
}
