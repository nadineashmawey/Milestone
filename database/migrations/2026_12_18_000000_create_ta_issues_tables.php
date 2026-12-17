<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ta_issues', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->foreignId('reporter_id')->constrained('users')->cascadeOnDelete();
            $table->string('title', 120);
            $table->text('description');
            $table->enum('priority', ['high', 'medium', 'low'])->default('medium');
            $table->enum('status', ['reviewing', 'in-progress', 'resolved'])->default('reviewing');
            $table->timestamps();
            $table->index(['reporter_id', 'status']);
        });

        Schema::create('ta_issue_comments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('issue_id')->constrained('ta_issues')->cascadeOnDelete();
            $table->foreignId('author_id')->constrained('users')->cascadeOnDelete();
            $table->string('body', 1000);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ta_issue_comments');
        Schema::dropIfExists('ta_issues');
    }
};
