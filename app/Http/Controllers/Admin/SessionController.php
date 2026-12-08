<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Semester;
use App\Models\Session;
use App\Models\Student;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Illuminate\Support\Facades\Artisan;
use App\Services\AcademicCacheService;

class SessionController extends Controller
{
    public function index()
    {
        $sessions = Session::with('semesters')->orderBy('start_date', 'desc')->get();

        return Inertia::render('Admin/Sessions/Index', [
            'sessions' => $sessions,
        ]);
    }

    public function store(Request $request)
    {
        $stream = $request->input('academic_stream', 'UG') ?: 'UG';
        $calendar = $request->input('calendar_type', 'semester') ?: 'semester';

        $validated = $request->validate([
            'name' => [
                'required',
                'string',
                Rule::unique('academic_sessions', 'name')
                    ->where(function ($query) use ($stream, $calendar) {
                        return $query->where('academic_stream', $stream)
                                     ->where('calendar_type', $calendar);
                    }),
            ],
            'start_date' => 'required|date',
            'end_date' => 'required|date|after:start_date',
            'type' => 'required|string|in:regular,summer,regular_with_summer',
            'academic_stream' => 'nullable|string|in:UG,PG',
            'calendar_type' => 'nullable|string|in:semester,trimester',
            'include_summer' => 'nullable|boolean',
        ], [
            'name.unique' => 'A session with this name already exists for the selected academic stream and calendar system.',
        ]);

        $sessionType = ($validated['type'] === 'regular_with_summer') ? 'regular' : $validated['type'];
        $academicStream = $validated['academic_stream'] ?? 'UG';
        $calendarType = $validated['calendar_type'] ?? 'semester';

        $session = Session::create([
            'name' => $validated['name'],
            'start_date' => $validated['start_date'],
            'end_date' => $validated['end_date'],
            'type' => $sessionType,
            'academic_stream' => $academicStream,
            'calendar_type' => $calendarType,
        ]);

        // Auto-create Semesters / Trimesters based on Calendar Type
        if ($calendarType === 'trimester') {
            Semester::create(['session_id' => $session->id, 'name' => 'Trimester 1', 'is_current' => false]);
            Semester::create(['session_id' => $session->id, 'name' => 'Trimester 2', 'is_current' => false]);
            Semester::create(['session_id' => $session->id, 'name' => 'Trimester 3', 'is_current' => false]);
        } elseif ($validated['type'] === 'summer') {
            Semester::create(['session_id' => $session->id, 'name' => 'Summer Semester', 'is_current' => false]);
        } elseif ($validated['type'] === 'regular_with_summer' || !empty($validated['include_summer'])) {
            Semester::create(['session_id' => $session->id, 'name' => 'First Semester', 'is_current' => false]);
            Semester::create(['session_id' => $session->id, 'name' => 'Second Semester', 'is_current' => false]);
            Semester::create(['session_id' => $session->id, 'name' => 'Summer Semester', 'is_current' => false]);
        } else {
            Semester::create(['session_id' => $session->id, 'name' => 'First Semester', 'is_current' => false]);
            Semester::create(['session_id' => $session->id, 'name' => 'Second Semester', 'is_current' => false]);
        }

        return to_route('admin.sessions.show', $session)->with('success', 'Session created successfully. Please configure fees and activation.');
    }

    public function update(Request $request, Session $session)
    {
        $stream = $request->input('academic_stream', $session->academic_stream ?? 'UG') ?: 'UG';
        $calendar = $request->input('calendar_type', $session->calendar_type ?? 'semester') ?: 'semester';

        $validated = $request->validate([
            'name' => [
                'required',
                'string',
                Rule::unique('academic_sessions', 'name')
                    ->ignore($session->id)
                    ->where(function ($query) use ($stream, $calendar) {
                        return $query->where('academic_stream', $stream)
                                     ->where('calendar_type', $calendar);
                    }),
            ],
            'start_date' => 'required|date',
            'end_date' => 'required|date|after:start_date',
            'academic_stream' => 'nullable|string|in:UG,PG',
            'calendar_type' => 'nullable|string|in:semester,trimester',
        ], [
            'name.unique' => 'A session with this name already exists for the selected academic stream and calendar system.',
        ]);

        $session->update($validated);

        return back()->with('success', 'Session updated successfully.');
    }

    public function activate(Session $session)
    {
        $this->performActivation($session);

        AcademicCacheService::clearAll();

        return back()->with('success', 'Session activated successfully. You can now manually promote students if this is a new regular session.');
    }

