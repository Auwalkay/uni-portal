<?php

namespace App\Http\Controllers\Admin;

use App\Helpers\MatriculationNumberHelper;
use App\Http\Controllers\Controller;
use App\Mail\StudentAccountCreated;
use App\Models\Department;
use App\Models\PostgraduateStudentProfile;
use App\Models\Programme;
use App\Models\Session;
use App\Models\Student;
use App\Models\StudentSession;
use App\Models\User;
use App\Services\AcademicCacheService;
use App\Services\Finance\FeeService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Inertia\Inertia;

class PostgraduateStudentController extends Controller
{
    public function create()
    {
        $pgSessions = AcademicCacheService::getSessions()
            ->filter(fn ($s) => strtoupper((string) ($s->academic_stream ?? 'UG')) === 'PG')
            ->values();

        $pgProgrammes = AcademicCacheService::getProgrammes()
            ->filter(fn ($p) => strtoupper((string) ($p->academic_stream ?? 'UG')) === 'PG')
            ->values();

        $states = AcademicCacheService::getStates()
            ->sortByDesc(fn ($s) => $s->lgas?->count() ?? 0)
            ->unique(fn ($s) => strtolower(trim((string) $s->name)))
            ->sortBy('name')
            ->map(function ($state) {
                if ($state->relationLoaded('lgas')) {
                    $state->setRelation(
                        'lgas',
                        $state->lgas
                            ->unique(fn ($l) => strtolower(trim((string) $l->name)))
                            ->sortBy('name')
                            ->values()
                    );
                }

                return $state;
            })
            ->values();

        return Inertia::render('Admin/Students/CreatePg', [
            'sessions' => $pgSessions,
            'faculties' => AcademicCacheService::getFaculties(),
            'programmes' => $pgProgrammes,
            'states' => $states,
            'levels' => [
                ['value' => '700', 'label' => '700 Level (PGD)'],
                ['value' => '800', 'label' => '800 Level (Masters: M.Sc. / MBA / MIPSA)'],
                ['value' => '900', 'label' => '900 Level (Ph.D.)'],
            ],
            'study_modes' => ['Full-Time', 'Part-Time', 'Executive'],
            'qualification_types' => ['B.Sc.', 'B.A.', 'B.Eng.', 'HND', 'PGD', 'M.Sc.', 'MBA', 'M.Phil.'],
            'scholarships' => AcademicCacheService::getScholarships(),
        ]);
    }

