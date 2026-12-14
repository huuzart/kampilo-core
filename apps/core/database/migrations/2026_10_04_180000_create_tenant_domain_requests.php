<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tenant_domain_requests', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('organisation_id')->constrained('organisations')->restrictOnDelete();
            $table->string('hostname', 253)->unique();
            $table->string('status', 32)->default('awaiting_dns');
            $table->unsignedInteger('revision')->default(1);
            $table->unsignedBigInteger('create_actor_id');
            $table->string('create_key_hash', 64);
            $table->string('challenge', 64);
            $table->timestamp('challenge_expires_at');
            $table->timestamp('verification_requested_at')->nullable();
            $table->unsignedBigInteger('verification_actor_id')->nullable();
            $table->string('verification_key_hash', 64)->nullable();
            $table->unsignedInteger('verification_request_revision')->nullable();
            $table->timestamp('verification_attempted_at')->nullable();
            $table->string('verification_error', 32)->nullable();
            $table->uuid('verification_lease')->nullable();
            $table->timestamp('verification_lease_until')->nullable();
            $table->timestamp('ownership_verified_at')->nullable();
            $table->timestamp('hosting_verified_at')->nullable();
            $table->timestamps();
            $table->unique(['organisation_id', 'create_actor_id', 'create_key_hash'], 'domain_create_idempotency');
            $table->index(['organisation_id', 'created_at', 'id'], 'tenant_domain_listing');
        });
        Schema::create('domain_management_grants', function (Blueprint $table): void {
            $table->foreignUuid('organisation_id')->primary()->constrained('organisations')->restrictOnDelete();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('role_id')->constrained('organisation_roles')->restrictOnDelete();
            $table->uuid('command_id')->unique();
            $table->string('key_id', 128);
            $table->timestamp('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('domain_management_grants');
        Schema::dropIfExists('tenant_domain_requests');
    }
};
