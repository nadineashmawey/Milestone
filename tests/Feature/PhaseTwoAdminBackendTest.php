<?php

namespace Tests\Feature;

use App\Models\ApprovedEmailDomain;
use App\Models\AuditLog;
use App\Models\Course;
use App\Models\CourseOffering;
use App\Models\CsvImport;
use App\Models\Role;
use App\Models\Semester;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class PhaseTwoAdminBackendTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->create(['role' => 'Admin', 'status' => 'active']);
        foreach (['Student', 'Professor', 'TA', 'Admin'] as $label) {
            Role::create(['name' => strtolower($label), 'label' => $label]);
        }
        ApprovedEmailDomain::create(['domain' => 'miuegypt.edu.eg', 'is_active' => true, 'created_by' => $this->admin->id]);
    }

    public function test_admin_creates_a_real_user_with_role_and_audit_record(): void
    {
        $this->actingAs($this->admin)->postJson(route('admin.api.users.store'), [
            'name' => 'Mariam Adel', 'email' => 'mariam.adel@miuegypt.edu.eg', 'role' => 'Student', 'student_id' => '20261234',
        ])->assertCreated()->assertJsonPath('email', 'mariam.adel@miuegypt.edu.eg');

        $user = User::where('email', 'mariam.adel@miuegypt.edu.eg')->firstOrFail();
        $this->assertTrue($user->roles()->where('name', 'student')->exists());
        $this->assertDatabaseHas('audit_logs', ['action' => 'user.created', 'subject_id' => $user->id]);
    }

    public function test_start_over_clears_import_state_and_returns_to_upload(): void
    {
        $this->actingAs($this->admin)
            ->withSession(['import_preview' => ['file_name' => 'old.csv'], 'import_result' => ['accepted' => 1]])
            ->post(route('admin.imports.reset'))
            ->assertRedirect(route('admin.imports'))
            ->assertSessionMissing(['import_preview', 'import_result']);

        $this->get(route('admin.imports'))->assertOk()->assertSee('Validate and preview');
    }

    public function test_only_one_semester_can_be_active(): void
    {
        Semester::factory()->create(['name' => 'Fall 2026', 'status' => 'active']);

        $this->actingAs($this->admin)->postJson(route('admin.api.semesters.store'), [
            'name' => 'Spring 2027', 'starts_on' => '2027-01-10', 'ends_on' => '2027-05-20', 'status' => 'active',
        ])->assertUnprocessable();
    }

    public function test_course_catalog_and_semester_assignment_are_persistent(): void
    {
        $professors = User::factory()->count(3)->create(['role' => 'Professor']);
        $semester = Semester::factory()->create(['name' => 'Fall 2027']);

        $response = $this->actingAs($this->admin)->postJson(route('admin.api.courses.store'), [
            'code' => 'CS 420', 'name' => 'Machine Learning', 'default_capacity' => 40,
            'project_allowance' => 3, 'professor_ids' => $professors->modelKeys(),
        ])->assertCreated();

        $course = Course::findOrFail($response->json('id'));
        $this->assertCount(3, $course->eligibleProfessors);

        $this->actingAs($this->admin)->postJson(route('admin.api.semesters.courses.store', $semester), [
            'course_id' => $course->id,
        ])->assertCreated()->assertJsonPath('semester.id', $semester->id);

        $this->assertDatabaseHas('course_offerings', ['course_id' => $course->id, 'semester_id' => $semester->id, 'capacity' => 40]);
    }

    public function test_csv_confirmation_creates_valid_users_and_keeps_conflicts_for_review(): void
    {
        Storage::fake('local');
        User::factory()->create(['email' => 'existing@miuegypt.edu.eg', 'student_id' => '20260001']);
        $semester = Semester::factory()->create(['name' => 'Fall 2027']);
        $course = Course::factory()->create(['code' => 'CS 490']);
        CourseOffering::factory()->create(['course_id' => $course->id, 'semester_id' => $semester->id]);
        $csv = implode("\n", [
            'student_id,full_name,email,course_code,semester',
            '20260002,Mariam Adel,mariam.adel@miuegypt.edu.eg,CS 490,Fall 2027',
            '20260001,Changed Name,existing@miuegypt.edu.eg,CS 490,Fall 2027',
        ]);

        $this->actingAs($this->admin)->post(route('admin.imports.preview'), [
            'account_type' => 'Students', 'roster' => UploadedFile::fake()->createWithContent('students.csv', $csv),
        ])->assertRedirect(route('admin.imports'));

        $this->assertDatabaseHas('csv_import_rows', ['result' => 'accepted']);
        $this->assertDatabaseHas('csv_import_rows', ['result' => 'conflict']);
        $this->actingAs($this->admin)->post(route('admin.imports.confirm'))->assertRedirect(route('admin.imports'));
        $this->get(route('admin.imports'))->assertOk()->assertSee('Import complete')->assertSee('Processed');
        $this->assertDatabaseHas('users', ['email' => 'mariam.adel@miuegypt.edu.eg', 'student_id' => '20260002']);
        $this->assertSame(1, CsvImport::firstOrFail()->rows()->where('result', 'conflict')->whereNull('resolved_at')->count());
        $this->assertTrue(AuditLog::where('action', 'csv.confirmed')->exists());
    }

    public function test_mixed_student_csv_can_be_confirmed_without_importing_rejected_rows(): void
    {
        $semester = Semester::factory()->create(['name' => 'Fall 2026']);
        foreach (['CS 490', 'CS 342', 'CS 210'] as $code) {
            $course = Course::factory()->create(['code' => $code]);
            CourseOffering::factory()->create(['course_id' => $course->id, 'semester_id' => $semester->id]);
        }
        $file = UploadedFile::fake()->createWithContent('mixed-students.csv', file_get_contents(base_path('admin-student-import-test.csv')));

        $this->actingAs($this->admin)->post(route('admin.imports.preview'), [
            'account_type' => 'Students', 'roster' => $file,
        ])->assertRedirect(route('admin.imports'));

        $this->actingAs($this->admin)->post(route('admin.imports.confirm'))
            ->assertRedirect(route('admin.imports'))
            ->assertSessionHasNoErrors();
        $this->actingAs($this->admin)->post(route('admin.imports.confirm'))
            ->assertRedirect(route('admin.imports'))
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('users', ['email' => 'karim.saleh@miuegypt.edu.eg']);
        $this->assertDatabaseHas('users', ['email' => 'dina.nasser@miuegypt.edu.eg']);
        $this->assertDatabaseHas('users', ['email' => 'mariam.adel@miuegypt.edu.eg']);
        $this->assertDatabaseMissing('users', ['email' => 'omar.said@gmail.com']);
    }
}
