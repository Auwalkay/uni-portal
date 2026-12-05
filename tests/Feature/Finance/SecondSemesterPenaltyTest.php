<?php

namespace Tests\Feature\Finance;

use App\Models\Department;
use App\Models\Faculty;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\Programme;
use App\Models\Semester;
use App\Models\Session;
use App\Models\Student;
use App\Models\User;
use App\Services\Finance\FeeService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SecondSemesterPenaltyTest extends TestCase
{
    use RefreshDatabase;

    private Session $prevSession;
    private Session $session;
    private Semester $secondSemester;
    private Department $dept;
    private Programme $programme;

    protected function setUp(): void
    {
        parent::setUp();

        $this->prevSession = Session::create([
            'name' => '2025/2026',
            'start_date' => now()->subYear(),
            'end_date' => now()->subMonths(2),
            'is_current' => false,
        ]);

        $this->session = Session::create([
            'name' => '2026/2027',
            'start_date' => now()->subMonth(),
            'end_date' => now()->addMonths(10),
            'is_current' => true,
            'second_semester_late_payment_deadline' => now()->subDay(),
            'second_semester_late_fee_type' => 'fixed',
            'second_semester_late_fee_amount' => 25000,
        ]);

        Semester::create([
            'session_id' => $this->session->id,
            'name' => 'First Semester',
            'is_current' => false,
        ]);

        $this->secondSemester = Semester::create([
            'session_id' => $this->session->id,
            'name' => 'Second Semester',
            'is_current' => true,
        ]);

        $faculty = Faculty::create(['name' => 'Science', 'code' => 'SCI']);
        $this->dept = Department::create(['faculty_id' => $faculty->id, 'name' => 'Computer Science', 'code' => 'CSC']);
        $this->programme = Programme::create([
            'department_id' => $this->dept->id,
            'name' => 'B.Sc. Computer Science',
            'type' => 'BSC',
            'academic_stream' => 'UG',
            'duration' => 4.0,
            'is_active' => true,
        ]);
    }

    private function createStudentWithInvoice(bool $isReturning, string $status, float $amount, float $paidAmount, bool $waived = false): array
    {
        $user = User::factory()->create();
        $student = Student::create([
            'user_id' => $user->id,
            'matriculation_number' => 'MIU/' . uniqid(),
            'department_id' => $this->dept->id,
            'program_id' => $this->programme->id,
            'academic_stream' => 'UG',
            'current_level' => $isReturning ? '200' : '100',
            'admitted_session_id' => $isReturning ? $this->prevSession->id : $this->session->id,
        ]);

        $invoice = Invoice::create([
            'user_id' => $user->id,
            'reference' => 'INV-' . uniqid(),
            'type' => 'school_fee',
            'session_id' => $this->session->id,
            'amount' => $amount,
            'paid_amount' => $paidAmount,
            'status' => $status,
            'late_fine_waived' => $waived,
        ]);

        return [$student, $invoice];
    }

    public function test_fixed_second_semester_penalty_applies_to_returning_partial_and_pending_and_excludes_freshers(): void
    {
        [, $returningPartial] = $this->createStudentWithInvoice(true, 'partial', 200000, 120000);
        [, $returningPending] = $this->createStudentWithInvoice(true, 'pending', 200000, 0);
        [, $returningPaid] = $this->createStudentWithInvoice(true, 'paid', 200000, 200000);
        [, $returningWaived] = $this->createStudentWithInvoice(true, 'partial', 200000, 100000, true);
        [, $fresherPartial] = $this->createStudentWithInvoice(false, 'partial', 200000, 100000);

        $feeService = app(FeeService::class);
        $result = $feeService->syncSecondSemesterPenaltyOnInvoices($this->session);

        $this->assertSame(['updated' => 0, 'added' => 2], $result);

        $this->assertEquals(225000.0, (float) $returningPartial->fresh()->amount);
        $this->assertTrue($returningPartial->fresh()->second_semester_late_fine_applied);

        $this->assertEquals(225000.0, (float) $returningPending->fresh()->amount);
        $this->assertTrue($returningPending->fresh()->second_semester_late_fine_applied);

        // Excluded cases
        $this->assertEquals(200000.0, (float) $returningPaid->fresh()->amount);
        $this->assertEquals(200000.0, (float) $returningWaived->fresh()->amount);
        $this->assertEquals(200000.0, (float) $fresherPartial->fresh()->amount);
        $this->assertFalse($fresherPartial->fresh()->second_semester_late_fine_applied);

        // Idempotent re-run
        $secondRun = $feeService->syncSecondSemesterPenaltyOnInvoices($this->session);
        $this->assertSame(['updated' => 0, 'added' => 0], $secondRun);
    }

    public function test_percentage_second_semester_penalty_computes_from_remaining_balance_and_updates_cleanly(): void
    {
        // Remaining balance = 200,000 - 120,000 = 80,000
        [, $returningPartial] = $this->createStudentWithInvoice(true, 'partial', 200000, 120000);

        $this->session->update([
            'second_semester_late_fee_type' => 'percentage',
            'second_semester_late_fee_amount' => 10, // 10% of 80,000 = 8,000
        ]);

        $feeService = app(FeeService::class);
        $result = $feeService->syncSecondSemesterPenaltyOnInvoices($this->session);

        $this->assertSame(['updated' => 0, 'added' => 1], $result);
        $this->assertEquals(208000.0, (float) $returningPartial->fresh()->amount);

        // Change rate to 25% -> 25% of base remaining 80,000 = 20,000 -> total 220,000
        $this->session->update(['second_semester_late_fee_amount' => 25]);
        $updateResult = $feeService->syncSecondSemesterPenaltyOnInvoices($this->session);

        $this->assertSame(['updated' => 1, 'added' => 0], $updateResult);
        $this->assertEquals(220000.0, (float) $returningPartial->fresh()->amount);
        $this->assertSame(1, InvoiceItem::where('invoice_id', $returningPartial->id)->count());
    }
}
