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
        if (Schema::hasTable('teaching_areas')) {
            $exists = DB::table('teaching_areas')
                ->where('name', 'Programação e Computação')
                ->exists();

            if (! $exists) {
                $now = now();
                DB::table('teaching_areas')->insert([
                    'name' => 'Programação e Computação',
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }
        }

        Schema::table('questions', function (Blueprint $table) {
            if (! Schema::hasColumn('questions', 'programming_config')) {
                $table->json('programming_config')->nullable()->after('syntactic_config');
            }
        });

        Schema::table('student_answers', function (Blueprint $table) {
            if (! Schema::hasColumn('student_answers', 'execution_status')) {
                $table->string('execution_status', 32)->nullable()->after('teacher_comment');
            }
            if (! Schema::hasColumn('student_answers', 'execution_result')) {
                $table->json('execution_result')->nullable()->after('execution_status');
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('student_answers', function (Blueprint $table) {
            $columns = array_filter(
                ['execution_status', 'execution_result'],
                fn (string $column): bool => Schema::hasColumn('student_answers', $column)
            );

            if ($columns !== []) {
                $table->dropColumn($columns);
            }
        });

        Schema::table('questions', function (Blueprint $table) {
            if (Schema::hasColumn('questions', 'programming_config')) {
                $table->dropColumn('programming_config');
            }
        });

        if (Schema::hasTable('teaching_areas')) {
            DB::table('teaching_areas')
                ->where('name', 'Programação e Computação')
                ->delete();
        }
    }
};
