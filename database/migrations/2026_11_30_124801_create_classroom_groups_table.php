<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('classroom_groups', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('classroom_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('join_code', 20)->unique();
            $table->foreignId('mission_theme_id')->nullable()->constrained('mission_themes')->nullOnDelete();
            $table->string('challenge_title')->nullable();
            $table->string('status', 20)->default('waiting');
            $table->string('play_code', 20)->nullable()->unique();
            $table->timestamp('published_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('classroom_groups');
    }
};
