<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('parties', function (Blueprint $table) {
            $table->integer('max_artist_in_queue')->nullable()->default(null)->after('max_requests');
            $table->integer('max_album_in_queue')->nullable()->default(null)->after('max_artist_in_queue');
        });
    }

    public function down(): void
    {
        Schema::table('parties', function (Blueprint $table) {
            $table->dropColumn(['max_artist_in_queue', 'max_album_in_queue']);
        });
    }
};
