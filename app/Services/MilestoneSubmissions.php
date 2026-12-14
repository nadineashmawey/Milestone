<?php

namespace App\Services;

use App\Models\Grade;
use App\Models\Milestone;
use App\Models\Project;
use App\Models\Submission;
use App\Models\SubmissionEvent;
use App\Models\SubmissionFeedback;
use App\Models\SubmissionFile;
use App\Models\SubmissionVersion;
use App\Models\Team;
use App\Models\User;
use App\Support\ZinaDemoData;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * The Milestones page: a team's milestone timeline, its submissions with every version, reviewer feedback and
 * released grades, and the leader's two-step submit (draft, then confirm). FR-59–67, FR-76.
 */
final class MilestoneSubmissions
{
    /** FR-76: allowed file types. Macro-enabled Office files and anything executable are not on the list. */
    public const ALLOWED_EXTENSIONS = ['pdf', 'docx', 'xlsx', 'pptx', 'txt', 'csv', 'png', 'jpg', 'jpeg', 'zip'];

    /** FR-76: 25 MB per file, in kilobytes for Laravel's max rule. */
    public const MAX_UPLOAD_KB = 25600;

    /**
     * What each deliverable type asks for. The key is also the form field name.
     *
     * @var array<string, array{field: string, label: string, kind: string, help: string, accept?: string}>
     */
    public const DELIVERABLES = [
        'file' => ['field' => 'document', 'label' => 'Document', 'kind' => 'file', 'help' => 'PDF, Word, Excel, text, CSV or ZIP, up to 25 MB.', 'accept' => '.pdf,.docx,.xlsx,.txt,.csv,.zip'],
        'slides' => ['field' => 'presentation', 'label' => 'Presentation', 'kind' => 'file', 'help' => 'PowerPoint or PDF, up to 25 MB.', 'accept' => '.pptx,.pdf'],
        'images' => ['field' => 'images', 'label' => 'Images', 'kind' => 'file', 'help' => 'PNG or JPG, or several images in one ZIP, up to 25 MB.', 'accept' => '.png,.jpg,.jpeg,.zip'],
        'link' => ['field' => 'link', 'label' => 'Link', 'kind' => 'link', 'help' => 'A full link that starts with https://'],
        'github' => ['field' => 'repository', 'label' => 'GitHub repository', 'kind' => 'link', 'help' => 'For example https://github.com/team-1/capstone'],
    ];

    public const CHECKLIST = [
        'final' => 'Every required deliverable is the final version.',
        'access' => 'Every link is accessible to reviewers.',
        'approved' => 'All team members approved this version.',
    ];

    public function __construct(private ZinaDemoData $demo, private StudentProjects $projects, private Activity $activity)
    {
    }

    /**
     * The milestone a route points at: "m2" (its place in the timeline) or its id.
     */
    public function milestone(Project $project, string $key): ?Milestone
    {
        $key = strtolower($key);
        if (preg_match('/^m(\d+)$/', $key, $match)) {
            return $project->milestones->firstWhere('position', (int) $match[1] - 1);
        }

        return ctype_digit($key) ? $project->milestones->firstWhere('id', (int) $key) : null;
    }

    public static function code(Milestone $milestone): string
    {
        return 'M'.($milestone->position + 1);
    }

    /**
     * Deliverables a milestone asks for, keyed by form field.
     *
     * @return array<string, array<string, string>>
     */
    public function deliverables(Milestone $milestone): array
    {
        $types = array_values(array_intersect(array_keys(self::DELIVERABLES), $milestone->deliverable_types ?: ['file']));

        return collect($types ?: ['file'])->mapWithKeys(fn (string $type) => [self::DELIVERABLES[$type]['field'] => [...self::DELIVERABLES[$type], 'type' => $type]])->all();
    }

