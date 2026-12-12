<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\FeeType;
use App\Models\FeeConfiguration;
use App\Models\Session;
use App\Models\Faculty;
use App\Models\Department;
use App\Models\Programme;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Illuminate\Support\Str;
use App\Models\Payment;
use App\Models\Invoice;
use Illuminate\Support\Facades\DB;
use Carbon\Carbon;
use App\Models\Expense;
use App\Models\Payroll;
use App\Models\ExpenseCategory;
use App\Services\AcademicCacheService;

class FinanceController extends Controller
{
    public function dashboard()
    {
        $dashboardData = \Illuminate\Support\Facades\Cache::remember('finance_dashboard_analytics', 600, function () {
            // 1. Total Inflow (All successful payments)
            $totalInflow = Payment::where('status', 'success')->sum('amount');

            // 2. Total Outflow (Approved Expenses + Paid Payrolls)
            $totalExpenses = Expense::where('status', 'approved')->sum('amount');
            $totalPayroll = Payroll::where('status', 'paid')->sum('total_amount');
            $totalOutflow = $totalExpenses + $totalPayroll;

            // 3. Net Balance
            $netBalance = $totalInflow - $totalOutflow;

            // 4. Monthly Cash Flow (Last 6 months)
            $sixMonthsAgo = Carbon::now()->subMonths(5)->startOfMonth();

            $payments = Payment::where('status', 'success')
                ->where('paid_at', '>=', $sixMonthsAgo)
                ->get(['amount', 'paid_at']);

            $expenses = Expense::where('status', 'approved')
                ->where('date', '>=', $sixMonthsAgo)
                ->get(['amount', 'date']);

            $payrolls = Payroll::where('status', 'paid')
                ->where('paid_at', '>=', $sixMonthsAgo)
                ->get(['total_amount', 'paid_at']);

            $paymentsGrouped = $payments->groupBy(fn($p) => Carbon::parse($p->paid_at)->format('Y-m'));
            $expensesGrouped = $expenses->groupBy(fn($e) => Carbon::parse($e->date)->format('Y-m'));
            $payrollGrouped = $payrolls->groupBy(fn($pr) => Carbon::parse($pr->paid_at)->format('Y-m'));

            $data = collect();
            for ($i = 5; $i >= 0; $i--) {
                $date = Carbon::now()->subMonths($i);
                $monthKey = $date->format('Y-m');
                $label = $date->format('M Y');

                $inflow = isset($paymentsGrouped[$monthKey]) ? $paymentsGrouped[$monthKey]->sum('amount') : 0;
                $outflowExpenses = isset($expensesGrouped[$monthKey]) ? $expensesGrouped[$monthKey]->sum('amount') : 0;
                $outflowPayroll = isset($payrollGrouped[$monthKey]) ? $payrollGrouped[$monthKey]->sum('total_amount') : 0;

                $data->push([
                    'month' => $label,
                    'inflow' => $inflow,
                    'outflow' => $outflowExpenses + $outflowPayroll,
                ]);
            }

            // 5. Recent Transactions (Mixed Payments and Expenses)
            $recentPayments = Payment::with('user')->latest('paid_at')->take(5)->get()->map(function ($p) {
                return [
                    'type' => 'inflow',
                    'description' => 'Payment from ' . $p->user->name,
                    'amount' => $p->amount,
                    'date' => $p->paid_at,
                    'status' => 'success'
                ];
            });

            $recentExpenses = Expense::with('user')->latest('date')->take(5)->get()->map(function ($e) {
                return [
                    'type' => 'outflow',
                    'description' => $e->title . ' (' . $e->user->name . ')',
                    'amount' => $e->amount,
                    'date' => $e->date,
                    'status' => $e->status
                ];
            });

            $recentTransactions = $recentPayments->concat($recentExpenses)->sortByDesc('date')->take(10)->values();

            return [
                'stats' => [
                    'totalInflow' => $totalInflow,
                    'totalOutflow' => $totalOutflow,
                    'netBalance' => $netBalance,
                ],
                'chartData' => $data,
                'recentTransactions' => $recentTransactions
            ];
        });

        return Inertia::render('Admin/Finance/Dashboard', $dashboardData);
    }

