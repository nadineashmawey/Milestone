<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // The Admin tables add project_allowance too, so it's only added here when they haven't run.
        if (! Schema::hasColumn('courses', 'project_allowance')) {
            Schema::table('courses', function (Blueprint $table) {
                $table->unsignedTinyInteger('project_allowance')->default(3);
            });
        }
        Schema::table('teams', function (Blueprint $table) {
            $table->foreignId('leader_id')->nullable()->constrained('users')->restrictOnDelete();
        });
        Schema::create('course_user', function (Blueprint $table) {
            $table->id();
            $table->foreignId('course_id')->constrained()->restrictOnDelete();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->string('role', 20);
            $table->unique(['course_id', 'user_id']);
        });
        DB::table('courses')->whereNotNull('professor_id')->orderBy('id')->each(function ($course) {
            DB::table('course_user')->insert(['course_id' => $course->id, 'user_id' => $course->professor_id, 'role' => 'professor']);
        });
        Schema::create('project_user', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->restrictOnDelete();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->string('permission', 20)->default('student');
            $table->unique(['project_id', 'user_id']);
        });
        Schema::create('team_user', function (Blueprint $table) {
            $table->id();
            $table->foreignId('team_id')->constrained()->restrictOnDelete();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->timestamps();
            $table->unique(['team_id', 'user_id']);
        });
        Schema::create('tasks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('team_id')->constrained()->restrictOnDelete();
            $table->foreignId('assignee_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->string('title', 150);
            $table->string('status', 20)->default('to_do');
            $table->dateTime('due_at');
            $table->boolean('blocked')->default(false);
            $table->timestamps();
            $table->index(['team_id', 'status']);
        });
        Schema::create('task_comments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('task_id')->constrained()->restrictOnDelete();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->text('body');
            $table->timestamps();
        });
        Schema::create('team_deadlines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('team_id')->constrained()->restrictOnDelete();
            $table->foreignId('milestone_id')->constrained()->restrictOnDelete();
            $table->dateTime('due_at');
            $table->timestamps();
            $table->unique(['team_id', 'milestone_id']);
        });
        Schema::create('deadline_changes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('team_deadline_id')->constrained()->restrictOnDelete();
            $table->foreignId('actor_id')->constrained('users')->restrictOnDelete();
            $table->dateTime('original_due_at');
            $table->dateTime('previous_due_at');
            $table->dateTime('new_due_at');
            $table->text('reason');
            $table->string('email_reference', 255);
            $table->timestamp('created_at')->useCurrent();
        });
        Schema::create('submissions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('team_id')->constrained()->restrictOnDelete();
            $table->foreignId('milestone_id')->constrained()->restrictOnDelete();
            $table->string('status', 30)->default('Submitted');
            $table->unsignedInteger('revision')->default(0);
            $table->decimal('grade', 7, 1)->nullable();
            $table->timestamp('finalized_at')->nullable();
            $table->timestamps();
            $table->unique(['team_id', 'milestone_id']);
        });
        Schema::create('submission_versions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('submission_id')->constrained()->restrictOnDelete();
            $table->foreignId('submitter_id')->constrained('users')->restrictOnDelete();
            $table->unsignedInteger('number');
            $table->text('note')->nullable();
            $table->json('links')->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->unique(['submission_id', 'number']);
        });
        Schema::create('attachments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('submission_version_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('project_id')->constrained()->restrictOnDelete();
            $table->foreignId('uploader_id')->constrained('users')->restrictOnDelete();
            $table->string('name');
            $table->string('mime', 150);
            $table->unsignedInteger('size');
            $table->string('sha256', 64);
            $table->binary('content');
            $table->timestamp('created_at')->useCurrent();
        });
        if (in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            DB::statement('ALTER TABLE attachments MODIFY content LONGBLOB NOT NULL');
        }
        Schema::create('submission_reviews', function (Blueprint $table) {
            $table->id();
            $table->foreignId('submission_id')->constrained()->restrictOnDelete();
            $table->foreignId('submission_version_id')->constrained()->restrictOnDelete();
            $table->foreignId('reviewer_id')->constrained('users')->restrictOnDelete();
            $table->string('action', 30);
            $table->text('feedback')->nullable();
            $table->json('scores')->nullable();
            $table->json('adjustments')->nullable();
            $table->decimal('grade', 7, 1)->nullable();
            $table->timestamp('created_at')->useCurrent();
        });
        Schema::create('notifications', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('type');
            $table->morphs('notifiable');
            $table->text('data');
            $table->timestamp('read_at')->nullable();
            $table->timestamps();
        });
        Schema::create('risk_estimates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('team_id')->constrained()->restrictOnDelete();
            $table->foreignId('milestone_id')->constrained()->restrictOnDelete();
            $table->string('state', 30);
            $table->string('level', 20)->nullable();
            $table->decimal('probability', 6, 5)->nullable();
            $table->json('signals');
            $table->json('factors');
            $table->string('model_version')->nullable();
            $table->timestamps();
            $table->unique(['team_id', 'milestone_id']);
        });
        Schema::create('deadline_reminders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('team_id')->constrained()->restrictOnDelete();
            $table->foreignId('milestone_id')->constrained()->restrictOnDelete();
            $table->dateTime('due_at');
            $table->unsignedTinyInteger('days');
            $table->timestamps();
            $table->unique(['team_id', 'milestone_id', 'due_at', 'days'], 'deadline_reminder_unique');
        });
    }

    public function down(): void
    {
        foreach (['deadline_reminders', 'risk_estimates', 'notifications', 'submission_reviews', 'attachments', 'submission_versions', 'submissions', 'deadline_changes', 'team_deadlines', 'task_comments', 'tasks', 'team_user', 'project_user', 'course_user'] as $table) {
            Schema::dropIfExists($table);
        }
        Schema::table('teams', fn (Blueprint $table) => $table->dropConstrainedForeignId('leader_id'));
        // project_allowance stays: the Admin tables' rollback drops it.
    }
};
