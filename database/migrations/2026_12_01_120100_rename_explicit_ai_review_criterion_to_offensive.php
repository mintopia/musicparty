<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('ai_reviews')->where('criterion', 'explicit')->update(['criterion' => 'offensive']);
    }

    public function down(): void
    {
        DB::table('ai_reviews')->where('criterion', 'offensive')->update(['criterion' => 'explicit']);
    }
};
