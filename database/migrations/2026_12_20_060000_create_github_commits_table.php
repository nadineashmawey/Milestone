<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // FR-101: the commits of members who opted in, so each one can be shown beside its milestone.
        Schema::create('github_commits', function (Blueprint $table) {
            $table->id();
            $table->foreignId('github_contributor_id')->constrained()->cascadeOnDelete();
            $table->string('sha', 64);
            $table->string('message', 200);
            $table->dateTime('committed_at');
            $table->unique(['github_contributor_id', 'sha']);
            $table->index(['github_contributor_id', 'committed_at']);
        });
        // Empty means the repository's main branch.
        Schema::table('github_repositories', fn (Blueprint $table) => $table->string('branch', 100)->nullable()->after('name'));
    }

    public function down(): void
    {
        Schema::table('github_repositories', fn (Blueprint $table) => $table->dropColumn('branch'));
        Schema::dropIfExists('github_commits');
    }
};
