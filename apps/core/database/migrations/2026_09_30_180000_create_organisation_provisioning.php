<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('organisation_provisioning', function (Blueprint $table): void {
            // System operation ownership; not a tenant query bypass.
            $table->unsignedTinyInteger('installation_id');
            $table->foreignId('actor_id')->constrained('users')->restrictOnDelete();
            $table->uuid('idempotency_key');
            $table->char('payload_hash', 64);
            $table->foreignUuid('organisation_id')->constrained('organisations')->restrictOnDelete();
            $table->timestamp('created_at');
            $table->primary(['installation_id', 'actor_id', 'idempotency_key']);
            $table->foreign('installation_id')->references('id')->on('system_installations')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('organisation_provisioning');
    }
};
