<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('publications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workspace_id')
                ->constrained()
                ->cascadeOnDelete();
            $table->foreignId('social_account_id')
                ->nullable()
                ->constrained()
                ->nullOnDelete();
            $table->foreignId('content_strategy_id')
                ->nullable()
                ->constrained()
                ->nullOnDelete();
            $table->string('title')->nullable();
            $table->text('body');
            $table->json('media_urls')->nullable();
            $table->string('platform')->nullable();  // facebook, instagram, etc.
            $table->string('status')->default('draft'); // draft, scheduled, published, failed
            $table->timestamp('published_at')->nullable();
            $table->string('platform_post_id')->nullable(); // ID returned by the social platform
            $table->boolean('ai_generated')->default(false);
            $table->text('ai_prompt')->nullable();
            $table->json('metadata')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('publications');
    }
};
