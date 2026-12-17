<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Other migrations add student_id and project_allowance too, so each is only added where it's missing.
        if (! Schema::hasColumn('users', 'student_id')) {
            Schema::table('users', function (Blueprint $table) {
                $table->string('student_id', 30)->nullable()->unique()->after('email');
            });
        }

        Schema::table('users', function (Blueprint $table) {
            $table->timestamp('deactivated_at')->nullable()->after('status');
            $table->softDeletes();
        });

        Schema::create('roles', function (Blueprint $table) {
            $table->id();
            $table->string('name', 40)->unique();
            $table->string('label', 80);
            $table->timestamps();
        });

        Schema::create('role_user', function (Blueprint $table) {
            $table->foreignId('role_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('assigned_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('assigned_at')->useCurrent();
            $table->primary(['role_id', 'user_id']);
        });

        Schema::create('approved_email_domains', function (Blueprint $table) {
            $table->id();
            $table->string('domain', 190)->unique();
            $table->boolean('is_active')->default(true)->index();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('semesters', function (Blueprint $table) {
            $table->id();
            $table->string('name', 80)->unique();
            $table->date('starts_on');
            $table->date('ends_on');
            $table->enum('status', ['upcoming', 'active', 'completed', 'archived'])->default('upcoming')->index();
            $table->timestamps();
        });

        Schema::table('courses', function (Blueprint $table) {
            $table->string('semester', 40)->nullable()->change();
            $table->date('starts_on')->nullable()->change();
            $table->date('ends_on')->nullable()->change();
            $table->unsignedSmallInteger('default_capacity')->default(30);
            $table->boolean('is_active')->default(true)->index();
        });
        if (! Schema::hasColumn('courses', 'project_allowance')) {
            Schema::table('courses', function (Blueprint $table) {
                $table->unsignedTinyInteger('project_allowance')->default(3);
            });
        }

        Schema::create('course_professor', function (Blueprint $table) {
            $table->foreignId('course_id')->constrained()->cascadeOnDelete();
            $table->foreignId('professor_id')->constrained('users')->cascadeOnDelete();
            $table->timestamps();
            $table->primary(['course_id', 'professor_id']);
        });

        Schema::create('course_offerings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('course_id')->constrained()->cascadeOnDelete();
            $table->foreignId('semester_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('capacity');
            $table->unsignedSmallInteger('enrollment_count')->default(0);
            $table->unsignedTinyInteger('project_allowance')->default(3);
            $table->enum('status', ['active', 'completed', 'archived'])->default('active')->index();
            $table->timestamps();
            $table->unique(['course_id', 'semester_id']);
        });

        Schema::create('course_offering_professor', function (Blueprint $table) {
            $table->foreignId('course_offering_id')->constrained()->cascadeOnDelete();
            $table->foreignId('professor_id')->constrained('users')->cascadeOnDelete();
            $table->timestamps();
            $table->primary(['course_offering_id', 'professor_id'], 'offering_professor_primary');
        });

        Schema::create('course_offering_ta', function (Blueprint $table) {
            $table->foreignId('course_offering_id')->constrained()->cascadeOnDelete();
            $table->foreignId('ta_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('assigned_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('revoked_at')->nullable();
            $table->timestamps();
            $table->unique(['course_offering_id', 'ta_id']);
        });

        Schema::create('project_ta_permissions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->foreignId('ta_id')->constrained('users')->cascadeOnDelete();
            $table->enum('permission', ['comment_only', 'full_review']);
            $table->foreignId('assigned_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('revoked_at')->nullable()->index();
            $table->timestamps();
            $table->unique(['project_id', 'ta_id']);
        });

        Schema::create('csv_imports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('uploaded_by')->constrained('users')->cascadeOnDelete();
            $table->enum('type', ['students', 'staff']);
            $table->string('original_name');
            $table->string('stored_path');
            $table->enum('status', ['previewed', 'confirmed', 'failed'])->default('previewed')->index();
            $table->unsignedInteger('processed_count')->default(0);
            $table->unsignedInteger('accepted_count')->default(0);
            $table->unsignedInteger('skipped_count')->default(0);
            $table->unsignedInteger('rejected_count')->default(0);
            $table->unsignedInteger('conflict_count')->default(0);
            $table->timestamp('confirmed_at')->nullable();
            $table->timestamps();
        });

        Schema::create('csv_import_rows', function (Blueprint $table) {
            $table->id();
            $table->foreignId('csv_import_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('row_number');
            $table->enum('result', ['accepted', 'skipped', 'rejected', 'conflict'])->index();
            $table->string('reason', 500);
            $table->json('payload');
            $table->foreignId('resolved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->enum('resolution', ['approved', 'rejected', 'matched'])->nullable();
            $table->timestamp('resolved_at')->nullable();
            $table->timestamps();
        });

        Schema::create('announcements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('created_by')->constrained('users')->cascadeOnDelete();
            $table->string('title', 160);
            $table->text('message');
            $table->json('audiences');
            $table->json('channels');
            $table->enum('status', ['draft', 'scheduled', 'sending', 'sent', 'failed'])->default('draft')->index();
            $table->timestamp('scheduled_for')->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->text('failure_reason')->nullable();
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('announcements');
        Schema::dropIfExists('csv_import_rows');
        Schema::dropIfExists('csv_imports');
        Schema::dropIfExists('project_ta_permissions');
        Schema::dropIfExists('course_offering_ta');
        Schema::dropIfExists('course_offering_professor');
        Schema::dropIfExists('course_offerings');
        Schema::dropIfExists('course_professor');
        Schema::table('courses', function (Blueprint $table) {
            $table->dropColumn(['default_capacity', 'project_allowance', 'is_active']);
            $table->string('semester', 40)->nullable(false)->change();
            $table->date('starts_on')->nullable(false)->change();
            $table->date('ends_on')->nullable(false)->change();
        });
        Schema::dropIfExists('semesters');
        Schema::dropIfExists('approved_email_domains');
        Schema::dropIfExists('role_user');
        Schema::dropIfExists('roles');
        Schema::table('users', function (Blueprint $table) {
            $table->dropSoftDeletes();
            $table->dropColumn(['student_id', 'deactivated_at']);
        });
    }
};
