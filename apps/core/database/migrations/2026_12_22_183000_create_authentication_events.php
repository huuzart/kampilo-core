<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Authentication precedes organisation selection. This is an installation-only log.
        Schema::create('authentication_events', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('stage', 24);
            $table->string('outcome', 24);
            $table->unsignedBigInteger('actor_id')->nullable();
            $table->char('account_tag', 64)->nullable();
            $table->char('source_tag', 64)->nullable();
            $table->char('bucket_tag', 64)->nullable()->unique();
            $table->unsignedInteger('attempts')->default(1);
            $table->dateTime('first_at');
            $table->dateTime('last_at');
            $table->index(['last_at', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('authentication_events');
    }
};
