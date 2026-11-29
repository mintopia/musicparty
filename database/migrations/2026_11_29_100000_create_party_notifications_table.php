<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('party_notifications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('party_id')->constrained()->cascadeOnDelete();
            $table->string('integration')->default('webhook');
            $table->string('event');
            $table->text('url')->nullable();
            $table->boolean('enabled')->default(false);
            $table->timestamp('last_sent_at')->nullable();
            $table->text('last_error')->nullable();
            $table->timestamp('last_error_at')->nullable();
            $table->timestamps();

            $table->unique(['party_id', 'integration', 'event']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('party_notifications');
    }
};
