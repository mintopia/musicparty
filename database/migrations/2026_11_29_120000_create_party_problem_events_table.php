<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('party_problem_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('party_id')->constrained()->cascadeOnDelete();
            $table->string('code');
            $table->string('kind');
            $table->string('fact');
            $table->string('detail');
            $table->timestamp('created_at')->nullable();

            $table->index(['party_id', 'code', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('party_problem_events');
    }
};
