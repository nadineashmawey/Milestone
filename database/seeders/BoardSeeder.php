<?php

namespace Database\Seeders;

use App\Models\Blocker;
use App\Models\Project;
use App\Models\ProjectMessage;
use App\Models\Task;
use App\Models\TaskStatusChange;
use App\Models\User;
use Illuminate\Database\Seeder;

/**
 * Status history, a sub-task, comments, blockers and chat for the demo boards (SRS 6.5, FR-74). Runs after
 * TeamWorkSeeder, which creates the tasks.
 */
class BoardSeeder extends Seeder
{
    public function run(): void
    {
        $capstone = Project::where('title', 'Software Engineering Capstone')->first();
        $team = $capstone?->teams()->where('name', 'Team 1')->first();
        if (! $team) {
            return;
        }
        $people = User::whereIn('email', ['student@demo.milestone.test', 'ta@demo.milestone.test', 'professor@demo.milestone.test'])->get()->keyBy('email');
        [$aya, $sara, $lee] = [$people['student@demo.milestone.test'] ?? null, $people['ta@demo.milestone.test'] ?? null, $people['professor@demo.milestone.test'] ?? null];
        if (! $aya || ! $lee) {
            return;
        }

        // Every task gets a "created" entry, and the ones past To do get the moves that took them there.
        foreach (Task::all() as $task) {
            $created = $task->due_at?->copy()->subDays(10) ?? now();
            TaskStatusChange::create(['task_id' => $task->id, 'user_id' => $task->created_by, 'from' => null, 'to' => 'to_do', 'note' => 'Created', 'created_at' => $created]);
            $path = ['in_progress' => ['to_do'], 'in_review' => ['to_do', 'in_progress'], 'done' => ['to_do', 'in_progress', 'in_review']][$task->status] ?? [];
            foreach ($path as $i => $from) {
                $to = $path[$i + 1] ?? $task->status;
                $by = $to === 'done' && $task->official ? $sara?->id ?? $lee->id : $task->assignee_id;
                TaskStatusChange::create(['task_id' => $task->id, 'user_id' => $by, 'from' => $from, 'to' => $to, 'created_at' => $created->copy()->addDays(2 * ($i + 1))]);
            }
        }

        $erd = $team->tasks()->where('title', 'ERD cardinality labels')->first();
        $design = $team->tasks()->where('title', 'Upload design document')->first();
        if ($design) {
            $sub = Task::create(['team_id' => $team->id, 'parent_id' => $design->id, 'assignee_id' => $team->members()->where('users.id', '!=', $aya->id)->value('users.id') ?? $aya->id,
                'created_by' => $aya->id, 'title' => 'Proofread the design document', 'due_at' => '2026-10-17 12:00', 'priority' => 'low', 'status' => 'to_do']);
            TaskStatusChange::create(['task_id' => $sub->id, 'user_id' => $aya->id, 'to' => 'to_do', 'note' => 'Created', 'created_at' => '2026-10-12 09:00']);
            $design->comments()->create(['user_id' => $lee->id, 'body' => 'Include the revised ERD from Nour before you upload.', 'created_at' => '2026-10-12 10:15', 'updated_at' => '2026-10-12 10:15']);
        }
        if ($erd) {
            $erd->comments()->create(['user_id' => $aya->id, 'body' => '@Sara is crow’s foot notation fine, or should we use UML multiplicities?', 'created_at' => '2026-10-12 11:00', 'updated_at' => '2026-10-12 11:00']);
            if ($sara) {
                $erd->comments()->create(['user_id' => $sara->id, 'body' => 'Either works. Pick one and use it on every relationship.', 'created_at' => '2026-10-12 13:20', 'updated_at' => '2026-10-12 13:20']);
            }
            $blocker = Blocker::create(['team_id' => $team->id, 'task_id' => $erd->id, 'reported_by' => $erd->assignee_id ?? $aya->id, 'category' => 'technical',
                'description' => 'The diagram tool we picked can’t export the ERD at a readable size for the PDF.', 'status' => 'acknowledged',
                'response' => 'Export it as SVG and place it on its own landscape page. I can check it tomorrow.', 'responded_by' => $sara?->id ?? $lee->id, 'responded_at' => '2026-10-12 15:00']);
            $blocker->forceFill(['created_at' => '2026-10-12 12:30'])->save();
            $erd->forceFill(['blocked' => true, 'blocked_reason' => 'Diagram export size'])->save();
        }

        foreach ([
            [$aya->id, 'I uploaded the first draft of the design document to the M2 page.', '2026-10-09 15:45', false, $team->id],
            [$sara?->id, 'Thanks. Feedback is on the review page; the ERD needs cardinality labels.', '2026-10-10 11:10', false, $team->id],
            [$lee->id, 'Reminder for every team: M2 resubmissions close on October 18 at 5 PM. Extension requests go to me by email with a reason.', '2026-10-11 09:00', true, null],
        ] as [$who, $body, $at, $broadcast, $teamId]) {
            if (! $who) {
                continue;
            }
            $message = ProjectMessage::create(['project_id' => $capstone->id, 'team_id' => $teamId, 'user_id' => $who, 'body' => $body, 'broadcast' => $broadcast]);
            $message->forceFill(['created_at' => $at, 'updated_at' => $at])->save();
        }
    }
}
