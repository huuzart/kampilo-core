<?php

use App\Contacts\ContactsSchema;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    public function up(): void
    {
        (new ContactsSchema)->up();
    }

    public function down(): void
    {
        throw new RuntimeException('CONTACTS_ROLLBACK_REQUIRES_DATA_PRESERVATION');
    }
};
