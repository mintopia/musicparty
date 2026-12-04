<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ai_reviews', function (Blueprint $table): void {
            $table->foreignId('source_review_id')->nullable()->after('upcoming_song_id')->constrained('ai_reviews')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('ai_reviews', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('source_review_id');
        });
    }
};
