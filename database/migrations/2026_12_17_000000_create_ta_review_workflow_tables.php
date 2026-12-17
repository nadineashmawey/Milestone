<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('course_user', function (Blueprint $table) {
            $table->foreignId('course_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->enum('role', ['student', 'ta']);
            $table->timestamps();
            $table->primary(['course_id', 'user_id']);
            $table->index(['user_id', 'role']);
        });

        Schema::create('project_user', function (Blueprint $table) {
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->enum('permission', ['comment', 'review']);
            $table->timestamps();
            $table->primary(['project_id', 'user_id']);
        });

        Schema::create('team_user', function (Blueprint $table) {
            $table->foreignId('team_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->enum('role', ['leader', 'member'])->default('member');
            $table->timestamps();
            $table->primary(['team_id', 'user_id']);
            $table->index(['user_id', 'role']);
        });

        Schema::create('submissions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('team_id')->constrained()->cascadeOnDelete();
            $table->foreignId('milestone_id')->constrained()->cascadeOnDelete();
            $table->string('status', 32)->default('submitted')->index();
            $table->unsignedInteger('revision')->default(1);
            $table->decimal('grade', 5, 1)->nullable();
            $table->timestamp('finalized_at')->nullable();
            $table->timestamps();
            $table->unique(['team_id', 'milestone_id']);
        });

        Schema::create('submission_versions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('submission_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('number');
            $table->foreignId('submitter_id')->constrained('users')->restrictOnDelete();
            $table->timestamp('submitted_at');
            $table->json('links')->nullable();
            $table->timestamps();
            $table->unique(['submission_id', 'number']);
        });

        Schema::create('submission_reviews', function (Blueprint $table) {
            $table->id();
            $table->foreignId('submission_id')->constrained()->cascadeOnDelete();
            $table->foreignId('submission_version_id')->constrained()->cascadeOnDelete();
            $table->foreignId('reviewer_id')->constrained('users')->restrictOnDelete();
            $table->string('action', 32);
            $table->json('scores')->nullable();
            $table->json('adjustments')->nullable();
            $table->decimal('grade', 5, 1)->nullable();
            $table->text('feedback');
            $table->timestamps();
            $table->index(['submission_id', 'created_at']);
        });

        Schema::create('attachments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->foreignId('submission_version_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('uploader_id')->constrained('users')->restrictOnDelete();
            $table->string('name', 255);
            $table->string('mime_type', 127);
            $table->unsignedBigInteger('byte_size');
            $table->char('sha256', 64);
            $table->binary('content');
            $table->timestamps();
            $table->index(['project_id', 'submission_version_id']);
        });

        Schema::create('notifications', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->string('type');
            $table->morphs('notifiable');
            $table->json('data');
            $table->timestamp('read_at')->nullable();
            $table->timestamps();
        });

        if (in_array(DB::connection()->getDriverName(), ['mysql', 'mariadb'], true)) {
            DB::statement('ALTER TABLE attachments MODIFY content LONGBLOB NOT NULL');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('notifications');
        Schema::dropIfExists('attachments');
        Schema::dropIfExists('submission_reviews');
        Schema::dropIfExists('submission_versions');
        Schema::dropIfExists('submissions');
        Schema::dropIfExists('team_user');
        Schema::dropIfExists('project_user');
        Schema::dropIfExists('course_user');
    }
};