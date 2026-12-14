<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('app_management_grants', function (Blueprint $table): void {
            $table->uuid('organisation_id');
            $table->string('app_id', 100);
            $table->foreignId('actor_id')->constrained('users');
            $table->unsignedBigInteger('role_id');
            $table->char('key_hash', 64);
            $table->char('permissions_hash', 64);
            $table->timestamp('created_at');
            $table->primary(['organisation_id', 'app_id']);
            $table->foreign('organisation_id')->references('id')->on('organisations');
            $table->foreign(['organisation_id', 'role_id'])->references(['organisation_id', 'id'])->on('organisation_roles');
        });
    }

    public function down(): void
    {
        throw new LogicException('APP_MANAGEMENT_GRANT_FORWARD_ONLY');
    }
};
