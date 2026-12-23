<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('access_audit', function (Blueprint $table): void {
            // Null scope is installation-only. Never create a fictitious tenant or user.
            $table->uuid('id')->primary();
            $table->uuid('organisation_id')->nullable();
            $table->unsignedBigInteger('actor_id')->nullable();
            $table->char('actor_tag', 32)->nullable();
            $table->char('client_tag', 32)->nullable();
            $table->char('object_tag', 32)->nullable();
            $table->uuid('request_id');
            $table->string('channel', 12);
            $table->string('kind', 16);
            $table->string('operation', 100);
            $table->string('outcome', 16);
            $table->unsignedInteger('occurrences')->default(1);
            $table->char('bucket_tag', 64)->nullable()->unique();
            $table->dateTime('created_at');
            $table->index(['organisation_id', 'created_at', 'id']);
            $table->index(['organisation_id', 'actor_tag', 'created_at']);
            $table->index(['created_at', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('access_audit');
    }
};
