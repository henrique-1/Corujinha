<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('classrooms', function (Blueprint $table) {
            $table->foreignId('assessment_id')->nullable()->change();
            $table->string('activity_type', 20)->default('assessment')->after('assessment_id');
            $table->foreignId('mission_proposal_id')->nullable()->after('activity_type')->constrained()->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('classrooms', function (Blueprint $table) {
            $table->dropConstrainedForeignId('mission_proposal_id');
            $table->dropColumn('activity_type');
        });
    }
};
