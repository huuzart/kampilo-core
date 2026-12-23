<?php

use App\Contacts\CatalogSchema;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    public function up(): void
    {
        (new CatalogSchema)->upCompanyNumbers();
    }

    public function down(): void
    {
        throw new RuntimeException('CONTACT_CATALOG_ROLLBACK_REQUIRES_DATA_PRESERVATION');
    }
};