    /**
     * Why the student can't submit this milestone right now, or null when they can (FR-59–61).
     */
    public function refusal(Project $project, ?Team $team, User $student, Milestone $milestone): ?string
    {
        if ($project->isIndependent()) {
            return 'Independent projects don’t have official milestone submissions.';
        }
        if (! $team) {
            return 'You’re not on a team for this project yet.';
        }

        $leader = $team->leader?->user;
        if (! $leader || ! $leader->is($student)) {
            return $leader ? "Only your team leader, {$leader->name}, can submit." : 'Your team doesn’t have a leader yet, so nobody can submit.';
        }

        $active = $this->activeMilestone($project, $team);
        if (! $active || ! $active->is($milestone)) {
            return self::code($milestone).' isn’t open for submissions.';
        }

        if ($milestone->due_at && $this->demo->now()->greaterThan($milestone->due_at)) {
            return 'The deadline for '.self::code($milestone).' has passed, so submissions are closed. Email '.($project->professor?->name ?? 'your professor').' if you need an extension.';
        }

        $status = $team->submissions()->where('milestone_id', $milestone->id)->value('status');
        if (in_array($status, ['approved', 'graded'], true)) {
            return self::code($milestone).' is already approved, so it can’t be resubmitted.';
        }

        return null;
    }

    /**
     * The first milestone without a released grade. Later ones stay locked until it's reviewed.
     */
    public function activeMilestone(Project $project, Team $team): ?Milestone
    {
        $graded = Submission::where('team_id', $team->id)->whereHas('grade', fn ($grade) => $grade->whereNotNull('released_at'))->pluck('milestone_id');

        return $project->milestones->first(fn (Milestone $milestone) => ! $graded->contains($milestone->id));
    }

    /**
     * Everything the Milestones page shows.
     *
     * @return array<string, mixed>
     */
    public function timeline(Project $project, User $student): array
    {
        $project->loadMissing(['milestones', 'criteria']);
        $team = $this->projects->teamOf($project, $student);
        $leader = $team?->leader?->user;

        $base = [
            'project' => $this->projects->summary($project, $team),
            'viewer' => $this->projects->person($student),
            'leader' => $leader ? $this->projects->person($leader) : null,
            'can_submit' => false,
            'milestones' => [],
        ];

        if ($project->isIndependent() || ! $team) {
            return $base;
        }

        $submissions = $team->submissions()->with(['versions.files', 'versions.submitter', 'draft.files', 'events.actor', 'feedback.author', 'grade.releasedBy'])->get()->keyBy('milestone_id');
        $active = $this->activeMilestone($project, $team);
        $previous = null;
        $milestones = [];

        foreach ($project->milestones as $milestone) {
            $submission = $submissions->get($milestone->id);
            // Everything before the active milestone has a released grade; everything after it waits.
            $state = match (true) {
                ! $active => 'graded',
                $active->is($milestone) => 'active',
                $milestone->position > $active->position => 'locked',
                default => 'graded',
            };

            $milestones[]= $this->presentMilestone($project, $milestone, $submission, $state, $previous, $student, $team);
            $previous = $milestone;
        }

        $refusal = $active ? $this->refusal($project, $team, $student, $active) : 'Every milestone is graded.';

        return [...$base, 'milestones' => $milestones, 'can_submit' => $refusal === null, 'submit_refusal' => $refusal];
    }

    /**
     * @return array<string, mixed>
     */
    private function presentMilestone(Project $project, Milestone $milestone, ?Submission $submission, string $state, ?Milestone $previous, User $student, Team $team): array
    {
        $due = $milestone->due_at?->toImmutable();
        $code = self::code($milestone);
        $versions = $submission ? $this->presentVersions($submission, $due) : [];
        $status = $submission?->statusLabel() ?? 'Not started';

        $item = [
            'id' => $milestone->id,
            'key' => strtolower($code),
            'code' => $code,
            'title' => $milestone->name,
            'description' => $milestone->description,
            'state' => $state,
            'status' => $status,
            'due' => $due,
            'due_label' => $due?->format('D, M j · g:i A') ?? 'No deadline yet',
            'versions' => $versions,
            'feedback' => $submission ? $this->presentFeedback($submission->feedback) : [],
        ];

        if ($state === 'graded') {
            /** @var Grade $grade */
            $grade = $submission->grade;
            $criteria = $project->criteria->keyBy('id');

            return [...$item,
                'status' => 'Graded',
                'grade' => [
                    'score' => rtrim(rtrim(number_format((float) $grade->score, 1), '0'), '.'),
                    'out_of' => $grade->out_of,
                    'released' => 'Released by '.($grade->releasedBy?->name ?? 'your professor').' on '.$grade->released_at->format('M j').($grade->finalized ? ' · locked' : ''),
                ],
                'rubric' => collect($grade->rubric ?? [])->map(fn (array $row) => [
                    'criterion' => $criteria->get($row['criterion_id'])?->name ?? ($row['criterion'] ?? 'Criterion'),
                    'score' => $row['score'],
                    'max' => $criteria->get($row['criterion_id'])?->max_points ?? ($row['max'] ?? $row['score']),
                ])->filter(fn (array $row) => $row['max'] > 0)->values()->all(),
            ];
        }

        $deliverables = $this->deliverables($milestone);

        if ($state === 'locked') {
            return [...$item,
                'lock_reason' => $previous ? 'Opens after '.($project->professor?->name ?? 'your professor').' grades '.self::code($previous).'.' : 'Not open yet.',
                'requirements' => array_values(array_map(fn (array $deliverable) => $deliverable['label'], $deliverables)),
            ];
        }

        return [...$item,
            'countdown' => $due ? $this->demo->countdown($due) : ['label' => 'No deadline yet', 'tone' => 'neutral', 'overdue' => false, 'days' => 0],
            'deliverables' => $deliverables,
            'checklist' => self::CHECKLIST,
            'timeline' => $submission ? $submission->events->map(fn (SubmissionEvent $event) => [
                'status' => Submission::STATUSES[$event->status] ?? $event->status,
                'when' => $event->created_at->format('M j, g:i A'),
                'by' => trim(($event->actor?->name ?? 'Milestone').($event->note ? ' · '.$event->note : '')),
            ])->all() : [],
            'draft' => $submission?->draft ? $this->presentDraft($submission->draft) : null,
        ];
    }

