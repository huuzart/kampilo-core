<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', fn (Blueprint $t) => $t->timestamp('last_login_at')->nullable());
        // Additive schema only. No existing grants, role flags, memberships or identities are changed.
        Schema::create('permission_definitions', function (Blueprint $t): void {
            $t->uuid('id')->primary();
            $t->string('permission_key', 100)->unique();
            $t->string('app_key', 100)->index();
            $t->string('category', 80);
            $t->string('label', 120);
            $t->text('description');
            $t->boolean('sensitive')->default(false);
            $t->string('status', 16)->default('active');
            $t->unsignedInteger('version')->default(1);
            $t->timestamps();
        });
        Schema::table('organisation_roles', function (Blueprint $t): void {
            $t->uuid('public_id')->nullable()->unique();
            $t->text('description')->nullable();
            $t->string('type', 16)->default('custom');
            $t->boolean('is_protected')->default(false);
            $t->string('system_type', 32)->nullable();
            $t->unsignedInteger('version')->default(1);
        });
        Schema::table('memberships', function (Blueprint $t): void {
            $t->uuid('public_id')->nullable()->unique();
            $t->string('first_name')->nullable();
            $t->string('last_name')->nullable();
            $t->string('email')->nullable();
            $t->string('locale', 16)->default('nl');
            $t->unsignedInteger('version')->default(1);
        });
        Schema::table('role_permissions', fn (Blueprint $t) => $t->string('effect', 8)->default('ALLOW'));
        Schema::create('identity_access_receipts', function (Blueprint $t): void {
            $t->id();
            $t->foreignUuid('organisation_id')->constrained('organisations')->restrictOnDelete();
            $t->foreignId('actor_id')->constrained('users')->restrictOnDelete();
            $t->string('operation', 80);
            $t->string('key_hash', 64);
            $t->string('payload_hash', 64);
            $t->uuid('resource_public_id');
            $t->unsignedInteger('result_version');
            $t->timestamp('created_at');
            $t->unique(['organisation_id', 'actor_id', 'operation', 'key_hash'], 'identity_access_receipt_key');
        });
        Schema::create('employee_activations', function (Blueprint $t): void {
            $t->uuid('id')->primary();
            $t->uuid('organisation_id');
            $t->unsignedBigInteger('membership_id');
            $t->foreign(['organisation_id', 'membership_id'], 'employee_activation_member_owner')->references(['organisation_id', 'id'])->on('memberships')->restrictOnDelete();
            $t->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $t->foreignId('issuer_id')->constrained('users')->restrictOnDelete();
            $t->unsignedBigInteger('issuer_credential_id')->nullable();
            $t->string('email');
            $t->string('account_mode', 16);
            $t->string('status', 32);
            $t->timestamp('expires_at');
            $t->timestamp('accepted_at')->nullable();
            $t->timestamps();
            $t->unique(['organisation_id', 'id']);
            $t->index(['organisation_id', 'membership_id', 'status']);
        });
        Schema::create('employee_invitation_deliveries', function (Blueprint $t): void {
            $t->uuid('activation_id')->primary();
            $t->uuid('organisation_id');
            $t->foreign(['organisation_id', 'activation_id'], 'employee_delivery_activation_owner')->references(['organisation_id', 'id'])->on('employee_activations')->restrictOnDelete();
            $t->text('encrypted_url')->nullable();
            $t->string('status', 32);
            $t->uuid('lease_owner')->nullable();
            $t->timestamp('lease_until')->nullable();
            $t->timestamp('attempted_at')->nullable();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('employee_invitation_deliveries');
        Schema::dropIfExists('employee_activations');
        Schema::dropIfExists('identity_access_receipts');
        Schema::table('role_permissions', fn (Blueprint $t) => $t->dropColumn('effect'));
        Schema::table('memberships', function (Blueprint $t): void {
            $t->dropUnique(['public_id']);
            $t->dropColumn(['public_id', 'first_name', 'last_name', 'email', 'locale', 'version']);
        });
        Schema::table('organisation_roles', function (Blueprint $t): void {
            $t->dropUnique(['public_id']);
            $t->dropColumn(['public_id', 'description', 'type', 'is_protected', 'system_type', 'version']);
        });
        Schema::dropIfExists('permission_definitions');
        Schema::table('users', fn (Blueprint $t) => $t->dropColumn('last_login_at'));
    }
};
