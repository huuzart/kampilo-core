<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->timestamp('identity_activated_at')->nullable();
            $table->string('identity_activation_method', 32)->nullable();
        });
        Schema::create('control_organisation_profiles', function (Blueprint $table): void {
            $table->uuid('organisation_id')->primary();
            $table->foreign('organisation_id')->references('id')->on('organisations')->restrictOnDelete();
            $table->string('company_number', 64)->nullable();
            foreach (['address_street', 'address_number', 'address_postal_code', 'address_city', 'address_country', 'email', 'phone'] as $field) {
                $table->string($field);
            }
            $table->timestamp('licensed_at')->nullable();
            $table->timestamps();
        });
        Schema::create('control_onboardings', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('organisation_id')->unique();
            $table->unique(['organisation_id', 'id']);
            $table->foreign('organisation_id')->references('id')->on('organisations')->restrictOnDelete();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->string('account_mode', 16);
            $table->string('email');
            $table->string('status', 32);
            $table->timestamp('expires_at');
            $table->timestamp('accepted_at')->nullable();
            $table->timestamps();
        });
        Schema::create('identity_activation_tokens', function (Blueprint $table): void {
            $table->string('email')->primary();
            $table->string('token');
            $table->timestamp('created_at')->nullable();
        });
        Schema::create('identity_welcome_deliveries', function (Blueprint $table): void {
            $table->uuid('activation_id')->primary();
            $table->uuid('organisation_id');
            $table->foreign(['organisation_id', 'activation_id'], 'welcome_activation_owner_fk')->references(['organisation_id', 'id'])->on('control_onboardings')->restrictOnDelete();
            $table->text('encrypted_url')->nullable();
            $table->string('status', 32);
            $table->uuid('lease_owner')->nullable();
            $table->timestamp('lease_until')->nullable();
            $table->timestamp('attempted_at')->nullable();
            $table->timestamps();
        });
        Schema::create('control_protocol_receipts', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('instance_id');
            $table->uuid('organisation_id');
            $table->foreign('organisation_id')->references('id')->on('organisations')->restrictOnDelete();
            $table->string('operation', 64);
            $table->string('document_hash', 64);
            $table->string('key_id', 64);
            $table->string('outcome', 32);
            $table->timestamp('created_at');
            $table->index(['organisation_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('control_protocol_receipts');
        Schema::dropIfExists('identity_welcome_deliveries');
        Schema::dropIfExists('identity_activation_tokens');
        Schema::dropIfExists('control_onboardings');
        Schema::dropIfExists('control_organisation_profiles');
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn(['identity_activated_at', 'identity_activation_method']));
    }
};
