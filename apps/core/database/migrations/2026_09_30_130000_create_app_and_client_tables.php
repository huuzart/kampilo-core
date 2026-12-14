<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('organisation_apps', function (Blueprint $table): void {
            $table->foreignUuid('organisation_id')->constrained('organisations')->restrictOnDelete();
            $table->string('app_id', 80);
            $table->boolean('enabled')->default(false);
            $table->unsignedInteger('version')->default(1);
            $table->timestamps();
            $table->primary(['organisation_id', 'app_id']);
        });
        Schema::create('organisation_entitlements', function (Blueprint $table): void {
            $table->foreignUuid('organisation_id')->constrained('organisations')->restrictOnDelete();
            $table->string('app_id', 80);
            $table->string('status', 16);
            $table->string('source', 24);
            $table->timestamp('valid_until');
            $table->timestamps();
            $table->primary(['organisation_id', 'app_id']);
        });
        Schema::create('api_clients', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('organisation_id');
            $table->unsignedBigInteger('user_id');
            $table->string('name', 80);
            $table->string('status', 16)->default('active');
            $table->json('permissions');
            $table->timestamp('expires_at');
            $table->timestamp('mfa_verified_until')->nullable();
            $table->string('mfa_configuration_digest', 64)->nullable();
            $table->timestamps();
            $table->unique(['organisation_id', 'id']);
            $table->foreign(['organisation_id', 'user_id'])->references(['organisation_id', 'user_id'])->on('memberships')->restrictOnDelete();
        });
        Schema::create('personal_access_tokens', function (Blueprint $table): void {
            $table->id();
            $table->morphs('tokenable');
            $table->string('name');
            $table->string('token', 64)->unique();
            $table->text('abilities')->nullable();
            $table->timestamp('last_used_at')->nullable();
            $table->timestamp('expires_at')->nullable()->index();
            $table->uuid('organisation_id');
            $table->uuid('api_client_id');
            $table->timestamps();
            $table->index(['organisation_id', 'api_client_id']);
            $table->foreign(['organisation_id', 'api_client_id'])->references(['organisation_id', 'id'])->on('api_clients')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('personal_access_tokens');
        Schema::dropIfExists('api_clients');
        Schema::dropIfExists('organisation_entitlements');
        Schema::dropIfExists('organisation_apps');
    }
};
