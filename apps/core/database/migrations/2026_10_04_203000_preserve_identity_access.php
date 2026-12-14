<?php

use App\Identity\Access\PreserveIdentityAccess;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    public function up(): void
    {
        app(PreserveIdentityAccess::class)->run();
    }

    public function down(): void
    {
        // Stable public identifiers/contact preservation are never undone by a code rollback.
    }
};