    /**
     * Submitted versions, newest first. Each carries the status it ended with; the newest has the current one.
     *
     * @return list<array<string, mixed>>
     */
    private function presentVersions(Submission $submission, ?CarbonImmutable $due): array
    {
        $versions = $submission->versions->values();

        return $versions->map(function (SubmissionVersion $version, int $index) use ($versions, $submission, $due) {
            $newer = $versions->get($index - 1);
            $status = $index === 0 ? $submission->statusLabel() : (Submission::STATUSES[$submission->events
                ->filter(fn (SubmissionEvent $event) => $event->created_at->greaterThanOrEqualTo($version->submitted_at) && $event->created_at->lessThan($newer->submitted_at))
                ->last()?->status ?? 'submitted'] ?? 'Submitted');

            return [
                'number' => $version->number,
                'submitted_at' => $version->submitted_at->toImmutable(),
                'when' => $version->submitted_at->format('M j, g:i A'),
                'submitter' => $version->submitter?->name ?? 'A former member',
                'files' => $version->files->map(fn (SubmissionFile $file) => $this->presentFile($submission, $file))->all(),
                'links' => $this->presentLinks($version),
                'link' => $this->presentLinks($version)[0]['url'] ?? null,
                'status' => $status,
                'late' => $version->is_late || ($due && $version->submitted_at->greaterThan($due)),
            ];
        })->all();
    }

    /**
     * @return array<string, mixed>
     */
    private function presentDraft(SubmissionVersion $draft): array
    {
        return [
            'files' => $draft->files->map(fn (SubmissionFile $file) => ['label' => $file->label, 'name' => $file->original_name, 'size' => $this->demo->fileSize((int) $file->size)])->all(),
            'links' => $this->presentLinks($draft),
            'link' => $this->presentLinks($draft)[0]['url'] ?? null,
        ];
    }

    /**
     * @return list<array{label: string, url: string}>
     */
    private function presentLinks(SubmissionVersion $version): array
    {
        return collect($version->links ?? [])->map(fn (array $link) => ['label' => $link['label'], 'url' => $link['url']])->values()->all();
    }

    /**
     * @return array<string, mixed>
     */
    private function presentFile(Submission $submission, SubmissionFile $file): array
    {
        $team = $submission->team;

        return [
            'id' => $file->id,
            'label' => $file->label,
            'name' => $file->original_name,
            'size' => $this->demo->fileSize((int) $file->size),
            'href' => route('student.milestones.file', [$team->project_id, 'm'.($submission->milestone->position + 1), $file->id]),
        ];
    }

    /**
     * @param  Collection<int, SubmissionFeedback>  $feedback
     * @return list<array<string, string>>
     */
    private function presentFeedback(Collection $feedback): array
    {
        return $feedback->map(fn (SubmissionFeedback $entry) => [
            'author' => $entry->author?->name ?? 'Reviewer',
            'role' => match (\App\Support\Navigation::normalise((string) $entry->author?->role)) {
                'professor' => 'Professor',
                'ta' => 'Teaching assistant',
                default => 'Reviewer',
            },
            'when' => $entry->created_at->format('M j'),
            'text' => $entry->body,
        ])->values()->all();
    }

