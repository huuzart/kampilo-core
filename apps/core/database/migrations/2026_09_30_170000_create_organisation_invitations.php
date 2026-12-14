<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('delegation_limits', function (Blueprint $table): void {
            $table->uuid('organisation_id');
            $table->foreignId('user_id');
            $table->string('permission', 100);
            $table->primary(['organisation_id', 'user_id', 'permission']);
            $table->foreign(['organisation_id', 'user_id'], 'delegation_limits_membership_fk')
                ->references(['organisation_id', 'user_id'])->on('memberships')->restrictOnDelete();
        });
        Schema::create('organisation_invitations', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('organisation_id');
            $table->foreignId('issuer_id')->constrained('users')->restrictOnDelete();
            // Kept after token deletion so deletion cannot silently broaden authority.
            $table->unsignedBigInteger('issuer_credential_id')->nullable();
            $table->unsignedBigInteger('role_id');
            $table->string('email', 254);
            $table->string('status', 16)->default('pending');
            $table->string('idempotency_key_hash', 64);
            $table->string('payload_hash', 64);
            $table->string('role_permissions_hash', 64);
            $table->timestamp('expires_at');
            $table->foreignId('accepted_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('accepted_at')->nullable();
            $table->unsignedInteger('version')->default(1);
            $table->timestamps();
            $table->unique(['organisation_id', 'id']);
            $table->unique(['organisation_id', 'issuer_id', 'idempotency_key_hash'], 'invitations_idempotency_unique');
            $table->index(['organisation_id', 'status', 'id']);
            $table->foreign(['organisation_id', 'role_id'], 'invitations_role_owner_fk')
                ->references(['organisation_id', 'id'])->on('organisation_roles')->restrictOnDelete();
            $table->foreign(['organisation_id', 'issuer_id'], 'invitations_issuer_owner_fk')
                ->references(['organisation_id', 'user_id'])->on('memberships')->restrictOnDelete();
        });
        Schema::create('identity_invitation_deliveries', function (Blueprint $table): void {
            $table->uuid('organisation_id');
            $table->uuid('invitation_id');
            $table->primary(['organisation_id', 'invitation_id']);
            $table->text('encrypted_url')->nullable();
            $table->string('status', 16)->default('queued');
            $table->uuid('lease_owner')->nullable();
            $table->timestamp('lease_until')->nullable();
            $table->timestamp('attempted_at')->nullable();
            $table->timestamps();
            $table->index(['status', 'invitation_id']);
            $table->foreign(['organisation_id', 'invitation_id'], 'invitation_delivery_owner_fk')
                ->references(['organisation_id', 'id'])->on('organisation_invitations')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('identity_invitation_deliveries');
        Schema::dropIfExists('organisation_invitations');
        Schema::dropIfExists('delegation_limits');
    }
};
