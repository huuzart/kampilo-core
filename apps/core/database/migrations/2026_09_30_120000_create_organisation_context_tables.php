<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('organisations', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('name', 120);
            $table->string('status', 16)->default('active');
            $table->timestamps();
        });

        Schema::create('memberships', function (Blueprint $table): void {
            $table->id();
            $table->foreignUuid('organisation_id')->constrained('organisations')->restrictOnDelete();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->string('status', 16)->default('active');
            $table->timestamps();
            $table->unique(['organisation_id', 'user_id']);
            $table->unique(['organisation_id', 'id']);
            $table->index(['user_id', 'status', 'organisation_id']);
        });

        Schema::create('organisation_roles', function (Blueprint $table): void {
            $table->id();
            $table->foreignUuid('organisation_id')->constrained('organisations')->restrictOnDelete();
            $table->string('name', 80);
            $table->string('status', 16)->default('active');
            $table->timestamps();
            $table->unique(['organisation_id', 'id']);
            $table->unique(['organisation_id', 'name']);
        });

        Schema::create('membership_roles', function (Blueprint $table): void {
            $table->uuid('organisation_id');
            $table->unsignedBigInteger('membership_id');
            $table->unsignedBigInteger('role_id');
            $table->primary(['organisation_id', 'membership_id', 'role_id']);
            $table->foreign(['organisation_id', 'membership_id'], 'membership_roles_membership_owner_fk')
                ->references(['organisation_id', 'id'])->on('memberships')->restrictOnDelete();
            $table->foreign(['organisation_id', 'role_id'], 'membership_roles_role_owner_fk')
                ->references(['organisation_id', 'id'])->on('organisation_roles')->restrictOnDelete();
        });

        Schema::create('role_permissions', function (Blueprint $table): void {
            $table->uuid('organisation_id');
            $table->unsignedBigInteger('role_id');
            $table->string('permission', 100);
            $table->primary(['organisation_id', 'role_id', 'permission']);
            $table->foreign(['organisation_id', 'role_id'], 'role_permissions_role_owner_fk')
                ->references(['organisation_id', 'id'])->on('organisation_roles')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('role_permissions');
        Schema::dropIfExists('membership_roles');
        Schema::dropIfExists('organisation_roles');
        Schema::dropIfExists('memberships');
        Schema::dropIfExists('organisations');
    }
};
