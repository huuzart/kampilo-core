<?php

use App\Security\CentralPermissionRegistry;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    public function up(): void
    {
        // Trusted provider metadata only; never changes group grants or existing identities.
        app(CentralPermissionRegistry::class)->synchronize();
    }

    public function down(): void
    {
        // Preserve immutable registry identities and lifecycle history.
    }
};
