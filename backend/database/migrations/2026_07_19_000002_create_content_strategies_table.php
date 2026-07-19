<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('content_strategies', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workspace_id')
                ->constrained()
                ->cascadeOnDelete();
            $table->string('name');
            $table->text('objectives')->nullable();
            $table->json('content_pillars')->nullable();    // e.g. ['education', 'entertainment', 'promotion']
            $table->string('posting_frequency')->nullable(); // e.g. '3x per week'
            $table->json('platforms')->nullable();           // e.g. ['instagram', 'linkedin']
            $table->json('content_types')->nullable();       // e.g. ['reels', 'carousel', 'stories']
            $table->json('hashtags')->nullable();
            $table->text('notes')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('content_strategies');
    }
};
