<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('verified_control_licenses', function (Blueprint $table): void {
            $table->foreignUuid('organisation_id')->primary()->constrained('organisations')->restrictOnDelete();
            $table->uuid('license_id')->unique();
            $table->unsignedInteger('revision');
            $table->text('signed_document');
            $table->char('document_hash', 64);
            $table->timestamp('imported_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('verified_control_licenses');
    }
};
