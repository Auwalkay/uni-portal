<?php

namespace App\Services\Finance;

use App\Models\Student;
use App\Models\Session;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\Payment;
use App\Models\FeeConfiguration;
use App\Models\SystemSetting;
use App\Models\StudentSession;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class FeeService
{
    /**
     * Generate school fee invoice for a student.
     */
    public function generateSchoolFeeInvoice(Student $student, Session $session)
    {
        // Check if invoice already exists for this session
        $existing = Invoice::where('user_id', $student->user_id)
            ->where('session_id', $session->id)
            ->where('type', 'school_fee')
            ->first();

        if ($existing) {
            return $this->refreshInvoiceIfUnpaid($existing);
        }

        // Fetch ALL potentially applicable fees for the target session
        // If policy is admission_session, we use their original session fees for the base amount
        $targetSessionId = ($student->fee_policy === 'admission_session' && $student->admitted_session_id) 
            ? $student->admitted_session_id 
            : $session->id;

        $progType = $student->program?->type;
        $isPg = $student->isPostgraduate();

        $allConfigs = FeeConfiguration::where('session_id', $targetSessionId)
            ->where(function ($q) use ($student) {
                $q->where('level', $student->current_level)
                    ->orWhereNull('level');
                if ($student->entry_mode && str_contains(strtolower($student->entry_mode), 'transfer')) {
                    $q->orWhere('entry_mode', 'like', '%transfer%');
                }
            })
            ->where(function ($q) use ($student, $progType, $isPg) {
                $modes = static::expandEntryModes($student->entry_mode, $progType, $isPg);
                $q->whereIn('entry_mode', $modes)->orWhereNull('entry_mode');
            })
            ->where('is_compulsory', true)
            ->where('is_milestone_fee', false)
            ->with('feeType')
            ->get();

        // Specificity Resolver
        $resolvedConfigs = collect();
        $groupedConfigs = $allConfigs->groupBy('fee_type_id');

        foreach ($groupedConfigs as $feeTypeId => $configs) {
            $resolved = static::resolveConfigFromCollection(
                $configs,
                $student->program_id,
                $student->department_id,
                $student->faculty_id,
                $progType,
                $student->current_level,
                $student->entry_mode,
                $isPg
            );
            if ($resolved) {
                if ($resolved->feeType && $resolved->feeType->is_one_time) {
                    $alreadyCharged = \App\Models\InvoiceItem::whereHas('invoice', function ($q) use ($student) {
                        $q->where('user_id', $student->user_id);
                    })->where('fee_type_id', $resolved->fee_type_id)->exists();

                    if ($alreadyCharged) {
                        continue;
                    }
                }
                $resolvedConfigs->push($resolved);
            }
        }

        if ($resolvedConfigs->isEmpty()) {
            return null;
        }

        return DB::transaction(function () use ($student, $session, $resolvedConfigs) {
            $academicTotal = $resolvedConfigs->sum('amount');
            
            $tuition = 0;
            foreach ($resolvedConfigs as $config) {
                if (!$config->feeType || !$config->feeType->is_one_time) {
                    $tuition += $config->amount;
                }
            }

            $adminChargeEnabled = filter_var(SystemSetting::get('admin_charge_enabled', true), FILTER_VALIDATE_BOOLEAN);
            $adminChargeAmount = (float) SystemSetting::get('admin_charge_amount', 250000);
            
            $totalAmountBeforeDiscount = $academicTotal;
            if ($adminChargeEnabled) {
                $totalAmountBeforeDiscount += $adminChargeAmount;
            }

            $discountAmount = $this->calculateScholarshipDiscount($student, $resolvedConfigs, $adminChargeEnabled, $adminChargeAmount);

            // Check if late payment fine should be applied immediately (returning students only)
            $lateFineAmount = 0;
            $applyLateFine = false;
            $isLateFeeWaived = (bool) ($student->scholarship?->waives_late_fees);
            if (!$isLateFeeWaived && $student->isReturningStudent($session) && $session->late_payment_deadline && $session->late_payment_deadline->isPast() && $session->late_fee_amount > 0) {
                $isEnabled = filter_var(\App\Models\SystemSetting::get('late_fee_enabled', true), FILTER_VALIDATE_BOOLEAN);
                if ($isEnabled) {
                    $lateFineAmount = (float) $session->late_fee_amount;
                    $applyLateFine = true;
                }
            }

            $finalAmount = max(0.0, $totalAmountBeforeDiscount - $discountAmount + $lateFineAmount);
            $isPaidInFull = $finalAmount <= 0;

            $studentSession = StudentSession::firstOrCreate(
                ['student_id' => $student->id, 'session_id' => $session->id],
                ['level' => $student->current_level, 'status' => 'active']
            );

            $invoice = Invoice::create([
                'user_id' => $student->user_id,
                'session_id' => $session->id,
                'student_session_id' => $studentSession->id,
                'type' => 'school_fee',
                'reference' => 'SCH-' . strtoupper(uniqid()),
                'invoice_number' => 'INV-' . strtoupper(Str::random(10)),
                'amount' => $finalAmount,
                'paid_amount' => 0.00,
                'status' => $isPaidInFull ? 'paid' : 'pending',
                'due_date' => null,
                'late_fine_applied' => $applyLateFine,
            ]);

            foreach ($resolvedConfigs as $config) {
                InvoiceItem::create([
                    'invoice_id' => $invoice->id,
                    'fee_type_id' => $config->fee_type_id,
                    'description' => $config->feeType->name ?? 'Fee',
                    'amount' => $config->amount,
                ]);
            }

            if ($adminChargeEnabled) {
                InvoiceItem::create([
                    'invoice_id' => $invoice->id,
                    'description' => 'Administrative Charges',
                    'amount' => $adminChargeAmount,
                ]);
            }

            if ($discountAmount > 0) {
                $scholarship = $student->scholarship;
                if ($scholarship->covers_all_expenses) {
                    $discountDesc = 'Scholarship Discount (' . $scholarship->name . ' - All School Expenses Covered)';
                } elseif ($scholarship->type === 'fixed') {
                    $discountDesc = 'Scholarship Discount (' . $scholarship->name . ' - Fixed ₦' . number_format($scholarship->amount, 2) . ')';
                } else {
                    $discountDesc = 'Scholarship Discount (' . $scholarship->name . ' - ' . floatval($scholarship->percentage) . '%)';
                }
                InvoiceItem::create([
                    'invoice_id' => $invoice->id,
                    'description' => $discountDesc,
                    'amount' => -$discountAmount,
                ]);
            }

            if ($applyLateFine) {
                InvoiceItem::create([
                    'invoice_id' => $invoice->id,
                    'description' => 'Late Payment Fine (' . $session->name . ')',
                    'amount' => $lateFineAmount,
                ]);
            }

            if ($isPaidInFull) {
                Payment::create([
                    'transaction_id' => Payment::generateTransactionId('SCH'),
                    'invoice_id' => $invoice->id,
                    'user_id' => $student->user_id,
                    'gateway' => 'scholarship',
                    'gateway_reference' => 'SCHOLARSHIP-' . strtoupper(uniqid()),
                    'amount' => 0.00,
                    'status' => 'success',
                    'channel' => 'scholarship',
                    'paid_at' => now(),
                ]);
            }

            return $invoice;
        });
    }

    /**
     * Calculate expected school fee for a student for a session without creating an invoice.
     */
    public function calculateExpectedSchoolFee(Student $student, Session $session): float
    {
        $adminChargeEnabled = filter_var(SystemSetting::get('admin_charge_enabled', true), FILTER_VALIDATE_BOOLEAN);
        $adminChargeAmount = (float) SystemSetting::get('admin_charge_amount', 250000);

        $targetSessionId = ($student->fee_policy === 'admission_session' && $student->admitted_session_id) 
            ? $student->admitted_session_id 
            : $session->id;

        $allConfigs = FeeConfiguration::where('session_id', $targetSessionId)
            ->where('is_compulsory', true)
            ->where('is_milestone_fee', false)
            ->with('feeType')
            ->get();

        $allConfigsGrouped = collect([$targetSessionId => $allConfigs]);

        return $this->calculateExpectedSchoolFeeWithConfigs($student, $session, $allConfigsGrouped, $adminChargeEnabled, $adminChargeAmount);
    }

    /**
     * High-performance calculation using pre-loaded fee configurations and settings in memory.
     */
    public function calculateExpectedSchoolFeeWithConfigs(
        Student $student, 
        Session $session, 
        $allConfigsBySession, 
        bool $adminChargeEnabled = true, 
        float $adminChargeAmount = 250000
    ): float {
        $targetSessionId = ($student->fee_policy === 'admission_session' && $student->admitted_session_id) 
            ? $student->admitted_session_id 
            : $session->id;

        $sessionConfigs = $allConfigsBySession->get($targetSessionId, collect());

        $progType = $student->program?->type;
        $isPg = $student->isPostgraduate();

        $resolvedConfigs = collect();
        $groupedConfigs = $sessionConfigs->where('is_milestone_fee', false)->groupBy('fee_type_id');

        foreach ($groupedConfigs as $feeTypeId => $configs) {
            $resolved = static::resolveConfigFromCollection(
                $configs,
                $student->program_id,
                $student->department_id,
                $student->faculty_id,
                $progType,
                $student->current_level,
                $student->entry_mode,
                $isPg
            );
            if ($resolved) {
                $resolvedConfigs->push($resolved);
            }
        }

        $academicTotal = $resolvedConfigs->sum('amount');
        
        $totalAmountBeforeDiscount = $academicTotal;
        if ($adminChargeEnabled) {
            $totalAmountBeforeDiscount += $adminChargeAmount;
        }

        $discountAmount = $this->calculateScholarshipDiscount($student, $resolvedConfigs, $adminChargeEnabled, $adminChargeAmount);

        return max(0, $totalAmountBeforeDiscount - $discountAmount);
    }

    /**
     * Refresh invoice amount if no payment has been made yet.
     */
    public function refreshInvoiceIfUnpaid(Invoice $invoice)
    {
        // Only refresh school fee invoices that have NO payments
        if ($invoice->type !== 'school_fee' || $invoice->paid_amount > 0 || $invoice->status === 'paid') {
            return $invoice;
        }

        $student = Student::with(['scholarship', 'program'])->where('user_id', $invoice->user_id)->first();
        if (!$student) return $invoice;

        // Re-calculate based on current configuration for the session
        $targetSessionId = ($student->fee_policy === 'admission_session' && $student->admitted_session_id) 
            ? $student->admitted_session_id 
            : $invoice->session_id;

        $progType = $student->program?->type;
        $isPg = $student->isPostgraduate();

        $allConfigs = FeeConfiguration::where('session_id', $targetSessionId)
            ->where(function ($q) use ($student) {
                $q->where('level', $student->current_level)->orWhereNull('level');
                if ($student->entry_mode && str_contains(strtolower($student->entry_mode), 'transfer')) {
                    $q->orWhere('entry_mode', 'like', '%transfer%');
                }
            })
            ->where(function ($q) use ($student, $progType, $isPg) {
                $modes = static::expandEntryModes($student->entry_mode, $progType, $isPg);
                $q->whereIn('entry_mode', $modes)->orWhereNull('entry_mode');
            })
            ->where('is_compulsory', true)
            ->where('is_milestone_fee', false)
            ->with('feeType')
            ->get();

        $resolvedConfigs = collect();
        $groupedConfigs = $allConfigs->groupBy('fee_type_id');

        foreach ($groupedConfigs as $feeTypeId => $configs) {
            $resolved = static::resolveConfigFromCollection(
                $configs,
                $student->program_id,
                $student->department_id,
                $student->faculty_id,
                $progType,
                $student->current_level,
                $student->entry_mode,
                $isPg
            );
            if ($resolved) {
                if ($resolved->feeType && $resolved->feeType->is_one_time) {
                    $alreadyCharged = \App\Models\InvoiceItem::whereHas('invoice', function ($q) use ($student, $invoice) {
                        $q->where('user_id', $student->user_id)
                          ->where('id', '!=', $invoice->id);
                    })->where('fee_type_id', $resolved->fee_type_id)->exists();

                    if ($alreadyCharged) {
                        continue;
                    }
                }
                $resolvedConfigs->push($resolved);
            }
        }

        if ($resolvedConfigs->isEmpty()) return $invoice;

        return DB::transaction(function () use ($invoice, $student, $resolvedConfigs) {
            $academicTotal = $resolvedConfigs->sum('amount');

            $adminChargeEnabled = filter_var(SystemSetting::get('admin_charge_enabled', true), FILTER_VALIDATE_BOOLEAN);
            $adminChargeAmount = (float) SystemSetting::get('admin_charge_amount', 250000);

            $discountAmount = $this->calculateScholarshipDiscount($student, $resolvedConfigs, $adminChargeEnabled, $adminChargeAmount);

            // Check if late payment fine should be included (returning students only, if not previously waived)
            $session = $invoice->session;
            $lateFineAmount = 0;
            $applyLateFine = false;
            $isLateFeeWaived = (bool) ($student->scholarship?->waives_late_fees);
            if (!$isLateFeeWaived && !$invoice->late_fine_waived && $student->isReturningStudent($session) && $session && $session->late_payment_deadline && $session->late_payment_deadline->isPast() && $session->late_fee_amount > 0) {
                $isEnabled = filter_var(SystemSetting::get('late_fee_enabled', true), FILTER_VALIDATE_BOOLEAN);
                if ($isEnabled) {
                    $lateFineAmount = (float) $session->late_fee_amount;
                    $applyLateFine = true;
                }
            }

            $totalAmountBeforeDiscount = $academicTotal;
            if ($adminChargeEnabled) $totalAmountBeforeDiscount += $adminChargeAmount;
            if ($applyLateFine) $totalAmountBeforeDiscount += $lateFineAmount;

            $finalAmount = max(0.0, $totalAmountBeforeDiscount - $discountAmount);
            $isPaidInFull = $finalAmount <= 0;
            $newStatus = $isPaidInFull ? 'paid' : ($invoice->paid_amount > 0 ? 'partial' : 'pending');

            // Only update if the amount actually changed, late fine status changed, paid status changed, or due date needs nulling
            if (abs($invoice->amount - $finalAmount) > 0.01 || $invoice->late_fine_applied !== $applyLateFine || ($isPaidInFull && $invoice->status !== 'paid') || $invoice->due_date !== null) {
                $invoice->update([
                    'amount' => $finalAmount,
                    'status' => $newStatus,
                    'due_date' => null,
                    'late_fine_applied' => $applyLateFine,
                ]);

                // Sync items
                $invoice->items()->delete();
                foreach ($resolvedConfigs as $config) {
                    InvoiceItem::create([
                        'invoice_id' => $invoice->id,
                        'fee_type_id' => $config->fee_type_id,
                        'description' => $config->feeType->name ?? 'Fee',
                        'amount' => $config->amount,
                    ]);
                }
                if ($adminChargeEnabled) {
                    InvoiceItem::create([
                        'invoice_id' => $invoice->id,
                        'description' => 'Administrative Charges',
                        'amount' => $adminChargeAmount,
                    ]);
                }
                if ($discountAmount > 0) {
                    $scholarship = $student->scholarship;
                    if ($scholarship->covers_all_expenses) {
                        $discountDesc = 'Scholarship Discount (' . $scholarship->name . ' - All School Expenses Covered)';
                    } elseif ($scholarship->type === 'fixed') {
                        $discountDesc = 'Scholarship Discount (' . $scholarship->name . ' - Fixed ₦' . number_format($scholarship->amount, 2) . ')';
                    } else {
                        $discountDesc = 'Scholarship Discount (' . $scholarship->name . ' - ' . floatval($scholarship->percentage) . '%)';
                    }
                    InvoiceItem::create([
                        'invoice_id' => $invoice->id,
                        'description' => $discountDesc,
                        'amount' => -$discountAmount,
                    ]);
                }
                if ($applyLateFine && $session) {
                    InvoiceItem::create([
                        'invoice_id' => $invoice->id,
                        'description' => 'Late Payment Fine (' . $session->name . ')',
                        'amount' => $lateFineAmount,
                    ]);
                }

                if ($isPaidInFull && !$invoice->payments()->where('status', 'success')->exists()) {
                    Payment::create([
                        'transaction_id' => Payment::generateTransactionId('SCH'),
                        'invoice_id' => $invoice->id,
                        'user_id' => $student->user_id,
                        'gateway' => 'scholarship',
                        'gateway_reference' => 'SCHOLARSHIP-' . strtoupper(uniqid()),
                        'amount' => 0.00,
                        'status' => 'success',
                        'channel' => 'scholarship',
                        'paid_at' => now(),
                    ]);
                }
            }

            return $invoice->fresh(['items', 'session']);
        });
    }

    /**
     * Bulk generate for all active students.
     */
    public function bulkGenerateInvoices(Session $session)
    {
        $students = Student::where('status', 'active')->get();
        $count = 0;

        foreach ($students as $student) {
            if ($this->generateSchoolFeeInvoice($student, $session)) {
                $count++;
            }
        }

        return $count;
    }

    /**
     * Get available optional fees for a student.
     */
    public function getAvailableOptionalFees(Student $student, Session $session)
    {
        // Fetch all configurations for the target session
        $allConfigs = FeeConfiguration::where('session_id', $session->id)
            ->where(function ($q) use ($student) {
                $q->where('level', $student->current_level)
                    ->orWhereNull('level');
            })
            ->where(function ($q) use ($student) {
                $q->where('entry_mode', $student->entry_mode)
                    ->orWhereNull('entry_mode');
            })
            ->where('is_compulsory', false)
            ->where('is_milestone_fee', false)
            ->with('feeType')
            ->get();

        // Resolve specific configs based on student profile (program/dept/faculty)
        $resolvedConfigs = collect();
        $groupedConfigs = $allConfigs->groupBy('fee_type_id');

        foreach ($groupedConfigs as $feeTypeId => $configs) {
            $resolved = null;
            if ($student->program_id) {
                $resolved = $configs->where('program_id', $student->program_id)->first();
            }
            if (!$resolved && $student->department_id) {
                $resolved = $configs->where('department_id', $student->department_id)
                    ->whereNull('program_id')
                    ->first();
            }
            if (!$resolved && $student->faculty_id) {
                $resolved = $configs->where('faculty_id', $student->faculty_id)
                    ->whereNull('department_id')
                    ->whereNull('program_id')
                    ->first();
            }
            if (!$resolved) {
                $resolved = $configs->whereNull('faculty_id')
                    ->whereNull('department_id')
                    ->whereNull('program_id')
                    ->first();
            }
            if ($resolved) {
                $resolvedConfigs->push($resolved);
            }
        }

        // Filter out optional fees that have already been generated/invoiced for this student
        return $resolvedConfigs->filter(function ($config) use ($student) {
            // If the fee type is one-time, check if they have ever been invoiced for it
            if ($config->feeType && $config->feeType->is_one_time) {
                return !\App\Models\InvoiceItem::whereHas('invoice', function ($q) use ($student) {
                    $q->where('user_id', $student->user_id);
                })->where('fee_type_id', $config->fee_type_id)->exists();
            }

            // Otherwise, check if they've been invoiced for it in the current session
            return !\App\Models\InvoiceItem::whereHas('invoice', function ($q) use ($student, $config) {
                $q->where('user_id', $student->user_id)
                    ->where('session_id', $config->session_id);
            })->where('fee_type_id', $config->fee_type_id)->exists();
        })->values();
    }

    /**
     * Get available unbundled milestone fees (bench_fee, practicum_fee, defense_fee, extension_fee) for a student.
     */
    public function getAvailableMilestoneFees(Student $student, Session $session)
    {
        $targetSessionId = ($student->fee_policy === 'admission_session' && $student->admitted_session_id)
            ? $student->admitted_session_id
            : $session->id;

        $allConfigs = FeeConfiguration::where('session_id', $targetSessionId)
            ->where(function ($q) use ($student) {
                $q->where('level', $student->current_level)
                    ->orWhereNull('level');
                if ($student->entry_mode && str_contains(strtolower($student->entry_mode), 'transfer')) {
                    $q->orWhere('entry_mode', 'like', '%transfer%');
                }
            })
            ->where(function ($q) use ($student) {
                $q->where('entry_mode', $student->entry_mode)
                    ->orWhereNull('entry_mode');
            })
            ->where('is_milestone_fee', true)
            ->with('feeType')
            ->get();

        $resolvedConfigs = collect();
        $groupedConfigs = $allConfigs->groupBy(fn ($cfg) => $cfg->milestone_type ?: $cfg->fee_type_id);

        foreach ($groupedConfigs as $groupKey => $configs) {
            $resolved = null;
            if ($student->program_id) {
                $resolved = $configs->where('program_id', $student->program_id)->first();
            }
            if (! $resolved && $student->department_id) {
                $resolved = $configs->where('department_id', $student->department_id)
                    ->whereNull('program_id')
                    ->first();
            }
            if (! $resolved && $student->faculty_id) {
                $resolved = $configs->where('faculty_id', $student->faculty_id)
                    ->whereNull('department_id')
                    ->whereNull('program_id')
                    ->first();
            }
            if (! $resolved) {
                $resolved = $configs->whereNull('faculty_id')
                    ->whereNull('department_id')
                    ->whereNull('program_id')
                    ->first();
            }
            if ($resolved) {
                $resolvedConfigs->push($resolved);
            }
        }

        return $resolvedConfigs->filter(function ($config) use ($student, $session) {
            $isOneTime = ($config->feeType && $config->feeType->is_one_time)
                || in_array($config->milestone_type, ['bench_fee', 'defense_fee', 'practicum_fee'], true);

            return ! InvoiceItem::whereHas('invoice', function ($q) use ($student, $session, $isOneTime) {
                $q->where('user_id', $student->user_id);
                if (! $isOneTime) {
                    $q->where('session_id', $session->id);
                }
            })->where('fee_type_id', $config->fee_type_id)->exists();
        })->values();
    }

    /**
     * Generate an unbundled milestone fee invoice (e.g. bench_fee, defense_fee, practicum_fee, extension_fee).
     */
    public function generateMilestoneFeeInvoice(Student $student, Session $session, string $milestoneType): ?Invoice
    {
        $targetSessionId = ($student->fee_policy === 'admission_session' && $student->admitted_session_id)
            ? $student->admitted_session_id
            : $session->id;

        $configs = FeeConfiguration::where('session_id', $targetSessionId)
            ->where('is_milestone_fee', true)
            ->where('milestone_type', $milestoneType)
            ->where(function ($q) use ($student) {
                $q->where('level', $student->current_level)
                    ->orWhereNull('level');
            })
            ->where(function ($q) use ($student) {
                $q->where('entry_mode', $student->entry_mode)
                    ->orWhereNull('entry_mode');
            })
            ->with('feeType')
            ->get();

        if ($configs->isEmpty()) {
            return null;
        }

        $config = null;
        if ($student->program_id) {
            $config = $configs->where('program_id', $student->program_id)->first();
        }
        if (! $config && $student->department_id) {
            $config = $configs->where('department_id', $student->department_id)
                ->whereNull('program_id')
                ->first();
        }
        if (! $config && $student->faculty_id) {
            $config = $configs->where('faculty_id', $student->faculty_id)
                ->whereNull('department_id')
                ->whereNull('program_id')
                ->first();
        }
        if (! $config) {
            $config = $configs->whereNull('faculty_id')
                ->whereNull('department_id')
                ->whereNull('program_id')
                ->first();
        }

        if (! $config) {
            return null;
        }

        $isOneTime = ($config->feeType && $config->feeType->is_one_time)
            || in_array($milestoneType, ['bench_fee', 'defense_fee', 'practicum_fee'], true);

        $existingItem = InvoiceItem::whereHas('invoice', function ($q) use ($student, $session, $isOneTime) {
            $q->where('user_id', $student->user_id)
                ->where('status', '!=', 'cancelled');
            if (! $isOneTime) {
                $q->where('session_id', $session->id);
            }
        })->where('fee_type_id', $config->fee_type_id)->with('invoice')->first();

        if ($existingItem && $existingItem->invoice) {
            return $existingItem->invoice;
        }

        return DB::transaction(function () use ($student, $session, $config, $milestoneType) {
            $studentSession = StudentSession::firstOrCreate(
                ['student_id' => $student->id, 'session_id' => $session->id],
                ['level' => $student->current_level, 'status' => 'active']
            );

            $description = $config->feeType?->name
                ?? (FeeConfiguration::MILESTONE_TYPES[$milestoneType] ?? 'Postgraduate Milestone Fee');

            $invoice = Invoice::create([
                'user_id' => $student->user_id,
                'session_id' => $session->id,
                'student_session_id' => $studentSession->id,
                'type' => 'milestone_fee',
                'reference' => 'MLS-' . strtoupper(uniqid()),
                'invoice_number' => 'INV-MLS-' . strtoupper(Str::random(8)),
                'amount' => $config->amount,
                'paid_amount' => 0.00,
                'status' => 'pending',
                'due_date' => now()->addWeeks(4),
            ]);

            InvoiceItem::create([
                'invoice_id' => $invoice->id,
                'fee_type_id' => $config->fee_type_id,
                'description' => $description,
                'amount' => $config->amount,
            ]);

            return $invoice;
        });
    }

    /**
     * Generate invoice for a specific optional fee configuration.
     */
    public function generateOptionalFeeInvoice(Student $student, Session $session, FeeConfiguration $config)
    {
        // Double check it's not already invoiced
        $isOneTime = $config->feeType ? $config->feeType->is_one_time : false;
        $existsQuery = \App\Models\InvoiceItem::whereHas('invoice', function ($q) use ($student, $config, $isOneTime) {
            $q->where('user_id', $student->user_id);
            if (!$isOneTime) {
                $q->where('session_id', $config->session_id);
            }
        })->where('fee_type_id', $config->fee_type_id);

        if ($existsQuery->exists()) {
            return null;
        }

        return DB::transaction(function () use ($student, $session, $config) {
            $studentSession = StudentSession::firstOrCreate(
                ['student_id' => $student->id, 'session_id' => $session->id],
                ['level' => $student->current_level, 'status' => 'active']
            );

            $invoice = Invoice::create([
                'user_id' => $student->user_id,
                'session_id' => $session->id,
                'student_session_id' => $studentSession->id,
                'type' => 'other_fee',
                'reference' => 'OTH-' . strtoupper(uniqid()),
                'invoice_number' => 'INV-' . strtoupper(Str::random(10)),
                'amount' => $config->amount,
                'status' => 'pending',
                'due_date' => now()->addWeeks(4),
            ]);

            InvoiceItem::create([
                'invoice_id' => $invoice->id,
                'fee_type_id' => $config->fee_type_id,
                'description' => $config->feeType->name ?? 'Optional Fee',
                'amount' => $config->amount,
            ]);

            return $invoice;
        });
    }

    /**
     * Generate Summer Semester invoice (configurable base summer fee + optional per-course fee).
     */
    public function generatePerCourseInvoice(Student $student, Session $session, \App\Models\Semester $semester, $courses)
    {
        if ($courses->isEmpty()) {
            return null;
        }

        $baseSummerFee = $session->resolveSummerFeeAmount();

        // Find optional per-course fee configuration for this session and semester (or session fallback)
        $feeConfig = FeeConfiguration::where('session_id', $session->id)
            ->where('is_per_course', true)
            ->where(function ($q) use ($semester) {
                $q->where('semester_id', $semester->id)
                  ->orWhereNull('semester_id');
            })
            ->with('feeType')
            ->orderByRaw('semester_id IS NOT NULL DESC')
            ->first();

        $ratePerCourse = $feeConfig
            ? (float) $feeConfig->amount
            : (float) SystemSetting::get('summer_per_course_fee', 0);
        $totalAmount = $baseSummerFee + ($ratePerCourse * $courses->count());

        if ($totalAmount <= 0) {
            return null;
        }

        // Check if invoice already exists for this session's summer semester
        $invoice = Invoice::where('user_id', $student->user_id)
            ->where('session_id', $session->id)
            ->where('type', 'summer_fee')
            ->first();

        return DB::transaction(function () use ($student, $session, $semester, $courses, $baseSummerFee, $ratePerCourse, $totalAmount, $feeConfig, $invoice) {
            $studentSession = StudentSession::firstOrCreate(
                ['student_id' => $student->id, 'session_id' => $session->id],
                ['level' => $student->current_level, 'status' => 'active']
            );

            if (!$invoice) {
                $invoice = Invoice::create([
                    'user_id' => $student->user_id,
                    'session_id' => $session->id,
                    'student_session_id' => $studentSession->id,
                    'type' => 'summer_fee',
                    'reference' => 'SUM-' . strtoupper(uniqid()),
                    'invoice_number' => 'INV-SUM-' . strtoupper(Str::random(8)),
                    'amount' => $totalAmount,
                    'status' => 'pending',
                    'due_date' => null,
                ]);
                $shouldSyncItems = true;
            } else {
                $paidAmount = (float) ($invoice->paid_amount ?? 0);
                if ($invoice->status === 'pending' && $paidAmount <= 0) {
                    $invoice->update(['amount' => $totalAmount]);
                    $invoice->items()->delete();
                    $shouldSyncItems = true;
                } elseif ($totalAmount > $paidAmount + 0.01) {
                    $invoice->update([
                        'amount' => $totalAmount,
                        'status' => $paidAmount > 0 ? 'partial' : 'pending',
                    ]);
                    $invoice->items()->delete();
                    $shouldSyncItems = true;
                } else {
                    $shouldSyncItems = false;
                }
            }

            if ($shouldSyncItems) {
                if ($baseSummerFee > 0) {
                    InvoiceItem::create([
                        'invoice_id' => $invoice->id,
                        'fee_type_id' => null,
                        'description' => "Summer Semester Base Fee ({$semester->name})",
                        'amount' => $baseSummerFee,
                    ]);
                }

                if ($ratePerCourse > 0) {
                    foreach ($courses as $course) {
                        InvoiceItem::create([
                            'invoice_id' => $invoice->id,
                            'fee_type_id' => $feeConfig?->fee_type_id,
                            'description' => "{$course->code} - {$course->title} ({$semester->name})",
                            'amount' => $ratePerCourse,
                        ]);
                    }
                }
            }

            return $invoice;
        });
    }

    /**
     * Calculate scholarship discount amount for a student given resolved configurations and admin charge settings.
     */
    private function calculateScholarshipDiscount(
        Student $student,
        $resolvedConfigs,
        bool $adminChargeEnabled,
        float $adminChargeAmount
    ): float {
        if (!$student->scholarship || !($student->program?->scholarship_eligible ?? true)) {
            return 0.0;
        }

        $scholarship = $student->scholarship;
        $baseForDiscount = 0.0;

        if ($scholarship->covers_all_expenses) {
            // Covers all expenses except specifically excluded fee types
            foreach ($resolvedConfigs as $config) {
                if ($config->fee_type_id && $scholarship->isFeeTypeExcluded($config->fee_type_id)) {
                    continue;
                }
                $baseForDiscount += (float) $config->amount;
            }

            if ($adminChargeEnabled) {
                $baseForDiscount += (float) $adminChargeAmount;
            }

            return $baseForDiscount;
        }

        // Standard scholarship coverage (tuition / recurring academic fees)
        foreach ($resolvedConfigs as $config) {
            if (!$config->feeType || !$config->feeType->is_one_time) {
                if ($config->feeType) {
                    $feeName = strtolower($config->feeType->name);
                    $feeSlug = $config->feeType->slug;
                    $isExcluded = str_contains($feeName, 'drug test') || 
                                  str_contains($feeSlug, 'drug-test') ||
                                  str_contains($feeName, 'acceptance') || 
                                  str_contains($feeSlug, 'acceptance') ||
                                  str_contains($feeName, 'matriculation') || 
                                  str_contains($feeSlug, 'matriculation');
                    if ($isExcluded) {
                        continue;
                    }
                }
                $baseForDiscount += (float) $config->amount;
            }
        }

        if ($adminChargeEnabled && $scholarship->covers_admin_charges) {
            $baseForDiscount += (float) $adminChargeAmount;
        }

        if ($scholarship->type === 'fixed') {
            return max(0.0, (float) ($baseForDiscount - $scholarship->amount));
        }

        return (float) ($baseForDiscount * ($scholarship->percentage / 100));
    }

    public static function normalizeTier(?string $val): string
    {
        if (! $val) {
            return '';
        }
        $clean = strtoupper(trim(str_replace(['.', ' ', '-'], '', $val)));

        return match ($clean) {
            'MSC', 'MASTERS', 'MS', 'MENG', 'LLM' => 'MSC',
            'PHD', 'DOCTORATE' => 'PHD',
            'PGD' => 'PGD',
            'MBA' => 'MBA',
            'MIM' => 'MIM',
            'UG', 'UTME', 'DIRECTENTRY', 'DE' => 'UG',
            default => $clean,
        };
    }

    public static function resolveConfigFromCollection(
        $configs,
        ?string $programId,
        ?string $departmentId,
        ?string $facultyId,
        ?string $programType = null,
        ?string $level = null,
        ?string $entryMode = null,
        bool $isPg = false
    ): ?FeeConfiguration {
        $progTier = static::normalizeTier($programType);

        // Filter candidate configs compatible with student level and entry mode / tier
        $filtered = $configs->filter(function ($c) use ($level, $entryMode, $progTier, $isPg) {
            // Safeguard for Inter-University Transfer fees:
            // Transfer fees must strictly and exclusively apply to students entering via Transfer (at any level).
            $isTransferRule = ($c->entry_mode && str_contains(strtolower($c->entry_mode), 'transfer'));
            $isTransferFeeType = false;
            if ($c->relationLoaded('feeType') && $c->feeType) {
                $typeName = strtolower($c->feeType->name ?? '');
                $typeSlug = strtolower($c->feeType->slug ?? '');
                $isTransferFeeType = str_contains($typeName, 'transfer') || str_contains($typeSlug, 'transfer');
            }

            $isStudentTransfer = ($entryMode && str_contains(strtolower($entryMode), 'transfer'));

            if ($isTransferRule || $isTransferFeeType) {
                return $isStudentTransfer;
            }

            // Level check
            if ($c->level !== null && $c->level !== '') {
                if ((string) $c->level !== (string) $level) {
                    return false;
                }
            }

            // Entry mode / Tier check
            if ($c->entry_mode !== null && $c->entry_mode !== '' && $c->entry_mode !== 'all') {
                $cNorm = static::normalizeTier($c->entry_mode);
                $cUpper = strtoupper(trim($c->entry_mode));
                $entryUpper = strtoupper(trim((string) $entryMode));

                // Exact entry mode match (e.g. Direct Entry === Direct Entry)
                if ($entryMode && strcasecmp(trim($c->entry_mode), trim($entryMode)) === 0) {
                    return true;
                }

                // Direct Entry alias match ('DE' <-> 'Direct Entry')
                if (in_array($cUpper, ['DE', 'DIRECT ENTRY', 'DIRECTENTRY'], true)
                    && in_array($entryUpper, ['DE', 'DIRECT ENTRY', 'DIRECTENTRY'], true)) {
                    return true;
                }

                // Tier match (e.g. rule entry_mode 'MSc' matches program type 'MSC' or 'MBA' matches 'MBA')
                if ($progTier !== '' && $cNorm === $progTier) {
                    return true;
                }

                // Universal 'Postgraduate' rule matches any PG stream or PG tier
                if (in_array(strtoupper($c->entry_mode), ['POSTGRADUATE', 'PG']) && ($isPg || in_array($progTier, ['PGD', 'MSC', 'MBA', 'MIM', 'MPHIL', 'PHD', 'MASTERS']))) {
                    return true;
                }

                // Universal 'Undergraduate' rule matches any UG student
                if (in_array(strtoupper($c->entry_mode), ['UNDERGRADUATE', 'UG']) && ! $isPg && ! in_array($progTier, ['PGD', 'MSC', 'MBA', 'MIM', 'MPHIL', 'PHD', 'MASTERS'])) {
                    return true;
                }

                return false;
            }

            return true;
        });

        if ($filtered->isEmpty()) {
            return null;
        }

        // Specificity Ranking:
        // Rank 1: Program-Specific match
        if ($programId) {
            $match = $filtered->firstWhere('program_id', $programId);
            if ($match) {
                return $match;
            }
        }

        // Rank 2: Department + Degree Tier match
        if ($departmentId && $progTier !== '') {
            $match = $filtered->first(function ($c) use ($departmentId, $progTier) {
                return (string) $c->department_id === (string) $departmentId
                    && empty($c->program_id)
                    && static::normalizeTier($c->entry_mode) === $progTier;
            });
            if ($match) {
                return $match;
            }
        }

        // Rank 3: Department Generic match
        if ($departmentId) {
            $match = $filtered->first(function ($c) use ($departmentId) {
                return (string) $c->department_id === (string) $departmentId
                    && empty($c->program_id);
            });
            if ($match) {
                return $match;
            }
        }

        // Rank 4: Faculty + Degree Tier match
        if ($facultyId && $progTier !== '') {
            $match = $filtered->first(function ($c) use ($facultyId, $progTier) {
                return (string) $c->faculty_id === (string) $facultyId
                    && empty($c->department_id)
                    && empty($c->program_id)
                    && static::normalizeTier($c->entry_mode) === $progTier;
            });
            if ($match) {
                return $match;
            }
        }

        // Rank 5: Faculty Generic match
        if ($facultyId) {
            $match = $filtered->first(function ($c) use ($facultyId) {
                return (string) $c->faculty_id === (string) $facultyId
                    && empty($c->department_id)
                    && empty($c->program_id);
            });
            if ($match) {
                return $match;
            }
        }

        // Rank 6: University-Wide Degree Tier match
        if ($progTier !== '') {
            $match = $filtered->first(function ($c) use ($progTier) {
                return empty($c->faculty_id)
                    && empty($c->department_id)
                    && empty($c->program_id)
                    && static::normalizeTier($c->entry_mode) === $progTier;
            });
            if ($match) {
                return $match;
            }
        }

        // Rank 7: University-Wide Generic match
        return $filtered->first(function ($c) {
            return empty($c->faculty_id)
                && empty($c->department_id)
                && empty($c->program_id);
        });
    }

    /**
     * Resolve school fee clearance status for a user in a given academic session.
     *
     * @return array{invoice: ?\App\Models\Invoice, hasPaid: bool, isPartial: bool, status: string}
     */
    public function getSchoolFeeClearance(string $userId, string $sessionId): array
    {
        $schoolFeeInvoice = Invoice::where('user_id', $userId)
            ->where('type', 'school_fee')
            ->where('session_id', $sessionId)
            ->first();

        $hasPaid = $schoolFeeInvoice && (
            $schoolFeeInvoice->status === 'paid' ||
            $schoolFeeInvoice->status === 'partial' ||
            (float) $schoolFeeInvoice->paid_amount > 0
        );

        $isPartial = $schoolFeeInvoice && (
            $schoolFeeInvoice->status === 'partial' ||
            ((float) $schoolFeeInvoice->paid_amount > 0 && (float) $schoolFeeInvoice->paid_amount < (float) $schoolFeeInvoice->amount)
        );

        return [
            'invoice' => $schoolFeeInvoice,
            'hasPaid' => $hasPaid,
            'isPartial' => $isPartial,
            'status' => $schoolFeeInvoice?->status ?? 'unpaid',
        ];
    }

    /**
     * Expand a student's entry_mode and programme type into all matching FeeConfiguration entry_mode aliases.
     *
     * @return array<int, string>
     */
    public static function expandEntryModes(?string $entryMode, ?string $progType = null, bool $isPg = false): array
    {
        $trimmed = trim((string) $entryMode);
        $modes = array_filter([$trimmed, $progType]);

        $upper = strtoupper($trimmed);
        if (in_array($upper, ['DE', 'DIRECT ENTRY', 'DIRECTENTRY'], true)) {
            $modes[] = 'DE';
            $modes[] = 'Direct Entry';
        } elseif (str_contains(strtolower($trimmed), 'transfer')) {
            $modes[] = 'Transfer';
            $modes[] = 'Inter-University Transfer';
        }

        if ($progType === 'MSC') { $modes[] = 'MSc'; }
        if ($progType === 'PHD') { $modes[] = 'PhD'; }
        if ($isPg) {
            $modes[] = 'Postgraduate';
            $modes[] = 'PG';
        } else {
            $modes[] = 'Undergraduate';
            $modes[] = 'UG';
        }

        return array_values(array_unique($modes));
    }

    /**
     * Resolve itemized compulsory fee schedule for a programme using a preloaded collection of session FeeConfigurations.
     *
     * @return array{items: array<int, array<string, mixed>>, total_fee: float}
     */
    public function resolveScheduleForProgramme(
        \App\Models\Programme $programme,
        $sessionConfigs,
        ?string $entryMode = null,
        ?string $level = null
    ): array {
        $isPg = $programme->isPostgraduate();
        $resolvedLevel = $level ?? ($isPg ? '700' : '100');
        $resolvedEntryMode = $entryMode ?? ($isPg ? 'Postgraduate' : 'UTME');
        $departmentId = $programme->department_id;
        $facultyId = $programme->department?->faculty_id;

        $items = [];
        $total = 0.0;

        foreach ($sessionConfigs->groupBy('fee_type_id') as $configsForType) {
            $best = static::resolveConfigFromCollection(
                $configsForType,
                (string) $programme->id,
                $departmentId ? (string) $departmentId : null,
                $facultyId ? (string) $facultyId : null,
                $programme->type,
                $resolvedLevel,
                $resolvedEntryMode,
                $isPg
            );

            if ($best) {
                $amount = (float) $best->amount;
                $items[] = [
                    'id' => $best->id,
                    'name' => $best->feeType?->name ?? 'Tuition / Academic Fee',
                    'amount' => $amount,
                    'is_one_time' => (bool) ($best->feeType?->is_one_time ?? false),
                ];
                $total += $amount;
            }
        }

        usort($items, fn ($a, $b) => $b['amount'] <=> $a['amount']);

        return [
            'items' => $items,
            'total_fee' => $total,
        ];
    }

    /**
     * Resolve UG fee schedules across UTME (100L), Direct Entry (200L), and Transfer (200L) entry modes.
     *
     * @return array{UTME: array, DE: array, Transfer: array}
     */
    public function resolveUgSchedulesByEntryMode(\App\Models\Programme $programme, $sessionConfigs): array
    {
        return [
            'UTME' => $this->resolveScheduleForProgramme($programme, $sessionConfigs, 'UTME', '100'),
            'DE' => $this->resolveScheduleForProgramme($programme, $sessionConfigs, 'Direct Entry', '200'),
            'Transfer' => $this->resolveScheduleForProgramme($programme, $sessionConfigs, 'Transfer', '200'),
        ];
    }

    /**
     * Re-sync late payment fine amount on all unpaid (pending) school fee invoices for a session.
     * If late_fee_amount <= 0, late fees are disabled, or the deadline has not passed, no changes are made.
     *
     * @return array{updated: int, added: int}
     */
    public function syncLateFeeOnUnpaidInvoices(Session $session): array
    {
        $isEnabled = filter_var(SystemSetting::get('late_fee_enabled', true), FILTER_VALIDATE_BOOLEAN);
        $targetFine = (float) ($session->late_fee_amount ?? 0);

        if (! $isEnabled || $targetFine <= 0 || ! $session->late_payment_deadline || ! $session->late_payment_deadline->isPast()) {
            return ['updated' => 0, 'added' => 0];
        }

        $updatedCount = 0;
        $addedCount = 0;

        Invoice::where('session_id', $session->id)
            ->where('type', 'school_fee')
            ->where('status', 'pending')
            ->where('paid_amount', '<=', 0)
            ->where('late_fine_waived', false)
            ->orderBy('id')
            ->chunkById(200, function ($invoices) use ($session, $targetFine, &$updatedCount, &$addedCount) {
                $userIds = $invoices->pluck('user_id')->unique()->all();
                $studentsByUser = Student::with('scholarship')
                    ->whereIn('user_id', $userIds)
                    ->get()
                    ->keyBy('user_id');

                $invoiceIds = $invoices->pluck('id')->all();
                $fineItemsByInvoice = InvoiceItem::whereIn('invoice_id', $invoiceIds)
                    ->where('description', 'like', '%Late Payment Fine%')
                    ->get()
                    ->groupBy('invoice_id');

                foreach ($invoices as $invoice) {
                    $student = $studentsByUser->get($invoice->user_id);
                    if (! $student || ! $student->isReturningStudent($session)) {
                        continue;
                    }
                    if ($student->scholarship && $student->scholarship->waives_late_fees) {
                        continue;
                    }

                    $existingFineItems = $fineItemsByInvoice->get($invoice->id, collect());

                    DB::transaction(function () use ($invoice, $session, $targetFine, $existingFineItems, &$updatedCount, &$addedCount) {
                        if ($existingFineItems->isNotEmpty()) {
                            $oldFine = (float) $existingFineItems->sum('amount');
                            if (abs($oldFine - $targetFine) < 0.01) {
                                if (! $invoice->late_fine_applied) {
                                    $invoice->update(['late_fine_applied' => true]);
                                }
                                return;
                            }

                            $primaryItem = $existingFineItems->first();
                            $primaryItem->update([
                                'description' => 'Late Payment Fine (' . $session->name . ')',
                                'amount' => $targetFine,
                            ]);

                            if ($existingFineItems->count() > 1) {
                                InvoiceItem::whereIn('id', $existingFineItems->slice(1)->pluck('id'))->delete();
                            }

                            $newInvoiceAmount = max(0.0, (float) $invoice->amount - $oldFine + $targetFine);
                            $invoice->update([
                                'amount' => $newInvoiceAmount,
                                'late_fine_applied' => true,
                            ]);
                            $updatedCount++;
                        } else {
                            InvoiceItem::create([
                                'invoice_id' => $invoice->id,
                                'description' => 'Late Payment Fine (' . $session->name . ')',
                                'amount' => $targetFine,
                            ]);

                            $invoice->update([
                                'amount' => (float) $invoice->amount + $targetFine,
                                'late_fine_applied' => true,
                            ]);
                            $addedCount++;
                        }
                    });
                }
            });

        return ['updated' => $updatedCount, 'added' => $addedCount];
    }

    /**
     * Apply or re-sync the Second Semester Late Payment Penalty on pending and partial school fee invoices
     * for returning students (excluding freshers and waived invoices/scholarships).
     *
     * @return array{updated: int, added: int}
     */
    public function syncSecondSemesterPenaltyOnInvoices(Session $session): array
    {
        $isEnabled = filter_var(SystemSetting::get('late_fee_enabled', true), FILTER_VALIDATE_BOOLEAN);
        $configuredValue = (float) ($session->second_semester_late_fee_amount ?? 0);
        $feeType = ($session->second_semester_late_fee_type ?? 'fixed') === 'percentage' ? 'percentage' : 'fixed';

        if (
            ! $isEnabled
            || $configuredValue <= 0
            || ! $session->second_semester_late_payment_deadline
            || ! $session->second_semester_late_payment_deadline->isPast()
        ) {
            return ['updated' => 0, 'added' => 0];
        }

        $hasSubsequentSemesterActive = $session->semesters()
            ->where('is_current', true)
            ->get()
            ->contains(fn ($s) => $s->requiresFullFeeClearance());

        if (! $hasSubsequentSemesterActive) {
            return ['updated' => 0, 'added' => 0];
        }

        $updatedCount = 0;
        $addedCount = 0;

        Invoice::where('session_id', $session->id)
            ->where('type', 'school_fee')
            ->whereIn('status', ['pending', 'partial'])
            ->where('late_fine_waived', false)
            ->orderBy('id')
            ->chunkById(500, function ($invoices) use ($session, $configuredValue, $feeType, &$updatedCount, &$addedCount) {
                $userIds = $invoices->pluck('user_id')->unique()->all();
                $studentsByUser = Student::with('scholarship:id,waives_late_fees,allow_fee_before_fine')
                    ->whereIn('user_id', $userIds)
                    ->get(['id', 'user_id', 'admitted_session_id', 'current_level', 'academic_stream', 'scholarship_id'])
                    ->keyBy('user_id');

                $invoiceIds = $invoices->pluck('id')->all();
                $allFineItemsByInvoice = InvoiceItem::whereIn('invoice_id', $invoiceIds)
                    ->where(function ($q) {
                        $q->where('description', 'like', '%Second Semester Late Payment Penalty%')
                            ->orWhere('description', 'like', '%Late Payment Fine%');
                    })
                    ->get(['id', 'invoice_id', 'description', 'amount'])
                    ->groupBy('invoice_id');

                foreach ($invoices as $invoice) {
                    $student = $studentsByUser->get($invoice->user_id);
                    if (! $student || ! $student->isReturningStudent($session)) {
                        continue;
                    }
                    if ($student->scholarship && $student->scholarship->waives_late_fees) {
                        continue;
                    }

                    $fineItems = $allFineItemsByInvoice->get($invoice->id, collect());
                    $existingItems = $fineItems->filter(
                        fn ($item) => stripos((string) $item->description, 'Second Semester Late Payment Penalty') !== false
                    )->values();
                    $firstSemFine = (float) $fineItems->reject(
                        fn ($item) => stripos((string) $item->description, 'Second Semester Late Payment Penalty') !== false
                    )->sum('amount');

                    $oldFine = (float) $existingItems->sum('amount');
                    $feesCharged = max(0.0, (float) $invoice->amount - $firstSemFine - $oldFine);

                    // If the student has already paid all fees charged (only a prior fine remains), do not charge a 2nd-semester fine
                    if ((float) $invoice->paid_amount >= ($feesCharged - 0.01)) {
                        continue;
                    }

                    if ($feeType === 'percentage') {
                        $baseAmount = max(0.0, (float) $invoice->amount - $oldFine);
                        $remainingBalance = max(0.0, $baseAmount - (float) $invoice->paid_amount);
                        $targetFine = round($remainingBalance * ($configuredValue / 100), 2);
                    } else {
                        $targetFine = $configuredValue;
                    }

                    if ($targetFine <= 0 && $existingItems->isEmpty()) {
                        continue;
                    }

                    DB::transaction(function () use ($invoice, $session, $targetFine, $oldFine, $existingItems, &$updatedCount, &$addedCount) {
                        if ($existingItems->isNotEmpty()) {
                            if (abs($oldFine - $targetFine) < 0.01) {
                                if (! $invoice->second_semester_late_fine_applied) {
                                    $invoice->update(['second_semester_late_fine_applied' => true]);
                                }
                                return;
                            }

                            $primaryItem = $existingItems->first();
                            $primaryItem->update([
                                'description' => 'Second Semester Late Payment Penalty (' . $session->name . ')',
                                'amount' => $targetFine,
                            ]);

                            if ($existingItems->count() > 1) {
                                InvoiceItem::whereIn('id', $existingItems->slice(1)->pluck('id'))->delete();
                            }

                            $newInvoiceAmount = max(0.0, (float) $invoice->amount - $oldFine + $targetFine);
                            $invoice->update([
                                'amount' => $newInvoiceAmount,
                                'second_semester_late_fine_applied' => $targetFine > 0,
                            ]);
                            $updatedCount++;
                        } else {
                            InvoiceItem::create([
                                'invoice_id' => $invoice->id,
                                'description' => 'Second Semester Late Payment Penalty (' . $session->name . ')',
                                'amount' => $targetFine,
                            ]);

                            $invoice->update([
                                'amount' => (float) $invoice->amount + $targetFine,
                                'second_semester_late_fine_applied' => true,
                            ]);
                            $addedCount++;
                        }
                    });
                }
            });

        return ['updated' => $updatedCount, 'added' => $addedCount];
    }
}
