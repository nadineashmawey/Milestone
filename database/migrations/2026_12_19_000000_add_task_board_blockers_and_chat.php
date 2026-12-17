<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The task board (TSK-1 to TSK-9), blockers (TSK-10) and project chat and broadcasts (DLN-5, PROF-9, TA-4).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tasks', function (Blueprint $table) {
            // TSK-1 and TSK-3: who made it, and whether it is an official academic task. TSK-2: sub-tasks.
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->boolean('official')->default(false);
            $table->foreignId('parent_id')->nullable()->constrained('tasks')->nullOnDelete();
            // TSK-5: flags next to the four columns. TSK-8: the overdue reminder goes out once.
            $table->boolean('changes_requested')->default(false);
            $table->timestamp('overdue_notified_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->index(['assignee_id', 'status']);
        });

        // TSK-7: who changed a status, and when.
        Schema::create('task_status_changes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('task_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('from', 20)->nullable();
            $table->string('to', 20);
            $table->string('note', 300)->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['task_id', 'created_at']);
        });

        Schema::table('attachments', function (Blueprint $table) {
            // TSK-4: files on a task.
            $table->foreignId('task_id')->nullable()->constrained()->nullOnDelete();
        });

        // TSK-10.
        Schema::create('blockers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('team_id')->constrained()->cascadeOnDelete();
            $table->foreignId('task_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('reported_by')->constrained('users')->cascadeOnDelete();
            $table->string('category', 30);
            $table->text('description');
            $table->string('status', 20)->default('open')->index();
            $table->text('response')->nullable();
            $table->foreignId('responded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('responded_at')->nullable();
            $table->timestamp('resolved_at')->nullable();
            $table->timestamps();
        });

        // DLN-5: a team's chat, which its supervisors can read and write too. A broadcast has no team.
        Schema::create('project_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->foreignId('team_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->text('body');
            $table->boolean('broadcast')->default(false);
            $table->timestamps();
            $table->index(['project_id', 'team_id', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('project_messages');
        Schema::dropIfExists('blockers');
        Schema::table('attachments', fn (Blueprint $table) => $table->dropConstrainedForeignId('task_id'));
        Schema::dropIfExists('task_status_changes');
        Schema::table('tasks', function (Blueprint $table) {
            $table->dropIndex(['assignee_id', 'status']);
            $table->dropConstrainedForeignId('created_by');
            $table->dropConstrainedForeignId('parent_id');
            $table->dropColumn(['official', 'changes_requested', 'overdue_notified_at', 'completed_at']);
        });
    }
};
