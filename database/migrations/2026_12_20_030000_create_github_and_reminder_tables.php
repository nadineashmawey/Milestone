<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // FR-101: a team may connect one public repository, and each member decides alone whether their commits are read.
        Schema::create('github_repositories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('team_id')->unique()->constrained()->cascadeOnDelete();
            $table->foreignId('linked_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('name', 140);
            $table->timestamp('synced_at')->nullable();
            $table->timestamp('failed_at')->nullable();
            $table->string('failure', 200)->nullable();
            $table->timestamps();
        });
        Schema::create('github_contributors', function (Blueprint $table) {
            $table->id();
            $table->foreignId('github_repository_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('username', 39);
            $table->unsignedInteger('commits')->nullable();
            $table->timestamp('last_commit_at')->nullable();
            $table->timestamps();
            $table->unique(['github_repository_id', 'user_id']);
        });
        // FR-73: reminders only their owner sees, next to the official dates.
        Schema::create('personal_reminders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('title', 120);
            $table->dateTime('remind_at');
            $table->timestamp('sent_at')->nullable();
            $table->timestamps();
            $table->index(['user_id', 'remind_at']);
            $table->index(['sent_at', 'remind_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('personal_reminders');
        Schema::dropIfExists('github_contributors');
        Schema::dropIfExists('github_repositories');
    }
};
