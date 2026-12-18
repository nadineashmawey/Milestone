<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** NFR-08: the project, team and user columns have indexes already; these two status columns didn't. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', fn (Blueprint $table) => $table->index(['role', 'status']));
        Schema::table('submissions', fn (Blueprint $table) => $table->index('status'));
    }

    public function down(): void
    {
        Schema::table('users', fn (Blueprint $table) => $table->dropIndex(['role', 'status']));
        Schema::table('submissions', fn (Blueprint $table) => $table->dropIndex(['status']));
    }
};
