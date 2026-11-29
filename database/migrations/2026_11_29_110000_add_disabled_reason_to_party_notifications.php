<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('party_notifications', function (Blueprint $table) {
            $table->string('disabled_reason')->nullable()->after('enabled');
        });
    }

    public function down(): void
    {
        Schema::table('party_notifications', function (Blueprint $table) {
            $table->dropColumn('disabled_reason');
        });
    }
};
