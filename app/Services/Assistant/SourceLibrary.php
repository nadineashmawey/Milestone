<?php

namespace App\Services\Assistant;

use App\Jobs\IndexAssistantSource;
use App\Models\AssistantSource;
use App\Models\Attachment;
use App\Models\Project;

/**
 * Keeps the assistant's documents in step with the app (FR-105, FR-108). Only instructions and Help answers are built
 * here, from fields students already see. Grades, submissions, feedback, tasks and chat are never read.
 */
final class SourceLibrary
{
    /** Rebuilds what changed and queues anything that still needs reading. Safe to run at any time. */
    public function sync(): void
    {
        $this->keep(['kind' => 'faq', 'project_id' => null, 'file_name' => null], 'Milestone Help', $this->faq());

        $kept = [];
        Project::where('type', 'academic')->whereIn('status', ['active', 'completed'])->with(['course', 'milestones', 'criteria', 'professor:id,name'])
            ->chunkById(100, function ($projects) use (&$kept) {
                foreach ($projects as $project) {
                    $kept[] = $this->keep(['kind' => 'instructions', 'project_id' => $project->id, 'file_name' => null], $project->title.': instructions', $this->instructions($project), $project);
                    $brief = Attachment::where('project_id', $project->id)->whereNull('submission_version_id')->whereNull('task_id')->latest('id')->first();
                    if ($brief) {
                        $kept[] = $this->keep(['kind' => 'instructions', 'project_id' => $project->id, 'file_name' => 'brief.pdf'], $project->title.': brief', null, $project, $brief);
                    }
                }
            });
        // A project that was archived, returned to draft or deleted stops being a source.
        AssistantSource::where('kind', 'instructions')->whereNotIn('id', $kept)->pluck('id')->each($this->forget(...));

        AssistantSource::whereNotNull('approved_at')->where(fn ($query) => $query->where('state', 'pending')->orWhereColumn('indexed_revision', '!=', 'revision'))
            ->pluck('id')->each(fn (int $id) => IndexAssistantSource::dispatch($id));
    }

    /** Takes a document away at once for every student; the index is cleaned up in the background. */
    public function forget(int $id): void
    {
        AssistantSource::whereKey($id)->delete();
        IndexAssistantSource::dispatch($id);
    }

    private function keep(array $key, string $title, ?string $text, ?Project $project = null, ?Attachment $file = null): int
    {
        $source = AssistantSource::firstOrNew($key);
        $revision = $file ? $file->sha256 : hash('sha256', $title.$text);
        if ($source->revision !== $revision) {
            $source->fill([
                'title' => mb_substr($title, 0, 160), 'course_id' => $project?->course_id, 'text' => $text, 'content' => $file?->content,
                'mime' => $file?->mime, 'size' => $file?->size, 'revision' => $revision, 'state' => 'pending', 'failure' => null,
                // Publishing the project is the professor's approval; the Help answers are the app's own.
                'approved_by' => $project?->professor_id, 'approved_at' => $source->approved_at ?? now(),
            ])->save();
        }

        return $source->id;
    }

    private function instructions(Project $project): string
    {
        $lines = [
            $project->title.' is a project in '.($project->course?->label() ?? 'your course').', supervised by '.($project->professor?->name ?? 'your professor').'.',
            (string) $project->description,
            $project->goals ? 'Goals: '.(is_array($project->goals) ? implode('; ', $project->goals) : $project->goals) : '',
            'Team size: '.$project->team_min.' to '.$project->team_max.' students.'.($project->formation_deadline ? ' Choose your team by '.$project->formation_deadline->format('l, F j, Y').'.' : ''),
        ];
        foreach ($project->milestones as $milestone) {
            $lines[] = 'Milestone '.($milestone->position + 1).', '.$milestone->name.': due '.($milestone->due_at?->format('l, F j, Y \a\t g:i A') ?? 'date not set')
                .', worth '.$milestone->weight.'% of the project grade. Hand in: '.($milestone->deliverableLabels() ?: 'nothing listed').'. If your professor extended your team’s deadline, your Milestones page shows the new date.';
        }
        if ($project->criteria->isNotEmpty()) {
            $lines[] = 'The rubric has '.$project->criteria->sum('max_points').' points: '.$project->criteria->map(fn ($criterion) => $criterion->name.', '.$criterion->max_points.' points')->implode('; ').'.';
        }

        return implode("\n\n", array_filter($lines));
    }

    private function faq(): string
    {
        return collect(config('milestone_home.help_topics'))->map(fn (array $questions, string $topic) => $topic."\n\n"
            .collect($questions)->map(fn (array $pair) => $pair[0]."\n".$pair[1])->implode("\n\n"))->implode("\n\n");
    }
}
