<?php

namespace Tests\Feature;

use App\Models\Project;
use App\Models\SubmissionDraftFile;
use App\Models\TeamRequest;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Unusual cases on Home, Help, the dashboards, Milestones, Team and Profile: who may open each page, changed forms,
 * finished projects, deleted accounts and files that aren't what they say.
 */
class PageEdgeCasesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    private function person(string $start): User
    {
        return User::where('email', 'like', $start.'%')->firstOrFail();
    }

    private function aya(): User
    {
        return $this->person('student@demo');
    }

    private function project(string $title): Project
    {
        return Project::where('title', $title)->firstOrFail();
    }

    /** @return array{Project, string, User} the independent project Aya leads, its team page and a student who isn't on it */
    private function campus(): array
    {
        $project = $this->project('Campus Navigation App');
        $members = $project->teams()->first()->members()->pluck('users.id')->merge($project->joinRequests()->pluck('user_id'));

        return [$project, '/student/projects/'.$project->id.'/team', User::where('role', 'Student')->whereNotIn('id', $members)->where('email', 'like', '%@university.edu')->firstOrFail()];
    }

    public function test_each_page_opens_only_for_the_people_it_is_for(): void
    {
        config(['demo.enabled' => false]);
        $project = $this->project('Software Engineering Capstone')->id;
        $student = ['/student/dashboard', "/student/projects/$project/milestones", "/student/projects/$project/team"];
        // 'in' means it opens; a visitor is sent to sign in, or refused.
        $expected = [
            'student@demo' => ['student' => 200, 'professor' => 403], 'ta@demo' => ['student' => 403, 'professor' => 403],
            'professor@demo' => ['student' => 403, 'professor' => 200], 'admin@demo' => ['student' => 403, 'professor' => 403],
        ];
        foreach (['/', '/help'] as $page) {
            $this->get($page)->assertOk();
        }
        foreach ([...$student, '/profile'] as $page) {
            $this->get($page)->assertRedirect(route('login'));
        }
        $this->get('/professor/dashboard')->assertForbidden();
        foreach ($expected as $email => $status) {
            $this->actingAs($this->person($email));
            foreach ($student as $page) {
                $this->get($page)->assertStatus($status['student']);
            }
            $this->get('/professor/dashboard')->assertStatus($status['professor']);
            $this->get('/profile')->assertOk();
            $this->get('/')->assertOk();
            $this->get('/help')->assertOk();
        }
    }

    public function test_changed_addresses_and_forms_never_crash_a_page(): void
    {
        $project = $this->project('Software Engineering Capstone')->id;
        $this->get('/help?q[]=x')->assertOk();
        $this->from('/help')->followingRedirects()->post('/help/reports', ['name' => ['a'], 'email' => ['b'], 'category' => ['c'], 'description' => ['d']])->assertOk();

        $this->actingAs($this->aya());
        $this->get("/student/projects/$project/team?confirm[]=x")->assertOk();
        $this->get('/join?code[]=x')->assertOk();
        $valid = ['first_name' => 'Aya', 'last_name' => 'Hassan', 'date_format' => 'M j, Y', 'time_format' => '12h', 'week_start' => 'saturday', 'notifications' => ['deadlines' => ['in_app' => 1]]];
        foreach (['first_name', 'last_name', 'text_size', 'date_format'] as $field) {
            $this->from('/profile')->put('/profile', [...$valid, $field => ['x']])->assertRedirect('/profile')->assertSessionHasErrors($field);
            $this->get('/profile')->assertOk();
        }
        $this->from('/profile')->post('/profile/corrections', ['field' => ['x'], 'requested_value' => 'y'])->assertSessionHasErrorsIn('correction', 'field');
        $this->from('/profile')->post('/profile/corrections', ['field' => 'email', 'requested_value' => ['y']])->assertSessionHasErrorsIn('correction', 'requested_value');
        $this->get('/profile')->assertOk();
    }

    public function test_names_may_have_accents_and_arabic_vowel_marks(): void
    {
        $this->actingAs($this->aya())->put('/profile', ['first_name' => 'مُحَمَّد', 'last_name' => "Jose\u{301}", 'date_format' => 'M j, Y', 'time_format' => '12h', 'week_start' => 'saturday', 'notifications' => ['deadlines' => ['in_app' => 1]]])
            ->assertSessionHasNoErrors();
        $this->assertSame('مُحَمَّد', $this->aya()->first_name);
    }

    public function test_searching_does_not_use_up_the_limit_for_reporting_a_problem(): void
    {
        $this->actingAs($this->aya());
        for ($i = 0; $i < 8; $i++) {
            $this->getJson('/search?q=cap')->assertOk();
        }
        $this->post('/help/reports', ['name' => 'Aya', 'email' => 'aya@university.edu', 'category' => config('milestone_home.report_categories') ? array_key_first(config('milestone_home.report_categories')) : 'bug', 'description' => 'The calendar file does not open on my phone.'])
            ->assertRedirect()->assertSessionHas('report_sent');
    }

    public function test_a_student_can_type_a_join_code_in_any_case(): void
    {
        [$project, , $student] = $this->campus();
        $this->actingAs($student);
        $this->get('/student/projects')->assertSee(route('projects.join.code'));
        $this->get('/join')->assertOk()->assertSee('Join with a code');
        $this->get('/join?code='.strtolower($project->join_code))->assertRedirect(route('projects.join', $project->join_code));
        $this->get('/join/'.strtolower($project->join_code))->assertOk()->assertSee($project->title);
        $this->get('/join?code=NOPE-1')->assertOk()->assertSee('No project uses this code.');
    }

    public function test_nobody_can_join_a_finished_project(): void
    {
        [$project, $team, $student] = $this->campus();
        $this->actingAs($this->aya())->post($team.'/invitations', ['identifier' => $student->email])->assertSessionHasNoErrors();
        $invitation = $project->invitations()->latest('id')->first();
        foreach (Project::FINISHED as $status) {
            $project->update(['status' => $status]);
            $join = '/join/'.$project->join_code;
            $this->actingAs($student)->get($join)->assertOk()->assertSee('This project is finished.')->assertDontSee('Accept and join');
            $this->from($join)->post($join)->assertSessionHasErrors('message');
            $this->from($join)->post($join.'/invitations/'.$invitation->id.'/accept')->assertSessionHasErrors('message');
            $this->get('/student/dashboard')->assertOk()->assertDontSee('You’re invited to join '.$project->title);
        }
        $this->assertFalse($project->joinRequests()->where('user_id', $student->id)->exists());
        $this->assertFalse($project->teams()->first()->members()->where('users.id', $student->id)->exists());
    }

    public function test_invitations_go_once_to_each_student_and_never_to_staff(): void
    {
        [$project, $team, $student] = $this->campus();
        $this->actingAs($this->aya());
        $this->post($team.'/invitations', ['identifier' => $student->email])->assertSessionHasNoErrors();
        $this->post($team.'/invitations', ['identifier' => $student->username()])->assertSessionHasErrors('identifier');
        $this->post($team.'/invitations', ['identifier' => 'professor@demo.milestone.test'])->assertSessionHasErrors('identifier');
        $this->assertSame(1, $project->invitations()->where('invitee_id', $student->id)->count());

        $asked = $project->joinRequests()->where('status', 'pending')->firstOrFail()->user;
        $this->post($team.'/invitations', ['identifier' => $asked->email])->assertSessionHasErrors('identifier');
    }

    public function test_pages_still_open_when_someone_in_a_request_was_deleted(): void
    {
        [$project, $team, $student] = $this->campus();
        $project->joinRequests()->create(['user_id' => $student->id]);
        $academic = $this->project('Software Engineering Capstone');
        $academic->update(['formation_deadline' => '2026-10-15']);
        TeamRequest::create(['project_id' => $academic->id, 'sender_id' => $student->id, 'recipient_id' => $this->aya()->id]);
        $student->delete();

        $this->actingAs($this->aya());
        foreach ([$team, '/student/projects/'.$academic->id.'/team', '/student/dashboard'] as $page) {
            $this->get($page)->assertOk()->assertDontSee($student->name.' asked');
        }
    }

    public function test_the_countdown_is_right_in_the_last_hours_of_team_formation(): void
    {
        $project = $this->project('Software Engineering Capstone');
        $project->update(['formation_deadline' => '2026-10-13']);
        $page = fn () => $this->actingAs($this->aya())->get('/student/projects/'.$project->id.'/team')->assertOk();
        $page()->assertSee('8 hours left');
    }

    public function test_a_file_the_database_refuses_gives_a_clear_message_and_saves_nothing(): void
    {
        SubmissionDraftFile::creating(fn () => throw new QueryException('mysql', 'insert', [], new \PDOException('Got a packet bigger than max_allowed_packet bytes')));
        $page = '/student/projects/software-engineering-capstone/milestones';
        $this->actingAs($this->aya())->from($page)->followingRedirects()->post($page.'/m2/draft', [
            'document' => UploadedFile::fake()->createWithContent('report.pdf', '%PDF-1.7'),
            'presentation' => UploadedFile::fake()->createWithContent('slides.pptx', "PK\x03\x04"),
            'checklist' => ['final' => '1', 'access' => '1', 'approved' => '1'],
        ])->assertOk()->assertSee('We couldn’t store this file');
        $this->assertDatabaseCount('submission_drafts', 0);
    }

    public function test_an_upload_over_the_server_limit_gets_its_own_page(): void
    {
        $this->view('errors.413')->assertSee('too big');
    }

    /** @return array<string, array{string, string, string|null}> */
    public static function files(): array
    {
        return [
            'a real PDF' => ['report.pdf', '%PDF-1.7 text', null],
            'a real PDF with capitals' => ['REPORT.PDF', '%PDF-1.7 text', null],
            'a Word file' => ['report.docx', "PK\x03\x04 word/document.xml", null],
            'plain text' => ['notes.txt', 'Notes, بالعربي', null],
            'Excel text' => ['data.csv', "\xFF\xFEa\0,\0b\0", null],
            'an empty file' => ['report.pdf', '', 'This file is empty'],
            'a program renamed to PDF' => ['report.pdf', "MZ\x90\0\x03\0", 'This isn’t a real PDF file'],
            'a web page renamed to PDF' => ['report.pdf', '<html><script>alert(1)</script></html>', 'This isn’t a real PDF file'],
            'a program renamed to text' => ['notes.txt', "MZ\x90\0\x03\0", 'This isn’t a real TXT file'],
            'a Word file with macros' => ['report.docx', "PK\x03\x04 word/vbaProject.bin", 'This file has macros'],
            'a type that is not allowed' => ['report.pdf.exe', '%PDF-1.7', 'Use one of these file types'],
        ];
    }

    #[DataProvider('files')]
    public function test_a_submitted_file_must_be_what_its_name_says(string $name, string $content, ?string $error): void
    {
        $page = '/student/projects/software-engineering-capstone/milestones';
        $response = $this->actingAs($this->aya())->from($page)->followingRedirects()->post($page.'/m2/draft', [
            'document' => UploadedFile::fake()->createWithContent($name, $content),
            'presentation' => UploadedFile::fake()->createWithContent('slides.pptx', "PK\x03\x04 ppt/presentation.xml"),
            'checklist' => ['final' => '1', 'access' => '1', 'approved' => '1'],
        ]);
        $error === null ? $response->assertOk()->assertSee('before you submit')->assertSee($name) : $response->assertOk()->assertSee($error);
    }
}
