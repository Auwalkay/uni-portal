<?php

namespace Tests\Feature\Admin;

use App\Models\Department;
use App\Models\Faculty;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\Programme;
use App\Models\Scholarship;
use App\Models\Semester;
use App\Models\Session;
use App\Models\Student;
use App\Models\SystemSetting;
use App\Models\User;
use App\Services\Finance\FeeService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class ScholarshipFeeBeforeFineAndSecondSemExemptionTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private Session $session;
    private Semester $secondSemester;
    private Department $dept;
    private Programme $prog;

    protected function setUp(): void
    {
        parent::setUp();

        Role::firstOrCreate(['name' => 'super_admin']);
        Role::firstOrCreate(['name' => 'student']);
        Permission::firstOrCreate(['name' => 'access_admin_dashboard']);
        Permission::firstOrCreate(['name' => 'access_student_portal']);

        $this->admin = User::factory()->create();
        $this->admin->assignRole('super_admin');

        $this->session = Session::create([
            'name' => '2026/2027',
            'academic_stream' => 'UG',
            'calendar_type' => 'semester',
            'start_date' => '2026-09-01',
            'end_date' => '2027-07-31',
            'is_current' => true,
            'late_fee_amount' => 25000,
            'late_payment_deadline' => now()->subDays(30),
            'second_semester_late_fee_amount' => 30000,
            'second_semester_late_fee_type' => 'fixed',
            'second_semester_late_payment_deadline' => now()->subDays(5),
        ]);

        Semester::create([
            'session_id' => $this->session->id,
            'name' => 'First',
            'is_current' => false,
        ]);

        $this->secondSemester = Semester::create([
            'session_id' => $this->session->id,
            'name' => 'Second',
            'is_current' => true,
        ]);

        $faculty = Faculty::create(['name' => 'Science', 'code' => 'SCI']);
        $this->dept = Department::create(['faculty_id' => $faculty->id, 'name' => 'Computer Science', 'code' => 'CSC']);
        $this->prog = Programme::create([
            'department_id' => $this->dept->id,
            'name' => 'B.Sc Computer Science',
            'type' => 'UG',
            'academic_stream' => 'UG',
            'duration' => 4,
            'is_active' => true,
        ]);

        SystemSetting::set('late_fee_enabled', '1');
    }

    public function test_admin_can_create_scholarship_with_allow_fee_before_fine(): void
    {
        $this->actingAs($this->admin)
            ->post(route('admin.scholarships.store'), [
                'name' => 'Merit Partial Scheme',
                'type' => 'percentage',
                'percentage' => 50,
                'covers_admin_charges' => false,
                'covers_hostel_fees' => false,
                'covers_all_expenses' => false,
                'waives_late_fees' => false,
                'allow_fee_before_fine' => true,
                'is_active' => true,
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('scholarships', [
            'name' => 'Merit Partial Scheme',
            'waives_late_fees' => 0,
            'allow_fee_before_fine' => 1,
        ]);
    }

    public function test_student_with_paid_fees_charged_is_exempt_from_second_semester_late_fine(): void
    {
        $scholarship = Scholarship::create([
            'name' => 'Fee First Scheme',
            'type' => 'percentage',
            'percentage' => 50,
            'covers_admin_charges' => false,
            'covers_hostel_fees' => false,
            'covers_all_expenses' => false,
            'waives_late_fees' => false,
            'allow_fee_before_fine' => true,
            'is_active' => true,
        ]);

        $prevSession = Session::create([
            'name' => '2025/2026',
            'academic_stream' => 'UG',
            'calendar_type' => 'semester',
            'start_date' => '2025-09-01',
            'end_date' => '2026-07-31',
            'is_current' => false,
        ]);

        // Returning student 1: paid all fees charged (100,000), only 25,000 first-sem fine remains
        $u1 = User::factory()->create();
        $u1->assignRole('student');
        $u1->givePermissionTo('access_student_portal');
        $s1 = Student::create([
            'user_id' => $u1->id,
            'matriculation_number' => 'MIU25001',
            'department_id' => $this->dept->id,
            'program_id' => $this->prog->id,
            'current_level' => '200',
            'admitted_session_id' => $prevSession->id,
            'scholarship_id' => $scholarship->id,
        ]);

        $invPaidFees = Invoice::create([
            'user_id' => $u1->id,
            'session_id' => $this->session->id,
            'type' => 'school_fee',
            'reference' => 'SCH-PAIDFEES',
            'invoice_number' => 'INV-PAIDFEES',
            'amount' => 125000,
            'paid_amount' => 100000,
            'status' => 'partial',
        ]);
        InvoiceItem::create(['invoice_id' => $invPaidFees->id, 'description' => 'Tuition Fee', 'amount' => 100000]);
        InvoiceItem::create(['invoice_id' => $invPaidFees->id, 'description' => 'Late Payment Fine (2026/2027)', 'amount' => 25000]);

        // Returning student 2: still owes part of fees charged (paid 50,000 of 100,000 fees + 25,000 fine)
        $u2 = User::factory()->create();
        $s2 = Student::create([
            'user_id' => $u2->id,
            'matriculation_number' => 'MIU25002',
            'department_id' => $this->dept->id,
            'program_id' => $this->prog->id,
            'current_level' => '200',
            'admitted_session_id' => $prevSession->id,
        ]);

        $invUnpaidFees = Invoice::create([
            'user_id' => $u2->id,
            'session_id' => $this->session->id,
            'type' => 'school_fee',
            'reference' => 'SCH-UNPAIDFEES',
            'invoice_number' => 'INV-UNPAIDFEES',
            'amount' => 125000,
            'paid_amount' => 50000,
            'status' => 'partial',
        ]);
        InvoiceItem::create(['invoice_id' => $invUnpaidFees->id, 'description' => 'Tuition Fee', 'amount' => 100000]);
        InvoiceItem::create(['invoice_id' => $invUnpaidFees->id, 'description' => 'Late Payment Fine (2026/2027)', 'amount' => 25000]);

        $result = app(FeeService::class)->syncSecondSemesterPenaltyOnInvoices($this->session);

        // Only student 2 (who still owes fees charged) gets the 2nd semester fine
        $this->assertSame(1, $result['added']);
        $this->assertFalse((bool) $invPaidFees->fresh()->second_semester_late_fine_applied);
        $this->assertEquals(125000.0, (float) $invPaidFees->fresh()->amount);

        $this->assertTrue((bool) $invUnpaidFees->fresh()->second_semester_late_fine_applied);
        $this->assertEquals(155000.0, (float) $invUnpaidFees->fresh()->amount);

        // ShowInvoice exposes allow_fee_before_fine = true for student 1
        \Illuminate\Support\Facades\Cache::put("student_profile_completed_{$s1->id}", true, 3600);
        $this->actingAs($u1)
            ->get(route('student.payments.invoice.show', $invPaidFees->id))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('allow_fee_before_fine', true)
            );

        // Bursary Student Fees report filters by scholarship_id
        $this->actingAs($this->admin)
            ->get(route('admin.finance.bursary.student-fees', [
                'session_id' => $this->session->id,
                'scholarship_id' => $scholarship->id,
            ]))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('filters.scholarship_id', $scholarship->id)
                ->has('students.data', 1)
                ->where('students.data.0.id', $s1->id)
            );
    }
}
