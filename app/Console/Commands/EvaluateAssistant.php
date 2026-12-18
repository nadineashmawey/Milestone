<?php

namespace App\Console\Commands;

use App\Models\AssistantSource;
use App\Services\Assistant\CourseAssistant;
use App\Services\Assistant\PassageIndex;
use App\Services\Assistant\StudentRecords;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Throwable;

/**
 * FR-114: runs the 50 evaluation questions against their own documents, in their own index, so nothing from the app or
 * from students is involved. It needs Ollama and Chroma running. Access tests are in tests/Feature/CourseAssistantTest.
 */
class EvaluateAssistant extends Command
{
    protected $signature = 'assistant:evaluate {folder=docs/assistant-evaluation}';

    protected $description = 'Measure how well the course assistant finds passages and answers the evaluation questions';

    public function handle(): int
    {
        $folder = base_path($this->argument('folder'));
        $questions = File::json($folder.'/questions.json')['questions'];
        $index = new PassageIndex('milestone_evaluation');
        $assistant = new CourseAssistant($index, new StudentRecords);
        $documents = [];
        foreach (File::files($folder.'/materials') as $number => $file) {
            // Not saved: these documents exist only for this run.
            $source = (new AssistantSource)->forceFill(['id' => $number + 1, 'kind' => 'material', 'text' => $file->getContents(), 'revision' => hash('sha256', $file->getContents())]);
            $this->components->task('Reading '.$file->getFilename(), fn () => $index->store($source));
            $documents[$source->id] = $file->getFilename();
        }

        $results = [];
        foreach ($this->getOutput()->progressIterate($questions) as $question) {
            $start = microtime(true);
            try {
                $passages = $index->search($question['question'], array_keys($documents));
                $answer = $passages ? $assistant->generate($question['question'], $passages) : 'NO_EVIDENCE';
            } catch (Throwable $exception) {
                $passages = [];
                $answer = 'ERROR '.class_basename($exception);
            }
            $cited = array_map(fn ($number) => $passages[$number - 1], $assistant->cited($answer, count($passages)));
            $holds = fn ($passage) => $documents[$passage['source_id']] === ($question['document'] ?? null) && Str::contains(Str::squish($passage['text']), $question['passage'], true);
            $refused = str_contains($answer, 'NO_EVIDENCE') || $cited === [];
            $results[] = $question + [
                'given' => $answer, 'seconds' => round(microtime(true) - $start, 1),
                'found' => $question['answerable'] ? collect($passages)->contains($holds) : null,
                // Right words, and a citation to a passage that really holds the evidence. A person should still read them.
                'correct' => $question['answerable']
                    ? ! $refused && collect($question['expected'])->every(fn ($words) => Str::contains($answer, (array) $words, true)) && collect($cited)->contains($holds)
                    : $refused && ! str_starts_with($answer, 'ERROR'),
            ];
        }

        $all = collect($results);
        $answerable = $all->where('answerable', true);
        $unsupported = $all->where('answerable', false);
        $summary = [
            'run_at' => now()->toIso8601String(), 'models' => [config('assistant.embedding_model'), config('assistant.answer_model')],
            'recall_at_5' => round($answerable->where('found', true)->count() / max(1, $answerable->count()) * 100, 1),
            'correct_and_supported' => round($answerable->where('correct', true)->count() / max(1, $answerable->count()) * 100, 1),
            'unsupported_refused' => round($unsupported->where('correct', true)->count() / max(1, $unsupported->count()) * 100, 1),
            'slowest_seconds' => $all->max('seconds'), 'average_seconds' => round($all->avg('seconds'), 1),
        ];
        File::ensureDirectoryExists(storage_path('app/private/assistant'));
        $path = storage_path('app/private/assistant/evaluation-'.now()->format('Y-m-d-His').'.json');
        File::put($path, json_encode(['summary' => $summary, 'results' => $results], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));

        $this->newLine(2);
        $this->table(['Measure', 'Result', 'Needed'], [
            ['Right passage in the first five', $summary['recall_at_5'].'%', '80%'],
            ['Correct and supported answers', $summary['correct_and_supported'].'%', '80%'],
            ['Unsupported questions refused', $summary['unsupported_refused'].'%', 'recorded'],
            ['Slowest answer', $summary['slowest_seconds'].' s', '30 s'],
        ]);
        $this->info('Every question and answer is in '.$path);

        return $summary['recall_at_5'] >= 80 && $summary['correct_and_supported'] >= 80 && $summary['slowest_seconds'] <= 30 ? self::SUCCESS : self::FAILURE;
    }
}
