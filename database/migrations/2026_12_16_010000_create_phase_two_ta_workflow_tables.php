<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('projects', function (Blueprint $table) {
            $table->timestamp('completed_at')->nullable()->index();
            $table->timestamp('retention_until')->nullable()->index();
            $table->timestamp('archived_at')->nullable();
            $table->softDeletes();
        });
        Schema::table('projects', function (Blueprint $table) {
            $table->string('status', 30)->default('draft')->change();
        });

        Schema::create('project_ownership_transfers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->foreignId('from_professor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('to_professor_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('transferred_by')->constrained('users')->restrictOnDelete();
            $table->text('reason');
            $table->timestamps();
        });

        Schema::create('ta_invitations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->foreignId('ta_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('invited_by')->constrained('users')->restrictOnDelete();
            $table->enum('permission', ['comment_only', 'full_review']);
            $table->enum('status', ['pending', 'accepted', 'declined', 'revoked'])->default('pending')->index();
            $table->timestamp('responded_at')->nullable();
            $table->timestamps();
            $table->unique(['project_id', 'ta_id']);
        });

        Schema::create('ta_tasks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->foreignId('team_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('created_by')->constrained('users')->cascadeOnDelete();
            $table->string('title', 160);
            $table->text('description');
            $table->enum('priority', ['low', 'medium', 'high'])->default('medium');
            $table->enum('status', ['open', 'in_progress', 'completed', 'cancelled'])->default('open')->index();
            $table->timestamp('due_at')->nullable();
            $table->timestamps();
        });

        Schema::create('ta_reviews', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->foreignId('milestone_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('team_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('ta_id')->constrained('users')->cascadeOnDelete();
            $table->enum('permission_snapshot', ['comment_only', 'full_review']);
            $table->text('feedback');
            $table->enum('outcome', ['reviewed', 'resubmission_requested'])->nullable();
            $table->enum('status', ['draft', 'submitted'])->default('draft')->index();
            $table->timestamp('submitted_at')->nullable();
            $table->timestamps();
        });

        Schema::create('ta_issues', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->foreignId('team_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('reported_by')->constrained('users')->cascadeOnDelete();
            $table->string('title', 160);
            $table->text('description');
            $table->enum('priority', ['low', 'medium', 'high'])->default('medium');
            $table->enum('status', ['open', 'reviewing', 'in_progress', 'resolved'])->default('open')->index();
            $table->timestamp('resolved_at')->nullable();
            $table->timestamps();
        });

        Schema::create('ta_issue_comments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ta_issue_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->text('body');
            $table->timestamps();
        });

        Schema::create('announcement_deliveries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('announcement_id')->constrained()->cascadeOnDelete();
            $table->foreignId('recipient_id')->constrained('users')->cascadeOnDelete();
            $table->enum('channel', ['in_app', 'email']);
            $table->enum('status', ['pending', 'sent', 'failed'])->default('pending')->index();
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->text('last_error')->nullable();
            $table->timestamp('delivered_at')->nullable();
            $table->timestamps();
            $table->unique(['announcement_id', 'recipient_id', 'channel'], 'announcement_recipient_channel_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('announcement_deliveries');
        Schema::dropIfExists('ta_issue_comments');
        Schema::dropIfExists('ta_issues');
        Schema::dropIfExists('ta_reviews');
        Schema::dropIfExists('ta_tasks');
        Schema::dropIfExists('ta_invitations');
        Schema::dropIfExists('project_ownership_transfers');
        Schema::table('projects', function (Blueprint $table) {
            $table->dropSoftDeletes();
            $table->dropColumn(['completed_at', 'retention_until', 'archived_at']);
        });
    }
};
