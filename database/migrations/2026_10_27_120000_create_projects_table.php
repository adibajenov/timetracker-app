<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('projects', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->foreignId('parent_id')->nullable()->constrained('projects')->cascadeOnDelete();
            $table->boolean('is_active')->default(true);
            $table->boolean('is_system')->default(false);
            $table->softDeletes();
            $table->timestamps();
        });

        Schema::create('project_user', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->boolean('is_manager')->default(false);
            $table->timestamps();

            $table->unique(['project_id', 'user_id']);
        });

        Schema::create('activity_project', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->foreignId('activity_id')->constrained()->cascadeOnDelete();
            $table->boolean('is_billable')->nullable();
            $table->timestamps();

            $table->unique(['project_id', 'activity_id']);
        });

        $internal = DB::table('projects')->insertGetId([
            'name' => 'Internal',
            'is_active' => true,
            'is_system' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('users')->pluck('id')->each(fn ($userId) => DB::table('project_user')->insert([
            'project_id' => $internal,
            'user_id' => $userId,
            'is_manager' => false,
            'created_at' => now(),
            'updated_at' => now(),
        ]));
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('activity_project');
        Schema::dropIfExists('project_user');
        Schema::dropIfExists('projects');
    }
};
