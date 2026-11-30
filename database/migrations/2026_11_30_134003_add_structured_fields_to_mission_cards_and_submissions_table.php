<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('mission_cards', function (Blueprint $table) {
            $table->string('card_mode', 30)->default('text')->after('type');
            $table->json('extra_data')->nullable()->after('image_path');
        });

        Schema::table('mission_submissions', function (Blueprint $table) {
            $table->json('clue_responses')->nullable()->after('used_clues');
        });
    }

    public function down(): void
    {
        Schema::table('mission_cards', function (Blueprint $table) {
            $table->dropColumn(['card_mode', 'extra_data']);
        });

        Schema::table('mission_submissions', function (Blueprint $table) {
            $table->dropColumn('clue_responses');
        });
    }
};
