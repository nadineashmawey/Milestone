<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('announcement_deliveries', function (Blueprint $table): void {
            $table->timestamp('read_at')->nullable()->after('delivered_at');
            $table->timestamp('dismissed_at')->nullable()->after('read_at');
        });
    }

    public function down(): void
    {
        Schema::table('announcement_deliveries', function (Blueprint $table): void {
            $table->dropColumn(['read_at', 'dismissed_at']);
        });
    }
};
