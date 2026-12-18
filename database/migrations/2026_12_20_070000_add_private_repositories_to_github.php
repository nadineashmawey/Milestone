<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('github_repositories', function (Blueprint $table) {
            // Where GitHub lets Milestone read this repository. It opens nothing without Milestone's own key.
            $table->unsignedBigInteger('installation_id')->nullable()->after('branch');
            $table->boolean('private')->default(false)->after('installation_id');
        });
        // When the student proved the username is theirs by signing in on GitHub.
        Schema::table('github_contributors', fn (Blueprint $table) => $table->timestamp('confirmed_at')->nullable()->after('username'));
    }

    public function down(): void
    {
        Schema::table('github_contributors', fn (Blueprint $table) => $table->dropColumn('confirmed_at'));
        Schema::table('github_repositories', fn (Blueprint $table) => $table->dropColumn(['installation_id', 'private']));
    }
};
