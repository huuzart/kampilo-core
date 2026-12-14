<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('notification_inbox', function (Blueprint $table): void {
            $table->timestamp('archived_at')->nullable();
            $table->index(['organisation_id', 'user_id', 'archived_at', 'id'], 'notification_active_inbox_idx');
        });
        Schema::table('notification_outbox', function (Blueprint $table): void {
            $table->index(['status', 'organisation_id', 'updated_at', 'id'], 'notification_retry_age_idx');
        });
    }

    public function down(): void
    {
        // Forward-only retention metadata: a code rollback is never a database restore.
        throw new LogicException('NOTIFICATION_ARCHIVE_FORWARD_ONLY');
    }
};
