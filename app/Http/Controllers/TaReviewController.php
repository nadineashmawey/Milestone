<?php

namespace App\Http\Controllers;

use App\Models\Attachment;
use App\Models\Submission;
use App\Models\SubmissionReview;
use App\Models\SubmissionVersion;
use App\Models\User;
use App\Notifications\TaReviewPosted;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

class TaReviewController extends Controller
{
    public function index(Request $request): View
    {
        $ta = $request->user();
        $this->assertActive($ta);
        $allSubmissions = $this->visibleSubmissions($ta)
            ->with(['team', 'milestone'])
            ->get();

        $query = $this->visibleSubmissions($ta);
        $status = (string) $request->query('status', '');
        if (array_key_exists($status, Submission::STATUSES)) {
            $query->where('status', $status);
        }
        if ($request->integer('team_id') > 0) {
            $query->where('team_id', $request->integer('team_id'));
        }
        if ($request->integer('milestone_id') > 0) {
            $query->where('milestone_id', $request->integer('milestone_id'));
        }

        $submissions = $query->with([
            'team.project.course',
            'milestone',
            'versions.attachments' => fn (HasMany $attachments) => $attachments->select([
                'id', 'project_id', 'submission_version_id', 'uploader_id', 'name', 'mime_type', 'byte_size', 'sha256', 'created_at',
            ]),
            'versions.reviews.reviewer',
        ])->get()->sortBy(fn (Submission $submission) => $submission->milestone?->due_at?->timestamp ?? PHP_INT_MAX)->values();

        $selected = $submissions->firstWhere('id', $request->integer('submission')) ?? $submissions->first();
        $selectedVersion = $selected?->versions->firstWhere('id', $request->integer('version')) ?? $selected?->versions->first();
        $permission = $selected ? $this->permissionFor($selected, $ta) : null;
        $draft = $selectedVersion?->reviews->first(fn (SubmissionReview $review) => $review->reviewer_id === $ta->id && $review->action === 'draft');
        $statusCounts = $allSubmissions->countBy('status');

        return view('ta.reviews', [
            'submissions' => $submissions,
            'selected' => $selected,
            'selectedVersion' => $selectedVersion,
            'permission' => $permission,
            'draft' => $draft,
            'teams' => $allSubmissions->pluck('team')->filter()->unique('id')->values(),
            'milestones' => $allSubmissions->pluck('milestone')->filter()->unique('id')->values(),
            'statusCounts' => $statusCounts,
            'statusOptions' => Submission::STATUSES,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'submission_id' => ['required', 'integer', 'exists:submissions,id'],
            'version_id' => ['required', 'integer', 'exists:submission_versions,id'],
            'revision' => ['required', 'integer', 'min:1'],
            'action' => ['required', 'in:draft,send,request'],
            'feedback' => ['required', 'string', 'max:5000'],
            'grade' => ['prohibited'],
            'score' => ['prohibited'],
            'scores' => ['prohibited'],
        ]);
        $ta = $request->user();
        $this->assertActive($ta);

        [$submission, $review, $recipientIds] = DB::transaction(function () use ($data, $ta): array {
            $submission = Submission::query()
                ->with(['team.project'])
                ->whereKey($data['submission_id'])
                ->lockForUpdate()
                ->firstOrFail();

            $permission = $this->permissionFor($submission, $ta);
            abort_unless($permission, Response::HTTP_FORBIDDEN);
            abort_if(in_array($submission->status, ['approved', 'graded'], true), Response::HTTP_CONFLICT);
            abort_if($submission->revision !== (int) $data['revision'], Response::HTTP_CONFLICT, 'This submission changed. Reload it before reviewing.');

            $version = SubmissionVersion::query()
                ->where('submission_id', $submission->id)
                ->whereKey($data['version_id'])
                ->firstOrFail();
            abort_if($version->number !== (int) $submission->versions()->max('number'), Response::HTTP_CONFLICT, 'Only the latest version can receive a new review.');
            abort_if($data['action'] === 'request' && $permission !== 'review', Response::HTTP_FORBIDDEN);

            $action = match ($data['action']) {
                'draft' => 'draft',
                'request' => 'needs_resubmission',
                'send' => $permission === 'review' ? 'ta_reviewed' : 'comment',
            };

            $review = SubmissionReview::create([
                'submission_id' => $submission->id,
                'submission_version_id' => $version->id,
                'reviewer_id' => $ta->id,
                'action' => $action,
                'feedback' => $data['feedback'],
            ]);

            if ($action === 'ta_reviewed' || $action === 'needs_resubmission') {
                $submission->status = $action;
            }
            $submission->revision++;
            $submission->save();

            DB::table('audit_logs')->insert([
                'actor_id' => $ta->id,
                'action' => 'submission.review.'.$action,
                'subject_type' => Submission::class,
                'subject_id' => $submission->id,
                'details' => json_encode(['review_id' => $review->id, 'version_id' => $version->id], JSON_THROW_ON_ERROR),
                'created_at' => now(),
            ]);

            $recipientIds = $submission->team->members()->pluck('users.id')->all();
            if ($submission->team->project->professor_id) {
                $recipientIds[] = $submission->team->project->professor_id;
            }

            return [$submission, $review, array_values(array_unique($recipientIds))];
        });

        if ($review->action !== 'draft' && $recipientIds !== []) {
            Notification::send(User::query()->whereIn('id', $recipientIds)->get(), new TaReviewPosted($submission, $review));
        }

        $message = match ($review->action) {
            'draft' => 'Review draft saved.',
            'needs_resubmission' => 'Resubmission requested.',
            default => 'Review sent.',
        };

        return redirect()->route('ta.reviews', ['submission' => $submission->id])->with('status', $message);
    }