    /**
     * Internal activation logic shared between store, update and activate methods.
     * Returns true if students were promoted.
     */
    private function performActivation(Session $session): void
    {
        DB::transaction(function () use ($session) {
            // 1. Deactivate other sessions within the SAME academic stream and calendar type
            Session::where('is_current', true)
                ->where('academic_stream', $session->academic_stream)
                ->where('calendar_type', $session->calendar_type)
                ->where('id', '!=', $session->id)
                ->update(['is_current' => false]);

            // 2. Activate target session
            $session->is_current = true;
            $session->save();

            // 3. Deactivate old semesters for this stream and calendar type
            $oldSessionIds = Session::where('academic_stream', $session->academic_stream)
                ->where('calendar_type', $session->calendar_type)
                ->where('id', '!=', $session->id)
                ->pluck('id');

            Semester::whereIn('session_id', $oldSessionIds)->where('is_current', true)->update(['is_current' => false]);
            $session->semesters()->update(['is_current' => false]);

            // 4. Activate the first available semester/trimester for this session
            $semesterToActivate = $session->semesters()->where('name', 'First Semester')->first()
                ?? $session->semesters()->where('name', 'Trimester 1')->first()
                ?? $session->semesters()->where('name', 'First Trimester')->first()
                ?? $session->semesters()->where('name', 'Summer Semester')->first()
                ?? $session->semesters()->first();

            if ($semesterToActivate) {
                $semesterToActivate->is_current = true;
                $semesterToActivate->save();
            }
        });

        AcademicCacheService::clearAll();
    }

    public function promoteStudents(Session $session)
    {
        if (!$session->is_current) {
            return back()->with('error', 'Only the current active session can be used for student promotion.');
        }

        if ($session->type !== 'regular') {
            return back()->with('error', 'Promotion can only be triggered for Regular academic sessions.');
        }

        \App\Jobs\Academic\PromoteStudentsJob::dispatch($session->id);

        return back()->with('success', 'Student promotion process has been queued and is running in the background.');
    }

    public function activateSemester(Session $session, Semester $semester)
    {
        if ($semester->session_id !== $session->id) {
            return back()->with('error', 'Semester does not belong to this session.');
        }

        DB::transaction(function () use ($session, $semester) {
            // Deactivate all semesters
            Semester::query()->update(['is_current' => false]);

            // Activate target
            $semester->update(['is_current' => true]);

            // Ensure session is also active? Usually yes.
            if (!$session->is_current) {
                // If switching semester of a non-active session, should we activate session?
                // Probably yes, activating a semester implies activating that session timeline.
                \App\Models\Session::where('is_current', true)->update(['is_current' => false]);
                $session->update(['is_current' => true]);
            }
        });

        AcademicCacheService::clearAll();

        return back()->with('success', "{$semester->name} is now active.");
    }

    public function show(Session $session)
    {
        $session->load('semesters');

        // Fetch all global fee configurations for this session
        $feeConfigurations = \App\Models\FeeConfiguration::with(['feeType', 'semester'])
            ->where('session_id', $session->id)
            ->whereNull('faculty_id')
            ->whereNull('department_id')
            ->whereNull('program_id')
            ->get();

        $feeTypes = \App\Services\AcademicCacheService::getFeeTypes();

        return Inertia::render('Admin/Sessions/Show', [
            'session' => $session,
            'feeConfigurations' => $feeConfigurations,
            'feeTypes' => $feeTypes,
            'faculties' => AcademicCacheService::getAllFaculties(),
            'departments' => AcademicCacheService::getAllDepartments(),
            'programs' => AcademicCacheService::getAllProgrammes(),
        ]);
    }

    public function updateSettings(Request $request, Session $session)
    {
        $validated = $request->validate([
            'registration_enabled' => 'boolean',
            'applications_enabled' => 'boolean',
            'admissions_enabled' => 'boolean',
            'school_fee_payment_enabled' => 'boolean',
            'late_payment_deadline' => 'nullable|date',
            'late_fee_amount' => 'nullable|numeric|min:0',
            'second_semester_late_payment_deadline' => 'nullable|date',
            'second_semester_late_fee_type' => 'nullable|in:fixed,percentage',
            'second_semester_late_fee_amount' => 'nullable|numeric|min:0',
            'summer_fee_amount' => 'nullable|numeric|min:0',
            'summer_max_units' => 'nullable|integer|min:1|max:60',
            'sync_unpaid_invoices' => 'nullable|boolean',
        ]);

        if (($validated['second_semester_late_fee_type'] ?? 'fixed') === 'percentage' && (float) ($validated['second_semester_late_fee_amount'] ?? 0) > 100) {
            return back()->withErrors(['second_semester_late_fee_amount' => 'Percentage penalty cannot exceed 100%.']);
        }

        $shouldSync = $request->boolean('sync_unpaid_invoices', false);
        unset($validated['sync_unpaid_invoices']);

        $session->update($validated);

        if ($shouldSync && ((float) ($session->late_fee_amount ?? 0) > 0 || (float) ($session->second_semester_late_fee_amount ?? 0) > 0)) {
            \App\Jobs\Finance\SyncLateFeeInvoicesJob::dispatch($session->id, auth()->id());

            return back()->with('success', 'Session settings updated. Unpaid and partial school fee invoices are being synced in the background.');
        }

        return back()->with('success', 'Session settings updated successfully.');
    }