    /**
     * Step 1: store the validated deliverables as the team's draft, replacing any earlier draft.
     * The files are stored now, so the confirm step only has to mark the version as submitted.
     *
     * @param  array<string, UploadedFile>  $files  keyed by form field
     * @param  array<string, string>  $links  keyed by form field
     */
    public function saveDraft(Team $team, Milestone $milestone, User $leader, array $files, array $links): SubmissionVersion
    {
        $deliverables = $this->deliverables($milestone);

        return DB::transaction(function () use ($team, $milestone, $leader, $files, $links, $deliverables) {
            $submission = Submission::firstOrCreate(['team_id' => $team->id, 'milestone_id' => $milestone->id]);
            $submission->draft()->get()->each->delete();

            $draft = $submission->draft()->create([
                'submitter_id' => $leader->id,
                'links' => collect($links)->map(fn (string $url, string $field) => ['field' => $field, 'label' => $deliverables[$field]['label'], 'url' => $url])->values()->all(),
            ]);

            foreach ($files as $field => $file) {
                $content = (string) file_get_contents($file->getRealPath());
                SubmissionFile::create([
                    'submission_version_id' => $draft->id,
                    'deliverable' => $field,
                    'label' => $deliverables[$field]['label'],
                    'original_name' => mb_substr($file->getClientOriginalName(), 0, 255),
                    'mime_type' => $file->getClientMimeType(),
                    'size' => strlen($content),
                    'sha256' => hash('sha256', $content),
                    'content' => $content,
                ]);
            }

            return $draft;
        });
    }

    public function discardDraft(Team $team, Milestone $milestone): void
    {
        Submission::where('team_id', $team->id)->where('milestone_id', $milestone->id)->first()?->draft()->get()->each->delete();
    }

    /**
     * Step 2: turn the draft into the next version. Success is only reported once every stored file is checked
     * (FR-60, NFR-05). Returns the version as the receipt shows it, or null when there was no draft.
     *
     * @return array<string, mixed>|null
     *
     * @throws RuntimeException when a stored file doesn't match what was uploaded; nothing is submitted then.
     */
    public function submit(Project $project, Team $team, Milestone $milestone, User $leader): ?array
    {
        $result = DB::transaction(function () use ($team, $milestone, $leader) {
            $submission = Submission::where('team_id', $team->id)->where('milestone_id', $milestone->id)->lockForUpdate()->first();
            $draft = $submission?->draft()->first();
            if (! $draft) {
                return null;
            }

            foreach (SubmissionFile::where('submission_version_id', $draft->id)->get() as $file) {
                if (strlen((string) $file->content) !== (int) $file->size || hash('sha256', (string) $file->content) !== $file->sha256) {
                    throw new RuntimeException('A stored file does not match its upload.');
                }
            }

            $now = $this->demo->now();
            $draft->forceFill([
                'number' => (int) $submission->versions()->max('number') + 1,
                'submitter_id' => $leader->id,
                'submitted_at' => $now,
                'is_late' => $milestone->due_at !== null && $now->greaterThan($milestone->due_at),
            ])->save();

            $submission->forceFill(['status' => 'submitted'])->save();
            $submission->events()->create(['actor_id' => $leader->id, 'status' => 'submitted', 'note' => 'version '.$draft->number, 'created_at' => $now]);

            return [$submission, $draft];
        });

        if ($result === null) {
            return null;
        }

        [$submission, $version] = $result;
        $this->activity->record($leader, 'submission.submitted', $project, $submission, [
            'text' => 'submitted '.self::code($milestone).' '.$milestone->name.', version '.$version->number,
            'team' => $team->name,
        ]);

        return [
            'number' => $version->number,
            'submitter' => $leader->name,
            'when' => $version->submitted_at->format('M j, g:i A'),
            'late' => $version->is_late,
        ];
    }

    /**
     * A stored file, for a member of the team that submitted it.
     */
    public function file(Team $team, Milestone $milestone, int $fileId): ?SubmissionFile
    {
        return SubmissionFile::whereKey($fileId)
            ->whereHas('version', fn ($version) => $version->whereNotNull('submitted_at')
                ->whereHas('submission', fn ($submission) => $submission->where('team_id', $team->id)->where('milestone_id', $milestone->id)))
            ->first();
    }
}
