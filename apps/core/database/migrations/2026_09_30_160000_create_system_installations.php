<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('system_installations', function (Blueprint $table): void {
            $table->unsignedTinyInteger('id')->primary();
            $table->string('state', 32);
            $table->uuid('instance_id')->nullable();
            $table->foreignId('administrator_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('installed_at')->nullable();
            $table->timestamps();
        });
        // A migrated database without a completed installer remains explicitly incomplete.
        DB::table('system_installations')->insert([
            'id' => 1, 'state' => 'incomplete', 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('system_installations');
    }
};
