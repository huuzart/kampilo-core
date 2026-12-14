<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('organisation_app_access', function (Blueprint $table): void {
            $table->uuid('public_id')->primary();
            $table->uuid('organisation_id');
            $table->string('app_id', 100);
            $table->string('subject_kind', 10);
            $table->uuid('subject_id');
            $table->boolean('enabled');
            $table->unsignedInteger('version');
            $table->timestamps();
            $table->unique(['organisation_id', 'app_id', 'subject_kind', 'subject_id'], 'org_app_access_subject');
            $table->foreign('organisation_id')->references('id')->on('organisations')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('organisation_app_access');
    }
};