    public function store(Request $request)
    {
        if ($request->scholarship_id === 'none' || $request->scholarship_id === '' || $request->scholarship_id === 'null') {
            $request->merge(['scholarship_id' => null]);
        }

        $validated = $request->validate([
            'first_name' => 'required|string|max:255',
            'last_name' => 'required|string|max:255',
            'email' => 'required|email|unique:users,email',
            'phone_number' => 'required|string|max:20',
            'gender' => 'required|in:male,female',
            'dob' => 'required|date',
            'address' => 'required|string',
            'state_id' => 'required|exists:states,id',
            'lga_id' => 'required|exists:lgas,id',
            'next_of_kin_name' => 'nullable|string|max:255',
            'next_of_kin_phone' => 'nullable|string|max:20',
            'faculty_id' => 'required|exists:faculties,id',
            'department_id' => 'required|exists:departments,id',
            'program_id' => 'required|exists:programmes,id',
            'current_level' => 'required|in:700,800,900',
            'admitted_session_id' => 'required|exists:academic_sessions,id',
            'study_mode' => 'required|in:Full-Time,Part-Time,Executive',
            'matriculation_number' => 'nullable|string|unique:students,matriculation_number',
            'spgs_file_number' => 'nullable|string|max:100|unique:postgraduate_student_profiles,spgs_file_number',
            'highest_entry_qualification' => 'nullable|string|max:50',
            'entry_institution' => 'nullable|string|max:255',
            'entry_course_of_study' => 'nullable|string|max:255',
            'entry_class_of_degree' => 'nullable|string|max:100',
            'entry_cgpa' => 'nullable|numeric|min:0|max:5',
            'area_of_specialization' => 'nullable|string|max:255',
            'password' => 'nullable|string|min:8',
            'passport_photo' => 'nullable|image|max:1024',
            'fee_policy' => 'required|in:admission_session,current_session',
            'scholarship_id' => 'nullable|exists:scholarships,id',
        ]);

        $prog = Programme::findOrFail($validated['program_id']);
        if (! $prog->isPostgraduate()) {
            return back()->withErrors(['program_id' => 'Selected programme must be a Postgraduate programme.']);
        }

        $admittedSession = Session::findOrFail($validated['admitted_session_id']);
        if (! $admittedSession->isPostgraduate()) {
            return back()->withErrors(['admitted_session_id' => 'Selected admission session must be a Postgraduate (PG) session.']);
        }

        $password = $request->password ?: Str::random(10);

        DB::transaction(function () use ($validated, $request, $password, $prog, $admittedSession) {
            $user = User::create([
                'name' => $validated['first_name'] . ' ' . $validated['last_name'],
                'email' => $validated['email'],
                'password' => Hash::make($password),
            ]);
            $user->assignRole('student');

            $dept = Department::find($validated['department_id']);
            $matricNumber = ! empty($validated['matriculation_number'])
                ? strtoupper(trim($validated['matriculation_number']))
                : MatriculationNumberHelper::generateForProgram($prog, [
                    'dept_code' => $dept?->code,
                    'level' => $validated['current_level'],
                ]);

            $passportPath = null;
            if ($request->hasFile('passport_photo')) {
                $passportPath = $request->file('passport_photo')->store('passports', 'public');
            }

            $student = Student::create([
                'user_id' => $user->id,
                'matriculation_number' => $matricNumber,
                'academic_stream' => 'PG',
                'gender' => $validated['gender'],
                'dob' => $validated['dob'],
                'phone_number' => $validated['phone_number'],
                'address' => $validated['address'],
                'state_id' => $validated['state_id'],
                'lga_id' => $validated['lga_id'],
                'next_of_kin_name' => $validated['next_of_kin_name'] ?? null,
                'next_of_kin_phone' => $validated['next_of_kin_phone'] ?? null,
                'faculty_id' => $validated['faculty_id'],
                'department_id' => $validated['department_id'],
                'program_id' => $validated['program_id'],
                'current_level' => $validated['current_level'],
                'admitted_session_id' => $admittedSession->id,
                'entry_mode' => 'Postgraduate',
                'previous_institution' => $validated['entry_institution'] ?? null,
                'passport_photo_path' => $passportPath,
                'fee_policy' => $validated['fee_policy'],
                'scholarship_id' => $validated['scholarship_id'] ?? null,
                'program_duration' => (float) ($prog->duration ?? 1.5),
            ]);

            $tier = strtoupper((string) $prog->type);
            $minSemesters = $tier === 'PGD' ? 2 : ($tier === 'PHD' ? 6 : 3);
            $maxSemesters = $tier === 'PGD' ? 4 : ($tier === 'PHD' ? 10 : 6);

            PostgraduateStudentProfile::create([
                'student_id' => $student->id,
                'spgs_file_number' => ! empty($validated['spgs_file_number'])
                    ? strtoupper(trim($validated['spgs_file_number']))
                    : 'MIU/SPGS/' . date('Y') . '/' . strtoupper(Str::random(6)),
                'study_mode' => $validated['study_mode'],
                'area_of_specialization' => $validated['area_of_specialization'] ?? null,
                'highest_entry_qualification' => $validated['highest_entry_qualification'] ?? null,
                'entry_institution' => $validated['entry_institution'] ?? null,
                'entry_course_of_study' => $validated['entry_course_of_study'] ?? null,
                'entry_class_of_degree' => $validated['entry_class_of_degree'] ?? null,
                'entry_cgpa' => $validated['entry_cgpa'] ?? null,
                'min_duration_semesters' => $minSemesters,
                'max_duration_semesters' => $maxSemesters,
                'candidacy_status' => 'regular',
            ]);

            $currentSession = Session::currentForProgram($prog) ?? $admittedSession;
            $currentSemester = $currentSession->semesters()->where('is_current', true)->first();

            StudentSession::create([
                'student_id' => $student->id,
                'session_id' => $currentSession->id,
                'level' => $validated['current_level'],
                'status' => 'active',
                'semester' => $currentSemester?->name ?? 'First Semester',
            ]);

            Mail::to($user->email)->send(new StudentAccountCreated($user, $password));

            app(FeeService::class)->generateSchoolFeeInvoice($student, $currentSession);
        });

        return redirect()->route('admin.students.index')->with('success', 'Postgraduate student created successfully.');
    }
}
