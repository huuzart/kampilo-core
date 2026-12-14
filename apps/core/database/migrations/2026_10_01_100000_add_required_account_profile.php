<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            // Historical names are not split and no address/telephone is invented.
            $table->string('first_name', 120)->nullable();
            $table->string('address_street', 160)->nullable();
            $table->string('address_number', 30)->nullable();
            $table->string('address_postal_code', 30)->nullable();
            $table->string('address_city', 120)->nullable();
            $table->string('address_country', 80)->nullable();
            $table->string('phone', 40)->nullable();
            $table->boolean('profile_incomplete')->default(true);
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->dropColumn(['first_name', 'address_street', 'address_number', 'address_postal_code', 'address_city', 'address_country', 'phone', 'profile_incomplete']);
        });
    }
};