    public function index()
    {
        return Inertia::render('Admin/Finance/Index', [
            'feeTypes' => FeeType::withCount('configurations')->get(),
            'expenseCategories' => ExpenseCategory::withCount('expenses')->get(),
            'sessions' => Session::with(['feeConfigurations.feeType', 'feeConfigurations.faculty', 'feeConfigurations.department', 'feeConfigurations.program'])
                ->withCount('feeConfigurations')
                ->orderBy('start_date', 'desc')
                ->get(),
            'faculties' => AcademicCacheService::getAllFaculties(),
            'departments' => AcademicCacheService::getAllDepartments(),
            'programs' => AcademicCacheService::getAllProgrammes(),
            'hostels' => \App\Models\Hostel::latest()->get(),
            'hostelFees' => \App\Models\HostelFee::with(['session', 'hostel'])->latest()->get(),
            'hostelFeeLogs' => \Spatie\Activitylog\Models\Activity::with('causer')
                ->where('log_name', 'hostel_fee')
                ->latest()
                ->take(15)
                ->get(),
        ]);
    }

    // ... Fee Type methods ...

    // Expense Category Methods
    public function storeExpenseCategory(Request $request)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255|unique:expense_categories',
            'description' => 'nullable|string',
        ]);

        ExpenseCategory::create($validated);
        return back()->with('success', 'Expense Category created.');
    }

    public function updateExpenseCategory(Request $request, ExpenseCategory $category)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255|unique:expense_categories,name,' . $category->id,
            'description' => 'nullable|string',
        ]);

        $category->update($validated);
        return back()->with('success', 'Expense Category updated.');
    }

    public function destroyExpenseCategory(ExpenseCategory $category)
    {
        if ($category->expenses()->exists()) {
            return back()->with('error', 'Cannot delete category with associated expenses.');
        }
        $category->delete();
        return back()->with('success', 'Expense Category deleted.');
    }

    // ... (Keep existing Fee Configuration methods: storeFeeType, updateFeeType, destroyFeeType, storeFeeConfiguration, etc.)
    public function storeFeeType(Request $request)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255|unique:fee_types',
            'description' => 'nullable|string',
            'is_one_time' => 'boolean',
        ]);

        FeeType::create([
            'name' => $validated['name'],
            'slug' => Str::slug($validated['name']),
            'description' => $validated['description'],
            'is_one_time' => $validated['is_one_time'] ?? false,
        ]);

        \Illuminate\Support\Facades\Storage::disk('local')->deleteDirectory('admission_letters');

        return back()->with('success', 'Fee Type created successfully.');
    }

    public function updateFeeType(Request $request, FeeType $feeType)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255|unique:fee_types,name,' . $feeType->id,
            'description' => 'nullable|string',
            'is_one_time' => 'boolean',
        ]);

        $feeType->update([
            'name' => $validated['name'],
            'slug' => Str::slug($validated['name']),
            'description' => $validated['description'],
            'is_one_time' => $validated['is_one_time'] ?? false,
        ]);

        \Illuminate\Support\Facades\Storage::disk('local')->deleteDirectory('admission_letters');

        return back()->with('success', 'Fee Type updated successfully.');
    }

    public function destroyFeeType(FeeType $feeType)
    {
        if ($feeType->configurations()->exists()) {
            return back()->with('error', 'Cannot delete Fee Type with active configurations.');
        }

        $feeType->delete();

        \Illuminate\Support\Facades\Storage::disk('local')->deleteDirectory('admission_letters');

        return back()->with('success', 'Fee Type deleted successfully.');
    }

    public function storeFeeConfiguration(Request $request)
    {
        $validated = $request->validate([
            'fee_type_id' => 'required|exists:fee_types,id',
            'session_id' => 'required|exists:academic_sessions,id',
            'semester_id' => 'nullable|exists:semesters,id',
            'amount' => 'required|numeric|min:0',
            'faculty_id' => 'nullable|exists:faculties,id',
            'department_id' => 'nullable|exists:departments,id',
            'program_id' => 'nullable|exists:programmes,id',
            'level' => 'nullable|string', // 100, 200, 700, 800, 900, etc.
            'entry_mode' => 'nullable|string|in:Undergraduate,UTME,Direct Entry,Transfer,Postgraduate,PGD,MBA,MIM,MSc,PhD',
            'is_compulsory' => 'boolean',
            'is_per_course' => 'nullable|boolean',
            'is_milestone_fee' => 'nullable|boolean',
            'milestone_type' => 'nullable|string|in:bench_fee,practicum_fee,defense_fee,extension_fee',
        ]);

        $validated['is_milestone_fee'] = (bool) ($validated['is_milestone_fee'] ?? false);
        if (! $validated['is_milestone_fee']) {
            $validated['milestone_type'] = null;
        }

        FeeConfiguration::create($validated);

        \Illuminate\Support\Facades\Storage::disk('local')->deleteDirectory('admission_letters');

        return back()->with('success', 'Fee Configuration rules saved.');
    }

    public function updateFeeConfiguration(Request $request, FeeConfiguration $config)
    {
        $validated = $request->validate([
            'semester_id' => 'nullable|exists:semesters,id',
            'amount' => 'required|numeric|min:0',
            'faculty_id' => 'nullable|exists:faculties,id',
            'department_id' => 'nullable|exists:departments,id',
            'program_id' => 'nullable|exists:programmes,id',
            'level' => 'nullable|string',
            'entry_mode' => 'nullable|string|in:Undergraduate,UTME,Direct Entry,Transfer,Postgraduate,PGD,MBA,MIM,MSc,PhD',
            'is_compulsory' => 'boolean',
            'is_per_course' => 'nullable|boolean',
            'is_milestone_fee' => 'nullable|boolean',
            'milestone_type' => 'nullable|string|in:bench_fee,practicum_fee,defense_fee,extension_fee',
        ]);

        if (array_key_exists('is_milestone_fee', $validated)) {
            $validated['is_milestone_fee'] = (bool) $validated['is_milestone_fee'];
            if (! $validated['is_milestone_fee']) {
                $validated['milestone_type'] = null;
            }
        }

        $config->update($validated);

        \Illuminate\Support\Facades\Storage::disk('local')->deleteDirectory('admission_letters');

        return back()->with('success', 'Fee Configuration updated.');
    }

    public function destroyFeeConfiguration(FeeConfiguration $config)
    {
        $config->delete();

        \Illuminate\Support\Facades\Storage::disk('local')->deleteDirectory('admission_letters');

        return back()->with('success', 'Fee Configuration removed.');
    }

    public function manageSessionFees(Session $session)
    {
        return Inertia::render('Admin/Finance/SessionFees', [
            'session' => $session->load([
                'semesters',
                'feeConfigurations.feeType',
                'feeConfigurations.faculty',
                'feeConfigurations.department.faculty',
                'feeConfigurations.program.department.faculty',
            ]),
            'feeTypes' => \App\Services\AcademicCacheService::getFeeTypes(),
            'faculties' => AcademicCacheService::getAllFaculties(),
            'departments' => AcademicCacheService::getAllDepartments(),
            'programs' => AcademicCacheService::getAllProgrammes(),
        ]);
    }
    public function cloneSessionFees(Request $request)
    {
        $validated = $request->validate([
            'source_session_id' => 'required|exists:academic_sessions,id',
            'target_session_id' => 'required|exists:academic_sessions,id|different:source_session_id',
        ]);

        $sourceConfigs = FeeConfiguration::where('session_id', $validated['source_session_id'])->get();

        if ($sourceConfigs->isEmpty()) {
            return back()->with('error', 'Source session has no fee configurations to clone.');
        }

        DB::transaction(function () use ($sourceConfigs, $validated) {
            foreach ($sourceConfigs as $config) {
                // Check if identical rule exists in target
                $exists = FeeConfiguration::where('session_id', $validated['target_session_id'])
                    ->where('fee_type_id', $config->fee_type_id)
                    ->where('faculty_id', $config->faculty_id)
                    ->where('department_id', $config->department_id)
                    ->where('program_id', $config->program_id)
                    ->where('level', $config->level)
                    ->exists();

                if (!$exists) {
                    $newConfig = $config->replicate();
                    $newConfig->session_id = $validated['target_session_id'];
                    $newConfig->save();
                }
            }
        });

        \Illuminate\Support\Facades\Storage::disk('local')->deleteDirectory('admission_letters');

        return back()->with('success', 'Fee configurations cloned successfully.');
    }

    public function syncPgSchedule(Session $session)
    {
        \Illuminate\Support\Facades\Artisan::call('fees:seed-pg-schedule', [
            'session_id' => $session->id,
        ]);

        \Illuminate\Support\Facades\Storage::disk('local')->deleteDirectory('admission_letters');

        return back()->with('success', "Standard Postgraduate fee schedule successfully synchronized for session {$session->name}.");
    }
}
