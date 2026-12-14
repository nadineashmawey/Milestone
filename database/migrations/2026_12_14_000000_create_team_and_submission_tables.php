<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Storage for Student Dashboard, Milestones, Student Team, Professor Dashboard and Profile (SRS §8.1):
 * course rosters, team members, team requests, leave requests, independent-project invitations and join
 * requests, milestone submissions with every version and its files, reviews and grades, tasks, and the
 * profile fields a user may edit. Every foreign key is indexed (NFR-18).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            // FR-10: student ID is read-only on the profile; program and department are shown per role.
            $table->string('student_id', 20)->nullable()->unique()->after('email');
            $table->string('program', 120)->nullable()->after('student_id');
            $table->string('department', 120)->nullable()->after('program');
            // Display options and notification channels (FR-75, UR-13).
            $table->json('preferences')->nullable()->after('status');
        });

        Schema::table('projects', function (Blueprint $table) {
            // FR-46: independent projects can be joined with a shared code.
            $table->string('join_code', 12)->nullable()->unique()->after('submission_key');
        });

        // FR-28: the students on a course roster. Only Admin imports fill it.
        Schema::create('course_enrollments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('course_id')->index()->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->index()->constrained()->cascadeOnDelete();
            $table->timestamps();
            $table->unique(['course_id', 'user_id']);
        });

        Schema::table('teams', function (Blueprint $table) {
            // FR-39: who assigned the leader (professor or TA). Null for independent projects, where the creator leads.
            $table->foreignId('leader_assigned_by')->nullable()->index()->after('name')->constrained('users')->nullOnDelete();
        });

        // Team and member: team, student, role, status, joined, left.
        Schema::create('team_members', function (Blueprint $table) {
            $table->id();
            $table->foreignId('team_id')->index()->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->index()->constrained()->cascadeOnDelete();
            $table->boolean('is_leader')->default(false);
            $table->enum('status', ['active', 'left', 'removed'])->default('active')->index();
            $table->timestamp('joined_at')->nullable();
            $table->timestamp('left_at')->nullable();
            $table->timestamps();
            $table->unique(['team_id', 'user_id']);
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
            $table->timestamp('expires_at');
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

        // Submission and version: team, milestone, files, version, status, submitter, time (FR-59–62).
        Schema::create('submissions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('team_id')->index()->constrained()->cascadeOnDelete();
            $table->foreignId('milestone_id')->index()->constrained()->cascadeOnDelete();
            $table->enum('status', ['not_started', 'submitted', 'ta_reviewed', 'needs_resubmission', 'approved', 'graded'])->default('not_started')->index();
            $table->timestamps();
            $table->unique(['team_id', 'milestone_id']);
        });

        // A version with submitted_at = null is the leader's unsent draft; there is at most one per submission.
        Schema::create('submission_versions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('submission_id')->index()->constrained()->cascadeOnDelete();
            $table->unsignedInteger('number')->nullable();
            $table->foreignId('submitter_id')->nullable()->index()->constrained('users')->nullOnDelete();
            $table->json('links')->nullable();
            $table->timestamp('submitted_at')->nullable()->index();
            $table->boolean('is_late')->default(false);
            $table->timestamps();
            $table->unique(['submission_id', 'number']);
        });

        // FR-76: files live in protected binary storage in the database and are never executed.
        Schema::create('submission_files', function (Blueprint $table) {
            $table->id();
            $table->foreignId('submission_version_id')->index()->constrained()->cascadeOnDelete();
            $table->string('deliverable', 30);
            $table->string('label', 60);
            $table->string('original_name', 255);
            $table->string('mime_type', 120)->nullable();
            $table->unsignedBigInteger('size');
            $table->string('sha256', 64);
            $table->binary('content');
            $table->timestamps();
        });

        // FR-55, FR-62: who moved a submission to which status, and when.
        Schema::create('submission_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('submission_id')->index()->constrained()->cascadeOnDelete();
            $table->foreignId('actor_id')->nullable()->index()->constrained('users')->nullOnDelete();
            $table->string('status', 30);
            $table->string('note', 200)->nullable();
            $table->timestamp('created_at');
        });

        // Review: submission, reviewer, feedback (FR-64–66). Students may read it.
        Schema::create('submission_feedback', function (Blueprint $table) {
            $table->id();
            $table->foreignId('submission_id')->index()->constrained()->cascadeOnDelete();
            $table->foreignId('author_id')->nullable()->index()->constrained('users')->nullOnDelete();
            $table->text('body');
            $table->timestamp('created_at');
        });

        // FR-67: team grade with rubric scores, to one decimal place. Only released grades are shown to students.
        Schema::create('grades', function (Blueprint $table) {
            $table->id();
            $table->foreignId('submission_id')->unique()->constrained()->cascadeOnDelete();
            $table->decimal('score', 6, 1);
            $table->unsignedSmallInteger('out_of');
            $table->json('rubric')->nullable();
            $table->foreignId('released_by')->nullable()->index()->constrained('users')->nullOnDelete();
            $table->timestamp('released_at')->nullable();
            $table->boolean('finalized')->default(false);
            $table->timestamps();
        });

        // Task: project, title, assignee, due date, priority, status, flags (FR-52–53). Used by the dashboards.
        Schema::create('tasks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->index()->constrained()->cascadeOnDelete();
            $table->foreignId('team_id')->nullable()->index()->constrained()->nullOnDelete();
            $table->foreignId('assignee_id')->nullable()->index()->constrained('users')->nullOnDelete();
            $table->string('title', 150);
            $table->text('description')->nullable();
            $table->dateTime('due_at')->nullable()->index();
            $table->enum('priority', ['low', 'medium', 'high'])->default('medium');
            $table->enum('status', ['todo', 'in_progress', 'in_review', 'done'])->default('todo')->index();
            $table->string('blocked_reason', 200)->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tasks');
        Schema::dropIfExists('grades');
        Schema::dropIfExists('submission_feedback');
        Schema::dropIfExists('submission_events');
        Schema::dropIfExists('submission_files');
        Schema::dropIfExists('submission_versions');
        Schema::dropIfExists('submissions');
        Schema::dropIfExists('join_requests');
        Schema::dropIfExists('project_invitations');
        Schema::dropIfExists('leave_requests');
        Schema::dropIfExists('team_requests');
        Schema::dropIfExists('team_members');
        Schema::table('teams', fn (Blueprint $table) => $table->dropConstrainedForeignId('leader_assigned_by'));
        Schema::dropIfExists('course_enrollments');
        Schema::table('projects', function (Blueprint $table) {
            $table->dropUnique(['join_code']);
            $table->dropColumn('join_code');
        });
        Schema::table('users', function (Blueprint $table) {
            $table->dropUnique(['student_id']);
            $table->dropColumn(['student_id', 'program', 'department', 'preferences']);
        });
    }
};
