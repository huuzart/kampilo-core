<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->unsignedInteger('api_auth_version')->default(1);
        });
        Schema::table('api_clients', function (Blueprint $table): void {
            $table->unsignedInteger('account_auth_version')->default(1);
        });
    }

    public function down(): void
    {
        Schema::table('api_clients', fn (Blueprint $table) => $table->dropColumn('account_auth_version'));
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('api_auth_version'));
    }
};
