<?php

namespace Tests\Feature\Admin;

use App\Models\Department;
use App\Models\Faculty;
use App\Models\FeeType;
use App\Models\Invoice;
use App\Models\LGA;
use App\Models\PostgraduateStudentProfile;
use App\Models\Programme;
use App\Models\Semester;
use App\Models\Session;
use App\Models\State;
use App\Models\Student;
use App\Models\StudentSession;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class CreatePgStudentTest extends TestCase
{
    use RefreshDatabase;

    private Session $ugSession;
    private Session $pgSession;
    private Faculty $faculty;
    private Department $dept;
    private Programme $ugProg;
    private Programme $pgProg;
    private State $state;
    private LGA $lga;

    protected function setUp(): void
    {
        parent::setUp();

        Mail::fake();

        Permission::firstOrCreate(['name' => 'access_admin_dashboard', 'guard_name' => 'web']);
        Permission::firstOrCreate(['name' => 'create_students', 'guard_name' => 'web']);
        Permission::firstOrCreate(['name' => 'admit_pg_students', 'guard_name' => 'web']);
        Permission::firstOrCreate(['name' => 'manage_postgraduate_school', 'guard_name' => 'web']);
        Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'web']);
        Role::firstOrCreate(['name' => 'student', 'guard_name' => 'web']);

        $this->ugSession = Session::create([
            'name' => '2026/2027 UG',
            'academic_stream' => 'UG',
            'calendar_type' => 'semester',
            'start_date' => now()->subMonth(),
            'end_date' => now()->addMonths(10),
            'is_current' => true,
        ]);

        $this->pgSession = Session::create([
            'name' => '2026/2027 PG',
            'academic_stream' => 'PG',
            'calendar_type' => 'semester',
            'start_date' => now()->subMonth(),
            'end_date' => now()->addMonths(10),
            'is_current' => true,
        ]);

        Semester::create([
            'session_id' => $this->pgSession->id,
            'name' => 'First Semester',
            'is_current' => true,
        ]);

        $this->faculty = Faculty::create(['name' => 'Management Sciences', 'code' => 'MGT']);
        $this->dept = Department::create(['faculty_id' => $this->faculty->id, 'name' => 'Accounting', 'code' => 'ACC']);

        $this->ugProg = Programme::create([
            'department_id' => $this->dept->id,
            'name' => 'B.Sc. Accounting',
            'type' => 'BSC',
            'academic_stream' => 'UG',
            'duration' => 4.0,
            'is_active' => true,
        ]);

        $this->pgProg = Programme::create([
            'department_id' => $this->dept->id,
            'name' => 'M.Sc. Accounting',
            'type' => 'MSC',
            'academic_stream' => 'PG',
            'duration' => 1.5,
            'is_active' => true,
        ]);

        $this->state = State::create(['name' => 'Nasarawa']);
        $this->lga = LGA::create(['state_id' => $this->state->id, 'name' => 'Karu']);

        FeeType::firstOrCreate(['slug' => 'tuition-fee'], ['name' => 'Tuition Fee', 'is_one_time' => false]);
    }

    public function test_ug_student_create_only_returns_ug_sessions_and_ug_programmes(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');
        $admin->givePermissionTo(['access_admin_dashboard', 'create_students']);

        $this->actingAs($admin)
            ->get(route('admin.students.create'))
            ->assertStatus(200)
            ->assertInertia(fn ($page) => $page
                ->component('Admin/Students/Create')
                ->has('sessions', 1)
                ->where('sessions.0.id', $this->ugSession->id)
                ->has('programmes', 1)
                ->where('programmes.0.id', $this->ugProg->id)
                ->where('levels', ['100', '200', '300', '400', '500', '600'])
                ->where('entry_modes', ['UTME', 'Direct Entry', 'Transfer'])
            );
    }

    public function test_pg_student_create_only_returns_pg_sessions_and_pg_programmes_and_stores_pg_student(): void
    {
        $spgsStaff = User::factory()->create();
        $spgsStaff->givePermissionTo(['access_admin_dashboard', 'admit_pg_students']);

        $this->actingAs($spgsStaff)
            ->get(route('admin.pg_students.create'))
            ->assertStatus(200)
            ->assertInertia(fn ($page) => $page
                ->component('Admin/Students/CreatePg')
                ->has('sessions', 1)
                ->where('sessions.0.id', $this->pgSession->id)
                ->has('programmes', 1)
                ->where('programmes.0.id', $this->pgProg->id)
            );

        // Rejects UG session
        $this->actingAs($spgsStaff)
            ->post(route('admin.pg_students.store'), [
                'first_name' => 'Zainab',
                'last_name' => 'Musa',
                'email' => 'zainab.pg@example.com',
                'phone_number' => '08011112222',
                'gender' => 'female',
                'dob' => '1995-05-10',
                'address' => 'Keffi Road',
                'state_id' => $this->state->id,
                'lga_id' => $this->lga->id,
                'faculty_id' => $this->faculty->id,
                'department_id' => $this->dept->id,
                'program_id' => $this->pgProg->id,
                'current_level' => '800',
                'admitted_session_id' => $this->ugSession->id,
                'study_mode' => 'Full-Time',
                'fee_policy' => 'admission_session',
            ])
            ->assertSessionHasErrors('admitted_session_id');

        // Succeeds with PG session & PG programme
        $this->actingAs($spgsStaff)
            ->post(route('admin.pg_students.store'), [
                'first_name' => 'Zainab',
                'last_name' => 'Musa',
                'email' => 'zainab.pg@example.com',
                'phone_number' => '08011112222',
                'gender' => 'female',
                'dob' => '1995-05-10',
                'address' => 'Keffi Road',
                'state_id' => $this->state->id,
                'lga_id' => $this->lga->id,
                'faculty_id' => $this->faculty->id,
                'department_id' => $this->dept->id,
                'program_id' => $this->pgProg->id,
                'current_level' => '800',
                'admitted_session_id' => $this->pgSession->id,
                'study_mode' => 'Full-Time',
                'highest_entry_qualification' => 'B.Sc.',
                'entry_institution' => 'ABU Zaria',
                'entry_cgpa' => 3.75,
                'fee_policy' => 'admission_session',
            ])
            ->assertRedirect(route('admin.students.index'));

        $student = Student::whereHas('user', fn ($q) => $q->where('email', 'zainab.pg@example.com'))->first();
        $this->assertNotNull($student);
        $this->assertSame('PG', $student->academic_stream);
        $this->assertSame('Postgraduate', $student->entry_mode);
        $this->assertSame($this->pgSession->id, $student->admitted_session_id);

        $this->assertDatabaseHas('postgraduate_student_profiles', [
            'student_id' => $student->id,
            'study_mode' => 'Full-Time',
            'highest_entry_qualification' => 'B.Sc.',
            'entry_institution' => 'ABU Zaria',
        ]);

        $this->assertDatabaseHas('student_sessions', [
            'student_id' => $student->id,
            'session_id' => $this->pgSession->id,
            'level' => '800',
        ]);
    }

    public function test_admin_can_configure_pg_matric_number_format_and_it_is_used_for_pg_students(): void
    {
        Role::firstOrCreate(['name' => 'super_admin']);
        Role::firstOrCreate(['name' => 'admin']);
        Role::firstOrCreate(['name' => 'staff']);
        $admin = User::factory()->create();
        $admin->assignRole('super_admin');

        $this->pgProg->update(['matric_format' => null]);

        $this->actingAs($admin)
            ->post(route('admin.settings.update'), [
                'key' => 'matric_format_pg',
                'value' => 'SPGS/{YEAR}/{DEPT}/{SEQUENCE}',
            ])
            ->assertRedirect();

        $this->actingAs($admin)
            ->post(route('admin.settings.update'), [
                'key' => 'pg_application_fee',
                'value' => '75000',
            ])
            ->assertRedirect();

        $this->actingAs($admin)
            ->get(route('admin.settings.index'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('settings.matric_format_pg', 'SPGS/{YEAR}/{DEPT}/{SEQUENCE}')
                ->where('settings.pg_application_fee', '75000')
            );

        $this->actingAs($admin)
            ->post(route('admin.pg_students.store'), [
                'first_name' => 'Musa',
                'last_name' => 'Ibrahim',
                'email' => 'musa.pg@example.com',
                'phone_number' => '08022223333',
                'gender' => 'male',
                'dob' => '1993-04-10',
                'address' => '10 PG Road',
                'state_id' => $this->state->id,
                'lga_id' => $this->lga->id,
                'faculty_id' => $this->faculty->id,
                'department_id' => $this->dept->id,
                'program_id' => $this->pgProg->id,
                'current_level' => '800',
                'admitted_session_id' => $this->pgSession->id,
                'study_mode' => 'Full-Time',
                'fee_policy' => 'admission_session',
            ])
            ->assertRedirect(route('admin.students.index'));

        $student = Student::whereHas('user', fn ($q) => $q->where('email', 'musa.pg@example.com'))->first();
        $this->assertNotNull($student);
        $this->assertStringStartsWith('SPGS/' . date('Y') . '/' . strtoupper($this->dept->code) . '/', $student->matriculation_number);
    }

    public function test_pg_admission_letter_renders_with_spgs_secretary_signature(): void
    {
        $this->assertFileExists(public_path('images/spgs_secretary_signature.jpg'));

        $applicantUser = User::factory()->create(['name' => 'Aisha Abdullahi']);
        $applicant = new \App\Models\Applicant([
            'user_id' => $applicantUser->id,
            'application_number' => 'SPGS-2026-0001',
        ]);
        $applicant->setRelation('user', $applicantUser);
        $applicant->setRelation('programme', $this->pgProg);
        $applicant->setRelation('session', $this->pgSession);

        $html = view('documents.pg_admission_letter', [
            'applicant' => $applicant,
            'pg_tier' => 'masters',
            'degree_label' => 'Master of Science (M.Sc.)',
            'session_name' => $this->pgSession->name,
            'programme_name' => $this->pgProg->name,
        ])->render();

        $this->assertStringContainsString('data:image/jpeg;base64,', $html);
        $this->assertStringContainsString('SPGS Secretary Signature', $html);
        $this->assertStringNotContainsString('<div class="signature-line"></div>', $html);
    }
}
