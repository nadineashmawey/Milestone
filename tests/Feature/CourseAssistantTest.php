<?php

namespace Tests\Feature;

use App\Jobs\IndexAssistantSource;
use App\Models\AssistantSource;
use App\Models\Course;
use App\Models\Project;
use App\Models\User;
use App\Services\Assistant\PassageIndex;
use App\Services\Assistant\SourceLibrary;
use App\Services\Assistant\TextExtractor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * The student course assistant (FR-104 to FR-113). Ollama and Chroma are played by a small stand-in that searches by
 * shared words, so these tests cover permissions, sources and states, not the quality of real answers.
 */
class CourseAssistantTest extends TestCase
{
    use RefreshDatabase;

    private User $professor;

    private User $aya;

    private Project $project;

    /** @var array<string, array{text: string, about: array<string, mixed>}> what the stand-in for Chroma holds */
    private array $index = [];

    private string $reply = 'The report is due on Friday [1].';

    /** @var \Closure|null runs while the "model" is writing */
    private ?\Closure $meanwhile = null;

    private ?string $sentToModel = null;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        config(['assistant.enabled' => true]);
        $this->professor = User::where('email', 'professor@demo.milestone.test')->firstOrFail();
        $this->aya = User::where('email', 'student@demo.milestone.test')->firstOrFail();
        $this->project = Project::where('title', 'Software Engineering Capstone')->firstOrFail();
        $this->fakeServices();
    }

    private function fakeServices(): void
    {
        Http::preventStrayRequests();
        Http::fake(function (Request $request) {
            $body = $request->data();
            $path = parse_url($request->url(), PHP_URL_PATH);
            if (str_ends_with($path, '/api/embed')) {
                $this->lastEmbedded = $body['input'];

                return Http::response(['embeddings' => array_fill(0, count($body['input']), [0.1, 0.2])]);
            }
            if (str_ends_with($path, '/api/chat')) {
                $this->sentToModel = json_encode($body);
                $this->meanwhile && ($this->meanwhile)();

                return Http::response(['message' => ['content' => $this->reply]]);
            }
            if (str_ends_with($path, '/upsert')) {
                foreach ($body['ids'] as $i => $id) {
                    $this->index[$id] = ['text' => $body['documents'][$i], 'about' => $body['metadatas'][$i]];
                }
            }
            if (str_ends_with($path, '/delete')) {
                $this->index = array_filter($this->index, fn ($row) => $row['about']['source_id'] !== $body['where']['source_id']['$eq']);
            }
            if (str_ends_with($path, '/query')) {
                preg_match_all('/\w{4,}/', strtolower(explode('Query: ', $this->lastEmbedded[0])[1]), $words);
                $hits = collect($this->index)->whereIn('about.source_id', $body['where']['source_id']['$in'])
                    ->filter(fn ($row) => collect($words[0])->contains(fn ($word) => str_contains(strtolower($row['text']), $word)))->take($body['n_results'])->values();

                return Http::response(['documents' => [$hits->pluck('text')], 'metadatas' => [$hits->pluck('about')], 'distances' => [$hits->map(fn () => 0.2)]]);
            }

            return Http::response(['id' => 'collection-1']);
        });
    }

    /** @var list<string> */
    private array $lastEmbedded = [];

    private function material(string $text = 'The zebra report is due on Friday.', bool $approved = true): AssistantSource
    {
        $this->actingAs($this->professor)->post(route('professor.materials.store', $this->project->course_id), [
            'title' => 'Report guide', 'file' => UploadedFile::fake()->createWithContent('guide.txt', $text), 'approved' => $approved ? 1 : 0,
        ])->assertSessionHasNoErrors();

        return AssistantSource::where('kind', 'material')->latest('id')->firstOrFail();
    }

    private function ask(User $user, string $question = 'When is the zebra report due?'): TestResponse
    {
        return $this->actingAs($user)->postJson(route('student.assistant.ask'), ['question' => $question]);
    }

    public function test_an_answer_cites_the_passages_it_used(): void
    {
        $source = $this->material();
        $this->assertSame('ready', $source->state);
        $this->ask($this->aya)->assertOk()->assertJson(['state' => 'answered', 'answer' => $this->reply, 'references' => [['number' => 1, 'title' => 'Report guide', 'href' => route('materials.show', $source)]]])
            ->assertHeader('Cache-Control', 'no-store, private');
        $this->get(route('student.assistant.show'))->assertOk()->assertSee('Report guide');
        $this->get(route('materials.show', $source))->assertOk()->assertDownload('guide.txt');
    }

    public function test_uploaded_material_waits_for_the_assistant_worker_before_it_can_answer(): void
    {
        Queue::fake([IndexAssistantSource::class]);
        $source = $this->material();
        Queue::assertPushedOn('assistant', IndexAssistantSource::class);
        $this->assertSame('pending', $source->state);
        $this->ask($this->aya)->assertExactJson(['state' => 'no_evidence']);

        app()->call([new IndexAssistantSource($source->id), 'handle']);

        $this->assertSame('ready', $source->fresh()->state);
        $this->ask($this->aya)->assertJson(['state' => 'answered', 'references' => [['title' => 'Report guide']]]);
    }

    public function test_the_models_reasoning_is_never_shown(): void
    {
        $this->material();
        foreach (["<think>Maybe [1]?</think>\nFriday [1].", "Maybe [1]?\n</think>\n\nFriday [1]."] as $this->reply) {
            $this->ask($this->aya)->assertOk()->assertJson(['state' => 'answered', 'answer' => 'Friday [1].']);
        }
        $this->reply = '<think>It could be [1] but';
        $this->ask($this->aya)->assertExactJson(['state' => 'no_evidence']);
    }

    public function test_enrollment_questions_retrieve_only_the_signed_in_students_courses(): void
    {
        $other = Course::factory()->create(['professor_id' => $this->professor->id, 'code' => 'PRIVATE999', 'name' => 'Private course']);
        $other->members()->attach(User::factory()->create()->id, ['role' => 'student']);
        $this->reply = 'These are your enrolled courses [1].';

        $this->ask($this->aya, 'What courses am I enrolled in?')->assertOk()->assertJson([
            'state' => 'answered', 'references' => [['title' => 'Your enrolled courses', 'href' => route('student.dashboard')]],
        ]);

        $this->assertStringContainsString($this->project->course->code, $this->sentToModel);
        $this->assertStringNotContainsString('PRIVATE999', $this->sentToModel);
        Http::assertNotSent(fn (Request $request) => str_ends_with($request->url(), '/api/embed') || str_contains($request->url(), '/api/v2/'));
    }

    public function test_personal_project_lists_include_permitted_independent_drafts_but_not_other_students_projects(): void
    {
        Project::create(['title' => 'My independent draft', 'type' => 'independent', 'owner_id' => $this->aya->id]);
        $outsider = User::factory()->create(['role' => 'Student', 'status' => 'active']);
        Project::create(['title' => 'Someone else secret project', 'type' => 'independent', 'owner_id' => $outsider->id]);
        Project::create(['title' => 'Unpublished academic secret', 'course_id' => $this->project->course_id, 'professor_id' => $this->professor->id]);
        $this->reply = 'These are your projects [1].';

        $this->actingAs($this->aya)->postJson(route('student.assistant.ask'), ['question' => 'What projects do I have?', 'user_id' => $outsider->id])
            ->assertOk()->assertJson(['state' => 'answered', 'references' => [['title' => 'Your projects', 'href' => route('student.projects.index')]]]);

        $this->assertStringContainsString($this->project->title, $this->sentToModel);
        $this->assertStringContainsString('My independent draft', $this->sentToModel);
        $this->assertStringNotContainsString('Someone else secret project', $this->sentToModel);
        $this->assertStringNotContainsString('Unpublished academic secret', $this->sentToModel);
        $this->assertStringNotContainsString('join_code', $this->sentToModel);
    }

    public function test_an_empty_account_returns_zero_counts_instead_of_missing_document_evidence(): void
    {
        $outsider = User::factory()->create(['role' => 'Student', 'status' => 'active']);
        $this->reply = 'You have no enrolled courses [1] and no projects [2].';
        $this->ask($outsider, 'List my courses and projects')->assertJson(['state' => 'answered'])->assertJsonCount(2, 'references');
        $this->assertStringContainsString('enrolled in 0 courses', $this->sentToModel);
        $this->assertStringContainsString('access to 0 projects', $this->sentToModel);
    }

    public function test_enrollment_changes_during_generation_prevent_stale_personal_answers(): void
    {
        $this->reply = 'These are your courses [1].';
        $this->meanwhile = fn () => $this->project->course->members()->detach($this->aya->id);
        $this->ask($this->aya, 'What courses im enrolled in?')->assertExactJson(['state' => 'unavailable_source']);
    }

    public function test_project_changes_during_generation_prevent_stale_personal_answers(): void
    {
        $this->reply = 'These are your projects [1].';
        $this->meanwhile = fn () => $this->project->delete();
        $this->ask($this->aya, 'Show me my projects')->assertExactJson(['state' => 'unavailable_source']);
    }

    public function test_deleting_an_account_during_generation_blocks_its_personal_answer(): void
    {
        $this->reply = 'These are your courses [1].';
        $this->meanwhile = fn () => $this->aya->delete();
        $this->ask($this->aya, 'List my courses')->assertExactJson(['state' => 'unavailable_source']);
    }

    public function test_long_personal_lists_report_the_total_without_filling_the_models_context(): void
    {
        Course::factory()->count(22)->create(['professor_id' => $this->professor->id])->each(
            fn (Course $course) => $course->members()->attach($this->aya->id, ['role' => 'student'])
        );
        $this->reply = 'Here are the first 20 enrolled courses [1].';
        $this->ask($this->aya, 'List my classes')->assertJson(['state' => 'answered']);
        $this->assertStringContainsString('Only the first 20 are listed here', $this->sentToModel);
        $payload = json_decode($this->sentToModel, true);
        $this->assertSame(20, substr_count($payload['messages'][1]['content'], "\n- "));
    }

    public function test_students_outside_the_course_get_nothing_from_its_documents(): void
    {
        $source = $this->material();
        $outsider = User::factory()->create(['role' => 'Student', 'status' => 'active']);
        $this->ask($outsider)->assertOk()->assertExactJson(['state' => 'no_evidence']);
        $this->assertNull($this->sentToModel, 'The model must not see a passage the student can’t read.');
        $this->get(route('student.assistant.show'))->assertDontSee('Report guide');
        $this->get(route('materials.show', $source))->assertNotFound();
    }

    public function test_only_signed_in_students_can_ask(): void
    {
        $this->postJson(route('student.assistant.ask'), ['question' => 'When is it due?'])->assertUnauthorized();
        foreach (['professor', 'ta', 'admin'] as $role) {
            $this->ask(User::where('email', $role.'@demo.milestone.test')->firstOrFail())->assertForbidden();
        }
    }

    public function test_answers_without_evidence_or_a_valid_citation_are_not_shown(): void
    {
        $this->material();
        foreach (['NO_EVIDENCE', 'It is due on Friday.', 'It is due on Friday [7].'] as $this->reply) {
            $this->ask($this->aya)->assertOk()->assertExactJson(['state' => 'no_evidence']);
        }
        $this->ask($this->aya, 'Qqqq wwww?')->assertExactJson(['state' => 'no_evidence']);
    }

    public function test_a_document_withdrawn_while_the_answer_is_written_is_never_displayed(): void
    {
        $source = $this->material();
        $this->meanwhile = fn () => AssistantSource::whereKey($source->id)->update(['approved_at' => null]);
        $this->ask($this->aya)->assertOk()->assertExactJson(['state' => 'unavailable_source']);
    }

    public function test_leaving_the_course_while_the_answer_is_written_stops_it(): void
    {
        $this->material();
        $this->meanwhile = fn () => $this->project->course->members()->detach($this->aya->id);
        $this->ask($this->aya)->assertExactJson(['state' => 'unavailable_source']);
    }

    public function test_a_passage_from_an_older_revision_is_not_used(): void
    {
        $source = $this->material();
        $source->update(['revision' => 'new', 'indexed_revision' => 'new']);
        $this->ask($this->aya)->assertExactJson(['state' => 'unavailable_source']);
        $this->assertNull($this->sentToModel);
    }

    public function test_withdrawing_approval_or_deleting_takes_the_passages_out_of_the_index(): void
    {
        $source = $this->material();
        $mine = fn () => collect($this->index)->where('about.source_id', $source->id)->count();
        $this->assertSame(1, $mine());
        $this->patch(route('professor.materials.update', $source), ['approved' => 0]);
        $this->assertSame(0, $mine());
        $this->patch(route('professor.materials.update', $source), ['approved' => 1]);
        $this->assertSame(1, $mine());
        $other = User::factory()->create(['role' => 'Professor', 'status' => 'active']);
        $this->actingAs($other)->delete(route('professor.materials.destroy', $source), ['confirmed' => 1])->assertForbidden();
        $this->actingAs($this->professor)->delete(route('professor.materials.destroy', $source), ['confirmed' => 1]);
        $this->assertSame(0, $mine());
        $this->assertModelMissing($source);
    }

    public function test_project_instructions_follow_the_project_and_leave_out_private_records(): void
    {
        app(SourceLibrary::class)->sync();
        $source = AssistantSource::where('kind', 'instructions')->where('project_id', $this->project->id)->firstOrFail();
        $this->assertStringContainsString($this->project->milestones->last()->name, $source->text);
        $team = $this->project->teams()->with('members')->first();
        $this->assertStringNotContainsString($team->members->first()->name, $source->text);
        $this->assertTrue(AssistantSource::visibleTo($this->aya)->whereKey($source->id)->exists());
        $this->assertFalse(AssistantSource::visibleTo(User::factory()->create(['role' => 'Student', 'status' => 'active']))->whereKey($source->id)->exists());

        $before = $source->revision;
        app(SourceLibrary::class)->sync();
        $this->assertSame($before, $source->fresh()->revision);
        $this->project->milestones->last()->update(['name' => 'Grand finale']);
        app(SourceLibrary::class)->sync();
        $this->assertStringContainsString('Grand finale', collect($this->index)->where('about.source_id', $source->id)->pluck('text')->implode(' '));
        $this->project->update(['status' => 'archived']);
        app(SourceLibrary::class)->sync();
        $this->assertModelMissing($source);
        $this->assertCount(0, collect($this->index)->where('about.source_id', $source->id));
    }

    public function test_when_the_local_services_are_down_only_the_assistant_is_affected(): void
    {
        $this->material();
        Log::spy();
        Http::swap(new Factory);
        Http::fake(['*' => Http::response('secret document text', 500)]);
        $this->ask($this->aya, 'My private zebra question?')->assertStatus(503)->assertExactJson(['state' => 'error']);
        Log::shouldHaveReceived('warning')->once()->withArgs(fn ($message) => ! str_contains($message, 'zebra') && ! str_contains($message, 'secret'));
        $this->get(route('student.dashboard'))->assertOk();
    }

    public function test_an_unreadable_file_is_reported_to_the_professor(): void
    {
        $source = $this->material('tiny');
        $this->assertSame('failed', $source->state);
        $this->get(route('professor.courses.index', ['course' => strtolower(str_replace(' ', '', $this->project->course->code))]))->assertOk()->assertSee('No text was found');
        $this->post(route('professor.materials.store', $this->project->course_id), ['title' => 'x', 'file' => UploadedFile::fake()->create('run.exe', 5)])->assertSessionHasErrorsIn('material', 'file');
    }

    public function test_word_files_are_read_and_long_texts_are_cut_into_labelled_passages(): void
    {
        $path = storage_path('framework/testing/sample.docx');
        File::ensureDirectoryExists(dirname($path));
        $zip = new \ZipArchive;
        $zip->open($path, \ZipArchive::CREATE | \ZipArchive::OVERWRITE);
        $zip->addFromString('word/document.xml', '<w:document xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"><w:body><w:p><w:r><w:t>First part &amp; </w:t></w:r><w:r><w:t>more.</w:t></w:r></w:p><w:p><w:r><w:t>Second paragraph.</w:t></w:r></w:p></w:body></w:document>');
        $zip->close();
        $this->assertSame("First part & more.\n\nSecond paragraph.", app(TextExtractor::class)->read(File::get($path), 'sample.docx'));
        File::delete($path);

        $passages = PassageIndex::passages(str_repeat('A sentence about testing. ', 120)."\fLast page.");
        $this->assertGreaterThan(3, count($passages));
        $this->assertSame('Page 1', $passages[0]['label']);
        $this->assertSame(['label' => 'Page 2', 'text' => 'Last page.'], end($passages));
        $this->assertLessThanOrEqual(901, max(array_map(fn ($passage) => mb_strlen($passage['text']), $passages)));
    }

    public function test_the_evaluation_runs_and_records_its_results(): void
    {
        $this->reply = 'NO_EVIDENCE';
        $this->artisan('assistant:evaluate')->expectsOutputToContain('Every question and answer is in')->assertFailed();
        $files = File::glob(storage_path('app/private/assistant/evaluation-*.json'));
        $result = File::json(end($files));
        File::delete(end($files));
        $this->assertCount(50, $result['results']);
        $this->assertSame(100, (int) $result['summary']['unsupported_refused']);
        $this->assertSame(0, (int) $result['summary']['correct_and_supported']);
    }
}
