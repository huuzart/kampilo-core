<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Kampilo\Contracts\ProjectAppRegistry;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('project_role_definitions', function (Blueprint $table): void {
            $table->uuid('organisation_id');
            $table->uuid('public_id')->unique();
            $table->string('app_id', 100);
            $table->string('role_key', 100);
            $table->string('name', 120);
            $table->json('permissions');
            $table->unsignedInteger('version');
            $table->timestamps();
            $table->primary(['organisation_id', 'app_id', 'role_key'], 'project_role_definition_key');
            $table->foreign('organisation_id')->references('id')->on('organisations')->restrictOnDelete();
        });

        if (! Schema::hasTable('project_role_assignments')) {
            return;
        }

        $registry = app(ProjectAppRegistry::class);
        DB::transaction(function () use ($registry): void {
            $used = DB::table('project_role_assignments')->select(['organisation_id', 'app_id', 'role_key'])->distinct()
                ->orderBy('organisation_id')->orderBy('app_id')->orderBy('role_key');
            foreach ($used->cursor() as $assignment) {
                $proposal = $registry->get((string) $assignment->app_id)?->roles[$assignment->role_key] ?? null;
                if ($proposal === null) {
                    continue;
                }
                $now = now();
                DB::table('project_role_definitions')->insert([
                    'organisation_id' => $assignment->organisation_id, 'app_id' => $assignment->app_id, 'role_key' => $assignment->role_key,
                    'public_id' => (string) Str::uuid7(), 'name' => $proposal['label'], 'permissions' => json_encode(array_keys($proposal['actions']), JSON_THROW_ON_ERROR),
                    'version' => 1, 'created_at' => $now, 'updated_at' => $now,
                ]);
            }
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('project_role_definitions');
    }
};
