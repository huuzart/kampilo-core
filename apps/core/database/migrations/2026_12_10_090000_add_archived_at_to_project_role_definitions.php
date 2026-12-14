<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('project_role_definitions', function (Blueprint $table): void {
            $table->timestamp('archived_at')->nullable();
            $table->timestamp('removed_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('project_role_definitions', function (Blueprint $table): void {
            $table->dropColumn(['archived_at', 'removed_at']);
        });
    }
};
