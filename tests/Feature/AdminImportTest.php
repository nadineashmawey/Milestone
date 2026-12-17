<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AdminImportTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return User::factory()->create(['role' => 'Admin']);
    }

    private function csv(string $body, string $name = 'roster.csv'): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($name, "first_name,last_name,email,university_id\n".$body);
    }

    private function preview(UploadedFile $file, string $accountType = 'Students'): void
    {
        $this->post('/admin/imports/preview', [
            'account_type' => $accountType,
            'course' => 'Fall roster',
            'roster' => $file,
        ])->assertRedirect('/admin/imports');
    }

    /** @param list<string> $headers @param list<list<string>> $rows */
    private function csvWithColumns(array $headers, array $rows, string $filename = 'roster.csv'): UploadedFile
    {
        $stream = fopen('php://temp', 'r+');
        fputcsv($stream, $headers);
        foreach ($rows as $row) {
            fputcsv($stream, $row);
        }
        rewind($stream);
        $contents = stream_get_contents($stream);
        fclose($stream);

        return UploadedFile::fake()->createWithContent($filename, $contents);
    }

    public function test_matching_uses_id_first_and_trimmed_case_insensitive_email_fallback_and_detects_conflicts(): void
    {
        $byId = User::factory()->create(['email' => 'old@example.edu', 'university_id' => 'U-1']);
        $byEmail = User::factory()->create(['email' => 'email@example.edu', 'university_id' => 'U-2']);
        $this->actingAs($this->admin());
        $this->preview($this->csv("New,Name,new@example.edu,U-1\nFallback,Name, EMAIL@example.edu ,U-3\nConflict,Name,email@example.edu,U-1"));
        $this->get('/admin/imports')->assertOk()
            ->assertSee('Already exists')
            ->assertSee('different accounts');
        $preview = session('import_preview');
        $this->assertSame('Already exists', $preview['rows'][0]['result']);
        $this->assertSame('U-1', $preview['rows'][0]['university_id']);
        $this->assertSame('Invalid', $preview['rows'][1]['result']);
        $this->assertSame('U-3', $preview['rows'][1]['university_id']);
        $this->assertSame('Invalid', $preview['rows'][2]['result']);
        $this->assertSame(['valid' => 0, 'already_exists' => 1, 'repeated_in_file' => 0, 'invalid' => 2, 'updatable' => 1], $preview['counts']);
    }

    public function test_later_exact_repeat_is_never_imported_and_conflicting_repeats_invalidate_all(): void
    {
        $this->actingAs($this->admin());
        $this->preview($this->csv("Exact,Repeat,repeat@example.edu,U-1\nExact,Repeat,REPEAT@example.edu,U-1\nFirst,Version,conflict@example.edu,U-2\nOther,Version,conflict@example.edu,U-2"));
        $preview = session('import_preview');
        $this->assertSame(['Valid', 'Repeated in file', 'Invalid', 'Invalid'], array_column($preview['rows'], 'result'));
        $this->assertSame('Same as row 2.', $preview['rows'][1]['reason']);
        $this->assertStringContainsString('conflicting data', $preview['rows'][2]['reason']);
        $this->assertSame(4, array_sum(array_intersect_key($preview['counts'], array_flip(['valid', 'already_exists', 'repeated_in_file', 'invalid']))));

        $this->post('/admin/imports/confirm', ['duplicate_mode' => 'Skip existing'])->assertRedirect('/admin/imports');
        $this->assertDatabaseHas('users', ['email' => 'repeat@example.edu', 'university_id' => 'U-1']);
        $this->assertDatabaseMissing('users', ['email' => 'conflict@example.edu']);
    }

    public function test_confirm_revalidates_and_update_preserves_role_and_password(): void
    {
        $existing = User::factory()->create([
            'first_name' => 'Old', 'last_name' => 'Name', 'name' => 'Old Name',
            'email' => 'old@example.edu', 'university_id' => 'U-9', 'role' => 'Professor',
            'password' => Hash::make('unchanged-password'),
        ]);
        $this->actingAs($this->admin());
        $this->preview($this->csv("New,Name,new@example.edu,U-9\nCreate,User,create@example.edu,U-10"));
        $this->get('/admin/imports')
            ->assertSee('Old')->assertSee('old@example.edu')->assertSee('new@example.edu')
            ->assertSee('2 changes')
            ->assertSee('type="button" aria-expanded="false" aria-controls="import-changes-2"', false)
            ->assertSee('id="import-changes-2" hidden', false)
            ->assertSee('Old')->assertSee('New')
            ->assertDontSee('workspace-import-row-reason')
            ->assertSee('Update existing');
        $this->post('/admin/imports/confirm', ['duplicate_mode' => 'Update existing'])->assertRedirect('/admin/imports');
        $existing->refresh();
        $this->assertSame('new@example.edu', $existing->email);
        $this->assertSame('New Name', $existing->name);
        $this->assertSame('Professor', $existing->role);
        $this->assertTrue(Hash::check('unchanged-password', $existing->password));
        $this->assertDatabaseHas('users', ['email' => 'create@example.edu', 'role' => 'Student']);
        $this->assertDatabaseMissing('audit_logs', ['action' => 'admin.roster_imported']);
    }

    public function test_confirm_is_disabled_when_skip_mode_has_no_creatable_rows_and_server_refuses_it(): void
    {
        User::factory()->create(['email' => 'existing@example.edu', 'university_id' => 'U-1', 'first_name' => 'Same', 'last_name' => 'User', 'name' => 'Same User']);
        $this->actingAs($this->admin());
        $this->preview($this->csv('Same,User,existing@example.edu,U-1'));
        $this->get('/admin/imports')
            ->assertSee('Nothing to import: 1 account already exists, 0 rows are repeated and 0 rows are invalid.')
            ->assertSee('Matches university ID · No changes')
            ->assertDontSee('aria-controls="import-changes-2"', false)
            ->assertDontSee('Download rows to fix')
            ->assertDontSee('workspace-import-row-reason')
            ->assertSee('disabled', false);
        $this->from('/admin/imports')->post('/admin/imports/confirm', ['duplicate_mode' => 'Skip existing'])
            ->assertRedirect('/admin/imports')->assertSessionHasErrors('import');
    }

    public function test_failed_rows_download_contains_reasons_and_neutralizes_formula_cells(): void
    {
        $this->actingAs($this->admin());
        $this->preview($this->csv('=SUM(1,1),Name,bad-email,U-1'));
        $response = $this->get('/admin/imports/failed-rows')->assertOk()->assertHeader('content-type', 'text/csv; charset=UTF-8');
        $this->assertStringContainsString("'=SUM(1", $response->streamedContent());
        $this->assertStringContainsString('Email format is invalid.', $response->streamedContent());
    }

    public function test_download_and_corrected_upload_preserve_original_values_and_revalidate(): void
    {
        User::factory()->create([
            'first_name' => 'Existing', 'last_name' => 'User', 'name' => 'Existing User',
            'email' => 'existing@example.edu', 'university_id' => 'U-EXIST',
        ]);
        $this->actingAs($this->admin());
        $this->preview($this->csvWithColumns(
            ['first_name', 'last_name', 'email', 'university_id', 'department'],
            [
                ['Valid', 'Person', 'valid@example.edu', 'U-VALID', 'Engineering'],
                ['Existing', 'User', 'existing@example.edu', 'U-EXIST', 'Engineering'],
                ['Repeat', 'Person', 'repeat@example.edu', 'U-REPEAT', 'Engineering'],
                ['Repeat', 'Person', 'repeat@example.edu', 'U-REPEAT', 'Engineering'],
                ['=Formula', 'Name', 'bad-email', 'U-EQ', '=Dept'],
                ['+Formula', 'Name', 'bad-email', 'U-PLUS', '+Dept'],
                ['-Formula', 'Name', 'bad-email', 'U-MINUS', '-Dept'],
                ['@Formula', 'Name', 'bad-email', 'U-AT', '@Dept'],
                ["'=Typed", 'Name', 'bad-email', 'U-APOSTROPHE', 'normal'],
                ['Conflict', 'Account', 'existing@example.edu', 'U-CONFLICT', 'Engineering'],
            ],
        ), 'Professors');
        $this->post('/admin/imports/confirm', ['duplicate_mode' => 'Skip existing'])->assertRedirect('/admin/imports');
        $this->get('/admin/imports')->assertOk()
            ->assertSee('Import results')
            ->assertSee('<dt>Created</dt><dd>2</dd>', false)
            ->assertSee('<dt>Updated</dt><dd>0</dd>', false)
            ->assertSee('<dt>Skipped</dt><dd>2</dd>', false)
            ->assertSee('<dt>Failed rows</dt><dd>6</dd>', false)
            ->assertSee('Download rows to fix')->assertSee('Upload corrected file');

        $download = $this->get('/admin/imports/failed-rows')->assertOk()->streamedContent();
        $lines = array_values(array_filter(explode("\n", trim($download)), fn (string $line) => $line !== ''));
        $headers = str_getcsv(array_shift($lines));
        $this->assertSame(['first_name', 'last_name', 'email', 'university_id', 'department', 'status', 'reason', '_safe_fields'], $headers);
        $this->assertCount(6, $lines, 'Only invalid rows should appear in the fix download.');
        $downloadRows = array_map('str_getcsv', $lines);
        $this->assertSame(["'=Formula", "'+Formula", "'-Formula", "'@Formula", "'=Typed", 'Conflict'], array_column($downloadRows, 0));
        $this->assertSame(['Invalid'], array_values(array_unique(array_column($downloadRows, 5))));
        $this->assertStringNotContainsString('Already exists', $download);
        $this->assertStringNotContainsString('Repeated in file', $download);

        $fixedRows = [];
        foreach ($downloadRows as $index => $row) {
            $row[2] = $index === 0 ? 'valid@example.edu' : 'fixed'.($index + 1).'@example.edu';
            if ($index === 0) {
                $row[3] = 'U-VALID';
            }
            $fixedRows[] = $row;
        }
        $this->get('/admin/imports?correct=1')->assertOk()
            ->assertSee('name="account_type"', false)
            ->assertSee('<option selected>Professors</option>', false)
            ->assertDontSee('Validation preview');
        $this->assertFalse(session()->has('import_preview'));
        $this->preview($this->csvWithColumns($headers, $fixedRows, 'corrected.csv'), 'Professors');
        $this->get('/admin/imports')->assertOk()->assertSee('5 Valid')->assertSee('1 Already exists')->assertSee('0 Invalid');
        $this->post('/admin/imports/confirm', ['duplicate_mode' => 'Update existing'])->assertRedirect('/admin/imports');

        foreach (['=Formula', '+Formula', '-Formula', '@Formula', "'=Typed", 'Conflict'] as $firstName) {
            $this->assertDatabaseHas('users', ['first_name' => $firstName]);
        }
        $this->get('/admin/imports')->assertSee('<dt>Created</dt><dd>5</dd>', false)->assertSee('<dt>Updated</dt><dd>1</dd>', false)->assertSee('<dt>Failed rows</dt><dd>0</dd>', false)->assertDontSee('Download rows to fix');
    }

    public function test_import_routes_require_an_admin(): void
    {
        $this->get('/admin/imports')->assertRedirect('/sign-in');
        $this->actingAs(User::factory()->create(['role' => 'Student']))
            ->get('/admin/imports')->assertForbidden();
    }
}