    public function download(Request $request, int $attachmentId): Response
    {
        $ta = $request->user();
        $this->assertActive($ta);
        $attachment = Attachment::query()
            ->select(['id', 'project_id', 'submission_version_id', 'name', 'mime_type', 'byte_size'])
            ->with('version.submission.team.project')
            ->findOrFail($attachmentId);
        $submission = $attachment->version?->submission;
        abort_unless(
            $submission
                && $attachment->project_id === $submission->team->project_id
                && $this->permissionFor($submission, $ta),
            Response::HTTP_FORBIDDEN,
        );

        $content = Attachment::query()->whereKey($attachment->id)->value('content');
        $filename = str_replace(["\r", "\n", '"', '\\'], '', basename($attachment->name));

        return response($content, Response::HTTP_OK, [
            'Content-Type' => $attachment->mime_type,
            'Content-Disposition' => 'attachment; filename="'.($filename ?: 'attachment').'"',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    /** @return Builder<Submission> */
    private function visibleSubmissions(User $ta): Builder
    {
        return Submission::query()
            ->whereHas('team.project.course.taAssignments', fn (Builder $query) => $query->where('users.id', $ta->id))
            ->whereHas('team.project.assignedTAs', fn (Builder $query) => $query->where('users.id', $ta->id));
    }

    private function permissionFor(Submission $submission, User $ta): ?string
    {
        $project = $submission->team?->project;
        if (!$project || !$project->course_id) {
            return null;
        }

        $courseAssigned = DB::table('course_user')
            ->where('course_id', $project->course_id)
            ->where('user_id', $ta->id)
            ->where('role', 'ta')
            ->exists();
        if (!$courseAssigned) {
            return null;
        }

        $permission = DB::table('project_user')
            ->where('project_id', $project->id)
            ->where('user_id', $ta->id)
            ->value('permission');

        return in_array($permission, ['comment', 'review'], true) ? $permission : null;
    }

    private function assertActive(User $ta): void
    {
        abort_unless($ta->status === 'active', Response::HTTP_FORBIDDEN);
    }
}