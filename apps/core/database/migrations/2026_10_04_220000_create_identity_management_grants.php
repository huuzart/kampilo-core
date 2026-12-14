<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('identity_management_grants', function (Blueprint $table): void {
            $table->foreignUuid('organisation_id')->primary()->constrained('organisations')->restrictOnDelete();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->unsignedBigInteger('role_id');
            $table->foreign(['organisation_id', 'role_id'], 'identity_management_grant_role_owner')->references(['organisation_id', 'id'])->on('organisation_roles')->restrictOnDelete();
            $table->uuid('command_id')->unique();
            $table->string('key_id', 128);
            $table->unsignedInteger('revision');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('identity_management_grants');
    }
};
