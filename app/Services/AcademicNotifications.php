<?php

namespace App\Services;

use App\Models\Project;
use App\Models\Team;
use App\Models\User;
use App\Notifications\AcademicUpdate;
use Illuminate\Support\Facades\Notification;

class AcademicNotifications
{
    public function team(Team $team, string $message, ?string $category = null): void
    {
        $project = $team->project;
        $tas = $project->participants()->whereIn('project_user.permission', ['comment', 'review'])
            ->whereIn('users.id', $project->course->members()->where('course_user.role', 'ta')->select('users.id'))->get();
        $recipients = $team->members->merge($tas)->push($project->professor)->filter()->unique('id');
        Notification::send($recipients, new AcademicUpdate($message, url('/academic-updates'), $category));
    }

    public function published(Project $project): void
    {
        $ids = $project->participants()->pluck('users.id')
            ->merge($project->course->members()->where('course_user.role', 'student')->pluck('users.id'));
        Notification::send(User::whereIn('id', $ids)->get(), new AcademicUpdate(
            'Project published: '.$project->title, url('/academic-updates')));
    }
}
