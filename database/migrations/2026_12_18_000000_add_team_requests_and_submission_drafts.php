<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * What Student Dashboard, Milestones, Student Team, Professor Dashboard and Profile store beyond the shared
 * academic tables (2026_12_17_000000_add_academic_workflows): team requests, leave requests, independent-project
 * invitations and join requests, the leader's unsent submission draft, and the profile fields a user may edit.
 * Rosters, team members, submissions, reviews, grades and tasks live in the shared tables.
 */
return new class extends Migration
{
    public function up(): void
    {
        // The Admin tables add the student ID too, so it's only added here when they haven't run.
        if (! Schema::hasColumn('users', 'student_id')) {
            Schema::table('users', function (Blueprint $table) {
                $table->string('student_id', 30)->nullable()->unique()->after('email');
            });
        }

        Schema::table('users', function (Blueprint $table) {
            // FR-10: student ID is read-only on the profile; program and department are shown per role.
            $table->string('program', 120)->nullable()->after('student_id');
            $table->string('department', 120)->nullable()->after('program');
            // Display options and notification channels (FR-75, UR-13).
            $table->json('preferences')->nullable()->after('status');
        });

        Schema::table('projects', function (Blueprint $table) {
            // FR-46: independent projects can be joined with a shared code.
            $table->string('join_code', 12)->nullable()->unique()->after('submission_key');
        });

        Schema::table('teams', function (Blueprint $table) {
            // FR-39: who assigned the leader (professor or TA). Null for independent projects, where the creator leads.
            $table->foreignId('leader_assigned_by')->nullable()->index()->constrained('users')->nullOnDelete();
        });

        Schema::table('tasks', function (Blueprint $table) {
            // FR-52–53: shown next to each task on the dashboard.
            $table->text('description')->nullable();
            $table->string('priority', 10)->default('medium');
            $table->string('blocked_reason', 200)->nullable();
        });

        Schema::table('attachments', function (Blueprint $table) {
            // Which deliverable a submitted file answers, such as Document or Presentation.
            $table->string('label', 60)->nullable();
        });

        // FR-35–37: academic team requests between two students of the same project.
        Schema::create('team_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->index()->constrained()->cascadeOnDelete();
            $table->foreignId('sender_id')->index()->constrained('users')->cascadeOnDelete();
            $table->foreignId('recipient_id')->index()->constrained('users')->cascadeOnDelete();
            $table->enum('status', ['pending', 'accepted', 'declined', 'withdrawn', 'cancelled'])->default('pending')->index();
            $table->timestamp('responded_at')->nullable();
            $table->timestamps();
        });

        // FR-42: students ask the professor to leave; they stay on the team until it's decided.
        Schema::create('leave_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('team_id')->index()->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->index()->constrained()->cascadeOnDelete();
            $table->text('reason');
            $table->enum('status', ['pending', 'approved', 'rejected', 'withdrawn'])->default('pending')->index();
            $table->foreignId('decided_by')->nullable()->index()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->timestamps();
        });

        // FR-46–47: independent-project invitations by email or username, expiring after seven days.
        Schema::create('project_invitations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->index()->constrained()->cascadeOnDelete();
            $table->foreignId('invited_by')->nullable()->index()->constrained('users')->nullOnDelete();
            $table->foreignId('invitee_id')->nullable()->index()->constrained('users')->nullOnDelete();
            $table->string('identifier', 150);
            $table->enum('status', ['pending', 'accepted', 'declined', 'expired', 'cancelled'])->default('pending')->index();
            $table->dateTime('expires_at');
            $table->timestamp('responded_at')->nullable();
            $table->timestamps();
        });

        // FR-46: join requests made with a project's code, approved or rejected by the leader.
        Schema::create('join_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->index()->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->index()->constrained()->cascadeOnDelete();
            $table->text('message')->nullable();
            $table->enum('status', ['pending', 'approved', 'rejected'])->default('pending')->index();
            $table->timestamp('decided_at')->nullable();
            $table->timestamps();
        });

        // FR-60: what the leader uploaded but hasn't confirmed. Confirming turns it into a submission version, so
        // reviewers never see a draft.
        Schema::create('submission_drafts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('team_id')->constrained()->cascadeOnDelete();
            $table->foreignId('milestone_id')->index()->constrained()->cascadeOnDelete();
            $table->foreignId('submitter_id')->nullable()->index()->constrained('users')->nullOnDelete();
            $table->json('links')->nullable();
            $table->timestamps();
            $table->unique(['team_id', 'milestone_id']);
        });

        // FR-76: files live in protected binary storage in the database and are never executed.
        Schema::create('submission_draft_files', function (Blueprint $table) {
            $table->id();
            $table->foreignId('submission_draft_id')->index()->constrained()->cascadeOnDelete();
            $table->string('label', 60);
            $table->string('name');
            $table->string('mime', 150);
            $table->unsignedInteger('size');
            $table->string('sha256', 64);
            $table->binary('content');
            $table->timestamps();
        });
        if (in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            DB::statement('ALTER TABLE submission_draft_files MODIFY content LONGBLOB NOT NULL');
        }
    }

    public function down(): void
    {
        foreach (['submission_draft_files', 'submission_drafts', 'join_requests', 'project_invitations', 'leave_requests', 'team_requests'] as $table) {
            Schema::dropIfExists($table);
        }
        Schema::table('attachments', fn (Blueprint $table) => $table->dropColumn('label'));
        Schema::table('tasks', fn (Blueprint $table) => $table->dropColumn(['description', 'priority', 'blocked_reason']));
        Schema::table('teams', function (Blueprint $table) {
            $table->dropForeign(['leader_assigned_by']);
            $table->dropIndex(['leader_assigned_by']);
            $table->dropColumn('leader_assigned_by');
        });
        Schema::table('projects', function (Blueprint $table) {
            $table->dropUnique(['join_code']);
            $table->dropColumn('join_code');
        });
        // student_id stays: the Admin tables may have added it.
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn(['program', 'department', 'preferences']));
    }
};
