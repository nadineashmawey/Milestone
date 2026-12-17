<?php

namespace App\Services;

use App\Models\Attachment;
use App\Models\Milestone;
use App\Models\Project;
use App\Models\Submission;
use App\Models\SubmissionDraft;
use App\Models\SubmissionDraftFile;
use App\Models\SubmissionReview;
use App\Models\SubmissionVersion;
use App\Models\Team;
use App\Models\User;
use App\Support\Navigation;
use App\Support\ZinaDemoData;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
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

    public function __construct(private ZinaDemoData $demo, private StudentProjects $projects, private Activity $activity, private AcademicNotifications $notifications)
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

        $leader = $team->leader;
        if (! $leader || ! $leader->is($student)) {
            return $leader ? "Only your team leader, {$leader->name}, can submit." : 'Your team doesn’t have a leader yet, so nobody can submit.';
        }

        $active = $this->activeMilestone($project, $team);
        if (! $active || ! $active->is($milestone)) {
            return self::code($milestone).' isn’t open for submissions.';
        }

        // SUB-3: after the deadline a team that hasn't submitted can still hand in once, marked Late. Changing a version
        // after the deadline waits on DEC-02, so it stays closed.
        $due = $this->projects->due($milestone, $team);
        if ($due && $this->demo->now()->greaterThan($due) && Submission::lateSubmissionClosed($team->id, $milestone->id)) {
            return 'The deadline for '.self::code($milestone).' has passed, so your submitted version can’t be changed. Email '.($project->professor?->name ?? 'your professor').' if you need an extension.';
        }

        $status = $team->submissions()->where('milestone_id', $milestone->id)->value('status');
        if (in_array($status, ['Approved', 'Graded'], true)) {
            return self::code($milestone).' is already approved, so it can’t be resubmitted.';
        }

        return null;
    }

    /**
     * The first milestone without a released grade. Later ones stay locked until it's reviewed.
     */
    public function activeMilestone(Project $project, Team $team): ?Milestone
    {
        $graded = Submission::where('team_id', $team->id)->whereNotNull('finalized_at')->pluck('milestone_id');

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
        $leader = $team?->leader;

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

        $submissions = $team->submissions()->with([
            'versions' => fn ($versions) => $versions->latest('number')->with(['submitter', 'attachments' => fn ($files) => $files->select(['id', 'submission_version_id', 'label', 'name', 'size'])->orderBy('id')]),
            // A reviewer's unsent draft stays private.
            'reviews' => fn ($reviews) => $reviews->where('action', '!=', 'draft')->orderBy('id')->with('reviewer'),
        ])->get()->keyBy('milestone_id');
        $drafts = SubmissionDraft::where('team_id', $team->id)->with('files')->get()->keyBy('milestone_id');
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

            $milestones[] = $this->presentMilestone($project, $milestone, $submission, $drafts->get($milestone->id), $state, $previous, $student, $team);
            $previous = $milestone;
        }

        $refusal = $active ? $this->refusal($project, $team, $student, $active) : 'Every milestone is graded.';

        return [...$base, 'milestones' => $milestones, 'can_submit' => $refusal === null, 'submit_refusal' => $refusal];
    }

    /** The most points a milestone is worth: its share of the project's total grade (FR-67). */
    public static function maximum(Project $project, Milestone $milestone): float
    {
        return round((float) $project->total_grade * (float) $milestone->weight / 100, 1);
    }

    /** Points without a needless ".0". */
    public static function points(float $points): string
    {
        return (string) round($points, 1);
    }

    /**
     * @return array<string, mixed>
     */
    private function presentMilestone(Project $project, Milestone $milestone, ?Submission $submission, ?SubmissionDraft $draft, string $state, ?Milestone $previous, User $student, Team $team): array
    {
        $due = $this->projects->due($milestone, $team);
        $extended = $due && $milestone->due_at && ! $due->equalTo($milestone->due_at);
        $code = self::code($milestone);

        $item = [
            'id' => $milestone->id,
            'key' => strtolower($code),
            'code' => $code,
            'title' => $milestone->name,
            'description' => $milestone->description,
            'state' => $state,
            'status' => $submission?->status ?? 'Not started',
            'due' => $due,
            'due_label' => ($due?->display('D, M j · g:i A') ?? 'No deadline yet').($extended ? ' (extended from '.$milestone->due_at->display('M j').')' : ''),
            'versions' => $submission ? $this->presentVersions($submission, $milestone, $team, $due) : [],
            'feedback' => $submission ? $this->presentFeedback($submission->reviews) : [],
        ];

        if ($state === 'graded') {
            $final = $submission->reviews->where('action', 'finalize')->last();
            $scores = $final?->scores ?? [];
            $adjustment = ($final?->adjustments ?? [])[$student->id] ?? null;

            return [...$item,
                'status' => 'Graded',
                'grade' => [
                    'score' => self::points((float) $submission->grade),
                    'out_of' => self::points(self::maximum($project, $milestone)),
                    'released' => 'Released by '.($final?->reviewer?->name ?? $project->professor?->name ?? 'your professor').' on '.$submission->finalized_at->display('M j').' · locked',
                    // Only the student it belongs to sees an individual adjustment.
                    'adjusted' => $adjustment ? [
                        'score' => self::points((float) $submission->grade + (float) $adjustment['amount']),
                        'reason' => $adjustment['reason'],
                    ] : null,
                ],
                'rubric' => $project->criteria->filter(fn ($criterion) => isset($scores[$criterion->id]) && $criterion->max_points > 0)->map(fn ($criterion) => [
                    'criterion' => $criterion->name,
                    'score' => (float) $scores[$criterion->id],
                    'max' => $criterion->max_points,
                ])->values()->all(),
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
            'timeline' => $submission ? $this->presentHistory($submission) : [],
            'draft' => $draft ? $this->presentDraft($draft) : null,
        ];
    }

    /**
     * Who moved the submission to which status, and when (FR-62): each version, followed by its reviews.
     *
     * @return list<array<string, string>>
     */
    private function presentHistory(Submission $submission): array
    {
        return $submission->versions->sortBy('number')->flatMap(fn (SubmissionVersion $version) => [
            ['status' => 'Submitted', 'when' => $version->created_at->display('M j, g:i A'), 'by' => ($version->submitter?->name ?? 'A former member').' · version '.$version->number],
            ...$this->decisions($submission, $version)->map(fn (SubmissionReview $review) => [
                'status' => Submission::REVIEW_STATUSES[$review->action],
                'when' => $review->created_at->display('M j, g:i A'),
                'by' => $review->reviewer?->name ?? 'Reviewer',
            ])->all(),
        ])->values()->all();
    }

    /**
     * The reviews of a version that changed its status, oldest first.
     *
     * @return Collection<int, SubmissionReview>
     */
    private function decisions(Submission $submission, SubmissionVersion $version): Collection
    {
        return $submission->reviews->where('submission_version_id', $version->id)
            ->filter(fn (SubmissionReview $review) => isset(Submission::REVIEW_STATUSES[$review->action]))->values();
    }

    /**
     * Submitted versions, newest first. Each carries the status it ended with; the newest has the current one.
     *
     * @return list<array<string, mixed>>
     */
    private function presentVersions(Submission $submission, Milestone $milestone, Team $team, ?CarbonImmutable $due): array
    {
        return $submission->versions->values()->map(fn (SubmissionVersion $version, int $index) => [
            'number' => $version->number,
            'when' => $version->created_at->display('M j, g:i A'),
            'submitter' => $version->submitter?->name ?? 'A former member',
            'files' => $version->attachments->map(fn (Attachment $file) => [
                'name' => $file->name,
                'size' => $this->demo->fileSize((int) $file->size),
                'href' => route('student.milestones.file', [$team->project_id, strtolower(self::code($milestone)), $file->id]),
            ])->all(),
            'links' => $this->presentLinks($version->links ?? []),
            'status' => $index === 0 ? $submission->status
                : (Submission::REVIEW_STATUSES[$this->decisions($submission, $version)->last()?->action] ?? 'Submitted'),
            'late' => $due !== null && $version->created_at->greaterThan($due),
        ])->all();
    }

    /**
     * @return array<string, mixed>
     */
    private function presentDraft(SubmissionDraft $draft): array
    {
        return [
            'files' => $draft->files->map(fn (SubmissionDraftFile $file) => ['label' => $file->label, 'name' => $file->name, 'size' => $this->demo->fileSize((int) $file->size)])->all(),
            'links' => $this->presentLinks($draft->links ?? []),
        ];
    }

    /**
     * Links are stored as plain addresses; the label follows from where they point.
     *
     * @param  list<string>  $links
     * @return list<array{label: string, url: string}>
     */
    private function presentLinks(array $links): array
    {
        return array_map(fn (string $url) => [
            'label' => self::DELIVERABLES[parse_url($url, PHP_URL_HOST) === 'github.com' ? 'github' : 'link']['label'],
            'url' => $url,
        ], array_values($links));
    }

    /**
     * @param  Collection<int, SubmissionReview>  $reviews
     * @return list<array<string, string>>
     */
    private function presentFeedback(Collection $reviews): array
    {
        return $reviews->filter(fn (SubmissionReview $review) => filled($review->feedback))->map(fn (SubmissionReview $review) => [
            'author' => $review->reviewer?->name ?? 'Reviewer',
            'role' => match (Navigation::normalise((string) $review->reviewer?->role)) {
                'professor' => 'Professor',
                'ta' => 'Teaching assistant',
                default => 'Reviewer',
            },
            'when' => $review->created_at->display('M j'),
            'text' => $review->feedback,
        ])->values()->all();
    }

    /**
     * Step 1: store the validated deliverables as the team's draft, replacing any earlier draft.
     * The files are stored now, so the confirm step only has to check them and record the version.
     *
     * @param  array<string, UploadedFile>  $files  keyed by form field
     * @param  array<string, string>  $links  keyed by form field
     */
    public function saveDraft(Team $team, Milestone $milestone, User $leader, array $files, array $links): SubmissionDraft
    {
        $deliverables = $this->deliverables($milestone);

        return DB::transaction(function () use ($team, $milestone, $leader, $files, $links, $deliverables) {
            Team::whereKey($team->id)->lockForUpdate()->first();
            $this->discardDraft($team, $milestone);

            $draft = SubmissionDraft::create(['team_id' => $team->id, 'milestone_id' => $milestone->id, 'submitter_id' => $leader->id, 'links' => array_values($links)]);

            foreach ($files as $field => $file) {
                $content = (string) file_get_contents($file->getRealPath());
                SubmissionDraftFile::create([
                    'submission_draft_id' => $draft->id,
                    'label' => $deliverables[$field]['label'],
                    'name' => mb_substr($file->getClientOriginalName(), 0, 255),
                    'mime' => $file->getMimeType() ?? 'application/octet-stream',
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
        SubmissionDraft::where('team_id', $team->id)->where('milestone_id', $milestone->id)->delete();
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
        return DB::transaction(function () use ($project, $team, $milestone, $leader) {
            // Deadline changes, reviews and submissions of a team all take this lock, so the rules are checked again under it.
            $team = Team::whereKey($team->id)->lockForUpdate()->firstOrFail();
            $draft = SubmissionDraft::where('team_id', $team->id)->where('milestone_id', $milestone->id)->first();
            if (! $draft) {
                return null;
            }
            if ($refusal = $this->refusal($project, $team, $leader, $milestone)) {
                throw new AuthorizationException($refusal);
            }

            $now = $this->demo->now();
            $submission = Submission::firstOrCreate(['team_id' => $team->id, 'milestone_id' => $milestone->id]);
            $version = $submission->versions()->make(['number' => (int) $submission->versions()->max('number') + 1, 'submitter_id' => $leader->id, 'links' => $draft->links ?? []]);
            $version->forceFill(['created_at' => $now])->save();

            foreach (SubmissionDraftFile::where('submission_draft_id', $draft->id)->lazyById(1) as $file) {
                $content = (string) $file->content;
                if (strlen($content) !== (int) $file->size || hash('sha256', $content) !== $file->sha256) {
                    throw new RuntimeException('A stored file does not match its upload.');
                }
                $version->attachments()->create([
                    'project_id' => $project->id, 'uploader_id' => $leader->id, 'label' => $file->label,
                    'name' => $file->name, 'mime' => $file->mime, 'size' => $file->size, 'sha256' => $file->sha256, 'content' => $content,
                ]);
            }

            // The new revision makes a review that was opened before this version go stale instead of overwriting it.
            $submission->update(['status' => 'Submitted', 'revision' => $submission->revision + 1]);
            $draft->delete();

            $this->activity->record($leader, 'submission.submitted', $project, $submission, [
                'text' => 'submitted '.self::code($milestone).' '.$milestone->name.', version '.$version->number,
                'team' => $team->name,
            ]);
            // FR-63: the professor, the project's TAs and the team. Sent once this is committed.
            if ($project->course) {
                $this->notifications->team($team, $team->name.' submitted '.self::code($milestone).' '.$milestone->name.' (version '.$version->number.').');
            }

            return [
                'number' => $version->number,
                'submitter' => $leader->name,
                'when' => $now->display('M j, g:i A'),
                'late' => ($due = $this->projects->due($milestone, $team)) !== null && $now->greaterThan($due),
            ];
        });
    }

    /**
     * A submitted file, for a member of the team that submitted it.
     */
    public function file(Team $team, Milestone $milestone, int $fileId): ?Attachment
    {
        return Attachment::whereKey($fileId)
            ->whereHas('version.submission', fn ($submission) => $submission->where('team_id', $team->id)->where('milestone_id', $milestone->id))
            ->first();
    }
}
