<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['description_rich_text', 'description_rich_text_text', 'description_rich_text_schema_version'] as $column) {
            if (! Schema::hasColumn('organisation_roles', $column)) {
                Schema::table('organisation_roles', function (Blueprint $table) use ($column): void {
                    match ($column) {
                        'description_rich_text' => $table->json($column)->nullable(),
                        'description_rich_text_text' => $table->mediumText($column)->nullable(),
                        'description_rich_text_schema_version' => $table->unsignedSmallInteger($column)->nullable(),
                    };
                });
            }
        }
    }

    public function down(): void
    {
        // Refuse losing newly authored content; preserve/export it before an explicit rollback.
        if (Schema::hasColumn('organisation_roles', 'description_rich_text') && DB::table('organisation_roles')->whereNotNull('description_rich_text')->exists()) {
            throw new RuntimeException('RICH_TEXT_ROLLBACK_REQUIRES_DATA_PRESERVATION');
        }
        foreach (['description_rich_text', 'description_rich_text_text', 'description_rich_text_schema_version'] as $column) {
            if (Schema::hasColumn('organisation_roles', $column)) {
                Schema::table('organisation_roles', fn (Blueprint $table) => $table->dropColumn($column));
            }
        }
    }
};
