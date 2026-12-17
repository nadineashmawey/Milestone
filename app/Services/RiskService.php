<?php

namespace App\Services;

use App\Models\Milestone;
use App\Models\RiskEstimate;
use App\Models\Team;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class RiskService
{
    public function next(Team $team): ?Milestone
    {
        $deadlines = app(DeadlineService::class);

        return $team->project->milestones->filter(fn ($milestone) => $deadlines->effective($team, $milestone)->isFuture())
            ->sortBy(fn ($milestone) => $deadlines->effective($team, $milestone)->timestamp)->first();
    }

    public function estimate(Team $team, Milestone $milestone): RiskEstimate
    {
        $tasks = $team->tasks()->get();
        $due = app(DeadlineService::class)->effective($team, $milestone);
        $signals = $tasks->isEmpty() ? [] : [
            'overdue_tasks' => $tasks->where('status', '!=', 'done')->filter(fn ($t) => $t->due_at->isPast())->count(),
            'remaining_days' => round(now()->diffInSeconds($due, false) / 86400, 2),
            'unresolved_blockers' => $tasks->where('blocked', true)->where('status', '!=', 'done')->count(),
            'progress' => $tasks->where('status', 'done')->count() / $tasks->count(),
            'recent_activity' => $tasks->filter(fn ($t) => $t->updated_at->greaterThan(now()->subDays(7)))->count(),
        ];
        $result = ['state' => 'insufficient_data', 'level' => null, 'probability' => null, 'factors' => [], 'model_version' => null];
        if ($signals) {
            try {
                $response = Http::connectTimeout(1)->timeout(4)->withToken(config('risk.token'))
                    ->post(config('risk.url').'/predict', $signals)->throw()->json();
                $probability = $response['probability'] ?? null;
                if (($response['state'] ?? '') === 'available' && is_numeric($probability) && $probability >= 0 && $probability <= 1
                    && is_array($response['factors'] ?? null) && is_string($response['model_version'] ?? null)) {
                    $result = ['state' => 'available', 'probability' => (float) $probability,
                        'level' => $probability < .3 ? 'low' : ($probability < .6 ? 'medium' : 'high'),
                        'factors' => $response['factors'], 'model_version' => $response['model_version']];
                } else {
                    $result['state'] = ($response['state'] ?? '') === 'insufficient_data' ? 'insufficient_data' : 'unavailable';
                }
            } catch (\Throwable $error) {
                $result['state'] = 'unavailable';
                Log::warning('Risk service unavailable.', ['team_id' => $team->id, 'error' => $error::class]);
            }
        }
        $previous = RiskEstimate::where('team_id', $team->id)->where('milestone_id', $milestone->id)->first();
        $estimate = RiskEstimate::updateOrCreate(['team_id' => $team->id, 'milestone_id' => $milestone->id], [...$result, 'signals' => $signals]);
        if ($result['state'] === 'available' && $result['level'] === 'high' && $previous?->level !== 'high') {
            app(AcademicNotifications::class)->team($team, 'High risk of missing '.$milestone->name.'. Review the recorded factors with your team.');
        }

        return $estimate;
    }
}
