<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // What the course assistant may read: uploaded course materials, project instructions and the Help answers.
        Schema::create('assistant_sources', function (Blueprint $table) {
            $table->id();
            $table->string('kind', 20); // material, instructions, faq
            $table->foreignId('course_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('project_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('title', 160);
            $table->string('file_name')->nullable();
            $table->string('mime', 150)->nullable();
            $table->unsignedInteger('size')->nullable();
            $table->binary('content')->nullable();
            $table->longText('text')->nullable();
            $table->string('revision', 64);
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->string('state', 20)->default('pending'); // pending, ready, failed
            $table->string('failure', 200)->nullable();
            $table->string('indexed_revision', 64)->nullable();
            $table->timestamp('indexed_at')->nullable();
            $table->timestamps();
            $table->index(['state', 'kind']);
        });
        if (in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            DB::statement('ALTER TABLE assistant_sources MODIFY content LONGBLOB NULL');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('assistant_sources');
    }
};
