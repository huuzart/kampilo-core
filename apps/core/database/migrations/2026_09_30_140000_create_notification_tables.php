<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('mutation_audit', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('organisation_id')->constrained('organisations')->restrictOnDelete();
            $table->foreignId('actor_id')->constrained('users')->restrictOnDelete();
            $table->string('operation', 100);
            $table->uuid('resource_id');
            $table->unsignedInteger('resource_version');
            $table->uuid('request_id');
            $table->json('changed_fields');
            $table->timestamp('created_at');
            $table->index(['organisation_id', 'resource_id', 'created_at']);
        });
        Schema::create('notification_outbox', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('organisation_id')->constrained('organisations')->restrictOnDelete();
            $table->foreignId('actor_id')->constrained('users')->restrictOnDelete();
            $table->string('type', 100);
            $table->unsignedSmallInteger('schema_version')->default(1);
            $table->uuid('resource_id');
            $table->unsignedInteger('resource_version');
            $table->uuid('request_id');
            $table->string('status', 24)->default('queued');
            $table->timestamps();
            $table->unique(['organisation_id', 'id']);
            $table->index(['status', 'organisation_id', 'id']);
        });
        Schema::create('notification_recipients', function (Blueprint $table): void {
            $table->uuid('organisation_id');
            $table->uuid('event_id');
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->string('status', 24)->default('selected');
            $table->primary(['organisation_id', 'event_id', 'user_id']);
            $table->foreign(['organisation_id', 'event_id'])->references(['organisation_id', 'id'])->on('notification_outbox')->restrictOnDelete();
        });
        Schema::create('notification_inbox', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('organisation_id');
            $table->uuid('event_id');
            $table->unsignedBigInteger('user_id');
            $table->timestamp('read_at')->nullable();
            $table->timestamp('created_at');
            $table->unique(['organisation_id', 'event_id', 'user_id']);
            $table->unique(['organisation_id', 'id']);
            $table->foreign(['organisation_id', 'event_id', 'user_id'], 'inbox_recipient_owner_fk')->references(['organisation_id', 'event_id', 'user_id'])->on('notification_recipients')->restrictOnDelete();
            $table->index(['organisation_id', 'user_id', 'id']);
        });
        Schema::create('notification_deliveries', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('organisation_id');
            $table->uuid('event_id');
            $table->unsignedBigInteger('user_id');
            $table->string('status', 24)->default('queued');
            $table->string('error_code', 64)->nullable();
            $table->uuid('lease_owner')->nullable();
            $table->unsignedBigInteger('lease_fence')->nullable();
            $table->timestamps();
            $table->unique(['organisation_id', 'event_id', 'user_id']);
            $table->foreign(['organisation_id', 'event_id', 'user_id'], 'delivery_recipient_owner_fk')->references(['organisation_id', 'event_id', 'user_id'])->on('notification_recipients')->restrictOnDelete();
            $table->index(['status', 'organisation_id', 'id']);
        });
        Schema::create('notification_preferences', function (Blueprint $table): void {
            $table->foreignUuid('organisation_id')->constrained('organisations')->restrictOnDelete();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->string('category', 80);
            $table->boolean('email_enabled')->default(false);
            $table->timestamps();
            $table->primary(['organisation_id', 'user_id', 'category']);
        });
        Schema::create('notification_runner_lease', function (Blueprint $table): void {
            $table->string('name', 40)->primary();
            $table->uuid('owner')->nullable();
            $table->unsignedBigInteger('fence')->default(0);
            $table->timestamp('expires_at')->nullable();
            $table->uuid('event_cursor')->nullable();
            $table->uuid('delivery_cursor')->nullable();
        });
        DB::table('notification_runner_lease')->insert(['name' => 'notifications', 'owner' => null, 'fence' => 0, 'expires_at' => null]);
    }

    public function down(): void
    {
        foreach (['notification_runner_lease', 'notification_preferences', 'notification_deliveries', 'notification_inbox', 'notification_recipients', 'notification_outbox', 'mutation_audit'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
