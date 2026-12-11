<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('grading_scales')) {
            Schema::create('grading_scales', function (Blueprint $table) {
                $table->uuid('id')->primary();
                $table->string('name');
                $table->string('stream', 20)->default('UG'); // UG, PG, ALL
                $table->boolean('is_default')->default(false);
                $table->json('rules');
                $table->boolean('is_active')->default(true);
                $table->timestamps();
            });

            DB::table('grading_scales')->insert([
                [
                    'id' => (string) Str::uuid(),
                    'name' => 'Undergraduate 5.0 Scale',
                    'stream' => 'UG',
                    'is_default' => true,
                    'rules' => json_encode([
                        ['grade' => 'A', 'min' => 70, 'max' => 100, 'point' => 5.0],
                        ['grade' => 'B', 'min' => 60, 'max' => 69, 'point' => 4.0],
                        ['grade' => 'C', 'min' => 50, 'max' => 59, 'point' => 3.0],
                        ['grade' => 'D', 'min' => 45, 'max' => 49, 'point' => 2.0],
                        ['grade' => 'E', 'min' => 40, 'max' => 44, 'point' => 1.0],
                        ['grade' => 'F', 'min' => 0, 'max' => 39, 'point' => 0.0],
                    ]),
                    'is_active' => true,
                    'created_at' => now(),
                    'updated_at' => now(),
                ],
                [
                    'id' => (string) Str::uuid(),
                    'name' => 'Postgraduate NUC Scale',
                    'stream' => 'PG',
                    'is_default' => true,
                    'rules' => json_encode([
                        ['grade' => 'A', 'min' => 70, 'max' => 100, 'point' => 5.0],
                        ['grade' => 'B', 'min' => 60, 'max' => 69, 'point' => 4.0],
                        ['grade' => 'C', 'min' => 50, 'max' => 59, 'point' => 3.0],
                        ['grade' => 'F', 'min' => 0, 'max' => 49, 'point' => 0.0],
                    ]),
                    'is_active' => true,
                    'created_at' => now(),
                    'updated_at' => now(),
                ],
            ]);
        }

        if (Schema::hasTable('permissions') && Schema::hasTable('roles')) {
            foreach (['manage_exam_settings', 'enter_exam_scores'] as $permName) {
                $perm = \App\Models\Permission::firstOrCreate([
                    'name' => $permName,
                    'guard_name' => 'web',
                ]);

                \App\Models\Role::whereIn('name', ['super_admin', 'admin', 'exams_officer'])
                    ->each(fn ($role) => $role->givePermissionTo($perm));
            }

            app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('grading_scales');
    }
};