    public function syncLateFees(Session $session)
    {
        if ((float) ($session->late_fee_amount ?? 0) <= 0 && (float) ($session->second_semester_late_fee_amount ?? 0) <= 0) {
            return back()->with('error', 'Late payment fine or Second Semester penalty amount must be greater than 0 to sync invoices.');
        }

        \App\Jobs\Finance\SyncLateFeeInvoicesJob::dispatch($session->id, auth()->id());

        return back()->with('success', 'Late fee sync has been queued in the background for all unpaid school fee invoices.');
    }

    public function storeFee(Request $request, Session $session)
    {
        $validated = $request->validate([
            'fee_type_id' => 'required|exists:fee_types,id',
            'amount' => 'required|numeric|min:0',
            'semester_id' => 'nullable|exists:semesters,id',
            'is_per_course' => 'nullable|boolean',
        ]);

        \App\Models\FeeConfiguration::updateOrCreate(
            [
                'session_id' => $session->id,
                'fee_type_id' => $validated['fee_type_id'],
                'semester_id' => $validated['semester_id'] ?? null,
                'faculty_id' => null,
                'department_id' => null,
                'program_id' => null,
            ],
            [
                'amount' => $validated['amount'],
                'is_compulsory' => true,
                'is_per_course' => $validated['is_per_course'] ?? false,
                'level' => null, // All levels
            ]
        );

        return back()->with('success', 'Fee configuration saved successfully.');
    }

    public function destroyFee(Session $session, \App\Models\FeeConfiguration $feeConfiguration)
    {
        $feeConfiguration->delete();

        return back()->with('success', 'Fee configuration removed.');
    }

    public function toggleRegistration(Session $session)
    {
        $session->update([
            'registration_enabled' => !$session->registration_enabled,
        ]);

        $status = $session->registration_enabled ? 'enabled' : 'disabled';

        return back()->with('success', "Course registration {$status} for {$session->name}.");
    }

    public function updateSemester(Request $request, Session $session, Semester $semester)
    {
        if ($semester->session_id !== $session->id) {
            abort(403, 'Semester does not belong to session');
        }

        $validated = $request->validate([
            'registration_starts_at' => 'nullable|date',
            'registration_ends_at' => 'nullable|date|after_or_equal:registration_starts_at',
        ]);

        $semester->update($validated);

        return back()->with('success', "{$semester->name} registration dates updated.");
    }

    public function storeSemester(Request $request, Session $session)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'registration_starts_at' => 'nullable|date',
            'registration_ends_at' => 'nullable|date|after_or_equal:registration_starts_at',
        ]);

        $exists = $session->semesters()->where('name', $validated['name'])->exists();
        if ($exists) {
            return back()->with('error', "{$validated['name']} already exists for this session.");
        }

        $semester = $session->semesters()->create([
            'name' => $validated['name'],
            'registration_starts_at' => $validated['registration_starts_at'] ?? null,
            'registration_ends_at' => $validated['registration_ends_at'] ?? null,
            'is_current' => false,
        ]);

        AcademicCacheService::clearAll();

        return back()->with('success', "{$semester->name} added successfully.");
    }

    public function destroySemester(Session $session, Semester $semester)
    {
        if ($semester->session_id !== $session->id) {
            abort(403, 'Semester does not belong to session');
        }

        if ($semester->is_current) {
            return back()->with('error', 'Cannot delete the active current semester.');
        }

        $hasRegistrations = \App\Models\CourseRegistration::where('semester_id', $semester->id)->exists();
        if ($hasRegistrations) {
            return back()->with('error', 'Cannot delete semester because student course registrations are attached to it.');
        }

        $semester->delete();
        AcademicCacheService::clearAll();

        return back()->with('success', "{$semester->name} removed successfully.");
    }
}
